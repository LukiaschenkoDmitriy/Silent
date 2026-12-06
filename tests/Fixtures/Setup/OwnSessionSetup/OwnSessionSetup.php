<?php declare(strict_types=1);

namespace Tests\Fixtures\Setup\OwnSessionSetup;

use Silent\Core\Session\OwnedSessions;
use Silent\Core\Setup\CoreSetup;
use Silent\Core\WebDriver\Connection\WebDriverConnection;
use Silent\Core\WebDriver\WebDriver;
use Silent\Core\WebDriver\WebDriverConnectionInterface;

/** A Setup that keeps its sessions in a file the test chooses, or on the connection the test gives */
final class OwnSessionSetup extends CoreSetup
{
    public static string $sessionsFile = '';
    /** @var null|\Closure(): WebDriverConnectionInterface */
    public static ?\Closure $connection = null;

    protected function connection(): WebDriverConnectionInterface
    {
        return self::$connection !== null
            ? (self::$connection)()
            : new WebDriverConnection(WebDriver::hub(), new OwnedSessions(self::$sessionsFile));
    }
}
