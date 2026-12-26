<?php declare(strict_types=1);

namespace Silent\Console;

use Silent\Console\Module\ModuleFinder;
use Silent\Console\Support\ProjectAutoload;
use Silent\Console\Support\SetupFinder;
use Silent\Core\Database\Database;
use Silent\Core\DI\Container;
use Silent\Core\DI\ContainerLoader;
use Silent\Core\Module\BaseModule;
use Silent\Core\Module\ModuleStore;
use Silent\Core\Project;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\CommandLoader\CommandLoaderInterface;
use Symfony\Component\Console\DependencyInjection\AddConsoleCommandPass;
use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;
use Symfony\Component\Config\FileLocator;

/**
 * Builds the console Application with commands taken from the DI container.
 *
 * A command is picked up when its service is tagged with COMMAND_TAG ("console.command").
 * With autoconfigure() enabled the tag is added automatically for:
 *   - any class extending Symfony\Component\Console\Command\Command
 *   - any class marked with #[AsCommand] (invokable commands)
 *
 * Services are loaded from, in order:
 *   - Silent's own config/services.php and config/console.php (built-in commands)
 *   - <projectDir>/config/services.php, where users register their own commands
 *   - <projectDir>/modules/<Module>/config/services.php, for commands shipped with modules
 * Commands are lazy: a command is instantiated only when it runs.
 *
 * With a database (SILENT_DATABASE_URL) a module's services load only when the module is in use in
 * the project: installed (module:install) or listed by the code of a Setup (Setup::modules()). A module
 * turned on (module:on) but not installed does not count. Without one, or when it fails, every module found loads.
 *
 * A module whose services.php fails to load (e.g. its namespace is not autoloaded) is skipped
 * and reported in warnings(), so one broken module does not take the whole CLI down.
 */
final class ConsoleKernel
{
    public const COMMAND_TAG = 'console.command';

    /** @var string[] */
    private array $warnings = [];

    public function __construct(private readonly string $projectDir)
    {
        Project::setDir($projectDir);
    }

    public function buildContainer(): ContainerBuilder
    {
        $container = new Container();

        $container->setParameter('silent.project_dir', $this->projectDir);
        $container->setParameter('webdriver.project_dir', $this->projectDir);

        $container->registerForAutoconfiguration(Command::class)
            ->addTag(self::COMMAND_TAG);

        $container->registerAttributeForAutoconfiguration(
            AsCommand::class,
            static function (ChildDefinition $definition, AsCommand $attribute, \ReflectionClass $reflector): void {
                // Command subclasses are already tagged above, avoid registering them twice
                if (!$reflector->isSubclassOf(Command::class)) {
                    $definition->addTag(self::COMMAND_TAG);
                }
            },
        );

        (new PhpFileLoader($container, new FileLocator(dirname(__DIR__, 2) . '/config')))->load('console.php');

        // a Silent copy outside the project's vendor/ (a checkout) does not know the project's classes
        ProjectAutoload::register($this->projectDir);

        if (realpath($this->projectDir) !== realpath(dirname(__DIR__, 2))) {
            ContainerLoader::loadServices($container, $this->projectDir);
        }

        $this->loadModulesServices($container);

        $container->addCompilerPass(new AddConsoleCommandPass());
        $container->compile(true);

        return $container;
    }

    public function createApplication(?ContainerBuilder $container = null): Application
    {
        $container ??= $this->buildContainer();

        /** @var CommandLoaderInterface $loader */
        $loader = $container->get('console.command_loader');

        $application = new Application('Silent');
        $application->setCommandLoader($loader);

        return $application;
    }

    /** @return string[] problems met while building the container */
    public function warnings(): array
    {
        return $this->warnings;
    }

    private function loadModulesServices(ContainerBuilder $container): void
    {
        $configs = glob($this->projectDir . '/' . ModuleFinder::MODULES_DIR . '/*/config/services.php') ?: [];
        sort($configs);
        // modules installed as composer packages (type silent-module) ship their commands too
        foreach (ModuleFinder::vendorDirs($this->projectDir) as $dir) {
            if (is_file("$dir/config/services.php")) {
                $configs[] = "$dir/config/services.php";
            }
        }

        $inUse = $this->modulesInUse();
        $classesByDir = [];
        if ($inUse !== null) {
            foreach ((new ModuleFinder($this->projectDir))->find() as $module) {
                $classesByDir[(string) realpath($module->dir)][] = $module->class;
            }
        }

        foreach ($configs as $config) {
            $moduleDir = dirname($config, 2);

            // a directory without a module class cannot be installed: its services always load
            $classes = $classesByDir[(string) realpath($moduleDir)] ?? [];
            if ($inUse !== null && $classes !== [] && array_intersect($classes, $inUse) === []) {
                continue;
            }

            // Load into a scratch builder first, so a failing module leaves no half-registered services
            $moduleContainer = new ContainerBuilder();

            try {
                ContainerLoader::loadServices($moduleContainer, $moduleDir);
            } catch (\Throwable $e) {
                $this->warnings[] = sprintf('Module "%s" skipped: %s', basename($moduleDir), $e->getMessage());
                continue;
            }

            // a class that does not load would break the whole container at compile time
            foreach ($moduleContainer->getDefinitions() as $id => $definition) {
                $class = $definition->getClass() ?? $id;
                if (!$definition->isSynthetic() && !$definition->isAbstract() && str_contains($class, '\\') && !class_exists($class) && !interface_exists($class)) {
                    $this->warnings[] = sprintf('Module "%s" skipped: class %s is not autoloaded (composer dump-autoload?)', basename($moduleDir), $class);
                    continue 2;
                }
            }

            $container->merge($moduleContainer);
        }
    }

    /**
     * Module classes in use in the project: installed, or in the code of a Setup. Null when the database does not decide (not configured, unreachable, not migrated).
     *
     * @return list<string>|null
     */
    private function modulesInUse(): ?array
    {
        if (!Database::configured()) {
            return null;
        }
        if (!Database::reachable($error)) {
            $this->warnings[] = "Database unreachable, commands of all modules loaded: $error";
            return null;
        }

        try {
            $store = ModuleStore::forProject();
            $classes = array_map(static fn ($m): string => $m->class, $store->installed());
            // those of modules/ are turned on with nothing to install, by a space too
            array_push($classes, ...array_map(static fn ($m): string => $m->module, array_filter($store->setupModules(), static fn ($m): bool => $m->enabled)));
            foreach ((new ModuleFinder($this->projectDir))->find() as $info) {
                if ($info->error === null && BaseModule::is($info->class)) {
                    $classes[] = $info->class;
                }
            }
        } catch (\Throwable $e) {
            $this->warnings[] = 'Module tables unreadable (bin/silent db:migrate?), commands of all modules loaded: ' . $e->getMessage();
            return null;
        }

        foreach (SetupFinder::codeModules($this->projectDir) as $modules) {
            array_push($classes, ...$modules);
        }

        return array_values(array_unique($classes));
    }
}
