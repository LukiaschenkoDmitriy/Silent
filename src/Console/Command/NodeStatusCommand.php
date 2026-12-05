<?php declare(strict_types=1);

namespace Silent\Console\Command;

use Silent\Console\Node\BinaryVersion;
use Silent\Console\Node\ChromedriverPatcher;
use Silent\Console\Node\NodeManifest;
use Silent\Console\Node\NodeProcesses;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'node:status', description: 'Show the installed Selenium nodes, their processes and their state in the hub')]
final class NodeStatusCommand extends AbstractNodeCommand
{
    public function __construct(
        private readonly NodeProcesses $processes,
        private readonly ChromedriverPatcher $patcher,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addDirOption();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $manifest = $this->manifest($input);

        $chromeVersion = BinaryVersion::of($manifest->binary);
        $driverVersion = BinaryVersion::of($manifest->driver);
        $patched = is_file($manifest->driver) && $this->patcher->isPatched($manifest->driver);

        $io->definitionList(
            ['Hub' => $manifest->hub],
            ['Chrome' => sprintf('%s (%s)', $chromeVersion ?? '<error>missing</error>', $manifest->binary)],
            ['chromedriver' => sprintf('%s%s', $driverVersion ?? '<error>missing</error>', $patched ? ', patched' : '')],
            ['Selenium server' => $manifest->seleniumVersion],
            ['Routing' => sprintf("browserVersion = '%d'", $manifest->milestone)],
            ['Directory' => $manifest->dir],
        );

        $hub = $this->processes->hubState($manifest);
        $rows = [];
        foreach ($manifest->nodePorts() as $node => $port) {
            $pid = $this->processes->pid($manifest, $node);
            $state = $hub[$node] ?? null;
            $rows[] = [
                $node,
                $manifest->nodeUrl($node),
                $pid !== null ? "<info>running</info> ($pid)" : '<comment>stopped</comment>',
                match (true) {
                    $hub === null => '<error>hub unreachable</error>',
                    $state === null => '-',
                    $pid === null => '<comment>address used by another node</comment>',
                    default => $state['availability'] === 'UP' ? '<info>UP</info>' : "<comment>{$state['availability']}</comment>",
                },
                $state !== null ? sprintf('%d/%d', $state['used'], $state['slots']) : sprintf('-/%d', $manifest->sessions),
            ];
        }
        $io->table(['Node', 'Address', 'Process', 'Hub', 'Sessions'], $rows);

        return $this->problems($io, $manifest, $chromeVersion, $driverVersion, $patched) ? Command::FAILURE : Command::SUCCESS;
    }

    private function problems(SymfonyStyle $io, NodeManifest $manifest, ?string $chrome, ?string $driver, bool $patched): bool
    {
        $problems = [];
        if (BinaryVersion::major($chrome) !== BinaryVersion::major($driver)) {
            $problems[] = sprintf('Chrome %s and chromedriver %s differ: run node:update.', $chrome ?? '?', $driver ?? '?');
        } elseif (BinaryVersion::major($chrome) !== $manifest->milestone) {
            $problems[] = sprintf('The nodes are set up for Chrome %d, Chrome is %s: run node:update.', $manifest->milestone, $chrome);
        }
        if ($manifest->patched && !$patched) {
            $problems[] = 'chromedriver is not patched: run node:update --patch.';
        }

        foreach ($problems as $problem) {
            $io->warning($problem);
        }

        return $problems !== [];
    }
}
