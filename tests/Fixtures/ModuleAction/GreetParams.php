<?php declare(strict_types=1);

namespace Tests\Fixtures\ModuleAction;

use Silent\Core\Module\Params\Param;

final class GreetParams
{
    public function __construct(
        public string $who,
        #[Param(min: 1, max: 3)]
        public int $times = 1,
    ) {}
}
