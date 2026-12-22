<?php declare(strict_types=1);

namespace Tests\Fixtures\ModuleCollection;

use Silent\Core\ModuleCollection\AsOperation;
use Silent\Core\ModuleCollection\ModuleCollection;

/** An operation whose params class is not there */
final class MissingParamsCollection extends ModuleCollection
{
    public static function columns(): array
    {
        return [];
    }

    public function items(): iterable
    {
        return [];
    }

    #[AsOperation(params: 'No\Such\Params')]
    public function go(array $item): void {}
}
