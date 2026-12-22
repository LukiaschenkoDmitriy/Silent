<?php declare(strict_types=1);

namespace Tests\Fixtures\ModuleAction;

use Silent\Core\Module\Module;

final class EdgeActionModule extends Module
{
    public static function actions(): array
    {
        return [PlainStep::class, ExportingStep::class, Replay::class, Unstable::class];
    }
}
