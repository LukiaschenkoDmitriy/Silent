<?php declare(strict_types=1);

namespace Silent\Core\WebDriver\Connection;

use Silent\Core\Cdp\CdpSession;
use Silent\Core\CDPExecutor\CDPExecutor;
use Silent\Core\CDPExecutor\CDPExecutorInterface;
use Silent\Core\Command\CDP\CDPCommandInterface;
use Silent\Core\Command\W3C\Session\DeleteSessionCommand;
use Silent\Core\Command\W3C\Session\NewSessionCommand;
use Silent\Core\Command\W3C\StatusCommand;
use Silent\Core\Command\W3C\W3CCommandInterface;
use Silent\Core\Command\W3C\W3CSessionCommand;
use Silent\Core\Command\W3C\Window\GetCurrentWindowCommand;
use Silent\Core\DTO\Capabilities\Capabilities;
use Silent\Core\DTO\Session\Session;
use Silent\Core\DTO\Status\Status;
use Silent\Core\HttpExecutor\HttpExecutor;
use Silent\Core\HttpExecutor\HttpExecutorInterface;
use Silent\Core\WebDriver\WebDriverConnectionInterface;
use Silent\Core\WebSocket\WebSocket;
use Silent\Core\WebSocket\WebSocketInterface;

/**
 * What every connection does the same way: the channels to its session (W3C over HTTP, CDP through
 * chromedriver, CDP over the se:cdp WebSocket), creating and closing sessions on the grid, reading the
 * grid. A concrete connection says where sessions are recorded: record(), forget(), sessions(), owners.
 */
abstract class AbstractWebDriverConnection implements WebDriverConnectionInterface
{
    protected readonly string $hub;
    protected HttpExecutorInterface $executor;
    protected ?Session $session = null;
    protected ?Capabilities $capabilities = null;
    private ?CDPExecutorInterface $cdpExecutor = null;
    private ?WebSocketInterface $ws = null;
    /** @var array<string, CdpSession> DevTools sessions by window handle */
    private array $devtools = [];

    public function __construct(string $hub, ?HttpExecutorInterface $executor = null)
    {
        $this->hub = rtrim($hub, '/');
        $this->executor = $executor ?? new HttpExecutor($this->hub);
    }

    /** Records a session open() created (owner none yet) */
    abstract protected function record(Session $session): void;

    /** Forgets a closed session */
    abstract protected function forget(string $sessionId): void;

    public function hub(): string
    {
        return $this->hub;
    }

    public function getExecutor(): HttpExecutorInterface
    {
        return $this->executor;
    }

    public function hasSession(): bool
    {
        return $this->session !== null;
    }

    public function getSession(): Session
    {
        return $this->session ?? throw new \LogicException('The connection has no session: open() one or take one withSession()');
    }

    public function getCapabilities(): ?Capabilities
    {
        return $this->capabilities;
    }

    public function withSession(Session $session): static
    {
        $connection = clone $this;
        $connection->session = $session;
        $connection->capabilities = null;

        return $connection;
    }

    public function __clone()
    {
        // channels belong to one session: a clone opens its own
        $this->cdpExecutor = null;
        $this->ws = null;
        $this->devtools = [];
    }

    public function open(Capabilities $capabilities): Session
    {
        $this->resetChannels();
        $this->capabilities = $capabilities;
        $this->session = $this->executor->execute(new NewSessionCommand($capabilities));

        try {
            $this->record($this->session);
        } catch (\Throwable $e) {
            // unrecorded, nobody would ever close it
            try {
                $this->executor->execute(new DeleteSessionCommand((string) $this->session->sessionId));
            } catch (\Throwable) {
            }
            $this->session = null;
            throw $e;
        }

        return $this->session;
    }

    public function close(): void
    {
        $id = (string) $this->getSession()->sessionId;
        $this->resetChannels();
        $this->closeById($id);
    }

    public function closeById(string $sessionId): void
    {
        try {
            $this->executor->execute(new DeleteSessionCommand($sessionId));
        } catch (\Throwable $e) {
            // already gone from the grid: only the record is left
            if ($this->openOnGrid($sessionId)) {
                throw $e;
            }
        }
        $this->forget($sessionId);
    }

    public function find(string $idOrPrefix): ?SessionInfo
    {
        $matches = [];
        foreach ($this->sessions() as $info) {
            if ($info->id() === $idOrPrefix) {
                return $info;
            }
            if ($idOrPrefix !== '' && str_starts_with($info->id(), $idOrPrefix)) {
                $matches[] = $info;
            }
        }

        if (count($matches) > 1) {
            throw new \RuntimeException("Session prefix $idOrPrefix is ambiguous");
        }

        return $matches[0] ?? null;
    }

    public function executeW3C(W3CCommandInterface $command): mixed
    {
        if ($command instanceof W3CSessionCommand) {
            $command->setSessionId((string) $this->getSession()->sessionId);
        }

        return $this->executor->execute($command);
    }

    public function executeCDP(CDPCommandInterface $command): mixed
    {
        $this->cdpExecutor ??= new CDPExecutor($this->executor, (string) $this->getSession()->sessionId);

        return $this->cdpExecutor->execute($command);
    }

    /**
     * Runs a browser-level CDP command over the se:cdp WebSocket and returns its result.
     * The connection stays open with this object: what the command set up lasts as long as it.
     */
    public function executeWS(CDPCommandInterface $command): mixed
    {
        return $this->webSocket()->execute($command);
    }

    public function devtools(): CdpSession
    {
        $targetId = $this->currentWindow();
        $session = $this->devtools[$targetId] ?? null;
        if ($session === null || !$session->isAttached()) {
            $session = $this->devtools[$targetId] = $this->webSocket()->connection()->attach($targetId);
        }

        return $session;
    }

    public function currentWindow(): string
    {
        return (string) $this->executeW3C(new GetCurrentWindowCommand());
    }

    /**
     * Every open session of the grid, from the hub /status
     *
     * @return list<SessionInfo>
     */
    protected function gridSessions(): array
    {
        /** @var Status $status */
        $status = $this->executor->execute(new StatusCommand());

        $sessions = [];
        foreach ($status->nodes as $node) {
            foreach ($node->slots as $slot) {
                if ($slot->session?->sessionId === null) {
                    continue;
                }
                $sessions[] = new SessionInfo($slot->session, $node->uri ?? null, self::parseTime($slot->session->start));
            }
        }
        usort($sessions, static fn (SessionInfo $a, SessionInfo $b): int => $a->start <=> $b->start);

        return $sessions;
    }

    protected function openOnGrid(string $sessionId): bool
    {
        foreach ($this->gridSessions() as $info) {
            if ($info->id() === $sessionId) {
                return true;
            }
        }

        return false;
    }

    protected static function parseTime(?string $time): ?\DateTimeImmutable
    {
        if ($time === null || $time === '') {
            return null;
        }

        try {
            // the hub sends nanoseconds, more than DateTime parses
            return new \DateTimeImmutable((string) preg_replace('/(\.\d{6})\d+/', '$1', $time));
        } catch (\Exception) {
            return null;
        }
    }

    private function resetChannels(): void
    {
        $this->ws?->close();
        $this->ws = null;
        $this->cdpExecutor = null;
        $this->devtools = [];
    }

    private function webSocket(): WebSocketInterface
    {
        $endpoint = $this->getSession()->capabilities?->seCdp;
        if ($endpoint === null) {
            throw new \RuntimeException('The session has no se:cdp endpoint: the grid does not expose CDP for it');
        }

        return $this->ws ??= new WebSocket($endpoint, $this->executor->serializer());
    }
}
