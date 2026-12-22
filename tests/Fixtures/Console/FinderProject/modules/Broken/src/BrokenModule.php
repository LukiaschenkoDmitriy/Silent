<?php declare(strict_types=1);

namespace Tests\Fixtures\Console\FinderProject\modules\Broken\src;

use Silent\Core\Module\Module;

final class BrokenModule extends Module
{
    public static function getDescription(): string
    {
        throw new \RuntimeException("no description");
    }
}
