<?php declare(strict_types=1);

namespace Silent\Core\WebDriver;

use Silent\Core\Cdp\CdpSession;
use Silent\Core\Command\CDP\CDPCommandInterface;
use Silent\Core\Command\W3C\W3CCommandInterface;
use Silent\Core\DTO\Capabilities\Capabilities;
use Silent\Core\DTO\Capabilities\CapabilityMatch;
use Silent\Core\DTO\Capabilities\Chrome\ChromeOptions;
use Silent\Core\DTO\Session\Session;
use Silent\Core\HttpExecutor\HttpExecutorInterface;
use Silent\Core\Session\SessionStore;
use Silent\Core\WebDriver\Connection\SessionInfo;
use Silent\Core\WebDriver\Connection\WebDriverConnection;
use Silent\Core\WebDriver\Connection\WebDriverDBConnection;
use Silent\Core\WebDriver\Events\AfterCreateSessionEvent;
use Silent\Core\WebDriver\Events\BeforeCreateSessionEvent;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

/**
 * A browser session, reached through a connection (WebDriverConnectionInterface): commands go to the
 * session of the connection; where sessions are created, found and recorded is up to the connection.
 *
 *   $webdriver = WebDriver::createSession($capabilities)->init();   // new session
 *   $webdriver = WebDriver::createFromSessionId('89eeacb4');        // an open one
 *   WebDriver::connect()->sessions();                               // the open sessions of the hub
 */
class WebDriver implements WebDriverInterface {
    private static string $url = "http://localhost:4444";
    /** @var null|\Closure(string): WebDriverConnectionInterface */
    private static ?\Closure $connector = null;

    private EventDispatcherInterface $dispatcher;

    public function __construct(
        private readonly WebDriverConnectionInterface $connection,
        private ?Capabilities $capabilities = null,
    ) {
        if (!$connection->hasSession() && $capabilities === null) {
            throw new \InvalidArgumentException('Provide a connection with a session, or capabilities for a new one');
        }
    }

    /**
     * The connection to $hub (default the hub of setHub()): WebDriverDBConnection when the database
     * of SILENT_DATABASE_URL answers and is migrated, else WebDriverConnection (the grid alone)
     */
    public static function connect(?string $hub = null): WebDriverConnectionInterface
    {
        $hub = rtrim($hub ?? self::$url, '/');
        if (self::$connector !== null) {
            return (self::$connector)($hub);
        }

        return SessionStore::available()
            ? new WebDriverDBConnection($hub, SessionStore::forDatabase())
            : new WebDriverConnection($hub);
    }

    /** Replaces how connect() makes connections (tests, another store); null restores it */
    public static function useConnector(?\Closure $connector): void
    {
        self::$connector = $connector;
    }

    public function getConnection(): WebDriverConnectionInterface
    {
        return $this->connection;
    }

    public function setEventDispatcher(EventDispatcherInterface $dispatcher): void
    {
        $this->dispatcher = $dispatcher;
        $this->connection->getExecutor()->setEventDispatcher($dispatcher);
    }

    public function getEventDispatcher(): ?EventDispatcherInterface
    {
        return $this->dispatcher ?? null;
    }

    public function getExecutor(): HttpExecutorInterface
    {
        return $this->connection->getExecutor();
    }

    public function getCapabilities(): ?Capabilities {
        return $this->capabilities ?? $this->connection->getCapabilities();
    }

    /** Creates the session with the capabilities given, unless the connection has one already */
    public function init(): WebDriver {
        if ($this->connection->hasSession() || $this->capabilities === null) {
            return $this;
        }

        if (!$this->capabilities->alwaysMatch) {
            $this->capabilities->alwaysMatch = new CapabilityMatch();
            $this->capabilities->alwaysMatch->chromeOptions = new ChromeOptions();
        }

        if (isset($this->dispatcher)) {
            $this->dispatcher->dispatch(new BeforeCreateSessionEvent($this->capabilities, $this->capabilities->alwaysMatch->chromeOptions));
        }

        $session = $this->connection->open($this->capabilities);

        if (isset($this->dispatcher)) {
            $this->dispatcher->dispatch(new AfterCreateSessionEvent($session, $this));
        }

        return $this;
    }

    public function executeW3C(W3CCommandInterface $w3CCommand): mixed
    {
        $this->requireSession();

        return $this->connection->executeW3C($w3CCommand);
    }

    public function executeCDP(CDPCommandInterface $command): mixed
    {
        $this->requireSession();

        return $this->connection->executeCDP($command);
    }

    /**
     * Runs a browser-level CDP command over the se:cdp WebSocket and returns its result.
     * The connection stays open with this WebDriver: what the command set up lasts as long as it
     * (keep the process alive with $webdriver->devtools()->listen() if nothing else runs).
     */
    public function executeWS(CDPCommandInterface $command): mixed
    {
        $this->requireSession();

        return $this->connection->executeWS($command);
    }

    /**
     * DevTools session of the current window (tab): commands, events and bindings of that tab, over the
     * WebSocket of the session. Unlike executeCDP() it receives events; what it sets up lasts while this
     * WebDriver keeps the connection.
     */
    public function devtools(): CdpSession
    {
        $this->requireSession();

        return $this->connection->devtools();
    }

    /** Handle of the current window, which is the DevTools target id of its tab */
    public function currentWindow(): string
    {
        $this->requireSession();

        return $this->connection->currentWindow();
    }

    public function getSession(): Session
    {
        $this->requireSession();

        return $this->connection->getSession();
    }

    public function closeSession(): void
    {
        $this->requireSession();
        $this->connection->close();
    }

    private function requireSession(): void
    {
        if (!$this->connection->hasSession()) {
            throw new \LogicException('Session not found, run WebDriver->init() to create the session');
        }
    }

    public static function createSession(Capabilities $capabilities, ?string $url = null): self
    {
        return new self(static::connect($url), $capabilities);
    }

    public static function createFromSession(Session $session, ?string $url = null): self
    {
        return new self(static::connect($url)->withSession($session));
    }

    public static function createSessionWithMinimalCapabilities(?string $url = null): self
    {
        return new self(static::connect($url), new Capabilities(new CapabilityMatch()));
    }

    /** An open session of the hub by its id, or by a prefix that only one session has */
    public static function createFromSessionId(string $sessionId, ?string $url = null): self
    {
        return static::findSession($sessionId, $url) ?? throw new \RuntimeException("Session with id $sessionId not found");
    }

    /** Like createFromSessionId(), null when no session matches; an ambiguous prefix throws */
    public static function findSession(string $idOrPrefix, ?string $url = null): ?self
    {
        $connection = static::connect($url);
        $info = $connection->find($idOrPrefix);

        return $info === null ? null : new self($connection->withSession($info->session));
    }

    public static function hub(): string
    {
        return static::$url;
    }

    public static function closeSessionById(string $sessionId, ?string $url = null): void
    {
        static::connect($url)->closeById($sessionId);
    }

    /**
     * Every open session of the hub, of any program: close only those you created
     * (getConnection()->sessions() also tells the owner of each)
     *
     * @return WebDriver[]
     */
    public static function getSessions(?string $url = null): array
    {
        $connection = static::connect($url);

        return array_map(static fn (SessionInfo $info): self => new self($connection->withSession($info->session)), $connection->sessions());
    }

    public static function setHub(string $hub): void
    {
        self::$url = rtrim($hub, '/');
    }
}
