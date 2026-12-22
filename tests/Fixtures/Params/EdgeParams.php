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
        #[Param(min: 1, max: 5, placeholder: '1..5')]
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
        #[Param(visible: 'flag')]
        public string $shown = '',
        #[Param(visible: 'priority=1|2', source: 'scenarios')]
        public string $scenario = '',
        #[Param(editor: 'message', multiline: true)]
        public string $message = '',
        public ?string $note = null,
        #[Param(items: 'integer')]
        public array $counts = [],
    ) {}
}
