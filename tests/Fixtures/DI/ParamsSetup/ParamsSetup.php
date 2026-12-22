<?php declare(strict_types=1);

namespace Tests\Fixtures\DI\ParamsSetup;

use Silent\Core\Setup\CoreSetup;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Tests\Fixtures\Module\ModuleFixture\ModuleFixture;

/** A module given with params (class => params), for ContainerLoaderEdgeTest */
final class ParamsSetup extends CoreSetup
{
    public static function modules(ContainerInterface $container): array
    {
        return [ModuleFixture::class => ['speed' => 3]];
    }
}
