<?php declare(strict_types=1);

namespace Silent\Console\Module;

use Silent\Console\Support\PhpClass;

use Silent\Core\Module\ModuleInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Finds modules available to a project:
 *   - local:  <projectDir>/modules/<Module>/
 *   - vendor: composer packages of type "silent-module" (from vendor/composer/installed.json)
 *
 * ContainerLoader resolves a module root as dirname(<class file>, 2), so a module class always
 * lives one directory below the root (src/<Name>.php for generated modules). Those files are
 * scanned, and every non-abstract class implementing ModuleInterface is reported.
 */
final class ModuleFinder
{
    public const MODULES_DIR = 'modules';
    public const COMPOSER_TYPE = 'silent-module';

    public function __construct(
        #[Autowire(param: 'silent.project_dir')]
        private readonly string $projectDir,
    ) {}

    /** @return ModuleInfo[] */
    public function find(): array
    {
        $modules = [];

        foreach (glob($this->projectDir . '/' . self::MODULES_DIR . '/*', GLOB_ONLYDIR) ?: [] as $dir) {
            array_push($modules, ...$this->inspect($dir, ModuleInfo::SOURCE_LOCAL));
        }

        foreach (self::vendorDirs($this->projectDir) as $dir) {
            array_push($modules, ...$this->inspect($dir, ModuleInfo::SOURCE_VENDOR));
        }

        usort($modules, static fn (ModuleInfo $a, ModuleInfo $b): int => [$a->source, $a->class] <=> [$b->source, $b->class]);

        return $modules;
    }

    /**
     * Module classes of one module directory, also one this process has not autoloaded yet (just
     * cloned or required): the psr-4 of its composer.json is registered first.
     *
     * @return ModuleInfo[]
     */
    public function inDir(string $dir, string $source): array
    {
        $composer = $dir . '/composer.json';
        $data = is_file($composer) ? json_decode((string) file_get_contents($composer), true) : null;
        $loader = new \Composer\Autoload\ClassLoader();
        foreach ($data['autoload']['psr-4'] ?? [] as $namespace => $paths) {
            $loader->addPsr4($namespace, array_map(static fn (string $p): string => $dir . '/' . $p, (array) $paths));
        }
        $loader->register();

        return $this->inspect($dir, $source);
    }

    /**
     * The module an identifier names: its class, its short name (case-insensitive), its composer
     * package or its directory under modules/.
     */
    public function resolve(string $identifier): ?ModuleInfo
    {
        $identifier = ltrim($identifier, '\\');
        $modules = $this->find();
        foreach ([
            static fn (ModuleInfo $m): bool => $m->class === $identifier,
            static fn (ModuleInfo $m): bool => strcasecmp($m->shortName(), $identifier) === 0,
            static fn (ModuleInfo $m): bool => $m->package() === $identifier,
            static fn (ModuleInfo $m): bool => strcasecmp(basename($m->dir), $identifier) === 0,
        ] as $match) {
            $found = array_values(array_filter($modules, $match));
            if (count($found) === 1) {
                return $found[0];
            }
            if (count($found) > 1) {
                throw new \RuntimeException(sprintf('"%s" names several modules: %s', $identifier, implode(', ', array_map(static fn (ModuleInfo $m): string => $m->class, $found))));
            }
        }

        return null;
    }

    /** @return ModuleInfo[] */
    private function inspect(string $dir, string $source): array
    {
        $modules = [];

        foreach (glob($dir . '/*/*.php') ?: [] as $file) {
            if (basename(dirname($file)) === 'config') {
                continue;
            }

            // only files that look like a module are loaded: any other class of the module (a kernel
            // whose parent is not installed yet, ...) could fail to load and take bin/silent down
            $class = PhpClass::nameInFile($file);
            if ($class === null || !$this->looksLikeModule($file)) {
                continue;
            }

            try {
                $loaded = class_exists($class);
            } catch (\Throwable $e) {
                $modules[] = new ModuleInfo($class, $dir, $source, error: 'class does not load: ' . $e->getMessage());
                continue;
            }
            if (!$loaded) {
                $modules[] = new ModuleInfo($class, $dir, $source, error: 'class is not autoloaded');
                continue;
            }

            $reflection = new \ReflectionClass($class);
            if ($reflection->isAbstract() || !$reflection->implementsInterface(ModuleInterface::class)) {
                continue;
            }

            try {
                $description = $class::getDescription();
                $modules[] = new ModuleInfo($class, $dir, $source, $description);
            } catch (\Throwable $e) {
                $modules[] = new ModuleInfo($class, $dir, $source, error: 'getDescription() failed: ' . $e->getMessage());
            }
        }

        return $modules;
    }

    /** @return string[] directories of the composer packages of type silent-module */
    public static function vendorDirs(string $projectDir): array
    {
        $installed = $projectDir . '/vendor/composer/installed.json';
        if (!is_file($installed)) {
            return [];
        }

        $data = json_decode((string) file_get_contents($installed), true);
        $packages = $data['packages'] ?? $data ?? [];
        $dirs = [];

        foreach (is_array($packages) ? $packages : [] as $package) {
            if (($package['type'] ?? null) !== self::COMPOSER_TYPE || !isset($package['install-path'])) {
                continue;
            }

            $dir = realpath(dirname($installed) . '/' . $package['install-path']);
            if ($dir !== false) {
                $dirs[] = $dir;
            }
        }

        return $dirs;
    }

    private function looksLikeModule(string $file): bool
    {
        $code = (string) file_get_contents($file);

        return str_contains($code, 'Silent\Core\Module\Module') || str_contains($code, 'ModuleInterface');
    }
}
