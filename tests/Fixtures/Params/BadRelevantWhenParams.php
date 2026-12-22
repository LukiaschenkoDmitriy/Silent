<?php declare(strict_types=1);

namespace Tests\Fixtures\Params;

use Silent\Core\Module\Params\Param;

/** relevantWhen that is not name, !name, name=value or name=a|b */
final class BadRelevantWhenParams
{
    public function __construct(
        #[Param(relevantWhen: 'a == b')]
        public string $name = '',
    ) {}
}
