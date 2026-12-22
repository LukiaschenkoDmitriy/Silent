<?php declare(strict_types=1);

namespace Tests\Fixtures\Setup\MemorySetup;

use Silent\Core\Setup\CoreSetup;
use Silent\Core\WebDriver\WebDriverConnectionInterface;

/** A Setup whose sessions go through the connection a test gives it: no hub */
class MemorySetup extends CoreSetup
{
    public static ?WebDriverConnectionInterface $connection = null;

    protected function connection(): WebDriverConnectionInterface
    {
        return self::$connection ?? throw new \LogicException('no connection given');
    }
}
