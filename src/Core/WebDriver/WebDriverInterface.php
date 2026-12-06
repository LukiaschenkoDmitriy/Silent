<?php declare(strict_types=1);

namespace Silent\Core\WebDriver;

use Silent\Core\CDPExecutor\CDPExecutorProviderInterface;
use Silent\Core\DTO\Capabilities\Capabilities;
use Silent\Core\DTO\Session\Session;
use Silent\Core\HttpExecutor\HttpExecutorProviderInterface;
use Silent\Core\WebSocket\WebSocketProviderInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

interface WebDriverInterface extends HttpExecutorProviderInterface, CDPExecutorProviderInterface, WebSocketProviderInterface {
    /** The layer the session is reached through (the grid, or the database in step with it) */
    public function getConnection(): WebDriverConnectionInterface;
    public function getSession(): Session;
    public function closeSession(): void;
    public function getCapabilities(): ?Capabilities;
    public function init(): WebDriverInterface;
    public function getEventDispatcher(): ?EventDispatcherInterface;
    public function setEventDispatcher(EventDispatcherInterface $dispatcher): void;
}
