<?php declare(strict_types=1);

namespace Silent\Core;

/**
 * Root directory of the project that uses Silent, for paths like var/ that modules write to.
 *
 * Set by Setup::boot() (the project of the Setup class) and by bin/silent (the current dir);
 * else SILENT_PROJECT_DIR, else the current dir.
 */
final class Project
{
    private static ?string $dir = null;

    public static function setDir(string $dir): void
    {
        self::$dir = rtrim($dir, '/');
    }

    public static function dir(): string
    {
        return self::$dir ?? rtrim(getenv('SILENT_PROJECT_DIR') ?: (string) getcwd(), '/');
    }

    /**
     * Name of the project in a shared database: "name" of its composer.json, else the directory name.
     * SILENT_PROJECT overrides it.
     */
    public static function key(): string
    {
        if (($key = getenv('SILENT_PROJECT')) !== false && $key !== '') {
            return $key;
        }
        $composer = self::dir() . '/composer.json';
        $name = is_file($composer) ? (json_decode((string) file_get_contents($composer), true)['name'] ?? null) : null;

        return is_string($name) && $name !== '' ? $name : basename(self::dir());
    }

    /** <project>/<parts...> */
    public static function path(string ...$parts): string
    {
        $parts = array_filter(array_map(static fn (string $p): string => trim($p, '/'), $parts), static fn (string $p): bool => $p !== '');

        return implode('/', [self::dir(), ...$parts]);
    }

    /** <project>/var/<name>, created when $create */
    public static function varDir(string $name = '', bool $create = false): string
    {
        $dir = self::path('var', $name);
        if ($create && !is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new \RuntimeException("Unable to create $dir");
        }

        return $dir;
    }
}
