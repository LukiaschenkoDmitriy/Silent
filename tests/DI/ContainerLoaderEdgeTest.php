<?php declare(strict_types=1);

namespace Tests\DI;

use PHPUnit\Framework\TestCase;
use Silent\Core\Database\Database;
use Silent\Core\DI\Container;
use Silent\Core\DI\ContainerLoader;
use Silent\Core\Env\Env;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Tests\Fixtures\DI\ParamsSetup\NoModulesSetup;
use Tests\Fixtures\DI\ParamsSetup\ParamsSetup;
use Tests\Fixtures\Module\ModuleFixture\ModuleFixture;

/** Without a database: the code of the Setup alone decides */
final class ContainerLoaderEdgeTest extends TestCase
{
    private ?string $url = null;
    private ?string $fallbackUrl = null;

    protected function setUp(): void
    {
        $this->url = Env::get(Database::ENV);
        $this->fallbackUrl = Env::get('DATABASE_URL');
        Env::set(Database::ENV, '');
        Env::set('DATABASE_URL', '');
    }

    protected function tearDown(): void
    {
        Env::set(Database::ENV, $this->url ?? '');
        Env::set('DATABASE_URL', $this->fallbackUrl ?? '');
    }

    public function testWithoutADatabaseModulesAreTheCode(): void
    {
        $modules = ['A\Module', 'B\Module' => ['x' => 1]];

        self::assertSame($modules, ContainerLoader::withDatabase(ParamsSetup::class, '/nowhere', $modules));
        self::assertSame([], ContainerLoader::withDatabase(ParamsSetup::class, '/nowhere', []));
    }

    public function testModuleParamsReachTheModule(): void
    {
        $container = new Container();

        ContainerLoader::loadSetup($container, ParamsSetup::class);

        /** @var ModuleFixture $module */
        $module = $container->get(ModuleFixture::class);
        self::assertSame(['speed' => 3], $module->getParams());
        self::assertInstanceOf(ParamsSetup::class, $container->get(ParamsSetup::class));
        self::assertSame($module, $container->get(ParamsSetup::class)->getModule(ModuleFixture::class));
    }

    public function testSetupParametersAndAlias(): void
    {
        $container = new Container();

        ContainerLoader::loadSetup($container, NoModulesSetup::class);

        $dir = dirname(__DIR__) . '/Fixtures/DI';
        self::assertSame($dir, $container->getParameter('webdriver.project_dir'));
        self::assertSame($dir, $container->getParameter('silent.project_dir'));
        self::assertSame($container, $container->get(ContainerInterface::class));
        self::assertNull($container->get(NoModulesSetup::class)->getModule(ModuleFixture::class));
    }

    public function testAModuleWithoutParamsGetsNull(): void
    {
        $container = new Container();
        ContainerLoader::loadModule($container, ModuleFixture::class);
        $container->compile(true);

        self::assertNull($container->get(ModuleFixture::class)->getParams());
    }

    public function testLoadServicesOfADirectoryWithoutConfig(): void
    {
        $container = new ContainerBuilder();
        $before = array_keys($container->getDefinitions());

        ContainerLoader::loadServices($container, '/nonexistent/dir');
        ContainerLoader::loadServices($container, sys_get_temp_dir());

        self::assertSame($before, array_keys($container->getDefinitions()));
    }

    public function testLoadGivesTheConfigDirLocator(): void
    {
        $seen = null;

        ContainerLoader::load(static function (ContainerBuilder $b, FileLocator $locator) use (&$seen): void {
            $seen = $locator->locate('load.php');
        }, new ContainerBuilder(), dirname(__DIR__) . '/Fixtures/Module');

        self::assertSame(realpath(dirname(__DIR__) . '/Fixtures/Module/config/load.php'), realpath($seen));
    }

    public function testAMissingModuleClass(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Class Nope\Module not implements ModuleInterface');

        ContainerLoader::loadModule(new ContainerBuilder(), 'Nope\Module');
    }

    public function testAMissingSetupClass(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Class Nope\Setup not implements SetupInterface');

        ContainerLoader::loadSetup(new ContainerBuilder(), 'Nope\Setup');
    }

    public function testTheSilentContainerLoadsItsOwnServices(): void
    {
        self::assertTrue((new Container())->has(\Symfony\Component\EventDispatcher\EventDispatcherInterface::class));
    }
}
