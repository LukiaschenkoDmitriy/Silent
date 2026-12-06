<?php declare(strict_types=1);

namespace Silent\Console\Command;

use Silent\Console\Session\GridSessions;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'session:list', description: 'List the sessions open in the Selenium grid, with the Setup that created each')]
final class SessionListCommand extends Command
{
    public function __construct(private readonly GridSessions $sessions)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('hub', null, InputOption::VALUE_REQUIRED, 'Hub URL (default: SILENT_HUB, else http://localhost:4444)')
            ->addOption('url', 'u', InputOption::VALUE_NONE, 'Also show the current page of every session')
            ->addOption('ids', null, InputOption::VALUE_NONE, 'Print only the session ids, one per line');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $hub = GridSessions::hubUrl($input->getOption('hub'));

        try {
            $sessions = $this->sessions->list($hub);
        } catch (\RuntimeException $e) {
            $io->error($e->getMessage());
            return Command::FAILURE;
        }

        if ($input->getOption('ids')) {
            foreach ($sessions as $session) {
                $output->writeln($session['id']);
            }

            return Command::SUCCESS;
        }

        if ($sessions === []) {
            $io->text("No sessions in $hub.");
            return Command::SUCCESS;
        }

        $withUrl = (bool) $input->getOption('url');
        $headers = ['Session', 'Browser', 'Node', 'Started', 'Age', 'Owner'];
        if ($withUrl) {
            $headers[] = 'Page';
        }

        $rows = [];
        foreach ($sessions as $session) {
            $row = [
                $session['id'],
                "{$session['browser']} {$session['version']}",
                $session['node'],
                $session['start']?->setTimezone(GridSessions::localTimezone())->format('Y-m-d H:i') ?? '?',
                GridSessions::age($session['start']),
                GridSessions::owner($session),
            ];
            if ($withUrl) {
                $row[] = $this->sessions->currentUrl($hub, $session['id']) ?? '<comment>no answer</comment>';
            }
            $rows[] = $row;
        }

        $io->table($headers, $rows);
        $io->text(sprintf('%d session(s) in %s', count($sessions), $hub));

        return Command::SUCCESS;
    }
}
