<?php declare(strict_types=1);

namespace Tests\Fixtures\Params;

use Silent\Core\Module\Params\Param;

/** choices naming a method that is not there */
final class MissingChoicesParams
{
    public function __construct(
        #[Param(choices: 'nowhere')]
        public string $name = '',
    ) {}
}
