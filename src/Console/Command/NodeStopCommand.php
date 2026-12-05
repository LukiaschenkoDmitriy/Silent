<?php declare(strict_types=1);

namespace Silent\Console\Command;

use Silent\Console\Node\NodeProcesses;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'node:stop', description: 'Stop the Selenium nodes started by node:start')]
final class NodeStopCommand extends AbstractNodeCommand
{
    public function __construct(private readonly NodeProcesses $processes)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addNodesArgument()->addDirOption();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $manifest = $this->manifest($input);

        $busy = $this->processes->hubState($manifest) ?? [];
        foreach ($this->selectedNodes($input, $manifest) as $node) {
            if (($busy[$node]['used'] ?? 0) > 0) {
                $io->warning(sprintf('%s has %d running session(s), they are closed with it.', $node, $busy[$node]['used']));
            }
            $io->text($this->processes->stop($manifest, $node) ? " $node stopped" : " $node is not running");
        }

        return Command::SUCCESS;
    }
}
