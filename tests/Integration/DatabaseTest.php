<?php declare(strict_types=1);

namespace Tests\Integration;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Silent\Console\ConsoleKernel;
use Silent\Core\Database\Database;
use Silent\Core\Database\Entity\InstalledModule;
use Silent\Core\Database\Entity\SetupModule;
use Silent\Core\DI\ContainerLoader;
use Silent\Core\Env\Env;
use Silent\Core\Module\ModuleStore;
use Silent\Core\Project;
use Symfony\Component\Console\Tester\CommandTester;
use Tests\Fixtures\Module\ModuleFixture\ModuleFixture;
use Tests\Fixtures\Module\SpyModule\SpyModule;
use Tests\Fixtures\Setup\SetupFixture\SetupFixture;

/**
 * Against the database of SILENT_DATABASE_URL (else the Postgres of docker-compose.yml): skipped when
 * there is none. Works in a project of its own (silent-test-...) and deletes its rows afterwards.
 *
 *   vendor/bin/phpunit --group db
 */
#[Group('db')]
final class DatabaseTest extends TestCase
{
    private const DEFAULT_URL = 'postgresql://silent:silent@localhost:5432/silent?serverVersion=17&charset=utf8';

    private static ?string $previousUrl = null;
    private ModuleStore $store;
    private string $project;

    public static function setUpBeforeClass(): void
    {
        self::$previousUrl = Env::get(Database::ENV);
        if (self::$previousUrl === null) {
            Env::set(Database::ENV, self::DEFAULT_URL);
        }
    }

    public static function tearDownAfterClass(): void
    {
        Env::set(Database::ENV, self::$previousUrl ?? '');
    }

    protected function setUp(): void
    {
        if (!Database::reachable($error)) {
            self::markTestSkipped("No database: $error");
        }
        $migrations = Database::migrations();
        $migrations->getMetadataStorage()->ensureInitialized();
        $latest = $migrations->getVersionAliasResolver()->resolveVersionAlias('latest');
        if (count($migrations->getMigrationPlanCalculator()->getPlanUntilVersion($latest)) > 0) {
            self::markTestSkipped('Migrations pending: bin/silent db:migrate');
        }

        $this->project = 'silent-test-' . bin2hex(random_bytes(4));
        $this->store = new ModuleStore(Database::entityManager(), $this->project);
    }

    protected function tearDown(): void
    {
        if (isset($this->project)) {
            $connection = Database::entityManager()->getConnection();
            $connection->delete('silent_setup_module', ['project' => $this->project]);
            $connection->delete('silent_installed_module', ['project' => $this->project]);
            $connection->delete('silent_module_setting', ['project' => $this->project]);
            Database::entityManager()->clear();
        }
    }

    public function testWhatAnotherProcessSavedIsSeenByALongOne(): void
    {
        // a long process (the Telegram bot) reads the settings once: its entity manager keeps the row
        $this->store->saveSettings('A\\Module', ['allowedChats' => []]);
        self::assertSame(['allowedChats' => []], $this->store->settings('A\\Module'));

        // another process (the CRM through the API) saves them: straight in the table
        Database::entityManager()->getConnection()->update(
            'silent_module_setting',
            ['settings' => json_encode(['allowedChats' => ['42']])],
            ['project' => $this->project, 'module' => 'A\\Module'],
        );
        self::assertSame(['allowedChats' => ['42']], $this->store->settings('A\\Module'));

        // the same for the state of a module in a Setup
        $this->store->turn('Setup', 'A\\Module', true);
        Database::entityManager()->getConnection()->update('silent_setup_module', ['enabled' => 0], ['project' => $this->project, 'module' => 'A\\Module']);
        self::assertFalse($this->store->setupModule('Setup', 'A\\Module')?->enabled);
    }

    public function testInstalledModules(): void
    {
        $this->store->saveInstalled('B\Module', InstalledModule::SOURCE_GIT, 'https://example.com/b.git', 'abc123', 'modules/B');
        $this->store->saveInstalled('A\Module', InstalledModule::SOURCE_COMPOSER, 'acme/a', '1.0.0');
        // saving again updates
        $this->store->saveInstalled('A\Module', InstalledModule::SOURCE_COMPOSER, 'acme/a', '1.1.0');
        Database::entityManager()->clear();

        $installed = $this->store->installed();
        self::assertSame(['A\Module', 'B\Module'], array_map(static fn (InstalledModule $m): string => $m->class, $installed));
        self::assertSame('1.1.0', $installed[0]->version);
        self::assertSame('Module', $installed[0]->shortName());
        self::assertSame('modules/B', $this->store->findInstalled('B\Module')?->path);

        // another project does not see them
        self::assertSame([], (new ModuleStore(Database::entityManager(), $this->project . '-other'))->installed());
    }

