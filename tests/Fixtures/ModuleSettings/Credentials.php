<?php declare(strict_types=1);

namespace Tests\Fixtures\ModuleSettings;

use Silent\Core\Module\Params\Param;

/** A params object with a secret of its own */
final class Credentials
{
    public function __construct(
        public readonly string $user = '',
        #[Param(secret: true)]
        public readonly string $password = '',
    ) {}
}
