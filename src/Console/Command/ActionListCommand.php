<?php declare(strict_types=1);

namespace Silent\Console\Command;

use Silent\Console\Module\ModuleFinder;
use Silent\Core\ModuleAction\ModuleActions;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'action:list', description: 'The actions of the modules of the project: what each does in an open session')]
final class ActionListCommand extends Command
{
    public function __construct(private readonly ModuleFinder $finder)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $actions = self::actions($this->finder);

        $rows = [];
        foreach ($actions->all() as $action) {
            $rows[] = [$action->name, substr((string) strrchr('\\' . $action->module, '\\'), 1), $action->label . ($action->description !== '' ? ": $action->description" : '') . ($action->needsModuleOn ? ' (needs the module on)' : '') . ($action->awaitable ? ' (runs in the background until it ends; action:stop)' : ($action->stoppable ? ' (stoppable: action:stop)' : ''))];
        }
        foreach ($actions->errors() as $module => $error) {
            $io->warning("$module: $error");
        }
        if ($rows === []) {
            $io->note('No module of the project has actions (Module::actions())');

            return Command::SUCCESS;
        }
        $io->table(['ModuleAction', 'Module', 'What it does'], $rows);
        $io->text('Params: <info>bin/silent action:run <name> --help-params</info>');

        return Command::SUCCESS;
    }

    public static function actions(ModuleFinder $finder): ModuleActions
    {
        $modules = [];
        foreach ($finder->find() as $module) {
            if ($module->error === null) {
                $modules[] = $module->class;
            }
        }

        return ModuleActions::of($modules);
    }
}
