<?php declare(strict_types=1);

namespace Silent\Console\Support;

use Composer\Autoload\ClassLoader;

/**
 * vendor/bin/silent of a project autoloads the project already. When bin/silent runs from another copy
 * of Silent (a library checkout), this registers the psr-4 namespaces of the project and its modules
 * (modules/ and composer packages of type silent-module), and only them, so the project does not load a second copy of Silent from its vendor.
 */
final class ProjectAutoload
{
    /** @var array<string, true> */
    private static array $registered = [];

    public static function register(string $projectDir): void
    {
        $projectDir = rtrim($projectDir, '/');
        $silentRoot = (string) realpath(dirname(__DIR__, 3));
        $projectVendor = realpath("$projectDir/vendor");

        if (isset(self::$registered[$projectDir]) || ($projectVendor !== false && str_starts_with($silentRoot, $projectVendor . '/'))) {
            return;
        }
        self::$registered[$projectDir] = true;

        $loader = new ClassLoader();
        // the project, its modules/, and the modules it installed with composer (type silent-module)
        $vendorModules = array_map(static fn (string $dir): string => "$dir/composer.json", \Silent\Console\Module\ModuleFinder::vendorDirs($projectDir));
        foreach (["$projectDir/composer.json", ...(glob("$projectDir/modules/*/composer.json") ?: []), ...$vendorModules] as $file) {
            $composer = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
            foreach ($composer['autoload']['psr-4'] ?? [] as $namespace => $paths) {
                $loader->addPsr4($namespace, array_map(static fn (string $p): string => dirname($file) . '/' . $p, (array) $paths));
            }
        }
        $loader->register();
    }
}
