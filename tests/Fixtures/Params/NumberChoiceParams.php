<?php declare(strict_types=1);

namespace Tests\Fixtures\Params;

use Silent\Core\Module\Params\Param;

/** Choices in every shape a choices method may give */
final class NumberChoiceParams
{
    public function __construct(
        #[Param(choices: 'amounts')]
        public int $amount = 100,
        #[Param(choices: 'chats')]
        public string $chat = '',
        #[Param(choices: 'broken')]
        public string $broken = '',
        #[Param(choices: 'generated')]
        public string $generated = '',
        #[Param(choices: 'notIterable')]
        public string $odd = '',
    ) {}

    /** @return list<int> a list of numbers: each is a value */
    public static function amounts(): array
    {
        return [100, 200];
    }

    /** @return array<int, string> chat id => title (PHP makes the keys ints) */
    public static function chats(): array
    {
        return [-1001 => 'Team', 42 => 'Me'];
    }

    public static function broken(): array
    {
        throw new \RuntimeException('no database');
    }

    public static function generated(): \Generator
    {
        yield 'x' => 'Ex';
        yield 'y' => 'Why';
    }

    public static function notIterable(): string
    {
        return 'nope';
    }
}
