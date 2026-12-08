<?php declare(strict_types=1);

namespace Silent\Console\Command;

use Silent\Console\Module\ModuleFinder;
use Silent\Core\Automation\Automations;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'automation:list', description: 'The automations of the modules of the project: what each does in an open session')]
final class AutomationListCommand extends Command
{
    public function __construct(private readonly ModuleFinder $finder)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $automations = self::automations($this->finder);

        $rows = [];
        foreach ($automations->all() as $automation) {
            $rows[] = [$automation->name, substr((string) strrchr('\\' . $automation->module, '\\'), 1), $automation->label . ($automation->description !== '' ? ": $automation->description" : '') . ($automation->needsModuleOn ? ' (needs the module on)' : '')];
        }
        foreach ($automations->errors() as $module => $error) {
            $io->warning("$module: $error");
        }
        if ($rows === []) {
            $io->note('No module of the project has automations (Module::automations())');

            return Command::SUCCESS;
        }
        $io->table(['Automation', 'Module', 'What it does'], $rows);
        $io->text('Params: <info>bin/silent automation:run <name> --help-params</info>');

        return Command::SUCCESS;
    }

    public static function automations(ModuleFinder $finder): Automations
    {
        $modules = [];
        foreach ($finder->find() as $module) {
            if ($module->error === null) {
                $modules[] = $module->class;
            }
        }

        return Automations::of($modules);
    }
}
