<?php declare(strict_types=1);

namespace Silent\Console\Node;

/**
 * Versions of installed binaries, from their --version output.
 */
final class BinaryVersion
{
    public static function of(string $binary): ?string
    {
        if (!is_file($binary)) {
            return null;
        }
        if (PHP_OS_FAMILY === 'Windows') {
            return null;
        }

        $output = @shell_exec(escapeshellarg($binary) . ' --version 2>/dev/null');

        return preg_match('/(\d+\.\d+\.\d+\.\d+)/', (string) $output, $m) ? $m[1] : null;
    }

    public static function major(?string $version): ?int
    {
        return $version !== null && preg_match('/^(\d+)\./', $version, $m) ? (int) $m[1] : null;
    }

    /** @return array{0: ?string, 1: ?string} binary path and version of the installed Google Chrome */
    public static function systemChrome(): array
    {
        $candidates = match (PHP_OS_FAMILY) {
            'Darwin' => ['/Applications/Google Chrome.app/Contents/MacOS/Google Chrome'],
            'Windows' => [getenv('ProgramFiles') . '\Google\Chrome\Application\chrome.exe'],
            default => ['/usr/bin/google-chrome', '/usr/bin/google-chrome-stable', '/opt/google/chrome/chrome'],
        };

        foreach ($candidates as $binary) {
            if (($version = self::of($binary)) !== null) {
                return [$binary, $version];
            }
        }

        return [null, null];
    }
}
