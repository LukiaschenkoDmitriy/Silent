<?php declare(strict_types=1);

namespace Silent\Console\Command;

use Silent\Console\Module\ModuleFinder;
use Silent\Core\Automation\AutomationContext;
use Silent\Core\Automation\AutomationFailedException;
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

#[AsCommand(name: 'automation:run', description: 'Run an automation of a module on an open session of the grid')]
final class AutomationRunCommand extends Command
{
    public function __construct(private readonly ModuleFinder $finder)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('automation', InputArgument::REQUIRED, 'Its name (bin/silent automation:list)')
            ->addOption('session', 's', InputOption::VALUE_REQUIRED, 'Id of the open session (or its start); the only one of the grid when omitted')
            ->addOption('hub', null, InputOption::VALUE_REQUIRED, 'Grid url (default: ' . Env::HUB . ', http://localhost:4444)')
            ->addOption('params', null, InputOption::VALUE_REQUIRED, 'Params as JSON')
            ->addOption('param', 'p', InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'One param: key=value (value as JSON when it parses)')
            ->addOption('help-params', null, InputOption::VALUE_NONE, 'Print the params it takes, run nothing')
            ->setHelp(<<<'HELP'
                  <info>bin/silent automation:run action-replay.play -s 8455c9 -p recording=login</info>
                HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $automations = AutomationListCommand::automations($this->finder);
        $definition = $automations->get((string) $input->getArgument('automation'));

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

        $context = new AutomationContext($session->id(), static fn (string $line) => $io->text("  $line"));
        $io->text(sprintf('<info>%s</info> on session %s', $definition->name, $session->id()));
        try {
            $result = $automations->run($definition, new WebDriver($connection->withSession($session->session)), self::params($input), $context);
        } catch (InvalidParamsException $e) {
            foreach ($e->errors as $path => $error) {
                $io->text(sprintf('  <error>%s</error> %s', $path === '' ? '(params)' : $path, $error));
            }

            return Command::INVALID;
        } catch (AutomationFailedException $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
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
