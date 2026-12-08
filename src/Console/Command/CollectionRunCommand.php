<?php declare(strict_types=1);

namespace Silent\Console\Command;

use Silent\Console\Module\ModuleFinder;
use Silent\Core\Module\Params\InvalidParamsException;
use Silent\Core\ModuleAction\ActionContext;
use Silent\Core\ModuleAction\ActionFailedException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'collection:run', description: 'Run an operation of a collection of a module: on one item, or on the collection')]
final class CollectionRunCommand extends Command
{
    public function __construct(private readonly ModuleFinder $finder)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('collection', InputArgument::REQUIRED, 'Its name (bin/silent collection:list)')
            ->addArgument('operation', InputArgument::REQUIRED, 'The operation')
            ->addArgument('id', InputArgument::OPTIONAL, 'The item (for an operation on one)')
            ->addOption('params', null, InputOption::VALUE_REQUIRED, 'Params as JSON')
            ->addOption('param', 'p', InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'One param: key=value (value as JSON when it parses)')
            ->setHelp(<<<'HELP'
                  <info>bin/silent collection:run action-replay.recordings rename login -p name=login-old</info>
                  <info>bin/silent collection:run action-replay.recordings delete login-old</info>
                HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $collections = CollectionListCommand::collections($this->finder);
        $collection = $collections->get((string) $input->getArgument('collection'));
        $operation = $collection->operation((string) $input->getArgument('operation'));
        if ($operation->confirm !== null && $input->isInteractive() && !$io->confirm($operation->confirm . ' (' . ($input->getArgument('id') ?? $collection->label) . ')', false)) {
            return Command::FAILURE;
        }

        $context = new ActionContext(null, static fn (string $line) => $io->text("  $line"));
        try {
            $result = $collections->run($collection, $operation->name, $input->getArgument('id'), self::params($input), $context);
        } catch (InvalidParamsException $e) {
            foreach ($e->errors as $path => $error) {
                $io->text(sprintf('  <error>%s</error> %s', $path === '' ? '(params)' : $path, $error));
            }

            return Command::INVALID;
        } catch (ActionFailedException | \InvalidArgumentException | \OutOfBoundsException $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }
        $io->success(sprintf('%s in %d ms', $result->name, $result->durationMs));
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
