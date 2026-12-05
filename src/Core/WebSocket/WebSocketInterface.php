<?php declare(strict_types=1);

namespace Silent\Core\WebSocket;

use Silent\Core\Cdp\CdpConnection;
use Silent\Core\CDPExecutor\CDPExecutorInterface;

interface WebSocketInterface extends CDPExecutorInterface {
    /** The browser-level DevTools connection, opened on first use */
    public function connection(): CdpConnection;
    public function close(): void;
}
