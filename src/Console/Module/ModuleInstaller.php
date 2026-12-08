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
 *   path/module.zip            a zip archive unpacked into modules/<Name>, then as a module of modules/
 *   https://.../x.zip          the same, downloaded (a GitHub "Download ZIP" link: archive/refs/heads/main.zip)
 *
 * Commands and services of the module (config/services.php) are found by bin/silent from then on.
 */
final class ModuleInstaller
{
    /** The most a zip archive may hold once unpacked */
    public const ZIP_MAX_BYTES = 200 * 1024 * 1024;

    public function __construct(
        private readonly ModuleFinder $finder,
        #[Autowire(param: 'silent.project_dir')]
        private readonly string $projectDir,
    ) {}

    public static function sourceOf(string $source, string $projectDir): ?string
    {
        return match (true) {
            self::isZip($source) => InstalledModule::SOURCE_ZIP,
            (bool) preg_match('#^(https?://|ssh://|git://|git@)#', $source) || str_ends_with($source, '.git') => InstalledModule::SOURCE_GIT,
            self::localDir($source, $projectDir) !== null => InstalledModule::SOURCE_LOCAL,
            (bool) preg_match('#^[a-z0-9]([_.-]?[a-z0-9]+)*/[a-z0-9](([_.]|-{1,2})?[a-z0-9]+)*(:.+)?$#', $source) => InstalledModule::SOURCE_COMPOSER,
            default => null,
        };
    }

