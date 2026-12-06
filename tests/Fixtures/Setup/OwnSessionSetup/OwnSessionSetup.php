<?php declare(strict_types=1);

namespace Tests\Fixtures\Setup\OwnSessionSetup;

use Silent\Core\Session\OwnedSessions;
use Silent\Core\Setup\CoreSetup;

/** A Setup that keeps its sessions in a file the test chooses */
final class OwnSessionSetup extends CoreSetup
{
    public static string $sessionsFile = '';

    protected function ownedSessions(): OwnedSessions
    {
        return new OwnedSessions(self::$sessionsFile);
    }
}
