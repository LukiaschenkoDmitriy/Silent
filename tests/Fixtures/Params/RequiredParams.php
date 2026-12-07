<?php declare(strict_types=1);

namespace Tests\Fixtures\Params;

final class RequiredParams
{
    public function __construct(
        public string $recording,
        public ?string $note,
    ) {}
}
