<?php declare(strict_types=1);

namespace Silent\Core\Cdp;

use Silent\Core\Command\CDP\CDPCommandInterface;
use Symfony\Component\Serializer\Normalizer\AbstractObjectNormalizer;
use Symfony\Component\Serializer\Serializer;

/**
 * A DevTools protocol connection over WebSocket: the se:cdp endpoint of a grid session (browser level).
 *
 *   call()    sends a command and waits for its result; events met meanwhile are queued
 *   send()    sends a command without waiting
 *   on()      listens to an event, of every session or of one (flat sessions)
 *   poll()    reads what arrived within a timeout and dispatches the events
 *   listen()  keeps dispatching for a while, or until a condition holds
 *   attach()  attaches to a target (a tab, an iframe) and returns its CdpSession
 *
 * State the browser keeps per DevTools session (scripts for new documents, emulation overrides, bindings)
 * lasts while the connection is open, so keep the object for as long as it is needed.
 *
 * Reading uses stream_select, so a loop can wait for events and still check its own conditions.
 */
final class CdpConnection
{
    /** @var resource|null */
    private $stream;
    private int $id = 0;
    private string $buffer = '';
    /** the other side closed: the messages read before are delivered first */
    private bool $closing = false;
    /** @var list<array<string, mixed>> events read while call() waited */
    private array $queue = [];
    /** @var array<string, array<int, array{0: ?string, 1: callable}>> method => [listener id => [session, listener]] */
    private array $listeners = [];
    private int $listenerId = 0;
    /** @var array<string, CdpSession> */
    private array $sessions = [];

    private function __construct($stream, private readonly ?Serializer $serializer)
    {
        $this->stream = $stream;
    }

    public static function connect(string $url, ?Serializer $serializer = null, float $timeout = 10.0): self
    {
        $parts = parse_url($url);
        if (!isset($parts['host']) || !in_array($parts['scheme'] ?? '', ['ws', 'wss'], true)) {
            throw new \InvalidArgumentException("Not a WebSocket URL: $url");
        }

        $secure = $parts['scheme'] === 'wss';
        $port = $parts['port'] ?? ($secure ? 443 : 80);
        $stream = @stream_socket_client(sprintf('%s://%s:%d', $secure ? 'tls' : 'tcp', $parts['host'], $port), $errno, $error, $timeout);
        if ($stream === false) {
            throw new CdpException("Cannot connect to $url: $error");
        }

        $path = ($parts['path'] ?? '/') . (isset($parts['query']) ? '?' . $parts['query'] : '');
        $key = base64_encode(random_bytes(16));
        fwrite($stream, "GET $path HTTP/1.1\r\nHost: {$parts['host']}:$port\r\nUpgrade: websocket\r\nConnection: Upgrade\r\n"
            . "Sec-WebSocket-Key: $key\r\nSec-WebSocket-Version: 13\r\n\r\n");

        stream_set_timeout($stream, (int) ceil($timeout));
        $head = '';
        while (!str_contains($head, "\r\n\r\n")) {
            $line = fgets($stream);
            if ($line === false) {
                throw new CdpException("No WebSocket handshake from $url");
            }
            $head .= $line;
        }
        if (!preg_match('#^HTTP/1\.1 101#', $head)) {
            throw new CdpException("WebSocket handshake refused by $url: " . strtok($head, "\r\n"));
        }
        stream_set_blocking($stream, false);

        return new self($stream, $serializer);
    }

    /**
     * Attaches to a target (Target.attachToTarget, flat) and returns its session.
     * A WebDriver window handle is the target id of its tab.
     */
    public function attach(string $targetId): CdpSession
    {
        $result = $this->call('Target.attachToTarget', ['targetId' => $targetId, 'flatten' => true]);

        return $this->session((string) $result['sessionId'], $targetId);
    }

    /** The session object of an id met in an event (Target.attachedToTarget) */
    public function session(string $sessionId, ?string $targetId = null): CdpSession
    {
        return $this->sessions[$sessionId] ??= new CdpSession($this, $sessionId, $targetId);
    }

