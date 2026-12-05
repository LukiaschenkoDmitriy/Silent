<?php declare(strict_types=1);

namespace Silent\Core\WebDriver;

use Silent\Core\CDPExecutor\CDPExecutor;
use Silent\Core\CDPExecutor\CDPExecutorInterface;
use Silent\Core\Command\CDP\CDPCommandInterface;
use Silent\Core\Command\W3C\Session\DeleteSessionCommand;
use Silent\Core\Command\W3C\Session\NewSessionCommand;
use Silent\Core\Command\W3C\StatusCommand;
use Silent\Core\Command\W3C\W3CCommandInterface;
use Silent\Core\Command\W3C\W3CSessionCommand;
use Silent\Core\DTO\Capabilities\Capabilities;
use Silent\Core\DTO\Capabilities\CapabilityMatch;
use Silent\Core\DTO\Capabilities\Chrome\ChromeOptions;
use Silent\Core\DTO\Session\Session;
use Silent\Core\DTO\Status\Status;
use Silent\Core\HttpExecutor\HttpExecutor;
use Silent\Core\HttpExecutor\HttpExecutorInterface;
use Silent\Core\WebDriver\Events\AfterCreateSessionEvent;
use Silent\Core\WebDriver\Events\BeforeCreateSessionEvent;
use Silent\Core\Cdp\CdpSession;
use Silent\Core\Command\W3C\Window\GetCurrentWindowCommand;
use Silent\Core\WebSocket\WebSocket;
use Silent\Core\WebSocket\WebSocketInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

class WebDriver implements WebDriverInterface {
    private static string $url = "http://localhost:4444";
    private Session $session;
    private HttpExecutorInterface $executor;
    private CDPExecutorInterface $cdpExecutor;
    private ?WebSocketInterface $ws = null;
    /** @var array<string, CdpSession> DevTools sessions by window handle */
    private array $devtools = [];
    private EventDispatcherInterface $dispatcher;
    private Capabilities $capabilities;
    public function __construct(
        HttpExecutorInterface $httpExecutor,
        ?Capabilities $capabilities = null, 
        ?Session $session = null,
    )
    {
        if ($session) {
            $this->session = $session;
        } else {
            $this->capabilities = $capabilities;
        }

        if (!$session && !$capabilities) {
            throw new \Exception("Provide Session or Capabilities");
        }
        
        $this->executor = $httpExecutor;

        if (isset($this->session)) {
            $this->cdpExecutor = new CDPExecutor($httpExecutor, $session->sessionId);
        }
    }

    public function setEventDispatcher(EventDispatcherInterface $dispatcher): void
    {
        $this->dispatcher = $dispatcher;
        $this->executor->setEventDispatcher($dispatcher);
    }

    public function getEventDispatcher(): ?EventDispatcherInterface
    {
        if (!isset($this->dispatcher)) return null;
        return $this->dispatcher;
    }

    public function getExecutor(): HttpExecutorInterface
    {
        return $this->executor;
    }

    public function getCapabilitites(): ?Capabilities {
        return isset($this->capabilities) ? $this->capabilities : null;
    }

    public function init(): WebDriver {
        if (isset($this->capabilities)) {
            if (!$this->capabilities->alwaysMatch) {
                $this->capabilities->alwaysMatch = new CapabilityMatch();
                $this->capabilities->alwaysMatch->chromeOptions = new ChromeOptions();
            }

            if (isset($this->dispatcher)) {
                $this->dispatcher->dispatch(new BeforeCreateSessionEvent($this->capabilities, $this->capabilities->alwaysMatch->chromeOptions));
            }

            $this->session = $this->executor->execute(new NewSessionCommand($this->capabilities));

            if (!isset($this->cdpExecutor)) {
                $this->cdpExecutor = new CDPExecutor($this->executor, $this->session->sessionId);
            }

            if (isset($this->dispatcher)) {
                $this->dispatcher->dispatch(new AfterCreateSessionEvent($this->session, $this));
            }
        }

        return $this;
    }

    public function executeW3C(W3CCommandInterface $w3CCommand): mixed
    {
        if (!isset($this->session)) {
            throw new \Exception("Session not found, run Webdriver->init() to create session");
        }        

        if ($w3CCommand instanceof W3CSessionCommand) {
            $w3CCommand->setSessionId($this->session->sessionId);
        }

        return $this->executor->execute($w3CCommand);
    }

    public function executeCDP(CDPCommandInterface $command): mixed
    {
        if (!isset($this->session)) {
            throw new \Exception("Session not found, run Webdriver->init() to create session");
        }

        return $this->cdpExecutor->execute($command);
    }

