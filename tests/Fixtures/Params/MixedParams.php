<?php declare(strict_types=1);

namespace Tests\Fixtures\Params;

/** A param of a type ParamsSchema has no field for */
final class MixedParams
{
    public function __construct(public mixed $anything = null) {}
}
