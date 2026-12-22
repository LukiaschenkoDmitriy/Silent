<?php declare(strict_types=1);

namespace Tests\Fixtures\ModuleSettings;

use Silent\Core\Module\Params\Param;
use Tests\Fixtures\Params\Priority;

/** Settings of every plain kind */
final class EdgeSettings
{
    /** @param list<string> $tags */
    public function __construct(
        #[Param(min: 1, max: 10)]
        public readonly int $limit = 5,
        public readonly string $name = 'default',
        public readonly ?string $note = null,
        public readonly Priority $priority = Priority::Low,
        #[Param(items: 'string')]
        public readonly array $tags = [],
        public readonly bool $enabled = true,
    ) {}
}
