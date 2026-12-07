<?php declare(strict_types=1);

namespace Tests\Fixtures\Automation;

use Silent\Core\Module\Module;

final class AutomationModule extends Module
{
    public static function automations(): array
    {
        return [Greet::class, FailingStep::class];
    }
}
