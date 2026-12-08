<?php declare(strict_types=1);

namespace Tests\Fixtures\ModuleAction;

final class GreetResult
{
    /** @param list<string> $names */
    public function __construct(
        /** What was said */
        public readonly string $text,
        public readonly int $times,
        /** @var list<string> */
        public readonly array $names,
        public readonly array $extra = [],
    ) {}
}
