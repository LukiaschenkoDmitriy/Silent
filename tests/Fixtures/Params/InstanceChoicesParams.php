<?php declare(strict_types=1);

namespace Tests\Fixtures\Params;

use Silent\Core\Module\Params\Param;

/** choices naming a method that is not static */
final class InstanceChoicesParams
{
    public function __construct(
        #[Param(choices: 'names')]
        public string $name = '',
    ) {}

    public function names(): array
    {
        return ['a'];
    }
}
