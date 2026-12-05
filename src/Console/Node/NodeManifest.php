<?php declare(strict_types=1);

namespace Silent\Console\Node;

/**
 * What node:install set up, stored in <dir>/silent-nodes.json and read by node:start/stop/status/update.
 */
final class NodeManifest
{
    public const FILE = 'silent-nodes.json';
    public const DEFAULT_DIR = 'var/selenium';

    public function __construct(
        public string $dir,
        public string $hub,
        public int $milestone,
        /** chromedriver (and Chrome for Testing) version */
        public string $chromeVersion,
        /** "system" or "cft" */
        public string $browser,
        public string $binary,
        public string $driver,
        public string $seleniumVersion,
        public int $nodes,
        public int $sessions,
        public int $port,
        public string $eventsHost,
        public string $nodeHost,
        public ?string $display,
        public bool $patched,
    ) {}

    public static function path(string $dir): string
    {
        return rtrim($dir, '/') . '/' . self::FILE;
    }

    public static function exists(string $dir): bool
    {
        return is_file(self::path($dir));
    }

    public static function load(string $dir): self
    {
        $path = self::path($dir);
        if (!is_file($path)) {
            throw new \RuntimeException("No nodes installed in $dir (missing " . self::FILE . '): run node:install first');
        }

        $data = json_decode((string) file_get_contents($path), true);
        if (!is_array($data)) {
            throw new \RuntimeException("Invalid $path");
        }

        return new self(
            dir: $dir,
            hub: (string) $data['hub'],
            milestone: (int) $data['milestone'],
            chromeVersion: (string) $data['chromeVersion'],
            browser: (string) $data['browser'],
            binary: (string) $data['binary'],
            driver: (string) $data['driver'],
            seleniumVersion: (string) $data['seleniumVersion'],
            nodes: (int) $data['nodes'],
            sessions: (int) $data['sessions'],
            port: (int) $data['port'],
            eventsHost: (string) $data['eventsHost'],
            nodeHost: (string) $data['nodeHost'],
            display: $data['display'] ?? null,
            patched: (bool) ($data['patched'] ?? false),
        );
    }

    public function save(): void
    {
        $data = get_object_vars($this);
        unset($data['dir']);

        file_put_contents(
            self::path($this->dir),
            json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . PHP_EOL,
        );
    }

    public function jar(): string
    {
        return "selenium-server-{$this->seleniumVersion}.jar";
    }

    public function chromeDir(): string
    {
        return "{$this->dir}/chrome-{$this->chromeVersion}";
    }

    /** @return array<string, int> node name => port */
    public function nodePorts(): array
    {
        $ports = [];
        for ($i = 1; $i <= $this->nodes; $i++) {
            $ports["node-$i"] = $this->port + $i - 1;
        }

        return $ports;
    }

    public function nodeUrl(string $node): string
    {
        return sprintf('http://%s:%d', $this->nodeHost, $this->nodePorts()[$node]);
    }

    public function network(): GridNetwork
    {
        return new GridNetwork($this->eventsHost, $this->nodeHost);
    }

    /** @return array<string, mixed> */
    public function stereotype(): array
    {
        return [
            'browserName' => 'chrome',
            'browserVersion' => (string) $this->milestone,
            'platformName' => match (PHP_OS_FAMILY) { 'Darwin' => 'mac', 'Windows' => 'windows', default => 'linux' },
            'goog:chromeOptions' => ['binary' => $this->binary],
        ];
    }

    /** Resolves a --dir option against the current directory */
    public static function resolveDir(string $dir): string
    {
        return str_starts_with($dir, '/') || preg_match('/^[A-Za-z]:[\\\\\/]/', $dir) ? rtrim($dir, '/') : getcwd() . '/' . rtrim($dir, '/');
    }
}
