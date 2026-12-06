<?php declare(strict_types=1);

namespace Silent\Console\Command;

use Silent\Console\Node\BinaryVersion;
use Silent\Console\Node\ChromeForTesting;
use Silent\Console\Node\GridNetwork;
use Silent\Console\Node\NodeInstaller;
use Silent\Console\Node\NodeManifest;
use Silent\Console\Node\SeleniumReleases;
use Silent\Console\Support\EnvFile;
use Silent\Core\Env\Env;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'node:install',
    description: 'Download chromedriver, Selenium server (and optionally Chrome) and set up Selenium nodes on this machine',
)]
final class NodeInstallCommand extends Command
{
    private const BROWSER_SYSTEM = 'system';
    private const BROWSER_CFT = 'cft';

    private bool $interactive = true;

    public function __construct(
        private readonly ChromeForTesting $chrome,
        private readonly SeleniumReleases $selenium,
        private readonly NodeInstaller $installer,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('chrome', 'c', InputOption::VALUE_REQUIRED, 'Chrome milestone, e.g. 156')
            ->addOption('browser', 'b', InputOption::VALUE_REQUIRED, 'Browser the node starts: "system" (installed Google Chrome) or "cft" (download Chrome for Testing)')
            ->addOption('selenium', 's', InputOption::VALUE_REQUIRED, 'Selenium server version, e.g. 4.51.0 (default: the version of the grid)')
            ->addOption('nodes', 'N', InputOption::VALUE_REQUIRED, 'Number of nodes')
            ->addOption('sessions', null, InputOption::VALUE_REQUIRED, 'Max sessions per node')
            ->addOption('port', 'p', InputOption::VALUE_REQUIRED, 'Port of the first node, the next nodes take the next ports', '5556')
            ->addOption('hub', null, InputOption::VALUE_REQUIRED, 'Hub URL', 'http://localhost:4444')
            ->addOption('events-host', null, InputOption::VALUE_REQUIRED, 'Host of the hub event bus (4442/4443), detected from docker by default')
            ->addOption('node-host', null, InputOption::VALUE_REQUIRED, 'Address the hub reaches the nodes at, detected from docker by default')
            ->addOption('display', null, InputOption::VALUE_REQUIRED, 'X display the browsers open on (Linux)', getenv('DISPLAY') ?: null)
            ->addOption('dir', 'd', InputOption::VALUE_REQUIRED, 'Install directory', 'var/selenium')
            ->addOption('patch', null, InputOption::VALUE_NEGATABLE, 'Patch chromedriver so it leaves no cdc_ markers in pages (default: yes)')
            ->addOption('force', 'f', InputOption::VALUE_NONE, 'Download files again even if they exist')
            ->setHelp(<<<'HELP'
                Sets up Selenium nodes that run on this machine and register in an existing hub, so the browser uses
                the real GPU, fonts and profile of the host instead of a docker image.

                Interactive:
                  <info>bin/silent node:install</info>

                Non-interactive:
                  <info>bin/silent node:install -n --chrome=156 --browser=system --nodes=2</info>

                Sessions reach these nodes when they ask for the node browserVersion (the milestone), e.g.
                <comment>$capabilities->browserVersion('156');</comment> in Setup::capabilities().
                HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $this->interactive = $input->isInteractive();
        $io->title('Selenium node install');

        $hub = $this->askHub($io, (string) $input->getOption('hub'));

        // Chrome
        [$systemBinary, $systemVersion] = BinaryVersion::systemChrome();
        $milestone = $this->askMilestone($io, $input, $systemVersion);
        $chromeVersion = $this->chrome->version($milestone);
        $browser = $this->askBrowser($io, $input, $milestone, $systemBinary, $systemVersion);

        // Selenium
        $seleniumVersion = $this->askSelenium($io, $input, $hub);

        // Nodes
        $nodes = $this->askInt($io, $input, 'nodes', 'How many nodes?', 1);
        $sessions = $this->askInt($io, $input, 'sessions', 'Max sessions per node?', 1);
        $firstPort = (int) $input->getOption('port');

        // Network
        $network = $this->askNetwork($io, $input, $hub);

        $dir = NodeManifest::resolveDir((string) $input->getOption('dir'));
        $display = PHP_OS_FAMILY === 'Linux' ? ($input->getOption('display') ?: null) : null;
        $patch = $input->getOption('patch') ?? (!$this->interactive || $io->confirm(
            'Patch chromedriver to remove its cdc_ automation markers from pages?',
            true,
        ));

        $io->section('Summary');
        $io->definitionList(
            ['Hub' => $hub],
            ['Chrome' => $browser === self::BROWSER_SYSTEM
                ? sprintf('%s (installed: %s)', $systemVersion, $systemBinary)
                : sprintf('%s (Chrome for Testing, downloaded)', $chromeVersion)],
            ['chromedriver' => $chromeVersion],
            ['Selenium server' => $seleniumVersion],
            ['Nodes' => sprintf('%d × %d session(s), ports %d-%d', $nodes, $sessions, $firstPort, $firstPort + $nodes - 1)],
            ['Event bus' => sprintf('%s:4442/4443%s', $network->eventsHost, $network->container ? " (docker: {$network->container})" : '')],
            ['Node address' => $network->nodeHost],
            ['Display' => $display ?? '-'],
            ['Patch chromedriver' => $patch ? 'yes (no cdc_ markers)' : 'no'],
            ['Directory' => $dir],
        );
        if ($this->interactive && !$io->confirm('Install?', true)) {
            return Command::FAILURE;
        }

        $manifest = new NodeManifest(
            dir: $dir,
            hub: $hub,
            milestone: $milestone,
            chromeVersion: $chromeVersion,
            browser: $browser,
            binary: (string) $systemBinary,
            driver: '',
            seleniumVersion: $seleniumVersion,
            nodes: $nodes,
            sessions: $sessions,
            port: $firstPort,
            eventsHost: $network->eventsHost,
            nodeHost: $network->nodeHost,
            display: $display,
            patched: $patch,
        );

        try {
            $rows = $this->installer->provision($manifest, $io, (bool) $input->getOption('force'));
        } catch (\RuntimeException $e) {
            $io->error($e->getMessage());
            return Command::FAILURE;
        }

        $io->section('Nodes');
        $io->table(['Node', 'Address', 'Sessions', 'Config'], $rows);

        $io->success(sprintf('Installed %d node(s) for Chrome %d.', $nodes, $milestone));
        $io->text([
            'Start:   <info>bin/silent node:start</info>   (or ' . $this->relative("$dir/start.sh") . ')',
            'Status:  <info>bin/silent node:status</info>',
            'Logs:    ' . $this->relative("$dir/logs/"),
            '',
            $this->routing($milestone),
        ]);
        if (!$this->selenium->isHubReachable($hub)) {
            $io->warning("The hub $hub is not reachable now: start it before the nodes.");
        }

        return Command::SUCCESS;
    }

    private function askHub(SymfonyStyle $io, string $default): string
    {
        return $this->interactive ? (string) $io->ask('Hub URL', $default) : $default;
    }

    private function askMilestone(SymfonyStyle $io, InputInterface $input, ?string $systemVersion): int
    {
        $milestones = $this->chrome->milestones();
        $systemMilestone = $systemVersion !== null ? (int) $systemVersion : null;

        if (($option = $input->getOption('chrome')) !== null) {
            $milestone = (int) $option;
            $this->chrome->version($milestone); // throws for an unknown milestone

            return $milestone;
        }

        $stable = null;
        try {
            $stable = (int) ($this->chrome->channels()['Stable'] ?? 0) ?: null;
        } catch (\Throwable) {
        }

        $choices = [];
        foreach ($milestones as $milestone => $version) {
            $labels = array_filter([
                $milestone === $systemMilestone ? 'installed' : null,
                $milestone === $stable ? 'stable' : null,
            ]);
            $choices[(string) $milestone] = $version . ($labels ? ' (' . implode(', ', $labels) . ')' : '');
        }

        $default = $systemMilestone !== null && isset($milestones[$systemMilestone]) ? $systemMilestone : ($stable ?? array_key_first($milestones));
        if (!$this->interactive) {
            return (int) $default;
        }

        return (int) $io->choice('Chrome version', $choices, (string) $default);
    }

    private function askBrowser(SymfonyStyle $io, InputInterface $input, int $milestone, ?string $systemBinary, ?string $systemVersion): string
    {
        $systemMatches = $systemBinary !== null && (int) $systemVersion === $milestone;
        $option = $input->getOption('browser');

        if ($option !== null) {
            if (!in_array($option, [self::BROWSER_SYSTEM, self::BROWSER_CFT], true)) {
                throw new \InvalidArgumentException('--browser must be "system" or "cft"');
            }
            if ($option === self::BROWSER_SYSTEM && !$systemMatches) {
                throw new \InvalidArgumentException(sprintf(
                    'The installed Google Chrome is %s, not %d: use --browser=cft or --chrome=%d',
                    $systemVersion ?? 'missing', $milestone, (int) $systemVersion,
                ));
            }

            return $option;
        }

        if (!$systemMatches) {
            if ($systemBinary !== null) {
                $io->note(sprintf('The installed Google Chrome is %s, so Chrome for Testing %d will be downloaded.', $systemVersion, $milestone));
            }

            return self::BROWSER_CFT;
        }

        if (!$this->interactive) {
            return self::BROWSER_SYSTEM;
        }

        $choice = $io->choice('Which browser should the nodes start?', [
            self::BROWSER_SYSTEM => "Installed Google Chrome $systemVersion: branded build, closest to a real user",
            self::BROWSER_CFT => "Chrome for Testing $milestone: downloaded next to the nodes, no auto-update",
        ], self::BROWSER_SYSTEM);

        return $choice;
    }

    private function askSelenium(SymfonyStyle $io, InputInterface $input, string $hub): string
    {
        if (($option = $input->getOption('selenium')) !== null) {
            return (string) $option;
        }

        $gridVersion = $this->selenium->gridVersion($hub);
        try {
            $versions = $this->selenium->versions();
        } catch (\Throwable $e) {
            if ($gridVersion === null) {
                throw new \RuntimeException('Cannot list Selenium releases, pass --selenium: ' . $e->getMessage(), 0, $e);
            }
            $versions = [$gridVersion];
        }
        if ($gridVersion !== null && !in_array($gridVersion, $versions, true)) {
            $versions[] = $gridVersion;
        }

        $default = $gridVersion ?? $versions[0];
        if (!$this->interactive) {
            return $default;
        }

        $label = static fn (string $version): string => $version . match ($version) {
            $gridVersion => ' (same as the grid)',
            $versions[0] => ' (latest)',
            default => '',
        };
        $choice = $io->choice('Selenium server version', array_map($label, $versions), $label($default));

        return explode(' ', (string) $choice)[0];
    }

    private function askInt(SymfonyStyle $io, InputInterface $input, string $option, string $question, int $default): int
    {
        $value = $input->getOption($option);
        if ($value === null && $this->interactive) {
            $value = $io->ask($question, (string) $default, static function (?string $answer): string {
                if (!ctype_digit((string) $answer) || (int) $answer < 1) {
                    throw new \InvalidArgumentException('Enter a number of 1 or more');
                }

                return $answer;
            });
        }

        return max(1, (int) ($value ?? $default));
    }

    private function askNetwork(SymfonyStyle $io, InputInterface $input, string $hub): GridNetwork
    {
        $detected = GridNetwork::detect($hub);
        $eventsHost = $input->getOption('events-host') ?? $detected->eventsHost;
        $nodeHost = $input->getOption('node-host') ?? $detected->nodeHost;

        if ($this->interactive && $input->getOption('events-host') === null && $input->getOption('node-host') === null) {
            if ($detected->container !== null) {
                $io->text(sprintf(
                    'The hub runs in docker container <info>%s</info>: the nodes register on its IP and announce the gateway of its network.',
                    $detected->container,
                ));
            }
            $eventsHost = (string) $io->ask('Hub event bus host (ports 4442/4443)', $eventsHost);
            $nodeHost = (string) $io->ask('Address the hub reaches the nodes at', $nodeHost);
        }

        return new GridNetwork($eventsHost, $nodeHost, $detected->container);
    }

    private function relative(string $path): string
    {
        $cwd = getcwd() . '/';

        return str_starts_with($path, $cwd) ? substr($path, strlen($cwd)) : $path;
    }

    /** Points SILENT_BROWSER_VERSION of the project .env at these nodes */
    private function routing(int $milestone): string
    {
        $env = getcwd() . '/.env';
        if (EnvFile::set($env, Env::BROWSER_VERSION, (string) $milestone)) {
            return sprintf('Sessions go to these nodes: <comment>%s=%d</comment> set in .env', Env::BROWSER_VERSION, $milestone);
        }

        return sprintf('Route sessions to these nodes with <comment>%s=%d</comment> in .env (or browserVersion in Setup::capabilities())', Env::BROWSER_VERSION, $milestone);
    }
}
