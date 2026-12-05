<?php declare(strict_types=1);

namespace Silent\Console\Node;

use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Starts and stops the node processes of a manifest and reads their state in the hub.
 * Pid files: <dir>/run/<node>.pid, logs: <dir>/logs/<node>.log (the same as start.sh/stop.sh use).
 */
final class NodeProcesses
{
    public function __construct(private readonly HttpClientInterface $http) {}

    public function pid(NodeManifest $manifest, string $node): ?int
    {
        $file = $this->pidFile($manifest, $node);
        $pid = is_file($file) ? (int) file_get_contents($file) : 0;

        return $pid > 0 && $this->isAlive($pid) ? $pid : null;
    }

    public function start(NodeManifest $manifest, string $node): int
    {
        self::assertPosix();
        if (($pid = $this->pid($manifest, $node)) !== null) {
            return $pid;
        }

        $port = $manifest->nodePorts()[$node];
        if ($this->isPortInUse($manifest->nodeHost, $port)) {
            throw new \RuntimeException(sprintf(
                '%s: port %d on %s is used by another process (another node install?). Stop it or change the port with node:install --port.',
                $node,
                $port,
                $manifest->nodeHost,
            ));
        }

        @mkdir($manifest->dir . '/logs', 0755, true);
        @mkdir($manifest->dir . '/run', 0755, true);

        $env = $manifest->display !== null ? 'DISPLAY=' . escapeshellarg(getenv('SILENT_NODE_DISPLAY') ?: $manifest->display) . ' ' : '';
        $command = sprintf(
            'cd %s && %snohup java -jar %s node --config %s > %s 2>&1 < /dev/null & echo $!',
            escapeshellarg($manifest->dir),
            $env,
            escapeshellarg($manifest->jar()),
            escapeshellarg("nodes/$node.toml"),
            escapeshellarg("logs/$node.log"),
        );
        $pid = (int) trim((string) shell_exec($command));
        if ($pid <= 0) {
            throw new \RuntimeException("Cannot start $node");
        }
        file_put_contents($this->pidFile($manifest, $node), (string) $pid);

        return $pid;
    }

    /** @return bool whether a running node was stopped */
    public function stop(NodeManifest $manifest, string $node, int $timeoutSec = 10): bool
    {
        self::assertPosix();
        $pid = $this->pid($manifest, $node);
        @unlink($this->pidFile($manifest, $node));
        if ($pid === null) {
            return false;
        }

        posix_kill($pid, SIGTERM);
        $deadline = microtime(true) + $timeoutSec;
        while ($this->isAlive($pid) && microtime(true) < $deadline) {
            usleep(200_000);
        }
        if ($this->isAlive($pid)) {
            posix_kill($pid, SIGKILL);
        }

        return true;
    }

    /**
     * State of the manifest nodes in the hub, by node name.
     *
     * @return array<string, array{availability: string, used: int, slots: int}>|null null when the hub is unreachable
     */
    public function hubState(NodeManifest $manifest): ?array
    {
        try {
            $status = $this->http->request('GET', rtrim($manifest->hub, '/') . '/status', ['timeout' => 3])->toArray();
        } catch (\Throwable) {
            return null;
        }

        $byUrl = [];
        foreach ($status['value']['nodes'] ?? [] as $node) {
            $slots = $node['slots'] ?? [];
            $byUrl[rtrim($node['uri'] ?? '', '/')] = [
                'availability' => (string) ($node['availability'] ?? '?'),
                'used' => count(array_filter($slots, static fn (array $slot): bool => !empty($slot['session']))),
                'slots' => count($slots),
            ];
        }

        $state = [];
        foreach (array_keys($manifest->nodePorts()) as $node) {
            if (isset($byUrl[$manifest->nodeUrl($node)])) {
                $state[$node] = $byUrl[$manifest->nodeUrl($node)];
            }
        }

        return $state;
    }

    /**
     * Waits until the nodes are registered in the hub.
     *
     * @param list<string> $nodes
     * @return list<string> nodes that did not register in time
     */
    public function waitForRegistration(NodeManifest $manifest, array $nodes, int $timeoutSec): array
    {
        $deadline = microtime(true) + $timeoutSec;
        do {
            $state = $this->hubState($manifest) ?? [];
            // a node only counts while its own process lives: another process may hold the same address
            $missing = array_values(array_filter(
                $nodes,
                fn (string $n): bool => ($state[$n]['availability'] ?? '') !== 'UP' || $this->pid($manifest, $n) === null,
            ));
            if (array_filter($missing, fn (string $n): bool => $this->pid($manifest, $n) === null) === $missing && $missing !== []) {
                return $missing; // every missing node has exited, no point in waiting
            }
            if ($missing === []) {
                return [];
            }
            usleep(500_000);
        } while (microtime(true) < $deadline);

        return $missing;
    }

    public function logTail(NodeManifest $manifest, string $node, int $lines = 5): string
    {
        $file = $manifest->dir . "/logs/$node.log";
        if (!is_file($file)) {
            return '';
        }

        return implode("\n", array_slice(file($file, FILE_IGNORE_NEW_LINES) ?: [], -$lines));
    }

    public function isPortInUse(string $host, int $port): bool
    {
        $socket = @fsockopen($host, $port, $errno, $error, 0.5);
        if ($socket === false) {
            return false;
        }
        fclose($socket);

        return true;
    }

    private function isAlive(int $pid): bool
    {
        return function_exists('posix_kill') ? posix_kill($pid, 0) : false;
    }

    private function pidFile(NodeManifest $manifest, string $node): string
    {
        return $manifest->dir . "/run/$node.pid";
    }

    private static function assertPosix(): void
    {
        if (PHP_OS_FAMILY === 'Windows' || !function_exists('posix_kill')) {
            throw new \RuntimeException('Starting and stopping nodes needs a POSIX system with the posix extension');
        }
    }
}
