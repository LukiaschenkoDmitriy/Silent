<?php declare(strict_types=1);

namespace Silent\Core\Env;

use Symfony\Component\Dotenv\Dotenv;

/**
 * Project environment: <project>/.env, then <project>/.env.local (not committed, overrides .env).
 * Variables already set in the real environment always win over both files.
 *
 * Loaded by Setup::init() (for the project of the Setup class) and by bin/silent (for the current dir).
 */
final class Env
{
    /** Hub URL, default http://localhost:4444 */
    public const HUB = 'SILENT_HUB';
    /** browserVersion of new sessions: picks the node (host nodes: their Chrome milestone) */
    public const BROWSER_VERSION = 'SILENT_BROWSER_VERSION';
    /** X display the host nodes open browsers on */
    public const NODE_DISPLAY = 'SILENT_NODE_DISPLAY';

    /** @var array<string, true> */
    private static array $loaded = [];

    public static function load(string $dir): void
    {
        $dir = rtrim($dir, '/');
        if (isset(self::$loaded[$dir])) {
            return;
        }
        self::$loaded[$dir] = true;

        $files = array_values(array_filter([$dir . '/.env', $dir . '/.env.local'], 'is_file'));
        if ($files === []) {
            return;
        }

        // a later file overrides the earlier ones, none overrides the real environment
        (new Dotenv())->usePutenv()->load(...$files);
    }

    /** Sets a variable for this process (and its children), over .env and the real environment */
    public static function set(string $name, string $value): void
    {
        $_ENV[$name] = $_SERVER[$name] = $value;
        putenv("$name=$value");
    }

    public static function get(string $name, ?string $default = null): ?string
    {
        $value = $_ENV[$name] ?? $_SERVER[$name] ?? getenv($name);

        return is_string($value) && $value !== '' ? $value : $default;
    }
}
