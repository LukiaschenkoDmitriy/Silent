<?php declare(strict_types=1);

namespace Silent\Core\Command\CDP\Page;

use Silent\Core\Command\CDP\CDPCommand;

/** Starts a navigation without waiting for the load, unlike the W3C NavigateTo */
class PageNavigateCDP extends CDPCommand {
    public function __construct(
        public string $url,
        public ?string $referrer = null,
        public ?string $frameId = null,
    ) {}

    public function command(): string
    {
        return "Page.navigate";
    }
}
