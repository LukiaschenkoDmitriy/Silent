<?php declare(strict_types=1);

namespace Silent\Console\Command;

use Silent\Console\Module\ModuleFinder;
use Silent\Core\Env\Env;
use Silent\Core\ModuleAction\ActionContext;
use Silent\Core\ModuleAction\ActionFailedException;
use Silent\Core\WebDriver\WebDriver;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'action:stop', description: 'Stop an action that goes on in the background of a session (a recording); without one, list those that run')]
final class ActionStopCommand extends Command
{
    public function __construct(private readonly ModuleFinder $finder)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('action', InputArgument::OPTIONAL, 'Its name (bin/silent action:list: those marked stoppable)')
            ->addOption('session', 's', InputOption::VALUE_REQUIRED, 'Id of the open session (or its start); the only one of the grid when omitted')
            ->addOption('hub', null, InputOption::VALUE_REQUIRED, 'Grid url (default: ' . Env::HUB . ', http://localhost:4444)')
            ->setHelp(<<<'HELP'
                  <info>bin/silent action:stop -s 8455c9</info>                          what runs in the session
                  <info>bin/silent action:stop action-replay.record -s 8455c9</info>     stop it
                HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $actions = ActionListCommand::actions($this->finder);

        $wanted = (string) $input->getOption('session');
        try {
            $ids = array_map(static fn ($info): string => $info->id(), WebDriver::connect($input->getOption('hub') ?? Env::get(Env::HUB, 'http://localhost:4444'))->sessions());
            $found = array_values(array_filter($ids, static fn (string $id): bool => $wanted === '' || str_starts_with($id, $wanted)));
        } catch (\Throwable $e) {
            // the grid does not answer: a whole id still stops what runs for it
            $found = strlen($wanted) >= 32 ? [$wanted] : [];
            if ($found === []) {
                $io->error('The grid does not answer (' . $e->getMessage() . '): give the whole session id');

                return Command::FAILURE;
            }
        }
        if (count($found) !== 1) {
            $io->error(sprintf('%d open sessions match "%s": give --session', count($found), $wanted));

            return Command::FAILURE;
        }
        $session = $found[0];

        $name = $input->getArgument('action');
        if ($name === null) {
            $running = $actions->running($session);
            if ($running === []) {
                $io->text("Nothing runs in session $session.");

                return Command::SUCCESS;
            }
            $io->table(['Action', 'Since', 'Info'], array_map(static fn (array $r): array => [
                $r['action'],
                date('H:i:s', $r['since']),
                (string) json_encode($r['info'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            ], $running));

            return Command::SUCCESS;
        }

        try {
            $result = $actions->stop((string) $name, $session, new ActionContext($session, static fn (string $line) => $io->text("  $line")));
        } catch (ActionFailedException $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }
        $io->success(sprintf('%s stopped in %d ms', $result->name, $result->durationMs));
        if ($result->result !== null) {
            $io->text((string) json_encode($result->result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        }

        return Command::SUCCESS;
    }
}
