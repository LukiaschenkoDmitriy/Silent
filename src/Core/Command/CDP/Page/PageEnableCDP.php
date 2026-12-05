<?php declare(strict_types=1);

namespace Silent\Core\Command\CDP\Page;

use Silent\Core\Command\CDP\CDPCommand;

/** Page events; also needed by Page.addScriptToEvaluateOnNewDocument in iframe targets */
class PageEnableCDP extends CDPCommand {

    public function command(): string
    {
        return "Page.enable";
    }
}
