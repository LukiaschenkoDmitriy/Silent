<?php declare(strict_types=1);

namespace Tests\Fixtures\ModuleCollection;

use Silent\Core\Module\Params\Param;

final class FillParams
{
    public function __construct(
        #[Param(min: 1, max: 3)]
        public readonly int $count = 1,
        public readonly string $title = 'thing',
    ) {}
}
