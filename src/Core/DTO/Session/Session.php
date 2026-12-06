<?php declare(strict_types=1);

namespace Silent\Core\DTO\Session;

final class Session {
    public function __construct(
        public ?SessionCapabilities $capabilities = null,
        public ?string $sessionId = null,
        /** When it started: only in the hub /status */
        public ?string $start = null,
        /** URL of its node: only in the hub /status */
        public ?string $uri = null,
    ) {}
}
