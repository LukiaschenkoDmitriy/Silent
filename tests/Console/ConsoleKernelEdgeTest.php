<?php declare(strict_types=1);

namespace Tests\Console;

use PHPUnit\Framework\TestCase;
use Silent\Console\ConsoleKernel;
use Silent\Console\Support\SetupFinder;
use Silent\Core\Database\Database;
use Silent\Core\Env\Env;
use Silent\Core\Project;

/** Broken modules and Setup lookup, without a database */
final class ConsoleKernelEdgeTest extends TestCase
{
    private const KERNEL = __DIR__ . '/../Fixtures/Console/KernelProject';
    private const SETUP = __DIR__ . '/../Fixtures/Console/SetupProject';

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

    public function testBrokenModulesAreSkippedWithAWarning(): void
    {
        $kernel = new ConsoleKernel(self::KERNEL);
        $application = $kernel->createApplication();

        self::assertTrue($application->has('fixture:good'), 'the good module still loads');
        $warnings = $kernel->warnings();
        self::assertCount(2, $warnings);
        self::assertStringContainsString('Module "Bad" skipped: bad services', $warnings[0]);
        self::assertStringContainsString('Module "Ghost" skipped: class FixtureConsoleKernelGhost\NotThere is not autoloaded', $warnings[1]);
    }

    public function testTheKernelSetsTheProjectDir(): void
    {
        new ConsoleKernel(self::KERNEL . '/');

        self::assertSame(rtrim(self::KERNEL, '/'), Project::dir());
    }

    public function testBuiltInCommandsAreThere(): void
    {
        $application = (new ConsoleKernel(self::KERNEL))->createApplication();

        self::assertSame('Silent', $application->getName());
        self::assertTrue($application->has('list'));
        self::assertFalse($application->has('fixture:nothing'));
    }

    public function testFindSkipsFilesThatOnlyMentionCoreSetupAsAClassLater(): void
    {
        // a file that mentions CoreSetup is a candidate; resolve() drops what does not extend it
        self::assertSame(['FixtureConsoleSetup\Deep\FailingSetup', 'FixtureConsoleSetup\KeyedSetup', 'FixtureConsoleSetup\Mentions'], SetupFinder::find(self::SETUP));
        self::assertSame([], SetupFinder::find('/nonexistent/dir'));
    }

    public function testCodeModulesKeyedAndFailing(): void
    {
        self::assertSame([
            'FixtureConsoleSetup\Deep\FailingSetup' => [],
            'FixtureConsoleSetup\KeyedSetup' => ['Acme\WithParams', 'Acme\Plain'],
        ], SetupFinder::codeModules(self::SETUP));
        self::assertSame([], SetupFinder::codeModules('/nonexistent/dir'));
    }

    public function testResolveAnUnknownGivenClass(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Nope\Setup is not loadable or does not extend');

        SetupFinder::resolve(self::SETUP, '\Nope\Setup');
    }

    public function testResolveListsOnlyLoadableSetups(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Several Setup classes, pass one: FixtureConsoleSetup\Deep\FailingSetup, FixtureConsoleSetup\KeyedSetup');

        SetupFinder::resolve(self::SETUP);
    }
}