    /**
     * Runs a browser-level CDP command over the se:cdp WebSocket and returns its result.
     * The connection stays open with this WebDriver: what the command set up lasts as long as it
     * (keep the process alive with $webdriver->devtools()->listen() if nothing else runs).
     */
    public function executeWS(CDPCommandInterface $command): mixed
    {
        return $this->webSocket()->execute($command);
    }

    /**
     * DevTools session of the current window (tab): commands, events and bindings of that tab, over the
     * WebSocket of the session. Unlike executeCDP() it receives events; what it sets up lasts while this
     * WebDriver keeps the connection.
     */
    public function devtools(): CdpSession
    {
        $targetId = $this->currentWindow();
        $session = $this->devtools[$targetId] ?? null;
        if ($session === null || !$session->isAttached()) {
            $session = $this->devtools[$targetId] = $this->webSocket()->connection()->attach($targetId);
        }

        return $session;
    }

    /** Handle of the current window, which is the DevTools target id of its tab */
    public function currentWindow(): string
    {
        return (string) $this->executeW3C(new GetCurrentWindowCommand());
    }

    private function webSocket(): WebSocketInterface
    {
        if (!isset($this->session)) {
            throw new \Exception("Session not found, run Webdriver->init() to create session");
        }
        if (($this->session->capabilities->seCdp ?? null) === null) {
            throw new \RuntimeException('The session has no se:cdp endpoint: the grid does not expose CDP for it');
        }

        return $this->ws ??= new WebSocket($this->session->capabilities->seCdp, $this->executor->serializer());
    }

    public function getSession(): Session
    {
        return $this->session;
    }

    public function closeSession(): void
    {
        $this->ws?->close();
        $this->devtools = [];
        $this->executor->execute(new DeleteSessionCommand($this->session->sessionId));
    }

    public static function createSession(Capabilities $capabilities, ?string $url = null): self
    {
        return new self(new HttpExecutor($url ?? static::$url), capabilities: $capabilities);
    }

    public static function createFromSession(Session $session, ?string $url = null): self
    {
        return new self(new HttpExecutor($url ?? static::$url), session: $session);
    }

    public static function createSessionWithMinimalCapabilities(?string $url = null): self
    {
        return new self(new HttpExecutor($url ?? static::$url), new Capabilities(
            new CapabilityMatch()
        ));
    }

    /** An open session of the grid by its id, or by a prefix that only one session has */
    public static function createFromSessionId(string $sessionId, ?string $url = null): self
    {
        $session = static::findSession($sessionId, $url);
        if ($session === null) {
            throw new \RuntimeException("Session with id $sessionId not found");
        }

        return $session;
    }

    /** Like createFromSessionId(), null when no session matches; an ambiguous prefix throws */
    public static function findSession(string $idOrPrefix, ?string $url = null): ?self
    {
        $matches = [];
        foreach (static::getSessions($url) as $webdriver) {
            $id = $webdriver->getSession()->sessionId;
            if ($id === $idOrPrefix) {
                return $webdriver;
            }
            if ($idOrPrefix !== '' && str_starts_with($id, $idOrPrefix)) {
                $matches[] = $webdriver;
            }
        }

        if (count($matches) > 1) {
            throw new \RuntimeException("Session prefix $idOrPrefix is ambiguous");
        }

        return $matches[0] ?? null;
    }

    public static function hub(): string
    {
        return static::$url;
    }

    public static function closeSessionById(string $sessionId, ?string $url = null): void
    {
        (new HttpExecutor($url ?? static::$url))->execute(new DeleteSessionCommand($sessionId));
    }

    /** @deprecated use closeSessionById() */
    public static function cloaseSessionById(string $sessionId, ?string $url = null): void
    {
        static::closeSessionById($sessionId, $url);
    }

    public static function getFirstSession(?string $url = null): ?self
    {
        /**
         * @var Status $status
         */
        $executor = new HttpExecutor($url ?? static::$url);
        $status = $executor->execute(new StatusCommand());

        foreach ($status->nodes as $node) {
            foreach ($node->slots as $slot) {
                if (!$slot->session) continue;
                return new self($executor, session: $slot->session);
            }
        }

        return null;
    }

    /**
     * Summary of getSessions
     * @param mixed $url
     * @return WebDriver[]
     */
    public static function getSessions(?string $url = null): array
    {
        /**
         * @var Status $status
         */
        $executor = new HttpExecutor($url ?? static::$url);
        $status = $executor->execute(new StatusCommand());

        $sessions = [];
        foreach ($status->nodes as $node) {
            foreach ($node->slots as $slot) {
                if (!$slot->session) continue;
                $sessions[] = new self($executor, session: $slot->session);
            }
        }

        return $sessions;
    }

    public static function closeAllSessions(?string $url = null): void
    {
        $sessions = self::getSessions($url);
        foreach ($sessions as $session) {
            $session->closeSession();
        }        
    }

    public static function setHub(string $hub): void
    {
        self::$url = $hub;
    }
}