<?php declare(strict_types=1);

namespace Tests\Fixtures\ModuleAction;

use Silent\Core\Module\Module;

/** Lists one action twice: none of its actions are taken */
final class TwiceModule extends Module
{
    public static function actions(): array
    {
        return [PlainStep::class, Replay::class, Replay::class];
    }
}
