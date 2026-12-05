<?php declare(strict_types=1);

namespace Silent\Console\Command;

use Silent\Console\Module\ModuleFinder;
use Silent\Console\Module\ModuleInfo;
use Silent\Console\Support\ProjectAutoload;
use Silent\Console\Support\SetupFinder;
use Silent\Core\Database\Database;
use Silent\Core\Database\Entity\InstalledModule;
use Silent\Core\DI\Container;
use Silent\Core\Module\ModuleStore;
use Silent\Core\Setup\CoreSetup;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[AsCommand(
    name: 'module:list',
    description: 'List modules available to the project, installed ones and their state in each Setup',
)]
final class ModuleListCommand extends Command
{
    public function __construct(
        private readonly ModuleFinder $finder,
        #[Autowire(param: 'silent.project_dir')]
        private readonly string $projectDir,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('path', 'p', InputOption::VALUE_NONE, 'Show the module directory')
            ->setHelp(<<<'HELP'
                Per Setup: <info>on</info> / <comment>off</comment> set in the database (module:on, module:off),
                <info>code</info> listed by Setup::modules(), <comment>-</comment> not used.
                HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $modules = $this->finder->find();

        $store = null;
        if (Database::configured()) {
            if (Database::reachable($error)) {
                try {
                    $store = ModuleStore::forProject();
                    $store->installed();
                } catch (\Throwable $e) {
                    $store = null;
                    $io->warning('Database without the module tables (bin/silent db:migrate): ' . $e->getMessage());
                }
            } else {
                $io->warning("Database unreachable: $error");
            }
        }

        /** @var array<string, InstalledModule> $installed */
        $installed = [];
        foreach ($store?->installed() ?? [] as $module) {
            $installed[$module->class] = $module;
        }
        // registered in the database, gone from the disk
        $known = array_map(static fn (ModuleInfo $m): string => $m->class, $modules);
        foreach (array_diff_key($installed, array_flip($known)) as $class => $module) {
            $modules[] = new ModuleInfo($class, (string) $module->path, $module->source, error: 'installed but not found (module:install again, or module:remove)');
        }

        if ($modules === []) {
            $io->note(sprintf(
                'No modules found in %s/ or in composer packages of type "%s". Create one with module:create, or module:install one.',
                ModuleFinder::MODULES_DIR,
                ModuleFinder::COMPOSER_TYPE,
            ));

            return Command::SUCCESS;
        }

        $setups = $this->setups();
        $withPath = (bool) $input->getOption('path');
        $cwd = getcwd() . '/';

        $headers = ['Module', 'Class', 'Source'];
        if ($store !== null) {
            $headers[] = 'Installed';
        }
        foreach (array_keys($setups) as $setup) {
            $headers[] = substr((string) strrchr('\\' . $setup, '\\'), 1);
        }
        $headers[] = 'Description';
        if ($withPath) {
            $headers[] = 'Path';
        }

        $rows = [];
        foreach ($modules as $m) {
            $row = [$m->shortName(), $m->class, $m->source];
            if ($store !== null) {
                $row[] = isset($installed[$m->class])
                    ? '<info>yes</info> ' . $installed[$m->class]->source . ($installed[$m->class]->version !== null ? ' ' . $installed[$m->class]->version : '')
                    : '<comment>no</comment>';
            }
            foreach ($setups as $setup => $code) {
                $row[] = $this->state($m->class, $code, $store?->setupModule($setup, $m->class)?->enabled);
            }
            $row[] = $m->error !== null
                ? sprintf('<error>%s</error>', $m->error)
                : ($m->description !== '' ? $m->description : '<comment>-</comment>');
            if ($withPath) {
                $row[] = str_starts_with($m->dir, $cwd) ? substr($m->dir, strlen($cwd)) : $m->dir;
            }
            $rows[] = $row;
        }

        $io->table($headers, $rows);

        $broken = count(array_filter($modules, static fn (ModuleInfo $m): bool => $m->error !== null));
        if ($broken > 0) {
            $io->warning(sprintf('%d module(s) cannot be loaded, check composer autoload and run composer dump-autoload.', $broken));
        }
        if (!Database::configured()) {
            $io->text(sprintf('<comment>No database (%s): module:install/on/off need one.</comment>', Database::ENV));
        }

        return Command::SUCCESS;
    }

    /** @param list<string> $code */
    private function state(string $class, array $code, ?bool $stored): string
    {
        return match (true) {
            $stored === true => '<info>on</info>',
            $stored === false => '<comment>off</comment>',
            in_array($class, $code, true) => 'code',
            default => '-',
        };
    }

    /** @return array<string, list<string>> Setup class => module classes of its code */
    private function setups(): array
    {
        $classes = SetupFinder::find($this->projectDir);
        if ($classes !== []) {
            ProjectAutoload::register($this->projectDir);
        }

        $setups = [];
        foreach ($classes as $class) {
            if (!is_subclass_of($class, CoreSetup::class)) {
                continue;
            }
            try {
                $modules = $class::modules(new Container());
            } catch (\Throwable) {
                $modules = [];
            }
            $setups[$class] = array_map('strval', array_map(static fn ($k, $v) => is_int($k) ? $v : $k, array_keys($modules), $modules));
        }

        return $setups;
    }
}
