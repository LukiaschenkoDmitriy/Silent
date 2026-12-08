<?php declare(strict_types=1);

namespace Tests\Core\Module;

use PHPUnit\Framework\TestCase;
use Silent\Core\Module\SessionHooks;
use Tests\Fixtures\ModuleAction\ActionModule;
use Tests\Fixtures\Module\SpyModule\SpyModule;

final class SessionHooksTest extends TestCase
{
    public function testAModuleWithOnlyActionsHasNone(): void
    {
        self::assertFalse(SessionHooks::of(ActionModule::class));
        self::assertSame([], SessionHooks::list(ActionModule::class));
    }

    public function testHooksOfItsOwn(): void
    {
        self::assertTrue(SessionHooks::of(SpyModule::class));
        self::assertContains('listeners', SessionHooks::list(SpyModule::class));
        self::assertContains('capabilities', SessionHooks::list(SpyModule::class));
    }

    public function testNotAModule(): void
    {
        self::assertFalse(SessionHooks::of(\stdClass::class));
        self::assertFalse(SessionHooks::of('No\Such\Module'));
    }
}
