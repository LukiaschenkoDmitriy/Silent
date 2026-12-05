<?php declare(strict_types=1);

namespace Silent\Console\Command;

use Silent\Console\Node\BinaryVersion;
use Silent\Console\Node\NodeProcesses;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'node:start', description: 'Start the Selenium nodes installed by node:install')]
final class NodeStartCommand extends AbstractNodeCommand
{
    public function __construct(private readonly NodeProcesses $processes)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addNodesArgument()
            ->addDirOption()
            ->addOption('timeout', 't', InputOption::VALUE_REQUIRED, 'Seconds to wait for the nodes to register in the hub (0: do not wait)', '30')
            ->addOption('force', 'f', InputOption::VALUE_NONE, 'Start even if Chrome and chromedriver versions differ');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $manifest = $this->manifest($input);
        $nodes = $this->selectedNodes($input, $manifest);

        $chrome = BinaryVersion::major(BinaryVersion::of($manifest->binary));
        if ($chrome !== $manifest->milestone && !$input->getOption('force')) {
            $io->error(sprintf(
                'Chrome at %s is %s, the nodes are set up for %d. Run node:update (or pass --force).',
                $manifest->binary,
                $chrome ?? 'missing',
                $manifest->milestone,
            ));

            return Command::FAILURE;
        }

        $started = [];
        foreach ($nodes as $node) {
            $running = $this->processes->pid($manifest, $node);
            try {
                $pid = $this->processes->start($manifest, $node);
            } catch (\RuntimeException $e) {
                $io->error($e->getMessage());
                return Command::FAILURE;
            }
            if ($running !== null) {
                $io->text(sprintf(' %s is already running (pid %d)', $node, $pid));
                continue;
            }
            $io->text(sprintf(' %s started (pid %d) on %s', $node, $pid, $manifest->nodeUrl($node)));
            $started[] = $node;
        }

        $timeout = (int) $input->getOption('timeout');
        if ($started === [] || $timeout <= 0) {
            return Command::SUCCESS;
        }

        $io->text(sprintf(' Waiting for the hub %s ...', $manifest->hub));
        $missing = $this->processes->waitForRegistration($manifest, $started, $timeout);
        if ($missing === []) {
            $io->success(sprintf('%d node(s) registered in the hub.', count($started)));

            return Command::SUCCESS;
        }

        foreach ($missing as $node) {
            $alive = $this->processes->pid($manifest, $node) !== null;
            $io->error(sprintf('%s %s. Last log lines:', $node, $alive ? "did not register in {$timeout}s" : 'exited'));
            $io->writeln($this->processes->logTail($manifest, $node, 8));
        }

        return Command::FAILURE;
    }
}
