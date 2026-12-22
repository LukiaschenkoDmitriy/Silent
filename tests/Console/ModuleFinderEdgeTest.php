<?php declare(strict_types=1);

namespace Tests\Console;

use PHPUnit\Framework\TestCase;
use Silent\Console\Module\ModuleFinder;
use Silent\Console\Module\ModuleInfo;

final class ModuleFinderEdgeTest extends TestCase
{
    private const PROJECT = __DIR__ . '/../Fixtures/Console/FinderProject';
    private const NS = 'Tests\Fixtures\Console\FinderProject\modules\\';

    private ?string $tmp = null;

    protected function tearDown(): void
    {
        if ($this->tmp !== null) {
            exec('rm -rf ' . escapeshellarg($this->tmp));
        }
    }

    /** @return array<string, ModuleInfo> class => info */
    private static function found(): array
    {
        $byClass = [];
        foreach ((new ModuleFinder(self::PROJECT))->find() as $module) {
            $byClass[$module->class] = $module;
        }

        return $byClass;
    }

    public function testFindReportsModulesAndTheirProblems(): void
    {
        $found = self::found();

        self::assertSame([
            'FixtureFinderUnloaded\UnloadedModule',
            self::NS . 'Alpha\src\AlphaModule',
            self::NS . 'Broken\src\BrokenModule',
            self::NS . 'Dup1\src\SameModule',
            self::NS . 'Dup2\src\SameModule',
        ], array_keys($found), 'sorted; abstract classes, non modules and config/ left out');

        $alpha = $found[self::NS . 'Alpha\src\AlphaModule'];
        self::assertSame('Alpha does a', $alpha->description);
        self::assertNull($alpha->error);
        self::assertSame(ModuleInfo::SOURCE_LOCAL, $alpha->source);
        self::assertSame('acme/alpha-module', $alpha->package());
        self::assertSame('AlphaModule', $alpha->shortName());

        self::assertSame('getDescription() failed: no description', $found[self::NS . 'Broken\src\BrokenModule']->error);
        self::assertSame('class is not autoloaded', $found['FixtureFinderUnloaded\UnloadedModule']->error);
        self::assertNull($found[self::NS . 'Dup1\src\SameModule']->package(), 'no composer.json');
    }

    public function testFindInAProjectWithoutModules(): void
    {
        self::assertSame([], (new ModuleFinder(__DIR__ . '/../Fixtures/Projects/Empty'))->find());
        self::assertSame([], (new ModuleFinder('/nonexistent/project'))->find());
    }

    public function testResolveByEveryKindOfName(): void
    {
        $finder = new ModuleFinder(self::PROJECT);
        $alpha = self::NS . 'Alpha\src\AlphaModule';

        self::assertSame($alpha, $finder->resolve($alpha)?->class);
        self::assertSame($alpha, $finder->resolve('\\' . $alpha)?->class, 'leading backslash');
        self::assertSame($alpha, $finder->resolve('alphamodule')?->class, 'short name, any case');
        self::assertSame($alpha, $finder->resolve('acme/alpha-module')?->class, 'composer package');
        self::assertSame($alpha, $finder->resolve('ALPHA')?->class, 'directory under modules/');
        self::assertNull($finder->resolve('Nothing'));
        self::assertNull($finder->resolve(''));
    }

    public function testResolveAnAmbiguousShortName(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('"SameModule" names several modules');

        (new ModuleFinder(self::PROJECT))->resolve('SameModule');
    }

    public function testResolveAFullClassEvenWhenItsShortNameIsShared(): void
    {
        self::assertSame(self::NS . 'Dup2\src\SameModule', (new ModuleFinder(self::PROJECT))->resolve(self::NS . 'Dup2\src\SameModule')?->class);
        self::assertSame(self::NS . 'Dup1\src\SameModule', (new ModuleFinder(self::PROJECT))->resolve('dup1')?->class);
    }

    public function testInDirRegistersTheAutoloadOfTheModule(): void
    {
        $modules = (new ModuleFinder(self::PROJECT))->inDir(__DIR__ . '/../Fixtures/Console/FinderLate/Late', ModuleInfo::SOURCE_VENDOR);

        self::assertCount(1, $modules);
        self::assertSame('FixtureFinderLate\LateModule', $modules[0]->class);
        self::assertSame('late', $modules[0]->description);
        self::assertSame(ModuleInfo::SOURCE_VENDOR, $modules[0]->source);
        self::assertSame('acme/late', $modules[0]->package());
    }

    public function testInDirOfAnEmptyDirectory(): void
    {
        $this->tmp = sys_get_temp_dir() . '/silent-finder-' . bin2hex(random_bytes(4));
        mkdir($this->tmp);

        self::assertSame([], (new ModuleFinder(self::PROJECT))->inDir($this->tmp, ModuleInfo::SOURCE_LOCAL));
    }

    public function testVendorDirsKeepOnlyInstalledSilentModules(): void
    {
        $dirs = ModuleFinder::vendorDirs(__DIR__ . '/../Fixtures/Console/AutoloadProject');

        self::assertSame([realpath(__DIR__ . '/../Fixtures/Console/AutoloadProject/vendor/acme/vmod')], $dirs);
    }

    public function testVendorDirsOfOddInstalledJson(): void
    {
        $this->tmp = sys_get_temp_dir() . '/silent-vendor-' . bin2hex(random_bytes(4));
        mkdir($this->tmp . '/vendor/composer', 0775, true);
        mkdir($this->tmp . '/vendor/acme/m', 0775, true);
        $installed = $this->tmp . '/vendor/composer/installed.json';

        self::assertSame([], ModuleFinder::vendorDirs($this->tmp . '/nothing-here'));

        // composer 1: a plain list
        file_put_contents($installed, '[{"type": "silent-module", "install-path": "../acme/m"}]');
        self::assertSame([realpath($this->tmp . '/vendor/acme/m')], ModuleFinder::vendorDirs($this->tmp));

        foreach (['', 'not json', '"a string"', '{"packages": "nope"}', '{"packages": []}'] as $content) {
            file_put_contents($installed, $content);
            self::assertSame([], ModuleFinder::vendorDirs($this->tmp), "installed.json: $content");
        }
    }

    public function testModuleInfoOfAGlobalClass(): void
    {
        $info = new ModuleInfo('Bare', '/nonexistent', ModuleInfo::SOURCE_LOCAL);

        self::assertSame('Bare', $info->shortName());
        self::assertNull($info->package());
        self::assertSame('', $info->description);
        self::assertNull($info->error);
    }
}
