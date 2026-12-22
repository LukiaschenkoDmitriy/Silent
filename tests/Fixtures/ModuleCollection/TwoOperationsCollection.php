<?php declare(strict_types=1);

namespace Tests\Fixtures\ModuleCollection;

use Silent\Core\ModuleCollection\AsOperation;
use Silent\Core\ModuleCollection\ModuleCollection;

/** Two operations of one name */
final class TwoOperationsCollection extends ModuleCollection
{
    public static function columns(): array
    {
        return [];
    }

    public function items(): iterable
    {
        return [];
    }

    #[AsOperation(name: 'go')]
    public function first(array $item): void {}

    #[AsOperation(name: 'go')]
    public function second(array $item): void {}
}
