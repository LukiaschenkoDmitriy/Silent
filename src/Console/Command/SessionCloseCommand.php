<?php declare(strict_types=1);

namespace Silent\Console\Command;

use Silent\Console\Session\GridSessions;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'session:close', description: 'Close sessions of the Selenium grid')]
final class SessionCloseCommand extends Command
{
    public function __construct(private readonly GridSessions $sessions)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('ids', InputArgument::IS_ARRAY | InputArgument::OPTIONAL, 'Session ids, or unique prefixes of them')
            ->addOption('all', 'a', InputOption::VALUE_NONE, 'Close every session')
            ->addOption('except', 'e', InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Keep these sessions (ids or prefixes)')
            ->addOption('older-than', 'o', InputOption::VALUE_REQUIRED, 'Only sessions older than this: 30m, 2h, 1d')
            ->addOption('node', null, InputOption::VALUE_REQUIRED, 'Only sessions on this node (its URL, or a part of it like :5556)')
            ->addOption('hub', null, InputOption::VALUE_REQUIRED, 'Hub URL (default: SILENT_HUB, else http://localhost:4444)')
            ->setHelp(<<<'HELP'
                Without arguments it lets you pick the sessions to close.

                  <info>bin/silent session:close 89eeacb4</info>               one session, by id prefix
                  <info>bin/silent session:close --all --except=89eeacb4</info> all but one
                  <info>bin/silent session:close --older-than=2h -n</info>     stale sessions, no questions
                HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $hub = GridSessions::hubUrl($input->getOption('hub'));

        try {
            $sessions = $this->sessions->list($hub);
            $selected = $this->select($io, $input, $sessions);
        } catch (\RuntimeException|\InvalidArgumentException $e) {
            $io->error($e->getMessage());
            return Command::FAILURE;
        }

        if ($selected === []) {
            $io->text('No sessions to close.');
            return Command::SUCCESS;
        }

        $io->table(['Session', 'Browser', 'Node', 'Age', 'Owner'], array_map(static fn (array $s): array => [
            $s['id'], "{$s['browser']} {$s['version']}", $s['node'], GridSessions::age($s['start']), GridSessions::owner($s),
        ], $selected));

        if ($input->isInteractive() && !$io->confirm(sprintf('Close %d session(s)?', count($selected)), false)) {
            return Command::FAILURE;
        }

        $failed = 0;
        foreach ($selected as $session) {
            try {
                $this->sessions->close($hub, $session['id']);
                $io->text(" {$session['id']} closed");
            } catch (\Throwable $e) {
                $failed++;
                $io->text(" <error>{$session['id']}: {$e->getMessage()}</error>");
            }
        }

        return $failed === 0 ? Command::SUCCESS : Command::FAILURE;
    }

    /**
     * @param list<array<string, mixed>> $sessions
     * @return list<array<string, mixed>>
     */
    private function select(SymfonyStyle $io, InputInterface $input, array $sessions): array
    {
        $ids = (array) $input->getArgument('ids');
        $all = (bool) $input->getOption('all');
        $olderThan = $input->getOption('older-than');
        $node = $input->getOption('node');
        $filtered = $all || $olderThan !== null || $node !== null;

        if ($ids !== [] && $all) {
            throw new \InvalidArgumentException('Give session ids or --all, not both');
        }

        if ($ids !== []) {
            $selected = array_map(fn (string $id): array => $this->find($sessions, $id), $ids);
        } elseif ($filtered) {
            $selected = $sessions;
        } elseif ($sessions === []) {
            return [];
        } elseif (!$input->isInteractive()) {
            throw new \InvalidArgumentException('Give session ids, --all, --older-than or --node');
        } else {
            $choices = [];
            foreach ($sessions as $session) {
                $choices[$session['id']] = sprintf('%s %s on %s, %s old, %s', $session['browser'], $session['version'], $session['node'], GridSessions::age($session['start']), GridSessions::owner($session));
            }
            $picked = (array) $io->choice('Sessions to close (comma separated)', $choices, null, true);
            $selected = array_values(array_filter($sessions, static fn (array $s): bool => in_array($s['id'], $picked, true)));
        }

        if ($olderThan !== null) {
            $limit = time() - GridSessions::parseDuration((string) $olderThan);
            $selected = array_filter($selected, static fn (array $s): bool => $s['start'] !== null && $s['start']->getTimestamp() < $limit);
        }
        if ($node !== null) {
            $selected = array_filter($selected, static fn (array $s): bool => str_contains($s['node'], (string) $node));
        }

        $except = array_map(fn (string $id): string => $this->find($sessions, $id)['id'], (array) $input->getOption('except'));

        return array_values(array_filter($selected, static fn (array $s): bool => !in_array($s['id'], $except, true)));
    }

    /**
     * @param list<array<string, mixed>> $sessions
     * @return array<string, mixed>
     */
    private function find(array $sessions, string $id): array
    {
        $matches = array_values(array_filter($sessions, static fn (array $s): bool => str_starts_with($s['id'], $id)));

        return match (count($matches)) {
            1 => $matches[0],
            0 => throw new \InvalidArgumentException("No session $id in the grid"),
            default => throw new \InvalidArgumentException("$id matches several sessions, give more characters"),
        };
    }
}
