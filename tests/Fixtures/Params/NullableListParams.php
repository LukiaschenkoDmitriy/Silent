<?php declare(strict_types=1);

namespace Tests\Fixtures\Params;

use Silent\Core\Module\Params\Param;

/** A nullable list, and a required object */
final class NullableListParams
{
    public function __construct(
        public Size $size,
        #[Param(items: 'float')]
        public ?array $weights = null,
        #[Param(items: 'bool')]
        public array $switches = [],
    ) {}
}
