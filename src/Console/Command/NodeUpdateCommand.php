<?php declare(strict_types=1);

namespace Silent\Console\Command;

use Silent\Console\Node\BinaryVersion;
use Silent\Console\Node\ChromeForTesting;
use Silent\Console\Node\ChromedriverPatcher;
use Silent\Console\Node\NodeInstaller;
use Silent\Console\Node\NodeManifest;
use Silent\Console\Node\NodeProcesses;
use Silent\Console\Support\EnvFile;
use Silent\Core\Env\Env;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'node:update',
    description: 'Bring chromedriver (and Chrome for Testing, Selenium server) of the nodes up to date, then restart them',
)]
final class NodeUpdateCommand extends AbstractNodeCommand
{
    public function __construct(
        private readonly ChromeForTesting $chrome,
        private readonly NodeInstaller $installer,
        private readonly NodeProcesses $processes,
        private readonly ChromedriverPatcher $patcher,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addDirOption()
            ->addOption('chrome', 'c', InputOption::VALUE_REQUIRED, 'Move Chrome for Testing nodes to another milestone, e.g. 158')
            ->addOption('selenium', 's', InputOption::VALUE_REQUIRED, 'Selenium server version to switch to')
            ->addOption('patch', null, InputOption::VALUE_NEGATABLE, 'Patch chromedriver (default: as installed)')
            ->addOption('restart', null, InputOption::VALUE_NEGATABLE, 'Restart the running nodes', true)
            ->addOption('keep', null, InputOption::VALUE_NONE, 'Keep the files of the previous versions')
            ->addOption('force', 'f', InputOption::VALUE_NONE, 'Download again, and stop nodes even with running sessions')
            ->setHelp(<<<'HELP'
                Nodes on the installed Google Chrome follow its auto-updates: after Chrome moves to a new milestone,
                this downloads the matching chromedriver, rewrites the node configs and restarts the nodes.

                Nodes on Chrome for Testing get the latest build of their milestone, or of the one given with --chrome.
                HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $manifest = $this->manifest($input);
        $io->title('Selenium node update');

        try {
            $milestone = $this->targetMilestone($manifest, $input);
        } catch (\InvalidArgumentException $e) {
            $io->error($e->getMessage());
            return Command::FAILURE;
        }

        $version = $this->chrome->version($milestone);
        $selenium = (string) ($input->getOption('selenium') ?? $manifest->seleniumVersion);
        $patch = $input->getOption('patch') ?? $manifest->patched;
        $force = (bool) $input->getOption('force');

        $patchedNow = is_file($manifest->driver) && $this->patcher->isPatched($manifest->driver);
        $changes = array_filter([
            'Chrome' => $milestone !== $manifest->milestone ? "{$manifest->milestone} → $milestone" : null,
            'chromedriver' => $version !== $manifest->chromeVersion ? "{$manifest->chromeVersion} → $version" : null,
            'Selenium server' => $selenium !== $manifest->seleniumVersion ? "{$manifest->seleniumVersion} → $selenium" : null,
            'Patch' => $patch !== $patchedNow ? ($patch ? 'enable' : 'disable') : null,
            'Files' => !is_file($manifest->driver) || !is_file($manifest->binary) ? 'repair' : null,
        ]);

        if ($changes === [] && !$force) {
            $io->success(sprintf('Up to date: Chrome %d, chromedriver %s, Selenium %s.', $milestone, $version, $selenium));
            return Command::SUCCESS;
        }
        $io->definitionList(...array_map(static fn (string $k, string $v): array => [$k => $v], array_keys($changes), $changes));

        // Nodes to restart
        $running = array_values(array_filter(
            array_keys($manifest->nodePorts()),
            fn (string $node): bool => $this->processes->pid($manifest, $node) !== null,
        ));
        $restart = $running !== [] && (bool) $input->getOption('restart');
        if ($restart && !$force) {
            $busy = array_filter($this->processes->hubState($manifest) ?? [], static fn (array $s): bool => $s['used'] > 0);
            if ($busy !== []) {
                $io->error(sprintf('Node(s) %s have running sessions. Close them or pass --force.', implode(', ', array_keys($busy))));
                return Command::FAILURE;
            }
        }

        $previous = clone $manifest;
        $manifest->milestone = $milestone;
        $manifest->chromeVersion = $version;
        $manifest->seleniumVersion = $selenium;
        $manifest->patched = $patch;
        if ($manifest->browser === 'system') {
            $manifest->binary = BinaryVersion::systemChrome()[0] ?? $manifest->binary;
        }

        if ($restart) {
            $io->section('Stopping');
            foreach ($running as $node) {
                $this->processes->stop($manifest, $node);
                $io->text(" $node stopped");
            }
        }

        try {
            $rows = $this->installer->provision($manifest, $io, $force);
        } catch (\RuntimeException $e) {
            $io->error($e->getMessage());
            return Command::FAILURE;
        }
        $io->section('Nodes');
        $io->table(['Node', 'Address', 'Sessions', 'Config'], $rows);

        if (!$input->getOption('keep') && ($restart || $running === [])) {
            $this->removePrevious($io, $previous, $manifest);
        }

        if ($restart) {
            $io->section('Starting');
            foreach ($running as $node) {
                $io->text(sprintf(' %s started (pid %d)', $node, $this->processes->start($manifest, $node)));
            }
            $missing = $this->processes->waitForRegistration($manifest, $running, 30);
            if ($missing !== []) {
                $io->error(sprintf('Not registered in the hub: %s. See node:status and the logs.', implode(', ', $missing)));
                return Command::FAILURE;
            }
        } elseif ($running !== []) {
            $io->note('The running nodes keep the old chromedriver until they are restarted (node:stop, node:start).');
        }

        $io->success(sprintf('Updated: Chrome %d, chromedriver %s, Selenium %s.', $milestone, $version, $selenium));
        if ($milestone !== $previous->milestone) {
            $updated = EnvFile::get(getcwd() . '/.env', Env::BROWSER_VERSION) === (string) $previous->milestone
                && EnvFile::set(getcwd() . '/.env', Env::BROWSER_VERSION, (string) $milestone);
            $io->note(sprintf(
                "Sessions now reach these nodes with browserVersion '%d' (it was '%d')%s.",
                $milestone,
                $previous->milestone,
                $updated ? ', ' . Env::BROWSER_VERSION . ' in .env is updated' : ': update ' . Env::BROWSER_VERSION,
            ));
        }

        return Command::SUCCESS;
    }

    private function targetMilestone(NodeManifest $manifest, InputInterface $input): int
    {
        $option = $input->getOption('chrome');

        if ($manifest->browser === 'system') {
            [$binary, $version] = BinaryVersion::systemChrome();
            $system = BinaryVersion::major($version);
            if ($system === null) {
                throw new \InvalidArgumentException('The installed Google Chrome is not found anymore: install it, or run node:install --browser=cft');
            }
            if ($option !== null && (int) $option !== $system) {
                throw new \InvalidArgumentException(sprintf(
                    'These nodes use the installed Google Chrome (%s at %s), so they follow its version. Run node:install --browser=cft --chrome=%d for another milestone.',
                    $version, $binary, (int) $option,
                ));
            }

            return $system;
        }

        $milestone = $option !== null ? (int) $option : $manifest->milestone;
        $this->chrome->version($milestone); // throws for an unknown milestone

        return $milestone;
    }

    private function removePrevious(SymfonyStyle $io, NodeManifest $previous, NodeManifest $current): void
    {
        if ($previous->chromeVersion !== $current->chromeVersion && is_dir($previous->chromeDir())) {
            self::removeDir($previous->chromeDir());
            $io->text(sprintf(' removed %s', basename($previous->chromeDir())));
        }
        $oldJar = $previous->dir . '/' . $previous->jar();
        if ($previous->jar() !== $current->jar() && is_file($oldJar)) {
            unlink($oldJar);
            $io->text(sprintf(' removed %s', $previous->jar()));
        }
    }

    private static function removeDir(string $dir): void
    {
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($items as $item) {
            $item->isDir() && !$item->isLink() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($dir);
    }
}
