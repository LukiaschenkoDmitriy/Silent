<?php declare(strict_types=1);

namespace Tests\Cdp;

/** Runs tests/Fixtures/Cdp/fake-cdp-server.php in a child process */
final class FakeCdpServer
{
    /** @var resource */
    private $process;
    /** @var array<int, resource> */
    private array $pipes = [];
    public readonly int $port;

    public function __construct()
    {
        $this->process = proc_open(
            [PHP_BINARY, __DIR__ . '/../Fixtures/Cdp/fake-cdp-server.php'],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $this->pipes,
        );
        $line = (string) fgets($this->pipes[1]);
        if (!preg_match('/^PORT (\d+)/', $line, $m)) {
            throw new \RuntimeException('The fake CDP server did not start: ' . $line . stream_get_contents($this->pipes[2]));
        }
        $this->port = (int) $m[1];
    }

    public function url(string $path = '/devtools/browser/fake'): string
    {
        return "ws://127.0.0.1:{$this->port}$path";
    }

    /** Waits for the server to exit; its exit code (3: the client sent an unmasked frame) */
    public function wait(float $timeout = 5.0): ?int
    {
        $deadline = microtime(true) + $timeout;
        while (microtime(true) < $deadline) {
            $status = proc_get_status($this->process);
            if (!$status['running']) {
                return $status['exitcode'];
            }
            usleep(10_000);
        }

        return null;
    }

    public function stop(): void
    {
        if (proc_get_status($this->process)['running']) {
            proc_terminate($this->process);
        }
        foreach ($this->pipes as $pipe) {
            fclose($pipe);
        }
        proc_close($this->process);
    }
}