    public function testTurnKeepsParamsAndPosition(): void
    {
        $this->store->turn('S', 'A', true, ['x' => 1]);
        $this->store->turn('S', 'B', true);
        $this->store->turn('S', 'A', false);
        Database::entityManager()->clear();

        $a = $this->store->setupModule('S', 'A');
        self::assertFalse($a->enabled);
        self::assertSame(['x' => 1], $a->params, 'off keeps the params for a later on');
        self::assertSame([0, 1], array_map(static fn (SetupModule $r): int => $r->position, $this->store->setupModules('S')));

        $this->store->turn('S', 'A', true, null);
        Database::entityManager()->clear();
        self::assertNull($this->store->setupModule('S', 'A')->params, 'null goes back to the params of the code');

        self::assertTrue($this->store->reset('S', 'A'));
        self::assertFalse($this->store->reset('S', 'A'));
        self::assertNull($this->store->setupModule('S', 'A'));
    }

    public function testRemoveForgetsEverySetup(): void
    {
        $this->store->saveInstalled('A', InstalledModule::SOURCE_LOCAL);
        $this->store->turn('S1', 'A', true);
        $this->store->turn('S2', 'A', false);
        $this->store->turn('S1', 'B', true);

        $this->store->removeInstalled('A');

        self::assertNull($this->store->findInstalled('A'));
        self::assertSame(['B'], array_map(static fn (SetupModule $r): string => $r->module, $this->store->setupModules()));
    }

    public function testSetupGetsTheModulesOfTheDatabase(): void
    {
        putenv("SILENT_PROJECT={$this->project}");
        try {
            $this->store->turn(SetupFixture::class, ModuleFixture::class, false);
            $this->store->turn(SetupFixture::class, SpyModule::class, true, ['spy' => true]);
            $this->store->turn(SetupFixture::class, 'Gone\Module', true);
            $this->store->saveInstalled('Gone\Module', InstalledModule::SOURCE_LOCAL);
            $code = SetupFixture::modules(new \Silent\Core\DI\Container());

            // ModuleFixture off; SpyModule on but not installed and Gone installed but not loading: skipped
            self::assertSame([], ContainerLoader::withDatabase(SetupFixture::class, dirname(__DIR__, 2), $code));

            $this->store->saveInstalled(SpyModule::class, InstalledModule::SOURCE_LOCAL);
            self::assertSame([SpyModule::class => ['spy' => true]], ContainerLoader::withDatabase(SetupFixture::class, dirname(__DIR__, 2), $code));
        } finally {
            putenv('SILENT_PROJECT');
        }
    }

    public function testConsoleLoadsCommandsOfModulesInUseOnly(): void
    {
        $dir = dirname(__DIR__) . '/Fixtures/Projects/Modules';
        putenv("SILENT_PROJECT={$this->project}");
        try {
            $this->store->saveInstalled('FixtureModulesInstalled\InstalledModule', InstalledModule::SOURCE_LOCAL, path: 'modules/Installed');
            $this->store->turn('FixtureModules\AppSetup', 'FixtureModulesEnabled\EnabledModule', true);

            $kernel = new ConsoleKernel($dir);
            $application = $kernel->createApplication();

            // Code: in Setup::modules(), Installed: module:install, Enabled: module:on without install, Idle: nothing
            self::assertTrue($application->has('fixture:code'));
            self::assertTrue($application->has('fixture:installed'));
            self::assertFalse($application->has('fixture:enabled'));
            self::assertFalse($application->has('fixture:idle'));
            self::assertSame([], $kernel->warnings());

            // module:on takes only an installed module, also one of the code
            $on = static function (string $module) use ($application): int {
                $tester = new CommandTester($application->find('module:on'));

                return $tester->execute(['module' => $module, '--setup' => 'FixtureModules\AppSetup'], ['interactive' => false]);
            };
            self::assertSame(1, $on('Idle'));
            self::assertNull($this->store->setupModule('FixtureModules\AppSetup', 'FixtureModulesIdle\IdleModule'));
            self::assertSame(0, $on('Installed'));
            self::assertSame(1, $on('Code'));
        } finally {
            putenv('SILENT_PROJECT');
            Project::setDir(dirname(__DIR__, 2));
        }
    }
}
