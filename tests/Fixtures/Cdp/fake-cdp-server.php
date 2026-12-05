<?php declare(strict_types=1);

/**
 * A scripted DevTools endpoint for CdpConnectionTest: one WebSocket client, then it exits.
 * Prints "PORT <n>" once it listens. Paths: /refuse answers the handshake with 403.
 *
 * Methods it answers:
 *   Test.echo          result: {method, params, sessionId}
 *   Test.fail          error {code, message: "boom"}
 *   Test.eventsFirst   params.events (list of {method, params, sessionId?}) are sent, then the result {}
 *   Test.emitAfter     result {} first, then params.events
 *   Test.silent        no answer
 *   Test.big           result {data: str_repeat('x', params.size)}
 *   Test.fragmented    result {data: params.text}, sent in 3 frames
 *   Test.ping          a ping with params.payload; result {pong: payload of the pong} once it arrives
 *   Test.close         params.events, a close frame, then exit
 *   Test.drop          params.events, then drops the TCP connection
 *   Target.attachToTarget    result {sessionId: "S-" + targetId}
 *   Target.detachFromTarget  result {}, then Target.detachedFromTarget for it
 * Client frames that are not masked end the server with exit code 3.
 */

$server = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
if ($server === false) {
    fwrite(STDERR, "listen: $error\n");
    exit(1);
}
$port = (int) substr(strrchr(stream_socket_get_name($server, false), ':'), 1);
fwrite(STDOUT, "PORT $port\n");
fflush(STDOUT);

$client = @stream_socket_accept($server, 20);
if ($client === false) {
    exit(2);
}

$head = '';
while (!str_contains($head, "\r\n\r\n") && ($line = fgets($client)) !== false) {
    $head .= $line;
}
preg_match('#^GET (\S+)#', $head, $m);
if (($m[1] ?? '') === '/refuse') {
    fwrite($client, "HTTP/1.1 403 Forbidden\r\nContent-Length: 0\r\n\r\n");
    exit(0);
}
preg_match('/Sec-WebSocket-Key: (\S+)/i', $head, $k);
$accept = base64_encode(sha1(($k[1] ?? '') . '258EAFA5-E914-47DA-95CA-C5AB0DC85B11', true));
fwrite($client, "HTTP/1.1 101 Switching Protocols\r\nUpgrade: websocket\r\nConnection: Upgrade\r\nSec-WebSocket-Accept: $accept\r\n\r\n");

$frame = static function (string $payload, int $opcode = 0x1, bool $fin = true): string {
    $length = strlen($payload);
    $header = chr(($fin ? 0x80 : 0) | $opcode) . match (true) {
        $length < 126 => chr($length),
        $length < 65536 => chr(126) . pack('n', $length),
        default => chr(127) . pack('J', $length),
    };

    return $header . $payload;
};
$send = static function (array $message) use ($client, $frame): void {
    fwrite($client, $frame(json_encode($message, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)));
};
$readExact = static function (int $n) use ($client): string {
    $data = '';
    while (strlen($data) < $n) {
        $chunk = fread($client, $n - strlen($data));
        if ($chunk === false || ($chunk === '' && feof($client))) {
            exit(0);
        }
        $data .= $chunk;
    }

    return $data;
};
$readFrame = static function () use ($readExact): array {
    [$b0, $b1] = array_values(unpack('C2', $readExact(2)));
    if (($b1 & 0x80) === 0) {
        fwrite(STDERR, "unmasked client frame\n");
        exit(3);
    }
    $length = $b1 & 0x7F;
    if ($length === 126) {
        $length = unpack('n', $readExact(2))[1];
    } elseif ($length === 127) {
        $length = unpack('J', $readExact(8))[1];
    }
    $mask = $readExact(4);
    $data = $readExact($length);

    return [$b0 & 0x0F, substr($data ^ str_repeat($mask, intdiv($length, 4) + 1), 0, $length)];
};

while (true) {
    [$opcode, $payload] = $readFrame();
    if ($opcode === 0x8) {
        fwrite($client, $frame($payload, 0x8));
        exit(0);
    }
    if ($opcode !== 0x1) {
        continue;
    }

    $message = json_decode($payload, true);
    $id = $message['id'];
    $params = $message['params'] ?? [];
    $session = $message['sessionId'] ?? null;
    $answer = static fn (array $result) => $send(['id' => $id, 'result' => (object) $result] + ($session !== null ? ['sessionId' => $session] : []));
    $events = static function () use ($params, $send): void {
        foreach ($params['events'] ?? [] as $event) {
            $send(array_filter(['method' => $event['method'], 'params' => (object) ($event['params'] ?? []), 'sessionId' => $event['sessionId'] ?? null], static fn ($v) => $v !== null));
        }
    };

    switch ($message['method']) {
        case 'Test.echo':
            $answer(['method' => $message['method'], 'params' => $params, 'sessionId' => $session]);
            break;
        case 'Test.fail':
            $send(['id' => $id, 'error' => ['code' => -32000, 'message' => 'boom']]);
            break;
        case 'Test.eventsFirst':
            $events();
            $answer([]);
            break;
        case 'Test.emitAfter':
            $answer([]);
            $events();
            break;
        case 'Test.silent':
            break;
        case 'Test.big':
            $answer(['data' => str_repeat('x', (int) $params['size'])]);
            break;
        case 'Test.fragmented':
            $json = json_encode(['id' => $id, 'result' => ['data' => $params['text']]]);
            $third = intdiv(strlen($json), 3);
            fwrite($client, $frame(substr($json, 0, $third), 0x1, false));
            fwrite($client, $frame(substr($json, $third, $third), 0x0, false));
            fwrite($client, $frame(substr($json, 2 * $third), 0x0, true));
            break;
        case 'Test.ping':
            fwrite($client, $frame((string) $params['payload'], 0x9));
            do {
                [$op, $pong] = $readFrame();
            } while ($op !== 0xA);
            $answer(['pong' => $pong]);
            break;
        case 'Test.close':
            $events();
            fwrite($client, $frame(pack('n', 1000), 0x8));
            usleep(200_000);
            exit(0);
        case 'Test.drop':
            $events();
            fclose($client);
            exit(0);
        case 'Browser.getVersion':
            $answer(['protocolVersion' => '1.3', 'product' => 'Chrome/156.0.0.0', 'revision' => '@abc', 'userAgent' => 'UA', 'jsVersion' => '15.6']);
            break;
        case 'Target.attachToTarget':
            $answer(['sessionId' => 'S-' . $params['targetId']]);
            break;
        case 'Target.detachFromTarget':
            $answer([]);
            $send(['method' => 'Target.detachedFromTarget', 'params' => ['sessionId' => $params['sessionId']]]);
            break;
        default:
            $send(['id' => $id, 'error' => ['code' => -32601, 'message' => "'{$message['method']}' wasn't found"]]);
    }
}
