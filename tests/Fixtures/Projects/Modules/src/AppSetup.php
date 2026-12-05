<?php declare(strict_types=1);

namespace FixtureModules;

use Silent\Core\Setup\CoreSetup;
use Symfony\Component\DependencyInjection\ContainerInterface;

final class AppSetup extends CoreSetup
{
    public static function modules(ContainerInterface $container): array
    {
        return [\FixtureModulesCode\CodeModule::class];
    }
}
