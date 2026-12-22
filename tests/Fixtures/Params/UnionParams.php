<?php declare(strict_types=1);

namespace Tests\Fixtures\Params;

/** A param of two types: ParamsSchema refuses it */
final class UnionParams
{
    public function __construct(public int|string $id = 1) {}
}
