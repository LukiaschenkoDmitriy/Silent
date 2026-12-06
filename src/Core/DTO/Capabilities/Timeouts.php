<?php declare(strict_types=1);

namespace Silent\Core\DTO\Capabilities;

/** Session timeouts in milliseconds; null keeps the default of the driver */
final class Timeouts {
    public function __construct(
        public ?int $script = null,
        public ?int $pageLoad = null,
        public ?int $implicit = null,
    ) {}

    /** @return array<string, int> */
    public function toArray(): array
    {
        return array_filter(['script' => $this->script, 'pageLoad' => $this->pageLoad, 'implicit' => $this->implicit], static fn (?int $v): bool => $v !== null);
    }
}
