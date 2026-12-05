<?php declare(strict_types=1);

namespace Silent\Core\Command\CDP\Runtime;

use Silent\Core\Command\CDP\CDPCommand;

/** Needed for Runtime events and for bindings in documents loaded later. Pages can notice it: enable it only where needed */
class RuntimeEnableCDP extends CDPCommand {

    public function command(): string
    {
        return "Runtime.enable";
    }
}
