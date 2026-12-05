<?php declare(strict_types=1);

namespace Silent\Console\Module;

use Silent\Console\Support\Shell;
use Silent\Core\Database\Entity\InstalledModule;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Gets a module into the project, from one of:
 *
 *   vendor/package[:version]   composer require (a package of type silent-module)
 *   https://... / git@...      git clone into modules/<Name>, its composer.json merged into the project
 *   Name or modules/Name       a module already in modules/ (module:create, copied in)
 *
 * Commands and services of the module (config/services.php) are found by bin/silent from then on.
 */
final class ModuleInstaller
{
    public function __construct(
        private readonly ModuleFinder $finder,
        #[Autowire(param: 'silent.project_dir')]
        private readonly string $projectDir,
    ) {}

    public static function sourceOf(string $source, string $projectDir): ?string
    {
        return match (true) {
            (bool) preg_match('#^(https?://|ssh://|git://|git@)#', $source) || str_ends_with($source, '.git') => InstalledModule::SOURCE_GIT,
            self::localDir($source, $projectDir) !== null => InstalledModule::SOURCE_LOCAL,
            (bool) preg_match('#^[a-z0-9]([_.-]?[a-z0-9]+)*/[a-z0-9](([_.]|-{1,2})?[a-z0-9]+)*(:.+)?$#', $source) => InstalledModule::SOURCE_COMPOSER,
            default => null,
        };
    }

    public function install(string $source, ?string $name = null, ?OutputInterface $output = null): InstallResult
    {
        return match (self::sourceOf($source, $this->projectDir)) {
            InstalledModule::SOURCE_GIT => $this->fromGit($source, $name, $output),
            InstalledModule::SOURCE_LOCAL => $this->fromDir((string) self::localDir($source, $this->projectDir), InstalledModule::SOURCE_LOCAL, null, null, $output),
            InstalledModule::SOURCE_COMPOSER => $this->fromComposer($source, $output),
            default => throw new \InvalidArgumentException(sprintf(
                '"%s" is not a composer package (vendor/name[:version]), a git URL or a directory in %s/',
                $source,
                ModuleFinder::MODULES_DIR,
            )),
        };
    }

    /** Takes the module out of the project: composer remove, or (with $delete) its directory in modules/ */
    public function uninstall(InstalledModule $module, bool $delete, ?OutputInterface $output = null): void
    {
        if ($module->source === InstalledModule::SOURCE_COMPOSER && $module->package !== null) {
            Shell::mustRun([Shell::composer(), 'remove', $module->package, '--no-interaction'], $this->projectDir, $output);
            return;
        }

        $dir = $module->path !== null ? $this->absolute($module->path) : null;
        if (!$delete || $dir === null || !is_dir($dir)) {
            return;
        }
        if (!str_starts_with((string) realpath($dir), realpath($this->projectDir . '/' . ModuleFinder::MODULES_DIR) . '/')) {
            throw new \RuntimeException("$dir is not in " . ModuleFinder::MODULES_DIR . '/: not deleted');
        }
        Shell::mustRun(['rm', '-rf', '--', (string) realpath($dir)], $this->projectDir, $output);
        $this->syncComposer(null, $output);
    }

    private function fromGit(string $url, ?string $name, ?OutputInterface $output): InstallResult
    {
        $name ??= self::studly(basename((string) parse_url(str_replace(':', '/', preg_replace('#^git@#', 'ssh://', $url)), PHP_URL_PATH), '.git'));
        if (!preg_match('/^[A-Za-z][A-Za-z0-9_]*$/', $name)) {
            throw new \InvalidArgumentException("Cannot make a module directory name of $url: pass --name");
        }

        $dir = $this->projectDir . '/' . ModuleFinder::MODULES_DIR . '/' . $name;
        if (is_dir($dir)) {
            $origin = Shell::capture(['git', 'remote', 'get-url', 'origin'], $dir);
            if ($origin !== $url) {
                throw new \RuntimeException(sprintf('%s exists already%s: pass another --name', $dir, $origin !== null ? " (cloned from $origin)" : ''));
            }
            Shell::mustRun(['git', 'pull', '--ff-only'], $dir, $output);
        } else {
            @mkdir(dirname($dir), 0775, true);
            Shell::mustRun(['git', 'clone', '--depth', '1', $url, $dir], $this->projectDir, $output);
        }

        return $this->fromDir($dir, InstalledModule::SOURCE_GIT, $url, Shell::capture(['git', 'rev-parse', '--short', 'HEAD'], $dir), $output);
    }

