<?php declare(strict_types=1);

namespace Silent\Console\Node;

/**
 * Where a host node meets the hub.
 *
 * A node needs two addresses: the hub's event bus (ports 4442/4443) to register, and its own address that
 * the hub can call back.
 *   - hub on this machine, or in docker with network_mode: host: both are 127.0.0.1
 *   - hub in a docker bridge network with only 4444 published: the node talks to the container IP and
 *     announces the gateway of the container network (an interface of the host)
 *   - hub on another machine: its host, and the local address that reaches it
 */
final class GridNetwork
{
    public function __construct(
        public readonly string $eventsHost,
        public readonly string $nodeHost,
        public readonly ?string $container = null,
    ) {}

    public static function detect(string $hubUrl): self
    {
        $port = parse_url($hubUrl, PHP_URL_PORT) ?: 4444;
        $docker = self::dockerHub((int) $port);
        if ($docker !== null) {
            return $docker;
        }

        // The hub runs on this machine (or in docker with network_mode: host), or on another one
        $host = (string) (parse_url($hubUrl, PHP_URL_HOST) ?: '127.0.0.1');
        $local = in_array($host, ['localhost', '127.0.0.1', '::1', '[::1]'], true);

        return $local ? new self('127.0.0.1', '127.0.0.1') : new self($host, self::outboundAddress($host) ?? '127.0.0.1');
    }

    /** The container that publishes the hub port, with its IP and the gateway of its network */
    private static function dockerHub(int $port): ?self
    {
        $ids = self::exec(['docker', 'ps', '--filter', "publish=$port", '--format', '{{.Names}}']);
        $name = $ids === null ? '' : trim(explode("\n", $ids)[0]);
        if ($name === '') {
            return null;
        }

        $networks = self::exec([
            'docker', 'inspect', '--format',
            '{{range .NetworkSettings.Networks}}{{.IPAddress}} {{.Gateway}}{{"\n"}}{{end}}', $name,
        ]);
        foreach (explode("\n", (string) $networks) as $line) {
            [$ip, $gateway] = array_pad(preg_split('/\s+/', trim($line)) ?: [], 2, '');
            if ($ip !== '' && $gateway !== '') {
                return new self($ip, $gateway, $name);
            }
        }

        return null;
    }

    /** Local address used to reach $host: the address a remote hub can call the nodes back at */
    private static function outboundAddress(string $host): ?string
    {
        $socket = @stream_socket_client("udp://$host:4442", $errno, $error, 1);
        if ($socket === false) {
            return null;
        }
        $name = stream_socket_get_name($socket, false);
        fclose($socket);

        return $name !== false ? preg_replace('/:\d+$/', '', $name) : null;
    }

    /** @param list<string> $command */
    private static function exec(array $command): ?string
    {
        $process = @proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($process)) {
            return null;
        }
        $output = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return proc_close($process) === 0 ? (string) $output : null;
    }
}
