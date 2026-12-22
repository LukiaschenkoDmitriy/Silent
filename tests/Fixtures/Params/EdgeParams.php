<?php declare(strict_types=1);

namespace Tests\Fixtures\Params;

use Silent\Core\Module\Params\Param;

/** Every kind of param, for the edge cases of ParamsSchema and ParamsMapper */
final class EdgeParams
{
    /**
     * @param list<int> $ports
     * @param list<Priority> $priorities
     * @param list<Size> $sizes
     */
    public function __construct(
        #[Param(min: 1, max: 5, example: '1..5')]
        public int $level = 3,
        public ?int $timeout = null,
        public ?float $ratio = null,
        public Priority $priority = Priority::Low,
        public ?Priority $fallback = null,
        #[Param(items: 'int')]
        public array $ports = [],
        #[Param(items: Priority::class)]
        public array $priorities = [],
        #[Param(items: Size::class)]
        public array $sizes = [],
        public bool $flag = false,
        #[Param(relevantWhen: 'flag')]
        public string $shown = '',
        #[Param(relevantWhen: 'priority=1|2', markup: 'markdown')]
        public string $scenario = '',
        #[Param(multiline: true, markup: '@note')]
        public string $message = '',
        public ?string $note = null,
        #[Param(items: 'integer')]
        public array $counts = [],
    ) {}
}
