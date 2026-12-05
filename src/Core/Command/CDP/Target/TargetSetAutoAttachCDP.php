<?php declare(strict_types=1);

namespace Silent\Core\Command\CDP\Target;

use Silent\Core\Command\CDP\CDPCommand;

/** Attaches to related targets as they appear (out-of-process iframes, workers); flat sessions */
class TargetSetAutoAttachCDP extends CDPCommand {
    public function __construct(
        public bool $autoAttach = true,
        public bool $waitForDebuggerOnStart = false,
        public bool $flatten = true,
    ) {}

    public function command(): string
    {
        return "Target.setAutoAttach";
    }
}
