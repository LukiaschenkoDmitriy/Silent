<?php declare(strict_types=1);

namespace Tests\Fixtures\ModuleCollection;

use Silent\Core\Module\Params\Param;

final class NotesSettings
{
    public function __construct(
        #[Param(description: 'Most notes kept', min: 1)]
        public readonly int $keep = 10,
        public readonly string $prefix = 'note',
    ) {}
}
