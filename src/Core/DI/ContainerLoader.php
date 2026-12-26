<?php declare(strict_types=1);

namespace Silent\Core\DI;

use Closure;
use Silent\Core\Database\Database;
use Silent\Core\Module\ModuleInterface;
use Silent\Core\Module\ModuleStore;
use Silent\Core\Project;
use Silent\Core\Setup\CoreSetup;
use Silent\Core\Setup\SetupInterface;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

use function Symfony\Component\DependencyInjection\Loader\Configurator\tagged_iterator;

class ContainerLoader implements ContainerLoaderInterface {
    public static function loadModule(ContainerBuilder $builder, string $moduleClass, mixed $params = null): void
    {
        if (!is_a($moduleClass, ModuleInterface::class, true)) {
            throw new \InvalidArgumentException(sprintf("Class %s not implements ModuleInterface", $moduleClass));
        }

        $moduleDir = dirname((new \ReflectionClass($moduleClass))->getFileName(), 2);

        static::loadServices($builder, $moduleDir);
        static::load($moduleClass::load(), $builder, $moduleDir);

        $builder->register($moduleClass, $moduleClass)->setAutowired(true)->addTag("webdriver.module")->setPublic(true)
            ->addMethodCall("listeners", [new Reference(EventDispatcherInterface::class)])
            ->addMethodCall("setParams", [$params]);
    }

    public static function loadSetup(ContainerBuilder $builder, string $setupClass): void
    {
        if (!is_a($setupClass, SetupInterface::class, true)) {
            throw new \InvalidArgumentException(sprintf("Class %s not implements SetupInterface", $setupClass));
        }

        $core = is_subclass_of($setupClass, CoreSetup::class);
        $setupDir = $core ? $setupClass::projectDir() : dirname((new \ReflectionClass($setupClass))->getFileName(), 2);
        // both names: webdriver.project_dir (Setup) and silent.project_dir (bin/silent)
        $builder->setParameter("webdriver.project_dir", $setupDir);
        $builder->setParameter("silent.project_dir", $setupDir);

        static::loadServices($builder, $setupDir);

        $modules = static::withDatabase($core ? $setupClass::key() : $setupClass, $setupDir, $setupClass::modules($builder));

        foreach ($modules as $moduleClass => $params) {
            $notParams = is_int($moduleClass);

            $moduleClass = $notParams ? $params : $moduleClass;

            $moduleClass = (string) $moduleClass;
            if (!is_subclass_of($moduleClass, ModuleInterface::class)) {
                throw new \InvalidArgumentException(sprintf("Module %s not implements ModuleInterface", $moduleClass));
            }

            static::loadModule($builder, $moduleClass, $notParams ? null : $params);
        }

        $builder->setAlias(ContainerInterface::class, "service_container")->setPublic(true);
        $builder->register($setupClass, $setupClass)->addTag("webdriver.setup")->setPublic(true)->setAutowired(true)
            ->addMethodCall("listeners", [new Reference(EventDispatcherInterface::class)])
            ->addMethodCall("setModules", [tagged_iterator("webdriver.module")]);

        $builder->compile(true);
    }

    /**
     * Setup::modules() with the modules turned on/off for the Setup in the database (module:on, module:off).
     * A module turned on counts only when it is installed (module:install), or lies in modules/.
     * Without a database (no SILENT_DATABASE_URL) the code alone decides; when the database fails, the
     * Setup still runs with the modules of its code, and the reason goes to stderr.
     *
     * @param array<int|string, mixed> $modules
     * @return array<int|string, mixed>
     */
    public static function withDatabase(string $setupClass, string $projectDir, array $modules): array
    {
        if (!Database::configured()) {
            return $modules;
        }

        $inCode = array_map('strval', array_map(static fn ($k, $v) => is_int($k) ? $v : $k, array_keys($modules), $modules));

        try {
            Project::setDir($projectDir);
            $store = ModuleStore::forProject();
            $installed = array_map(static fn ($m): string => $m->class, $store->installed());
            $rows = [];
            foreach ($store->setupModules($setupClass) as $row) {
                // on only counts for an installed module; one of the code still runs, with the params of the code
                if ($row->enabled && !in_array($row->module, $installed, true) && !self::isLocal($row->module, $projectDir)) {
                    fwrite(STDERR, sprintf("[Silent] Module %s is on for %s but not installed: %s (bin/silent module:install)%s", $row->module, $setupClass, in_array($row->module, $inCode, true) ? 'its database settings ignored' : 'skipped', PHP_EOL));
                    continue;
                }
                $rows[] = $row;
            }
            $merged = ModuleStore::merge($modules, $rows);
        } catch (\Throwable $e) {
            fwrite(STDERR, sprintf("[Silent] Modules of the database not applied (%s): %s%s", $setupClass, $e->getMessage(), PHP_EOL));

            return $modules;
        }

        // an installed module whose package is gone: skipped, not fatal
        foreach (array_keys($merged) as $class) {
            if (!in_array($class, $inCode, true) && !class_exists($class)) {
                fwrite(STDERR, sprintf("[Silent] Module %s is installed but does not load: skipped (bin/silent module:install again, or module:remove)%s", $class, PHP_EOL));
                unset($merged[$class]);
            }
        }

        return $merged;
    }

    /** Whether the module lies in modules/ of the project: there for all its Setups, with nothing to install */
    public static function isLocal(string $moduleClass, string $projectDir): bool
    {
        $file = class_exists($moduleClass) ? (new \ReflectionClass($moduleClass))->getFileName() : false;
        $modules = realpath($projectDir . '/modules');

        return $file !== false && $modules !== false && str_starts_with((string) realpath($file), $modules . '/');
    }

    public static function loadServices(ContainerBuilder $builder, string $dir): void
    {
        $configDir = $dir . "/config";

        if (file_exists($configDir . "/services.php")) {
            (new PhpFileLoader($builder, new FileLocator($configDir)))->load("services.php");
        }
    }

    /**
     * Summary of load
     * @param Closure(ContainerBuilder, FileLocator): void $closure
     * @param ContainerBuilder $builder
     * @param string $dir
     * @throws \Exception
     * @return never
     */
    public static function load(Closure $closure, ContainerBuilder $builder, string $dir): void
    {
        $closure($builder, new FileLocator($dir . "/config"));
    }
}