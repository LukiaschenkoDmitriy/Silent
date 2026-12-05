<?php declare(strict_types=1);

namespace Silent\Core\Cdp;

use Silent\Core\Command\CDP\CDPCommandInterface;

/**
 * A flat DevTools session of one target (a tab, an iframe, a worker) on a CdpConnection.
 *
 *   $tab = $webdriver->devtools();
 *   $tab->call(new RuntimeEnableCDP());
 *   $tab->on('Runtime.bindingCalled', fn (array $params) => ...);
 *   $tab->listen(10);
 */
final class CdpSession
{
    private bool $attached = true;

    public function __construct(
        private readonly CdpConnection $connection,
        public readonly string $sessionId,
        public readonly ?string $targetId = null,
    ) {}

    /** @param array<string, mixed> $params */
    public function call(CDPCommandInterface|string $command, array $params = [], float $timeout = 30.0): mixed
    {
        return $this->connection->call($command, $params, $this->sessionId, $timeout);
    }

    /** @param array<string, mixed> $params */
    public function send(CDPCommandInterface|string $command, array $params = []): int
    {
        return $this->connection->send($command, $params, $this->sessionId);
    }

    /** $listener(array $params, ?string $sessionId) for the events of this session */
    public function on(string $event, callable $listener): int
    {
        return $this->connection->on($event, $listener, $this->sessionId);
    }

    public function off(int $listenerId): void
    {
        $this->connection->off($listenerId);
    }

    public function listen(?float $seconds = null, ?callable $until = null): bool
    {
        return $this->connection->listen($seconds, $until);
    }

    /** False once detached, or when the target went away (Target.detachedFromTarget) or the connection closed */
    public function isAttached(): bool
    {
        return $this->attached && $this->connection->isOpen();
    }

    /** @internal called by CdpConnection */
    public function markDetached(): void
    {
        $this->attached = false;
    }

    public function connection(): CdpConnection
    {
        return $this->connection;
    }

    /** Detaches from the target; what the session set up (scripts, overrides) goes away with it */
    public function detach(): void
    {
        if (!$this->isAttached()) {
            return;
        }
        try {
            $this->connection->call('Target.detachFromTarget', ['sessionId' => $this->sessionId], null, 5.0);
        } catch (CdpException) {
            // the target is gone already
        }
        $this->attached = false;
    }
}
