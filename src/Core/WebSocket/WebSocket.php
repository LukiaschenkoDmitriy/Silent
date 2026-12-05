<?php declare(strict_types=1);

namespace Silent\Core\WebSocket;

use Silent\Core\Cdp\CdpConnection;
use Silent\Core\Command\CDP\CDPCommandInterface;
use Symfony\Component\Serializer\Serializer;

/**
 * Browser-level CDP commands over the se:cdp WebSocket of a session (WebDriver::executeWS()).
 *
 * The connection opens on first use and stays open with this object: state the browser keeps per
 * DevTools session (a mock camera, overrides) lasts as long as it. For events and tab-level sessions
 * use connection() or WebDriver::devtools().
 */
class WebSocket implements WebSocketInterface {
    private ?CdpConnection $connection = null;

    public function __construct(
        private string $wsUrl,
        private Serializer $serializer,
    ) {}

    public function execute(CDPCommandInterface $command, bool $withoutResult = false): mixed
    {
        if ($withoutResult) {
            $this->connection()->send($command);
            return null;
        }

        return $this->connection()->call($command);
    }

    public function connection(): CdpConnection
    {
        if ($this->connection === null || !$this->connection->isOpen()) {
            $this->connection = CdpConnection::connect($this->wsUrl, $this->serializer);
        }

        return $this->connection;
    }

    public function close(): void
    {
        $this->connection?->close();
        $this->connection = null;
    }
}
