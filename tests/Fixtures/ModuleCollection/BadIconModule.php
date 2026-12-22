<?php declare(strict_types=1);

namespace Tests\Fixtures\ModuleCollection;

use Silent\Core\Module\Module;

final class BadIconModule extends Module
{
    public static function collections(): array
    {
        return [BadIconCollection::class];
    }
}
