<?php declare(strict_types=1);

namespace Tests\Fixtures\ModuleCollection;

use Silent\Core\ModuleCollection\AsOperation;
use Silent\Core\ModuleCollection\ModuleCollection;

/** An operation with an icon Ui has not */
final class BadIconCollection extends ModuleCollection
{
    public static function columns(): array
    {
        return [];
    }

    public function items(): iterable
    {
        return [];
    }

    #[AsOperation(icon: 'skull')]
    public function go(array $item): void {}
}
