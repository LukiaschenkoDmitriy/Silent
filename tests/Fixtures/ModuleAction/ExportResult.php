<?php declare(strict_types=1);

namespace Tests\Fixtures\ModuleAction;

/** The outputs of every kind ResultSchema tells */
final class ExportResult
{
    public static int $ignored = 0;

    /** Set after the constructor */
    public ?int $count = null;

    /** @var array<string, int> */
    public array $scores = [];

    /** @var array<int, ExportResult> */
    public array $children = [];

    /** @var array<string, mixed> */
    public array $meta = [];

    public int|string $id = 0;

    protected string $hidden = '';

    public function __construct(
        /** Whether it worked */
        public readonly bool $ok = true,
        /** @var list<float> */
        public readonly array $weights = [],
        public readonly ?float $ratio = null,
        public readonly mixed $anything = null,
    ) {}
}
