<?php declare(strict_types=1);

namespace Silent\Core\Setup;

use Silent\Core\Database\Entity\StoredSetup;
use Silent\Core\Project;

/**
 * A Setup kept in the database instead of a class (StoredSetup): Chrome, and the modules turned on for
 * its name. One class stands for all of them, so the one to boot is chosen first:
 *
 *   DatabaseSetup::choose($stored);
 *   $webdriver = DatabaseSetup::boot()->getWebDriver();
 */
final class DatabaseSetup extends CoreSetup
{
    private static ?StoredSetup $chosen = null;

    public static function choose(?StoredSetup $setup): void
    {
        self::$chosen = $setup;
    }

    public static function key(): string
    {
        return self::$chosen->name ?? throw new \LogicException('DatabaseSetup::choose() first');
    }

    public static function options(): int
    {
        return self::$chosen->options ?? 0;
    }

    /** This class is in vendor/: the project is the one that runs */
    public static function projectDir(): string
    {
        return Project::dir();
    }
}
