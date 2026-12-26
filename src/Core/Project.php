<?php declare(strict_types=1);

namespace Silent\Core;

/**
 * Root directory of the project that uses Silent, for paths like var/ that modules write to.
 *
 * Set by Setup::boot() (the project of the Setup class) and by bin/silent (the current dir);
 * else SILENT_PROJECT_DIR, else the current dir.
 *
 * A project can have spaces: one for each user of a client (SilentDesk). A space has its own Setups,
 * modules turned on, settings of modules, sessions and files, over the same code and modules/. The
 * project itself, with no space, is that of its owner and of bin/silent.
 */
final class Project
{
    /** The space, for the processes a module starts too: they inherit it */
    public const ENV_SPACE = 'SILENT_SPACE';

    private static ?string $dir = null;

    public static function setDir(string $dir): void
    {
        self::$dir = rtrim($dir, '/');
    }

    public static function dir(): string
    {
        return self::$dir ?? rtrim(getenv('SILENT_PROJECT_DIR') ?: (string) getcwd(), '/');
    }

    /** @throws \InvalidArgumentException a name that is not one: lower-case letters, digits and - */
    public static function setSpace(?string $space): void
    {
        if ($space === null || $space === '') {
            putenv(self::ENV_SPACE);

            return;
        }
        if (!self::isSpace($space)) {
            throw new \InvalidArgumentException('A space is named with a-z, 0-9 and -, 32 at most');
        }
        putenv(self::ENV_SPACE . '=' . $space);
    }

    /** null: the project itself */
    public static function space(): ?string
    {
        $space = getenv(self::ENV_SPACE);
        if ($space === false || $space === '') {
            return null;
        }

        // never the project itself in place of a space that is written wrong
        return self::isSpace($space) ? $space : throw new \InvalidArgumentException(self::ENV_SPACE . ' is not the name of a space');
    }

    private static function isSpace(string $space): bool
    {
        return preg_match('/^[a-z0-9][a-z0-9-]{0,31}$/D', $space) === 1;
    }

    /** Name of the project in a shared database, with its space: what a space has is kept under it */
    public static function key(): string
    {
        $space = self::space();

        return self::baseKey() . ($space === null ? '' : '#' . $space);
    }

    /** Whether what is kept under $key is seen from here: a space sees only its own, the project all but its spaces */
    public static function sees(?string $key): bool
    {
        return self::space() !== null ? $key === self::key() : $key === null || !str_starts_with($key, self::baseKey() . '#');
    }

    /**
     * Name of the project in a shared database: "name" of its composer.json, else the directory name.
     * SILENT_PROJECT overrides it.
     */
    public static function baseKey(): string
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

    /** <project>/var/<name>, created when $create; in a space <project>/var/spaces/<space>/<name> */
    public static function varDir(string $name = '', bool $create = false): string
    {
        $space = self::space();

        return self::makeDir($space === null ? self::path('var', $name) : self::path('var', 'spaces', $space, $name), $create);
    }

    /** <project>/var/<name> whatever the space: what the computer has once (displays, the token of the API) */
    public static function sharedDir(string $name = '', bool $create = false): string
    {
        return self::makeDir(self::path('var', $name), $create);
    }

    private static function makeDir(string $dir, bool $create): string
    {
        if ($create && !is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new \RuntimeException("Unable to create $dir");
        }

        return $dir;
    }
}
