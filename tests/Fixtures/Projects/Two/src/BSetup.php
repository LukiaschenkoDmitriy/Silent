<?php declare(strict_types=1);

namespace FixtureTwo;

use Silent\Core\Setup\CoreSetup;
use Symfony\Component\DependencyInjection\ContainerInterface;

final class BSetup extends CoreSetup
{
    public static function modules(ContainerInterface $container): array
    {
        return [];
    }
}
