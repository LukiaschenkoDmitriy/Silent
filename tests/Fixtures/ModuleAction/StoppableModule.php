<?php declare(strict_types=1);

namespace Tests\Fixtures\ModuleAction;

use Silent\Core\Module\Module;

final class StoppableModule extends Module
{
    public static function actions(): array
    {
        return [Ticker::class];
    }
}
