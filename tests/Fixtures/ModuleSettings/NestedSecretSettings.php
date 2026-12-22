<?php declare(strict_types=1);

namespace Tests\Fixtures\ModuleSettings;

use Silent\Core\Module\Params\Param;

/** A secret at the top, and one inside an object */
final class NestedSecretSettings
{
    public function __construct(
        #[Param(secret: true)]
        public readonly string $apiKey = '',
        public readonly ?Credentials $login = null,
        public readonly string $host = 'localhost',
    ) {}
}
