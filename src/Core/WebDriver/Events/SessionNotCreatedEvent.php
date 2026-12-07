<?php declare(strict_types=1);

namespace Silent\Core\WebDriver\Events;

use Silent\Core\DTO\Capabilities\Capabilities;

/**
 * After BeforeCreateSessionEvent, the session was not created: the grid refused it, or a listener of
 * AfterCreateSessionEvent failed and the session was closed. What a module set up for it can go.
 */
class SessionNotCreatedEvent {
    public function __construct(
        public readonly Capabilities $capabilities,
        public readonly \Throwable $error,
    ) {}
}
