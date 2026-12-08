<?php declare(strict_types=1);

namespace Silent\Console\Command;

use Silent\Console\Module\ModuleFinder;
use Silent\Core\ModuleAction\ActionContext;
use Silent\Core\ModuleAction\ActionFailedException;
use Silent\Core\Env\Env;
use Silent\Core\Module\Params\InvalidParamsException;
use Silent\Core\Module\Params\ParamsSchema;
use Silent\Core\WebDriver\WebDriver;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'action:run', description: 'Run an action of a module on an open session of the grid')]
final class ActionRunCommand extends Command
{
    public function __construct(private readonly ModuleFinder $finder)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('action', InputArgument::REQUIRED, 'Its name (bin/silent action:list)')
            ->addOption('session', 's', InputOption::VALUE_REQUIRED, 'Id of the open session (or its start); the only one of the grid when omitted')
            ->addOption('hub', null, InputOption::VALUE_REQUIRED, 'Grid url (default: ' . Env::HUB . ', http://localhost:4444)')
            ->addOption('params', null, InputOption::VALUE_REQUIRED, 'Params as JSON')
            ->addOption('param', 'p', InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'One param: key=value (value as JSON when it parses)')
            ->addOption('help-params', null, InputOption::VALUE_NONE, 'Print the params it takes, run nothing')
            ->setHelp(<<<'HELP'
                  <info>bin/silent action:run action-replay.play -s 8455c9 -p recording=login</info>
                HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $actions = ActionListCommand::actions($this->finder);
        $definition = $actions->get((string) $input->getArgument('action'));

        if ($input->getOption('help-params')) {
            $class = $definition->paramsClass();
            $io->title("$definition->name: $definition->label");
            $io->text($definition->description);
            if ($class === null) {
                $io->note('No params class');
            } else {
                $rows = [];
                foreach (ParamsSchema::fields($class) as $field) {
                    $rows[] = [$field->name . ($field->required ? ' *' : ''), $field->type, $field->hasDefault ? (string) json_encode($field->default, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : '', (string) $field->description];
                }
                $io->table(['Param', 'Type', 'Default', 'Description'], $rows);
            }

            return Command::SUCCESS;
        }

        $connection = WebDriver::connect($input->getOption('hub') ?? Env::get(Env::HUB, 'http://localhost:4444'));
        $wanted = (string) $input->getOption('session');
        $found = array_values(array_filter($connection->sessions(), static fn ($info): bool => $wanted === '' || str_starts_with($info->id(), $wanted)));
        if (count($found) !== 1) {
            $io->error(sprintf('%d open sessions match "%s": give --session', count($found), $wanted));

            return Command::FAILURE;
        }
        $session = $found[0];

        $context = new ActionContext($session->id(), static fn (string $line) => $io->text("  $line"));
        $io->text(sprintf('<info>%s</info> on session %s', $definition->name, $session->id()));
        try {
            $result = $actions->run($definition, new WebDriver($connection->withSession($session->session)), self::params($input), $context);
        } catch (InvalidParamsException $e) {
            foreach ($e->errors as $path => $error) {
                $io->text(sprintf('  <error>%s</error> %s', $path === '' ? '(params)' : $path, $error));
            }

            return Command::INVALID;
        } catch (ActionFailedException $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }

        if ($definition->awaitable) {
            // it goes on in the background: its end is the result (Ctrl+C leaves it running: action:stop)
            $io->text('  started; waiting for it to end (stop it with bin/silent action:stop ' . $definition->name . ')');
            $status = $actions->await($definition, $session->id());
            if ($status?->state === \Silent\Core\ModuleAction\ActionStatus::FAILED) {
                $io->error($definition->name . ': ' . $status->error);

                return Command::FAILURE;
            }
            $result = new \Silent\Core\ModuleAction\ActionResult($definition->name, \Silent\Core\ModuleAction\ActionResult::export($status?->result), $result->logs, ($status?->endedAt ?? time()) * 1000 - $status?->since * 1000);
        }
        $io->success(sprintf('%s in %d ms', $definition->name, $result->durationMs));
        if ($result->result !== null) {
            $io->text((string) json_encode($result->result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        }

        return Command::SUCCESS;
    }

    /** @return array<string, mixed> */
    private static function params(InputInterface $input): array
    {
        $json = $input->getOption('params');
        $params = $json !== null ? (array) json_decode((string) $json, true, 512, JSON_THROW_ON_ERROR) : [];
        foreach ((array) $input->getOption('param') as $pair) {
            if (!str_contains($pair, '=')) {
                throw new \InvalidArgumentException("--param $pair: key=value");
            }
            [$key, $value] = explode('=', $pair, 2);
            try {
                $params[$key] = json_decode($value, true, 512, JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                $params[$key] = $value;
            }
        }

        return $params;
    }
}
