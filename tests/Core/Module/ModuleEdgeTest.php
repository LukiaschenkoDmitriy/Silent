<?php declare(strict_types=1);

namespace Tests\Core\Module;

use PHPUnit\Framework\TestCase;
use Silent\Core\Module\Module;
use Silent\Core\Module\ModuleSettings;
use Silent\Core\Module\Params\InvalidParamsException;
use Tests\Fixtures\ModuleCollection\MemorySettings;
use Tests\Fixtures\ModuleSettings\EdgeSettingsModule;
use Tests\Fixtures\Params\EdgeParams;

/** Module: its params (typed, kept until changed), its settings, what it has by default */
final class ModuleEdgeTest extends TestCase
{
    private static function module(): Module
    {
        return new class extends Module {
            public static function paramsClass(): ?string
            {
                return EdgeParams::class;
            }
        };
    }

    protected function tearDown(): void
    {
        ModuleSettings::useStore(null);
    }

    public function testDefaultsOfAModule(): void
    {
        $module = new Module();

        self::assertNull($module->getParams());
        self::assertNull($module->params());
        self::assertNull(Module::paramsClass());
        self::assertSame([], Module::collections());
        self::assertSame([], Module::actions());
        self::assertSame('', Module::getDescription());
    }

    public function testParamsAsGivenAndTyped(): void
    {
        $module = self::module();
        $module->setParams(['level' => '2', 'other' => 'x']);

        self::assertSame(['level' => '2', 'other' => 'x'], $module->getParams());
        self::assertSame(2, $module->params()->level);
        self::assertSame($module->params(), $module->params(), 'typed once');
    }

    public function testNoParamsAreTheDefaults(): void
    {
        $module = self::module();

        self::assertEquals(new EdgeParams(), $module->params());
    }

    public function testParamsThatDoNotFitThrowEachTime(): void
    {
        $module = self::module();
        $module->setParams(['level' => 99]);

        foreach ([1, 2] as $_) {
            try {
                $module->params();
                self::fail('no exception');
            } catch (InvalidParamsException $e) {
                self::assertSame(['level' => 'at most 5'], $e->errors);
            }
        }

        $module->setParams(['level' => 5]);
        self::assertSame(5, $module->params()->level, 'new params: typed again');
    }

    public function testSettingsOfTheModuleClass(): void
    {
        ModuleSettings::useStore($store = new MemorySettings());
        $store->kept[EdgeSettingsModule::class] = ['limit' => 8];

        self::assertSame(8, EdgeSettingsModule::settings()->limit);
        self::assertNotSame(EdgeSettingsModule::settings(), EdgeSettingsModule::settings(), 'read again each time');
    }
}
