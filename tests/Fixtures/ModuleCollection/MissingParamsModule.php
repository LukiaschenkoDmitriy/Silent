<?php declare(strict_types=1);

namespace Tests\Fixtures\ModuleCollection;

use Silent\Core\Module\Module;

final class MissingParamsModule extends Module
{
    public static function collections(): array
    {
        return [MissingParamsCollection::class];
    }
}
