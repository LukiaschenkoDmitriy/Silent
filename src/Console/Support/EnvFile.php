<?php declare(strict_types=1);

namespace Silent\Console\Support;

/**
 * Edits KEY=value lines of a .env file, keeping the rest of the file (comments, order) as it is.
 */
final class EnvFile
{
    /** Sets the value in place, or appends it. Returns false when the file does not exist. */
    public static function set(string $path, string $key, string $value): bool
    {
        if (!is_file($path)) {
            return false;
        }

        $content = (string) file_get_contents($path);
        $line = $key . '=' . self::quote($value);
        $pattern = '/^' . preg_quote($key, '/') . '=.*$/m';

        if (preg_match($pattern, $content)) {
            $content = (string) preg_replace($pattern, str_replace(['\\', '$'], ['\\\\', '\\$'], $line), $content, 1);
        } else {
            $content .= ($content === '' || str_ends_with($content, "\n") ? '' : "\n") . $line . "\n";
        }

        file_put_contents($path, $content);

        return true;
    }

    public static function get(string $path, string $key): ?string
    {
        if (!is_file($path) || !preg_match('/^' . preg_quote($key, '/') . '=(.*)$/m', (string) file_get_contents($path), $m)) {
            return null;
        }

        return trim($m[1], " \t\"'");
    }

    private static function quote(string $value): string
    {
        return preg_match('/^[A-Za-z0-9_.:\/@-]*$/', $value) ? $value : '"' . addcslashes($value, '"\\') . '"';
    }
}
