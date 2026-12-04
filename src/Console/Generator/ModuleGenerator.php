<?php declare(strict_types=1);

namespace Silent\Console\Generator;

/**
 * Generates the skeleton of a Silent module:
 *
 *   <dir>/
 *     src/<Name>.php          module class (extends Silent\Core\Module\Module)
 *     config/services.php     optional, loaded automatically by ContainerLoader::loadServices()
 *     config/load.php         optional, loaded by the module's load() closure
 *     composer.json           optional, psr-4 autoload for the module namespace
 *
 * ContainerLoader resolves the module dir as dirname(<class file>, 2), so the class must live
 * one level below the module root (src/) for config/ to be found.
 */
final class ModuleGenerator
{
    public const HOOK_RUN = 'run';
    public const HOOK_LISTENERS = 'listeners';
    public const HOOK_CAPABILITIES = 'capabilities';
    public const HOOKS = [self::HOOK_RUN, self::HOOK_LISTENERS, self::HOOK_CAPABILITIES];

    /**
     * @param string[] $hooks
     * @return array<string, string> relative path => file contents
     */
    public function files(
        string $name,
        string $namespace,
        bool $services,
        bool $load,
        array $hooks,
        bool $composer,
        string $description = '',
    ): array {
        $files = [
            "src/{$name}.php" => $this->moduleClass($name, $namespace, $load, $hooks, $description),
        ];

        if ($services) {
            $files['config/services.php'] = $this->servicesConfig($namespace);
        }

        if ($load) {
            $files['config/load.php'] = $this->loadConfig();
        }

        if ($composer) {
            $files['composer.json'] = $this->composerJson($name, $namespace);
        }

        return $files;
    }

    /**
     * @param array<string, string> $files
     * @return string[] written absolute paths
     */
    public function write(string $dir, array $files): array
    {
        $written = [];

        foreach ($files as $relative => $contents) {
            $path = rtrim($dir, '/') . '/' . $relative;
            $parent = dirname($path);

            if (!is_dir($parent) && !mkdir($parent, 0775, true) && !is_dir($parent)) {
                throw new \RuntimeException(sprintf('Unable to create directory "%s"', $parent));
            }

            if (file_put_contents($path, $contents) === false) {
                throw new \RuntimeException(sprintf('Unable to write file "%s"', $path));
            }

            $written[] = $path;
        }

        return $written;
    }

    /** @param string[] $hooks */
    private function moduleClass(string $name, string $namespace, bool $load, array $hooks, string $description): string
    {
        $uses = ['Silent\Core\Module\Module'];
        $descriptionLiteral = var_export($description, true);
        $methods = [<<<PHP
            public static function getDescription(): string
            {
                return {$descriptionLiteral};
            }
        PHP];

        if ($load) {
            array_push(
                $uses,
                'Closure',
                'Symfony\Component\Config\FileLocator',
                'Symfony\Component\DependencyInjection\ContainerBuilder',
                'Symfony\Component\DependencyInjection\Loader\PhpFileLoader',
            );
            $methods[] = <<<'PHP'
                public static function load(): Closure
                {
                    return function (ContainerBuilder $builder, FileLocator $locator): void {
                        (new PhpFileLoader($builder, $locator))->load("load.php");
                    };
                }
            PHP;
        }

        if (in_array(self::HOOK_CAPABILITIES, $hooks, true)) {
            array_push(
                $uses,
                'Silent\Core\DTO\Capabilities\Capabilities',
                'Silent\Core\DTO\Capabilities\Chrome\ChromeOptions',
            );
            $methods[] = <<<'PHP'
                public static function capabilities(Capabilities $capabilities, ChromeOptions $options): void
                {
                    // Adjust capabilities / Chrome options before the session is created
                }
            PHP;
        }

        if (in_array(self::HOOK_LISTENERS, $hooks, true)) {
            $uses[] = 'Symfony\Component\EventDispatcher\EventDispatcherInterface';
            $methods[] = <<<'PHP'
                public function listeners(EventDispatcherInterface $dispatcher): void
                {
                    // $dispatcher->addListener(SomeEvent::class, function (SomeEvent $event): void {});
                }
            PHP;
        }

        if (in_array(self::HOOK_RUN, $hooks, true)) {
            array_push(
                $uses,
                'Silent\Core\WebDriver\WebDriverInterface',
                'Symfony\Component\DependencyInjection\ContainerInterface',
            );
            $methods[] = <<<'PHP'
                public function run(WebDriverInterface $webdriver, ContainerInterface $container): void
                {
                    // Runs after the session is created, before the setup's run()
                }
            PHP;
        }

        $uses = array_unique($uses);
        sort($uses);
        $useBlock = implode("\n", array_map(static fn (string $use): string => "use {$use};", $uses));
        $body = implode("\n\n", $methods);
        $body = $body === '' ? '' : "\n{$body}\n";

        return <<<PHP
        <?php declare(strict_types=1);

        namespace {$namespace};

        {$useBlock}

        class {$name} extends Module {{$body}}

        PHP;
    }

    private function servicesConfig(string $namespace): string
    {
        return <<<PHP
        <?php declare(strict_types=1);

        use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

        return static function (ContainerConfigurator \$container): void {
            \$services = \$container->services();

            \$services->defaults()
                ->autowire()
                ->autoconfigure()
                ->private();

            // Register every service explicitly:
            // \$services->set(\\{$namespace}\\MyService::class);

            // Console commands of this module, tagged "console.command" automatically by autoconfigure():
            // \$services->set(\\{$namespace}\\Command\\MyCommand::class);
        };

        PHP;
    }

    private function loadConfig(): string
    {
        return <<<'PHP'
        <?php declare(strict_types=1);

        use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

        return static function (ContainerConfigurator $container): void {
            $params = $container->parameters();

            // $params->set("my_module.option", true);
        };

        PHP;
    }

    private function composerJson(string $name, string $namespace): string
    {
        $package = strtolower((string) preg_replace('/(?<!^)[A-Z]/', '-$0', $name));

        return json_encode([
            'name' => "silent-module/{$package}",
            'type' => 'silent-module',
            'autoload' => [
                'psr-4' => [$namespace . '\\' => 'src/'],
            ],
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
    }
}
