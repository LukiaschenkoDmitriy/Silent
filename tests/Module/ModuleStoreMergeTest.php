<?php declare(strict_types=1);

namespace Tests\Module;

use PHPUnit\Framework\TestCase;
use Silent\Console\Module\ModuleInstaller;
use Silent\Core\Database\Entity\InstalledModule;
use Silent\Core\Database\Entity\SetupModule;
use Silent\Core\Module\ModuleStore;

/** How the database changes Setup::modules() of the code (no database needed) */
final class ModuleStoreMergeTest extends TestCase
{
    private static function row(string $module, bool $enabled, mixed $params = null, int $position = 0): SetupModule
    {
        return new SetupModule('p', 'Setup', $module, $enabled, $params, $position);
    }

    public function testCodeAloneIsNormalized(): void
    {
        self::assertSame(['A' => null, 'B' => ['x' => 1]], ModuleStore::merge(['A', 'B' => ['x' => 1]], []));
    }

    public function testOffRemovesAModuleOfTheCode(): void
    {
        self::assertSame(['B' => null], ModuleStore::merge(['A', 'B'], [self::row('A', false)]));
    }

    public function testOnAddsAfterTheCodeInPositionOrder(): void
    {
        $merged = ModuleStore::merge(['A'], [self::row('D', true, null, 2), self::row('C', true, ['c' => 1], 1)]);

        self::assertSame(['A' => null, 'C' => ['c' => 1], 'D' => null], $merged);
    }

    public function testOnReplacesParamsOfTheCodeOnlyWhenItHasSome(): void
    {
        self::assertSame(['A' => ['db' => true]], ModuleStore::merge(['A' => ['code' => true]], [self::row('A', true, ['db' => true])]));
        self::assertSame(['A' => ['code' => true]], ModuleStore::merge(['A' => ['code' => true]], [self::row('A', true)]));
    }

    public function testOffForAModuleNotInTheCodeChangesNothing(): void
    {
        self::assertSame(['A' => null], ModuleStore::merge(['A'], [self::row('Z', false)]));
    }

    /** @return iterable<string, array{string, ?string}> */
    public static function sources(): iterable
    {
        yield 'package' => ['acme/silent-proxy', InstalledModule::SOURCE_COMPOSER];
        yield 'package with version' => ['acme/silent-proxy:^2.0', InstalledModule::SOURCE_COMPOSER];
        yield 'https git' => ['https://github.com/acme/proxy-module.git', InstalledModule::SOURCE_GIT];
        yield 'https without .git' => ['https://gitlab.com/acme/proxy-module', InstalledModule::SOURCE_GIT];
        yield 'ssh git' => ['git@github.com:acme/proxy-module.git', InstalledModule::SOURCE_GIT];
        yield 'local path to a bare repo' => ['/srv/git/module.git', InstalledModule::SOURCE_GIT];
        yield 'local module' => ['One', InstalledModule::SOURCE_LOCAL];
        yield 'local module with dir' => ['modules/One', InstalledModule::SOURCE_LOCAL];
        yield 'unknown' => ['Nope', null];
        yield 'not a package' => ['Acme/Proxy', null];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('sources')]
    public function testSourceOf(string $source, ?string $expected): void
    {
        $project = sys_get_temp_dir() . '/silent-installer-' . getmypid();
        @mkdir("$project/modules/One", 0775, true);

        try {
            self::assertSame($expected, ModuleInstaller::sourceOf($source, $project));
        } finally {
            @rmdir("$project/modules/One");
            @rmdir("$project/modules");
            @rmdir($project);
        }
    }
}
