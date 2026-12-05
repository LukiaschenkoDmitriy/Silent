<?php declare(strict_types=1);

namespace Silent\Core\Command\CDP\Runtime;

use Silent\Core\Command\CDP\CDPCommand;

/** Lets a target attached with waitForDebuggerOnStart run */
class RuntimeRunIfWaitingForDebuggerCDP extends CDPCommand {

    public function command(): string
    {
        return "Runtime.runIfWaitingForDebugger";
    }
}
