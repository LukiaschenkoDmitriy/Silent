<?php declare(strict_types=1);

namespace Silent\Core\WebDriver\Connection;

use Silent\Core\DTO\Session\Session;

/** An open session of the hub with what the connection knows about it */
final readonly class SessionInfo
{
    public function __construct(
        public Session $session,
        /** URL of the node it runs on */
        public ?string $node = null,
        public ?\DateTimeImmutable $start = null,
        /** The Setup class that created it, null for a session of another program */
        public ?string $owner = null,
        /** Project of the owner (Project::key()) */
        public ?string $project = null,
    ) {}

    public function id(): string
    {
        return (string) $this->session->sessionId;
    }

    public function browserName(): ?string
    {
        return $this->session->capabilities?->browserName;
    }

    public function browserVersion(): ?string
    {
        return $this->session->capabilities?->browserVersion;
    }
}
