<?php declare(strict_types=1);

namespace Tests\Fixtures\Console\FinderProject\modules\Alpha\src;

use Silent\Core\Module\Module;

final class AlphaModule extends Module
{
    public static function getDescription(): string
    {
        return "Alpha does a";
    }
}
