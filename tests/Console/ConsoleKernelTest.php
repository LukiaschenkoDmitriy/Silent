<?php declare(strict_types=1);

namespace Tests\Console;

use PHPUnit\Framework\TestCase;
use Silent\Console\ConsoleKernel;
use Silent\Console\Module\ModuleFinder;
use Silent\Console\Support\SetupFinder;
use Silent\Core\Database\Database;
use Silent\Core\Env\Env;
use Silent\Core\Project;

/** Commands of modules without a database; with one: Tests\Integration\DatabaseTest */
final class ConsoleKernelTest extends TestCase
{
    private const PROJECT = __DIR__ . '/../Fixtures/Projects/Modules';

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
        Project::setDir(dirname(__DIR__, 2));
    }

    public function testWithoutDatabaseEveryModuleLoads(): void
    {
        $kernel = new ConsoleKernel(self::PROJECT);
        $application = $kernel->createApplication();

        foreach (['fixture:code', 'fixture:installed', 'fixture:enabled', 'fixture:idle'] as $name) {
            self::assertTrue($application->has($name), $name);
        }
        self::assertSame([], $kernel->warnings());
    }

    public function testUnreachableDatabaseLoadsEveryModuleWithAWarning(): void
    {
        Env::set(Database::ENV, 'postgresql://silent:silent@127.0.0.1:1/silent?serverVersion=17');

        $kernel = new ConsoleKernel(self::PROJECT);
        $application = $kernel->createApplication();

        self::assertTrue($application->has('fixture:idle'));
        self::assertCount(1, $kernel->warnings());
        self::assertStringContainsString('Database unreachable', $kernel->warnings()[0]);
    }

    public function testOnlyModuleClassesAreLoaded(): void
    {
        // modules/Code/src/Kernel.php extends a class that does not exist: loading it would be fatal
        $modules = (new ModuleFinder(self::PROJECT))->find();

        self::assertSame(
            ['FixtureModulesCode\CodeModule', 'FixtureModulesEnabled\EnabledModule', 'FixtureModulesIdle\IdleModule', 'FixtureModulesInstalled\InstalledModule'],
            array_map(static fn ($m): string => $m->class, $modules),
        );
        self::assertSame([null, null, null, null], array_map(static fn ($m): ?string => $m->error, $modules));
        self::assertFalse(class_exists('FixtureModulesCode\Kernel', false));
    }

    public function testCodeModulesOfEachSetup(): void
    {
        self::assertSame(['FixtureModules\AppSetup' => ['FixtureModulesCode\CodeModule']], SetupFinder::codeModules(self::PROJECT));
        self::assertSame(['FixtureTwo\ASetup' => [], 'FixtureTwo\BSetup' => []], SetupFinder::codeModules(__DIR__ . '/../Fixtures/Projects/Two'));
    }
}
