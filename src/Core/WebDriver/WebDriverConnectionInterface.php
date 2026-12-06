<?php declare(strict_types=1);

namespace Silent\Core\WebDriver;

use Silent\Core\CDPExecutor\CDPExecutorProviderInterface;
use Silent\Core\Command\W3C\W3CCommandInterface;
use Silent\Core\DTO\Capabilities\Capabilities;
use Silent\Core\DTO\Session\Session;
use Silent\Core\HttpExecutor\HttpExecutorInterface;
use Silent\Core\WebDriver\Connection\SessionInfo;
use Silent\Core\WebSocket\WebSocketProviderInterface;

/**
 * The layer a WebDriver reaches its sessions through: where sessions are created, found, recorded and
 * closed, and the channels to the one session it holds (W3C over HTTP, CDP through chromedriver, CDP
 * over the se:cdp WebSocket).
 *
 *   WebDriverConnection    the Selenium grid itself; owners in <project>/var/sessions.json
 *   WebDriverDBConnection  the sessions table of the database, kept in step with the grid
 *
 * WebDriver::connect() picks one: the database one when the database answers and is migrated.
 */
interface WebDriverConnectionInterface extends CDPExecutorProviderInterface, WebSocketProviderInterface
{
    /** URL of the hub, without a trailing slash */
    public function hub(): string;

    public function getExecutor(): HttpExecutorInterface;

    /** A W3C command, on the session of the connection when it is a session command */
    public function executeW3C(W3CCommandInterface $command): mixed;

    /** Handle of the current window, which is the DevTools target id of its tab */
    public function currentWindow(): string;

    public function hasSession(): bool;

    /** The session of the connection; throws without one */
    public function getSession(): Session;

    /** The capabilities open() created the session with; null for a session found on the grid */
    public function getCapabilities(): ?Capabilities;

    /** The same connection for another (open) session: a new object, this one stays as it is */
    public function withSession(Session $session): static;

    /** Creates a session on the grid, records it, and makes it the session of the connection */
    public function open(Capabilities $capabilities): Session;

    /** Closes the session of the connection and forgets it */
    public function close(): void;

    /** Closes any session of the hub by its id and forgets it */
    public function closeById(string $sessionId): void;

    /**
     * The open sessions of the hub, of any program (SessionInfo::$owner tells those of a Setup)
     *
     * @return list<SessionInfo>
     */
    public function sessions(): array;

    /** An open session by its id, or by a prefix only one session has; an ambiguous prefix throws */
    public function find(string $idOrPrefix): ?SessionInfo;

    /** The session $owner (a Setup class) created in this project, while it is open on the grid */
    public function ownedBy(string $owner): ?SessionInfo;

    /** Records the session of the connection as the one of $owner in this project */
    public function own(string $owner): void;
}
