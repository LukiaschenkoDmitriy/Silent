<?php declare(strict_types=1);

namespace Tests\Fixtures\ModuleCollection;

use Silent\Core\ModuleCollection\AsCollection;
use Silent\Core\ModuleCollection\ModuleCollection;

/** Takes the name of Notes */
#[AsCollection(name: 'notes-module.notes')]
final class ClashingNotes extends ModuleCollection
{
    public static function columns(): array
    {
        return [];
    }

    public function items(): iterable
    {
        return [];
    }
}
