<?php declare(strict_types=1);

namespace Silent\Core\WebSocket;

use Silent\Core\Cdp\CdpSession;
use Silent\Core\Command\CDP\CDPCommandInterface;

interface WebSocketProviderInterface {
    /** Runs a browser-level CDP command over the WebSocket and returns its result */
    public function executeWS(CDPCommandInterface $command): mixed;

    /** DevTools session of the current window (tab), on the WebSocket of the session */
    public function devtools(): CdpSession;
}
