<?php declare(strict_types=1);

namespace Tests\Fixtures\ModuleCollection;

use Silent\Core\ModuleCollection\ModuleCollection;

/** columns() gives something that is no Column */
final class BadColumnCollection extends ModuleCollection
{
    public static function columns(): array
    {
        return ['title'];
    }

    public function items(): iterable
    {
        return [];
    }
}
