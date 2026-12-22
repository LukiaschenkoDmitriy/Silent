<?php declare(strict_types=1);

namespace Silent\Console\Command;

use Silent\Console\Module\ModuleFinder;
use Silent\Console\Module\ModuleDependencies;
use Silent\Console\Module\ModuleInstaller;
use Silent\Core\Database\Database;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[AsCommand(name: 'module:install', description: 'Install a module (composer package, git URL, zip archive or modules/ directory) and register it')]
final class ModuleInstallCommand extends AbstractModuleCommand
{
    public function __construct(
        ModuleFinder $finder,
        private readonly ModuleInstaller $installer,
        #[Autowire(param: 'silent.project_dir')]
        string $projectDir,
    ) {
        parent::__construct($finder, $projectDir);
    }

    protected function configure(): void
    {
        $this
            ->addArgument('source', InputArgument::REQUIRED, 'vendor/package[:version], a git URL, a .zip (file or https URL), or a module in modules/')
            ->addOption('name', null, InputOption::VALUE_REQUIRED, 'git, zip: directory name in modules/ (default: from the repository, composer.json or archive name)')
            ->addOption('on', null, InputOption::VALUE_NONE, 'Turn the module on for the Setup (module:on)')
            ->addSetupOption()
            ->addParamsOptions()
            ->setHelp(<<<'HELP'
                  <info>bin/silent module:install acme/silent-proxy</info>             composer require, then registered
                  <info>bin/silent module:install acme/silent-proxy:^2.0 --on</info>   and on for the Setup
                  <info>bin/silent module:install https://github.com/acme/proxy-module.git</info>   cloned into modules/ProxyModule
                  <info>bin/silent module:install ~/Downloads/proxy-module.zip</info>   unpacked into modules/ProxyModule
                  <info>bin/silent module:install https://github.com/acme/proxy-module/archive/refs/heads/main.zip</info>   downloaded, then the same
                  <info>bin/silent module:install HideWindow --on -p display=:2</info>  a module already in modules/

                The module's config/services.php (its commands, services) is loaded by bin/silent and by the Setup.
                Without a database (SILENT_DATABASE_URL) the module is installed but not registered.
                HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $params = $this->params($input);
        $turnOn = (bool) $input->getOption('on');
        // what needs the database is checked before anything is downloaded
        $store = $turnOn || Database::configured() ? $this->store() : null;
        $setup = $turnOn ? $this->setup($input, $io) : null;

        $result = $this->installer->install((string) $input->getArgument('source'), $input->getOption('name'), $output);

        // the modules it needs (extra.silent.requires): installed before, or installed with it
        $installed = array_merge(
            $store !== null ? array_map(static fn ($m): string => $m->class, $store->installed()) : [],
            array_map(static fn ($m): string => $m->class, $result->modules),
        );
        foreach ($result->modules as $module) {
            $missing = ModuleDependencies::missing($module, $installed);
            if ($missing === []) {
                continue;
            }
            $message = sprintf('%s needs %s: install %s first (bin/silent module:install %s)', $module->shortName(), implode(', ', $missing), count($missing) > 1 ? 'them' : 'it', $missing[0]);
            if ($store === null) {
                $io->warning($message);
                continue;
            }
            $io->error($message . sprintf('. %s is not registered; its files stay in %s.', $module->shortName(), $result->path));

            return Command::FAILURE;
        }

        $rows = [];
        foreach ($result->modules as $module) {
            $store?->saveInstalled($module->class, $result->source, $result->package, $result->version, $result->path);
            if ($setup !== null) {
                $store->turn($setup, $module->class, true, $params);
            }
            $rows[] = [$module->shortName(), $module->class, $module->description ?: '-'];
        }

        $io->table(['Module', 'Class', 'Description'], $rows);
        $io->success(sprintf(
            'Installed from %s%s%s%s',
            $result->source,
            $result->package !== null ? " ({$result->package}" . ($result->version !== null ? " {$result->version}" : '') . ')' : '',
            $store === null ? '; not registered: no database (' . Database::ENV . ')' : '',
            $setup !== null ? sprintf('; on for %s', self::short($setup)) : '',
        ));
        if ($setup === null) {
            $io->text('Turn it on for a Setup: <info>bin/silent module:on ' . $result->modules[0]->shortName() . '</info>');
        }

        return Command::SUCCESS;
    }
}
