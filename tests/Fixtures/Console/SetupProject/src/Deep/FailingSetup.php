<?php declare(strict_types=1);

namespace FixtureConsoleSetup\Deep;

use Silent\Core\Setup\CoreSetup;
use Symfony\Component\DependencyInjection\ContainerInterface;

final class FailingSetup extends CoreSetup
{
    public static function modules(ContainerInterface $container): array
    {
        throw new \LogicException('modules failed');
    }
}
