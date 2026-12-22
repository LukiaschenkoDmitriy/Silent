<?php declare(strict_types=1);

namespace FixtureFinderLate;

use Silent\Core\Module\Module;

final class LateModule extends Module
{
    public static function getDescription(): string
    {
        return "late";
    }
}
