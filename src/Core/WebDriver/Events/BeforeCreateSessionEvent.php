<?php declare(strict_types=1);

namespace Silent\Core\WebDriver\Events;

use Silent\Core\DTO\Capabilities\Capabilities;
use Silent\Core\DTO\Capabilities\Chrome\ChromeOptions;

/** Before a session is created: the last chance to change its capabilities */
class BeforeCreateSessionEvent {
    /** Chrome options of alwaysMatch, the same as $capabilities->chromeOptions() */
    public readonly ChromeOptions $chromeOptions;

    public function __construct(public Capabilities $capabilities)
    {
        $this->chromeOptions = $capabilities->chromeOptions();
    }
}