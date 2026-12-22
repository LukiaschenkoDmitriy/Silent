<?php declare(strict_types=1);

namespace FixtureConsoleSetup;

use Silent\Core\Setup\CoreSetup;
use Symfony\Component\DependencyInjection\ContainerInterface;

final class KeyedSetup extends CoreSetup
{
    public static function modules(ContainerInterface $container): array
    {
        return ['Acme\WithParams' => ['a' => 1], 'Acme\Plain'];
    }
}
