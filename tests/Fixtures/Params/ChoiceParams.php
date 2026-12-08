<?php declare(strict_types=1);

namespace Tests\Fixtures\Params;

use Silent\Core\Module\Params\Param;

final class ChoiceParams
{
    /** @var list<string> */
    public static array $names = ['a', 'b'];

    public function __construct(
        #[Param(choices: 'names')]
        public string $name = 'a',
    ) {}

    /** @return array<string, string> */
    public static function names(): array
    {
        return array_combine(self::$names, array_map('strtoupper', self::$names));
    }
}
