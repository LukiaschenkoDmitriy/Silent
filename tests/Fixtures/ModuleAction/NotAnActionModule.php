<?php declare(strict_types=1);

namespace Tests\Fixtures\ModuleAction;

use Silent\Core\Module\Module;

/** Lists a class that is no ModuleAction */
final class NotAnActionModule extends Module
{
    public static function actions(): array
    {
        return [\stdClass::class];
    }
}
