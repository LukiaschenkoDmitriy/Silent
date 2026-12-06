<?php declare(strict_types=1);

namespace Silent\Core\Session;

/**
 * Sessions a Setup created, by Setup class and hub, in a JSON file (<project>/var/sessions.json):
 * what SetupOptions reuses or closes, so a run never takes or closes a session of someone else.
 */
final class OwnedSessions
{
    public function __construct(private readonly string $file) {}

    public function get(string $owner, string $hub): ?string
    {
        return $this->read()[self::key($owner, $hub)] ?? null;
    }

    public function set(string $owner, string $hub, string $sessionId): void
    {
        $this->write(fn (array $all): array => [self::key($owner, $hub) => $sessionId] + $all);
    }

    public function forget(string $owner, string $hub): void
    {
        $this->write(function (array $all) use ($owner, $hub): array {
            unset($all[self::key($owner, $hub)]);
            return $all;
        });
    }

    /** Forgets $sessionId whoever owns it (it was closed) */
    public function forgetSession(string $sessionId): void
    {
        if (!in_array($sessionId, $this->read(), true)) {
            return;
        }
        $this->write(static fn (array $all): array => array_filter($all, static fn (string $id): bool => $id !== $sessionId));
    }

    /** @return array<string, string> owner by session id, of the sessions on $hub */
    public function owners(string $hub): array
    {
        $prefix = rtrim($hub, '/') . ' ';
        $owners = [];
        foreach ($this->read() as $key => $id) {
            if (str_starts_with($key, $prefix)) {
                $owners[$id] = substr($key, strlen($prefix));
            }
        }

        return $owners;
    }

    public function file(): string
    {
        return $this->file;
    }

    private static function key(string $owner, string $hub): string
    {
        return rtrim($hub, '/') . ' ' . ltrim($owner, '\\');
    }

    /** @return array<string, string> */
    private function read(): array
    {
        $data = is_file($this->file) ? json_decode((string) file_get_contents($this->file), true) : null;

        return is_array($data) ? array_filter($data, 'is_string') : [];
    }

    /** @param \Closure(array<string, string>): array<string, string> $change */
    private function write(\Closure $change): void
    {
        $dir = dirname($this->file);
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new \RuntimeException("Unable to create $dir");
        }

        // read-modify-write under a lock: several runs of a project may save at once
        $handle = fopen($this->file, 'c+');
        if ($handle === false) {
            throw new \RuntimeException("Unable to open $this->file");
        }
        try {
            flock($handle, LOCK_EX);
            $data = json_decode((string) stream_get_contents($handle), true);
            $all = $change(is_array($data) ? array_filter($data, 'is_string') : []);
            ksort($all);
            ftruncate($handle, 0);
            rewind($handle);
            fwrite($handle, json_encode($all, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
            fflush($handle);
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }
}
