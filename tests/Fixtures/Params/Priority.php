<?php declare(strict_types=1);

namespace Tests\Fixtures\Params;

/** An int-backed enum with labels of its own */
enum Priority: int
{
    case Low = 1;
    case High = 2;

    public function label(): string
    {
        return $this === self::Low ? 'Not urgent' : 'Urgent';
    }
}