    public function install(string $source, ?string $name = null, ?OutputInterface $output = null): InstallResult
    {
        return match (self::sourceOf($source, $this->projectDir)) {
            InstalledModule::SOURCE_ZIP => $this->fromZip($source, $name, $output),
            InstalledModule::SOURCE_GIT => $this->fromGit($source, $name, $output),
            InstalledModule::SOURCE_LOCAL => $this->fromDir((string) self::localDir($source, $this->projectDir), InstalledModule::SOURCE_LOCAL, null, null, $output),
            InstalledModule::SOURCE_COMPOSER => $this->fromComposer($source, $output),
            default => throw new \InvalidArgumentException(sprintf(
                '"%s" is not a composer package (vendor/name[:version]), a git URL, a zip archive or a directory in %s/',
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

    /** A zip file, or an https URL to one: unpacked into modules/<Name> (--name, else from the archive) */
    private function fromZip(string $source, ?string $name, ?OutputInterface $output): InstallResult
    {
        $file = $source;
        $temporary = null;
        if (preg_match('#^https?://#i', $source)) {
            $temporary = $file = (string) tempnam(sys_get_temp_dir(), 'silent-module-');
            $output?->writeln("Downloading $source");
            self::download($source, $file);
        }

        try {
            $dir = self::unzip($file, $this->projectDir . '/' . ModuleFinder::MODULES_DIR, $name, $temporary === null ? basename($source) : basename((string) parse_url($source, PHP_URL_PATH)));
        } finally {
            if ($temporary !== null) {
                @unlink($temporary);
            }
        }
        $output?->writeln('Unpacked into ' . $this->relative($dir));

        try {
            return $this->fromDir($dir, InstalledModule::SOURCE_ZIP, null, null, $output, $source);
        } catch (\Throwable $e) {
            // not a module after all: nothing of it stays in modules/
            Shell::run(['rm', '-rf', '--', $dir], $this->projectDir);
            throw $e;
        }
    }

    public static function isZip(string $source): bool
    {
        $path = preg_match('#^https?://#i', $source) ? (string) parse_url($source, PHP_URL_PATH) : $source;

        return str_ends_with(strtolower($path), '.zip');
    }

    /**
     * Unpacks a module archive into $modulesDir/<Name>: one top directory in it (as GitHub makes them) is
     * its root. Name: $name, else from its composer.json (acme/proxy-module: ProxyModule), else from the
     * top directory or the file (proxy-module-main: ProxyModule). Nothing is written outside that directory.
     *
     * @return string the module directory
     */
    public static function unzip(string $file, string $modulesDir, ?string $name = null, ?string $fileName = null): string
    {
        if (!class_exists(\ZipArchive::class)) {
            throw new \RuntimeException('Installing from a zip archive needs the zip extension of PHP (ext-zip)');
        }
        $zip = new \ZipArchive();
        if ($zip->open($file, \ZipArchive::RDONLY) !== true) {
            throw new \RuntimeException(sprintf('%s is not a zip archive', $fileName ?? $file));
        }

        try {
            $entries = [];
            $size = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = (array) $zip->statIndex($i);
                $path = str_replace('\\', '/', (string) ($stat['name'] ?? ''));
                if ($path === '' || str_starts_with($path, '__MACOSX/')) {
                    continue;
                }
                if (str_starts_with($path, '/') || preg_match('#(^|/)\.\.(/|$)#', $path) || preg_match('#^[A-Za-z]:#', $path)) {
                    throw new \RuntimeException("The archive has a path outside of it: $path");
                }
                $size += (int) ($stat['size'] ?? 0);
                if ($size > self::ZIP_MAX_BYTES) {
                    throw new \RuntimeException(sprintf('The archive holds more than %d MB', self::ZIP_MAX_BYTES / 1024 / 1024));
                }
                $entries[$i] = $path;
            }
            if ($entries === []) {
                throw new \RuntimeException('The archive is empty');
            }

            $tops = array_unique(array_map(static fn (string $p): string => explode('/', $p, 2)[0], $entries));
            $root = count($tops) === 1 && array_filter($entries, static fn (string $p): bool => !str_contains(rtrim($p, '/'), '/') && !str_ends_with($p, '/')) === []
                ? $tops[0] . '/'
                : '';

            $composer = $zip->getFromName($root . 'composer.json');
            $package = is_string($composer) ? (json_decode($composer, true)['name'] ?? null) : null;
            $name ??= self::moduleName(match (true) {
                is_string($package) && str_contains($package, '/') => explode('/', $package, 2)[1],
                $root !== '' => rtrim($root, '/'),
                default => pathinfo((string) ($fileName ?? $file), PATHINFO_FILENAME),
            });
            if (!preg_match('/^[A-Za-z][A-Za-z0-9_]*$/', $name)) {
                throw new \InvalidArgumentException("Cannot make a module directory name of the archive: pass --name");
            }

            $dir = rtrim($modulesDir, '/') . '/' . $name;
            if (file_exists($dir)) {
                throw new \RuntimeException("$dir exists already: pass another --name, or module:remove it first");
            }
            @mkdir($dir, 0775, true);
            $created = $dir;

            foreach ($entries as $i => $path) {
                $relative = substr($path, strlen($root));
                if ($relative === '' || $relative === false) {
                    continue;
                }
                $target = $dir . '/' . $relative;
                if (str_ends_with($relative, '/')) {
                    @mkdir($target, 0775, true);
                    continue;
                }
                @mkdir(dirname($target), 0775, true);
                $stream = $zip->getStream($path);
                if ($stream === false || file_put_contents($target, $stream) === false) {
                    throw new \RuntimeException("Could not unpack $path");
                }
                fclose($stream);
            }
        } catch (\Throwable $e) {
            // only what this call made goes: never a directory that was there before
            if (isset($created) && is_dir($created)) {
                Shell::run(['rm', '-rf', '--', $created], dirname($created));
            }
            throw $e;
        } finally {
            $zip->close();
        }

        return $dir;
    }

    /** proxy-module-main, silent-module-proxy, proxy_module-1.2.0: ProxyModule */
    private static function moduleName(string $name): string
    {
        $name = (string) preg_replace(['/-(main|master|trunk|develop|v?\d[\w.]*)$/i', '/^silent-module-/i'], '', $name);

        return self::studly($name);
    }

    private static function download(string $url, string $file): void
    {
        $client = \Symfony\Component\HttpClient\HttpClient::create(['timeout' => 120, 'max_redirects' => 5]);
        $response = $client->request('GET', $url);
        if ($response->getStatusCode() !== 200) {
            throw new \RuntimeException(sprintf('%s answered %d', $url, $response->getStatusCode()));
        }
        $out = fopen($file, 'wb');
        $bytes = 0;
        foreach ($client->stream($response) as $chunk) {
            $bytes += strlen($chunk->getContent());
            if ($bytes > self::ZIP_MAX_BYTES) {
                fclose($out);
                $response->cancel();
                throw new \RuntimeException(sprintf('%s is bigger than %d MB', $url, self::ZIP_MAX_BYTES / 1024 / 1024));
            }
            fwrite($out, $chunk->getContent());
        }
        fclose($out);
    }

    private function fromDir(string $dir, string $source, ?string $package, ?string $version, ?OutputInterface $output, ?string $from = null): InstallResult
    {
        $composer = $dir . '/composer.json';
        $data = is_file($composer) ? json_decode((string) file_get_contents($composer), true) : null;
        if (!is_array($data) || ($data['autoload']['psr-4'] ?? []) === []) {
            throw new \RuntimeException("$composer with an autoload psr-4 section is needed (bin/silent module:create makes one)");
        }

        $this->checkMergePlugin($output);
        $this->syncComposer($data, $output);

        return $this->result($this->finder->inDir($dir, $source === InstalledModule::SOURCE_ZIP ? ModuleInfo::SOURCE_LOCAL : $source), $dir, $source, $package ?? ($data['name'] ?? $from), $version ?? ($data['version'] ?? null));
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
