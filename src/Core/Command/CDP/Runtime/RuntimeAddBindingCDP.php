<?php declare(strict_types=1);

namespace Silent\Core\Command\CDP\Runtime;

use Silent\Core\Command\CDP\CDPCommand;

/** window[name](string) in the pages of the target sends Runtime.bindingCalled (needs Runtime.enable for later documents) */
class RuntimeAddBindingCDP extends CDPCommand {
    public function __construct(
        public string $name,
        public ?string $executionContextName = null,
    ) {}

    public function command(): string
    {
        return "Runtime.addBinding";
    }
}
