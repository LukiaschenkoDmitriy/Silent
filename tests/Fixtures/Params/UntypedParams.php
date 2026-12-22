<?php declare(strict_types=1);

namespace Tests\Fixtures\Params;

/** A param without a type */
final class UntypedParams
{
    /** @phpstan-ignore-next-line */
    public function __construct(public $anything = null) {}
}
