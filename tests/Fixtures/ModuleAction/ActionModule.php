<?php declare(strict_types=1);

namespace Tests\Fixtures\ModuleAction;

use Silent\Core\Module\Module;

final class ActionModule extends Module
{
    public static function actions(): array
    {
        return [Greet::class, FailingStep::class];
    }
}
