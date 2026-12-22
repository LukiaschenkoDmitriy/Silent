<?php declare(strict_types=1);

namespace Tests\Fixtures\ModuleCollection;

use Silent\Core\Module\Module;

final class ClashingNotesModule extends Module
{
    public static function collections(): array
    {
        return [ClashingNotes::class];
    }
}
