<?php declare(strict_types=1);

namespace Silent\Console\Command;

use Silent\Console\Module\ModuleFinder;
use Silent\Core\ModuleCollection\ModuleCollections;
use Silent\Core\ModuleCollection\OperationDefinition;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'collection:list', description: 'The collections of the modules of the project: what each keeps and what can be done with it')]
final class CollectionListCommand extends Command
{
    public function __construct(private readonly ModuleFinder $finder)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $collections = self::collections($this->finder);
        foreach ($collections->errors() as $module => $error) {
            $io->warning("$module: $error");
        }
        $rows = [];
        foreach ($collections->all() as $collection) {
            $rows[] = [
                $collection->name,
                substr((string) strrchr('\\' . $collection->module, '\\'), 1),
                $collection->label . ($collection->description !== '' ? ": $collection->description" : ''),
                implode(', ', array_map(static fn (OperationDefinition $o): string => $o->name . ($o->item ? '' : ' (all)'), $collection->operations)),
            ];
        }
        if ($rows === []) {
            $io->note('No module of the project has collections (Module::collections())');

            return Command::SUCCESS;
        }
        $io->table(['Collection', 'Module', 'What it keeps', 'Operations'], $rows);
        $io->text('Items: <info>bin/silent collection:items <name></info>   run: <info>bin/silent collection:run <name> <operation> [id] -p key=value</info>');

        return Command::SUCCESS;
    }

    public static function collections(ModuleFinder $finder): ModuleCollections
    {
        $modules = [];
        foreach ($finder->find() as $module) {
            if ($module->error === null) {
                $modules[] = $module->class;
            }
        }

        return ModuleCollections::of($modules);
    }
}
