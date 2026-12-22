<?php declare(strict_types=1);

namespace Tests\Fixtures\ModuleCollection;

use Silent\Core\Module\Params\Param;

final class SecretSettings
{
    public function __construct(
        #[Param('Token', secret: true)]
        public readonly ?string $token = null,
        public readonly string $chat = '',
    ) {}
}
