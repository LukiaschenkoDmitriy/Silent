<?php declare(strict_types=1);

namespace Silent\Console\Node;

/**
 * Removes the cdc_* automation markers of chromedriver.
 *
 * chromedriver keeps a script in its binary that it adds to every new document:
 *   (function () {window.cdc_<key>_Array = window.Array; ... window.cdc_<key>_Window = window.Window;}) ();
 * Its own helpers read these globals with a fallback (window.cdc_<key>_Array || window.Array), so the
 * assignments can be blanked out. The <key> is also replaced with random letters of the same length,
 * so the binary does not contain the known marker at all. Byte lengths never change.
 */
final class ChromedriverPatcher
{
    private const INJECTION = '/\(function \(\) \{((?:window\.(\$?cdc_[A-Za-z0-9]+_)\w+ = window\.\w+;)+)\}\) \(\);/';
    private const PREFIX = '/window\.(\$?cdc_[A-Za-z0-9]+_)(?:Array|Window|Object)\b/';

    public function isPatched(string $driver): bool
    {
        $binary = $this->read($driver);

        return !preg_match(self::PREFIX, $binary);
    }

    /**
     * @return array{prefix: string, replacement: string, assignments: int, references: int}
     */
    public function patch(string $driver): array
    {
        $binary = $this->read($driver);

        if (!preg_match(self::PREFIX, $binary, $m)) {
            throw new \RuntimeException("No cdc_ marker found in $driver: already patched or an unknown chromedriver build");
        }
        $prefix = $m[1];

        // 1. Blank the assignments of the injected script: the globals are never created
        $assignments = 0;
        $binary = (string) preg_replace_callback(self::INJECTION, static function (array $m) use (&$assignments): string {
            $assignments = substr_count($m[1], ' = ');

            return '(function () {' . str_repeat(' ', strlen($m[1])) . '}) ();';
        }, $binary);

        // 2. Replace the remaining references with random letters of the same length
        $replacement = self::randomName(strlen($prefix));
        $references = substr_count($binary, $prefix);
        $binary = str_replace($prefix, $replacement, $binary);

        $this->write($driver, $binary);

        return ['prefix' => $prefix, 'replacement' => $replacement, 'assignments' => $assignments, 'references' => $references];
    }

    private static function randomName(int $length): string
    {
        $letters = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
        $name = '';
        for ($i = 0; $i < $length - 1; $i++) {
            $name .= $letters[random_int(0, strlen($letters) - 1)];
        }

        return $name . '_';
    }

    private function read(string $driver): string
    {
        $binary = @file_get_contents($driver);
        if ($binary === false) {
            throw new \RuntimeException("Cannot read $driver");
        }

        return $binary;
    }

    /** Writes next to the driver and renames, so a running node never sees a half written file */
    private function write(string $driver, string $binary): void
    {
        $mode = fileperms($driver) & 0777;
        $tmp = $driver . '.patch';
        if (file_put_contents($tmp, $binary) === false) {
            throw new \RuntimeException("Cannot write $tmp");
        }
        chmod($tmp, $mode);
        if (!rename($tmp, $driver)) {
            throw new \RuntimeException("Cannot replace $driver");
        }

        if (PHP_OS_FAMILY === 'Darwin') {
            // a modified binary loses its signature, macOS refuses to run it until it is re-signed
            exec('codesign --force --sign - ' . escapeshellarg($driver) . ' 2>&1', $out, $code);
            if ($code !== 0) {
                throw new \RuntimeException('codesign failed: ' . implode("\n", $out));
            }
        }
    }
}
