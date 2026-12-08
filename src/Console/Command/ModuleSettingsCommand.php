<?php declare(strict_types=1);

namespace Silent\Console\Command;

use Silent\Core\Module\ModuleSettings;
use Silent\Core\Module\ModuleStore;
use Silent\Core\Module\Params\InvalidParamsException;
use Silent\Core\Module\Params\ParamsSchema;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'module:settings', description: 'Show or change the settings of a module (module-wide, kept in the database)')]
final class ModuleSettingsCommand extends AbstractModuleCommand
{
    protected function configure(): void
    {
        $this
            ->addArgument('module', InputArgument::REQUIRED, 'The module: class, short name, package or directory')
            ->addParamsOptions()
            ->addOption('replace', null, InputOption::VALUE_NONE, 'The settings given replace all those kept (the others: defaults again)')
            ->addOption('reset', null, InputOption::VALUE_NONE, 'Forget the settings kept: the defaults of the module again')
            ->addOption('json', null, InputOption::VALUE_NONE, 'Print the settings as JSON')
            ->setHelp(<<<'HELP'
                  <info>bin/silent module:settings ActionReplay</info>
                  <info>bin/silent module:settings ActionReplay -p defaultSpeed=2 -p keepRecordings=50</info>
                  <info>bin/silent module:settings ActionReplay --reset</info>
                HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $module = $this->moduleClass((string) $input->getArgument('module'));
        $class = $module::settingsClass();
        if ($class === null) {
            $io->note(sprintf('%s has no settings (Module::settingsClass())', $module));

            return Command::SUCCESS;
        }

        ModuleSettings::useStore($this->store());
        try {
            $params = $this->params($input);
            if ($input->getOption('reset')) {
                ModuleSettings::reset($module);
                $io->success(sprintf('%s: settings reset to the defaults', self::short($module)));
            } elseif ($params !== ModuleStore::KEEP) {
                ModuleSettings::save($module, (array) $params, merge: !$input->getOption('replace'));
                $io->success(sprintf('%s: settings saved', self::short($module)));
            }
        } catch (InvalidParamsException $e) {
            foreach ($e->errors as $path => $error) {
                $io->text(sprintf('  <error>%s</error> %s', $path === '' ? '(settings)' : $path, $error));
            }

            return Command::INVALID;
        }

        $described = ModuleSettings::describe($module) ?? ['values' => [], 'stored' => []];
        if ($input->getOption('json')) {
            $output->writeln((string) json_encode($described['values'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

            return Command::SUCCESS;
        }
        $rows = [];
        foreach (ParamsSchema::fields($class) as $field) {
            $json = static fn (mixed $v): string => (string) json_encode($v, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            $rows[] = [
                $field->name,
                $field->type,
                $json($described['values'][$field->name] ?? null) . (array_key_exists($field->name, $described['stored']) ? '' : ' <comment>(default)</comment>'),
                (string) $field->description,
            ];
        }
        $io->table(['Setting', 'Type', 'Value', 'Description'], $rows);

        return Command::SUCCESS;
    }
}
