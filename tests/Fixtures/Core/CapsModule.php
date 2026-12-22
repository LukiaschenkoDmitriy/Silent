<?php declare(strict_types=1);

namespace Tests\Fixtures\Core;

use Silent\Core\DTO\Capabilities\Capabilities;
use Silent\Core\Module\Module;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

/** Adds a Chrome switch and counts listeners() calls, for SessionFactoryEdgeTest */
final class CapsModule extends Module
{
    public static int $listened = 0;

    public static function capabilities(Capabilities $capabilities): void
    {
        $capabilities->chromeOptions()->arg('--fixture-flag');
    }

    public function listeners(EventDispatcherInterface $dispatcher): void
    {
        self::$listened++;
    }
}