    /**
     * Sends a command and waits for its result.
     *
     * @param CDPCommandInterface|string $command a command object or a method name with $params
     * @param array<string, mixed> $params
     */
    public function call(CDPCommandInterface|string $command, array $params = [], ?string $sessionId = null, float $timeout = 30.0): mixed
    {
        [$method, $params] = $this->resolve($command, $params);
        $id = $this->send($method, $params, $sessionId);
        $deadline = microtime(true) + $timeout;

        while (microtime(true) < $deadline) {
            $answer = null;
            // events are queued for poll(), those read together with the answer too
            foreach ($this->read(max(0.0, $deadline - microtime(true))) as $message) {
                if (($message['id'] ?? null) === $id) {
                    $answer = $message;
                } elseif (isset($message['method'])) {
                    $this->queue[] = $message;
                }
            }

            if ($answer !== null) {
                if (isset($answer['error'])) {
                    throw new CdpException(sprintf('%s: %s', $method, $answer['error']['message'] ?? json_encode($answer['error'])));
                }

                return $this->result($command, $answer['result'] ?? []);
            }
        }

        throw new CdpException("$method: no answer within {$timeout}s");
    }

    /**
     * Sends a command without waiting; its answer is dropped by poll().
     *
     * @param array<string, mixed> $params
     */
    public function send(CDPCommandInterface|string $command, array $params = [], ?string $sessionId = null): int
    {
        [$method, $params] = $this->resolve($command, $params);
        $message = ['id' => ++$this->id, 'method' => $method, 'params' => (object) $params];
        if ($sessionId !== null) {
            $message['sessionId'] = $sessionId;
        }
        $this->writeFrame((string) json_encode($message, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

        return $this->id;
    }

    /**
     * Calls $listener(array $params, ?string $sessionId) for every $event ("Domain.event").
     * With $sessionId only the events of that session. Returns an id for off().
     */
    public function on(string $event, callable $listener, ?string $sessionId = null): int
    {
        $this->listeners[$event][++$this->listenerId] = [$sessionId, $listener];

        return $this->listenerId;
    }

    public function off(int $listenerId): void
    {
        foreach ($this->listeners as $event => $listeners) {
            unset($this->listeners[$event][$listenerId]);
        }
    }

    /** Reads what arrives within $timeout seconds and dispatches the events; returns how many */
    public function poll(float $timeout = 0.0): int
    {
        // queued events first: the next poll() reads the rest
        $messages = $this->queue !== [] ? $this->queue : $this->read($timeout);
        $this->queue = [];

        $dispatched = 0;
        foreach ($messages as $message) {
            if (!isset($message['method'])) {
                continue; // the answer of send()
            }
            $session = $message['sessionId'] ?? null;
            if ($message['method'] === 'Target.detachedFromTarget' && isset($this->sessions[$message['params']['sessionId'] ?? ''])) {
                $this->sessions[$message['params']['sessionId']]->markDetached();
            }
            foreach ($this->listeners[$message['method']] ?? [] as [$only, $listener]) {
                if ($only === null || $only === $session) {
                    $listener($message['params'] ?? [], $session);
                }
            }
            $dispatched++;
        }

        return $dispatched;
    }

    /**
     * Dispatches events for $seconds (null: no limit) or until $until() returns true.
     * Returns false when the connection was closed meanwhile.
     */
    public function listen(?float $seconds = null, ?callable $until = null, float $tick = 0.1): bool
    {
        $deadline = $seconds !== null ? microtime(true) + $seconds : null;

        try {
            while (($deadline === null || microtime(true) < $deadline) && ($until === null || !$until())) {
                $this->poll($deadline === null ? $tick : min($tick, max(0.0, $deadline - microtime(true))));
            }
        } catch (CdpClosedException) {
            return false;
        }

        return true;
    }

    public function isOpen(): bool
    {
        return is_resource($this->stream) && !$this->closing;
    }

    public function close(): void
    {
        if (is_resource($this->stream)) {
            try {
                $this->writeFrame(pack('n', 1000), 0x8);
            } catch (CdpException) {
                // already closed by the other side
            }
            fclose($this->stream);
        }
        $this->stream = null;
    }

    private function drop(): void
    {
        if (is_resource($this->stream)) {
            fclose($this->stream);
        }
        $this->stream = null;
    }

    public function __destruct()
    {
        $this->close();
    }

    /**
     * @param array<string, mixed> $params
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function resolve(CDPCommandInterface|string $command, array $params): array
    {
        if (is_string($command)) {
            return [$command, $params];
        }

        $normalized = $this->serializer !== null
            ? (array) $this->serializer->normalize($command, 'json', [AbstractObjectNormalizer::SKIP_NULL_VALUES => true])
            : array_filter(get_object_vars($command), static fn (mixed $v): bool => $v !== null);

        return [$command->command(), (array) $command->transformParams($normalized)];
    }

    private function result(CDPCommandInterface|string $command, array $result): mixed
    {
        if (is_string($command)) {
            return $result;
        }

        $result = $command->transformResult($result);
        if ($command->result() === null || $this->serializer === null) {
            return $result;
        }

        return $this->serializer->denormalize($result, $command->result());
    }

    /** @return list<array<string, mixed>> */
    private function read(float $timeout): array
    {
        if (!is_resource($this->stream)) {
            throw new CdpClosedException('The CDP connection is closed');
        }

        if ($this->closing) {
            $this->drop();
            throw new CdpClosedException('The CDP connection was closed');
        }

        $eof = false;
        $read = [$this->stream];
        $write = $except = null;
        $seconds = (int) $timeout;
        if (@stream_select($read, $write, $except, $seconds, (int) (($timeout - $seconds) * 1_000_000)) > 0) {
            while (($chunk = fread($this->stream, 1 << 20)) !== false && $chunk !== '') {
                $this->buffer .= $chunk;
            }
            $eof = feof($this->stream);
        }

        // what arrived before the close is still delivered; the close is reported by the next read
        $messages = [];
        while (($frame = $this->nextFrame()) !== null) {
            [$opcode, $payload] = $frame;
            if ($opcode === 0x8) {
                $this->closing = true;
                break;
            }
            if ($opcode === 0x9) {
                $this->writeFrame($payload, 0xA); // ping -> pong
                continue;
            }
            if ($opcode === 0x1 && is_array($message = json_decode($payload, true))) {
                $messages[] = $message;
            }
        }

        $this->closing = $this->closing || $eof;
        if ($this->closing && $messages === []) {
            $this->drop();
            throw new CdpClosedException('The CDP connection was closed');
        }

        return $messages;
    }

    /** @return array{0: int, 1: string}|null a complete message (fragments joined), null while bytes are missing */
    private function nextFrame(): ?array
    {
        $offset = 0;
        $opcode = null;
        $payload = '';

        while (true) {
            if (strlen($this->buffer) < $offset + 2) {
                return null;
            }
            $b0 = ord($this->buffer[$offset]);
            $b1 = ord($this->buffer[$offset + 1]);
            $length = $b1 & 0x7F;
            $header = 2;
            if ($length === 126) {
                if (strlen($this->buffer) < $offset + 4) {
                    return null;
                }
                $length = unpack('n', substr($this->buffer, $offset + 2, 2))[1];
                $header = 4;
            } elseif ($length === 127) {
                if (strlen($this->buffer) < $offset + 10) {
                    return null;
                }
                $length = unpack('J', substr($this->buffer, $offset + 2, 8))[1];
                $header = 10;
            }
            $maskLength = ($b1 & 0x80) !== 0 ? 4 : 0;
            if (strlen($this->buffer) < $offset + $header + $maskLength + $length) {
                return null;
            }

            $data = substr($this->buffer, $offset + $header + $maskLength, $length);
            if ($maskLength > 0) {
                $mask = substr($this->buffer, $offset + $header, 4);
                $data = substr($data ^ str_repeat($mask, intdiv($length, 4) + 1), 0, $length);
            }
            $offset += $header + $maskLength + $length;
            $opcode ??= $b0 & 0x0F;
            $payload .= $data;

            if (($b0 & 0x80) !== 0) {
                $this->buffer = substr($this->buffer, $offset);

                return [$opcode, $payload];
            }
        }
    }

    private function writeFrame(string $payload, int $opcode = 0x1): void
    {
        if (!is_resource($this->stream)) {
            throw new CdpClosedException('The CDP connection is closed');
        }

        $length = strlen($payload);
        $header = chr(0x80 | $opcode) . match (true) {
            $length < 126 => chr(0x80 | $length),
            $length < 65536 => chr(0x80 | 126) . pack('n', $length),
            default => chr(0x80 | 127) . pack('J', $length),
        };
        // client frames are masked (RFC 6455)
        $mask = random_bytes(4);
        $frame = $header . $mask . substr($payload ^ str_repeat($mask, intdiv($length, 4) + 1), 0, $length);

        stream_set_blocking($this->stream, true);
        try {
            for ($written = 0; $written < strlen($frame); $written += $n) {
                $n = @fwrite($this->stream, substr($frame, $written));
                if ($n === false || $n === 0) {
                    throw new CdpClosedException('Cannot write to the CDP connection');
                }
            }
        } finally {
            stream_set_blocking($this->stream, false);
        }
    }
}
