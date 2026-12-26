<?php declare(strict_types=1);

namespace Tests\Core;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Silent\Core\Database\Entity\StoredSetup;
use Silent\Core\Module\BaseModule;
use Silent\Core\Module\Module;
use Silent\Core\Project;
use Silent\Core\Setup\DatabaseSetup;
use Silent\Core\Setup\SetupOptions;

#[BaseModule]
final class BaseFixture extends Module {}

/** A space of a project: what a user of a client has for themself */
final class SpaceTest extends TestCase
{
    protected function setUp(): void
    {
        Project::setDir('/srv/shop');
        Project::setSpace(null);
    }

    protected function tearDown(): void
    {
        Project::setSpace(null);
        DatabaseSetup::choose(null);
    }

    public function testHasItsOwnKeyAndFiles(): void
    {
        self::assertSame('shop', Project::key());
        Project::setSpace('u12');
        self::assertSame('shop#u12', Project::key());
        self::assertSame('shop', Project::baseKey());
        self::assertSame('/srv/shop/var/spaces/u12/telegram', Project::varDir('telegram'));
        self::assertSame('/srv/shop/var/api', Project::sharedDir('api'));
        self::assertSame('u12', trim((string) shell_exec('echo $SILENT_SPACE')), 'the processes a module starts are in it too');
        Project::setSpace('');
        self::assertSame('/srv/shop/var/telegram', Project::varDir('telegram'));
    }

    public function testSeesOnlyItsOwn(): void
    {
        self::assertTrue(Project::sees('shop'));
        self::assertTrue(Project::sees(null), 'a session of another program');
        self::assertTrue(Project::sees('other'));
        self::assertFalse(Project::sees('shop#u12'));
        Project::setSpace('u1');
        self::assertTrue(Project::sees('shop#u1'));
        foreach (['shop#u12', 'shop', 'other', null] as $key) {
            self::assertFalse(Project::sees($key));
        }
    }

    #[DataProvider('wrongNames')]
    public function testAWrongNameIsNotTheProjectItself(string $name): void
    {
        try {
            Project::setSpace($name);
            self::fail('taken');
        } catch (\InvalidArgumentException) {
            self::assertNull(Project::space());
        }
        putenv(Project::ENV_SPACE . "=$name");
        $this->expectException(\InvalidArgumentException::class);
        Project::key();
    }

    public static function wrongNames(): iterable
    {
        yield ['../u1'];
        yield ['U1'];
        yield ["u1\n"];
        yield ['u1#u2'];
        yield [str_repeat('a', 33)];
    }

    public function testABaseModuleSaysSo(): void
    {
        self::assertTrue(BaseModule::is(BaseFixture::class));
        self::assertFalse(BaseModule::is(Module::class));
        self::assertFalse(BaseModule::is('Nope'));
    }

    public function testASetupWithoutCodeIsTheChosenOne(): void
    {
        DatabaseSetup::choose(new StoredSetup('shop', 'Offers', options: SetupOptions::REPLACE));
        self::assertSame('Offers', DatabaseSetup::key());
        self::assertSame(SetupOptions::REPLACE, DatabaseSetup::options());
        self::assertSame('/srv/shop', DatabaseSetup::projectDir());
        DatabaseSetup::choose(null);
        $this->expectException(\LogicException::class);
        DatabaseSetup::key();
    }
}
