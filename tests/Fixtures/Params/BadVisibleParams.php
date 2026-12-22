<?php declare(strict_types=1);

namespace Tests\Fixtures\Params;

use Silent\Core\Module\Params\Param;

/** visible that is not name, !name, name=value or name=a|b */
final class BadVisibleParams
{
    public function __construct(
        #[Param(visible: 'a == b')]
        public string $name = '',
    ) {}
}
