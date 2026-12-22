<?php declare(strict_types=1);

namespace Tests\Fixtures\ModuleCollection;

use Silent\Core\Module\Module;

final class TwoOperationsModule extends Module
{
    public static function collections(): array
    {
        return [TwoOperationsCollection::class];
    }
}
