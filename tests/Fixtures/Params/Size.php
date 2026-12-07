<?php declare(strict_types=1);

namespace Tests\Fixtures\Params;

use Silent\Core\Module\Params\Param;

final class Size
{
    public function __construct(
        #[Param(min: 1)]
        public int $width,
        #[Param(min: 1)]
        public int $height,
    ) {}
}