    private function fromDir(string $dir, string $source, ?string $package, ?string $version, ?OutputInterface $output): InstallResult
    {
        $composer = $dir . '/composer.json';
        $data = is_file($composer) ? json_decode((string) file_get_contents($composer), true) : null;
        if (!is_array($data) || ($data['autoload']['psr-4'] ?? []) === []) {
            throw new \RuntimeException("$composer with an autoload psr-4 section is needed (bin/silent module:create makes one)");
        }

        $this->checkMergePlugin($output);
        $this->syncComposer($data, $output);

        return $this->result($this->finder->inDir($dir, $source), $dir, $source, $package ?? ($data['name'] ?? null), $version ?? ($data['version'] ?? null));
    }

    private function fromComposer(string $requirement, ?OutputInterface $output): InstallResult
    {
        [$package] = explode(':', $requirement, 2);
        Shell::mustRun([Shell::composer(), 'require', $requirement, '--no-interaction'], $this->projectDir, $output);

        $installed = json_decode((string) @file_get_contents($this->projectDir . '/vendor/composer/installed.json'), true);
        foreach ($installed['packages'] ?? [] as $entry) {
            if (($entry['name'] ?? null) !== $package) {
                continue;
            }
            $dir = (string) realpath($this->projectDir . '/vendor/composer/' . $entry['install-path']);
            if (($entry['type'] ?? null) !== ModuleFinder::COMPOSER_TYPE) {
                $output?->writeln(sprintf('<comment>%s is of type "%s", not "%s": bin/silent finds its commands only with that type.</comment>', $package, $entry['type'] ?? 'library', ModuleFinder::COMPOSER_TYPE));
            }

            return $this->result($this->finder->inDir($dir, ModuleInfo::SOURCE_VENDOR), $dir, InstalledModule::SOURCE_COMPOSER, $package, $entry['version'] ?? null);
        }

        throw new \RuntimeException("$package is not in vendor/composer/installed.json after composer require");
    }

    /** @param ModuleInfo[] $modules */
    private function result(array $modules, string $dir, string $source, ?string $package, ?string $version): InstallResult
    {
        $modules = array_values(array_filter($modules, static fn (ModuleInfo $m): bool => $m->error === null));
        if ($modules === []) {
            throw new \RuntimeException("No module class (implementing ModuleInterface, one directory below the root) in $dir");
        }

        return new InstallResult($modules, $source, $package, $version, $this->relative($dir));
    }

    /**
     * Merges the module's composer.json into the project (merge plugin): its requirements are updated,
     * and only them, so nothing else in composer.lock moves; without requirements a dump is enough.
     * Removing (null): a dump; packages only the module needed leave at the next composer update.
     */
    private function syncComposer(?array $module, ?OutputInterface $output): void
    {
        $requires = array_values(array_filter(
            array_keys($module['require'] ?? []),
            static fn (string $name): bool => $name !== 'php' && !str_starts_with($name, 'ext-') && !str_starts_with($name, 'lib-'),
        ));

        Shell::mustRun($requires !== []
            ? [Shell::composer(), 'update', ...$requires, '--with-all-dependencies', '--no-interaction', '--no-progress']
            : [Shell::composer(), 'dump-autoload'], $this->projectDir, $output);
    }

    private function checkMergePlugin(?OutputInterface $output): void
    {
        $project = json_decode((string) @file_get_contents($this->projectDir . '/composer.json'), true);
        $include = (array) ($project['extra']['merge-plugin']['include'] ?? []);
        if (!in_array(ModuleFinder::MODULES_DIR . '/*/composer.json', $include, true)) {
            $output?->writeln(sprintf(
                '<comment>composer.json of the project does not merge %s/*/composer.json (extra.merge-plugin.include): the module will not be autoloaded by the project.</comment>',
                ModuleFinder::MODULES_DIR,
            ));
        }
    }

    private static function localDir(string $source, string $projectDir): ?string
    {
        foreach ([$projectDir . '/' . ModuleFinder::MODULES_DIR . '/' . $source, $projectDir . '/' . $source, $source] as $candidate) {
            $real = realpath($candidate);
            if ($real !== false && is_dir($real) && str_starts_with($real, realpath($projectDir . '/' . ModuleFinder::MODULES_DIR) . '/') && dirname($real) === realpath($projectDir . '/' . ModuleFinder::MODULES_DIR)) {
                return $real;
            }
        }

        return null;
    }

    private static function studly(string $name): string
    {
        return str_replace(' ', '', ucwords((string) preg_replace('/[^A-Za-z0-9]+/', ' ', $name)));
    }

    private function relative(string $dir): string
    {
        $root = realpath($this->projectDir) . '/';

        return str_starts_with($dir, $root) ? substr($dir, strlen($root)) : $dir;
    }

    private function absolute(string $path): string
    {
        return str_starts_with($path, '/') ? $path : $this->projectDir . '/' . $path;
    }
}
