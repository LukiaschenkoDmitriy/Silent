<?php declare(strict_types=1);

namespace Tests\Core\Module;

use PHPUnit\Framework\TestCase;
use Silent\Core\Module\ModuleSettings;
use Tests\Fixtures\ModuleCollection\MemorySettings;
use Tests\Fixtures\ModuleCollection\SecretModule;

/** A secret setting (Param secret): described without its value, kept when saved empty */
final class ModuleSettingsSecretTest extends TestCase
{
    protected function setUp(): void
    {
        ModuleSettings::useStore(new MemorySettings());
    }

    protected function tearDown(): void
    {
        ModuleSettings::useStore(null);
    }

    public function testSecret(): void
    {
        $described = ModuleSettings::describe(SecretModule::class);
        self::assertTrue($described['fields'][0]['secret']);
        self::assertArrayNotHasKey('secret', $described['fields'][1]);
        self::assertSame(['token' => false], $described['secrets']);

        ModuleSettings::save(SecretModule::class, ['token' => '123:abc', 'chat' => '42']);
        self::assertSame('123:abc', SecretModule::settings()->token);

        $described = ModuleSettings::describe(SecretModule::class);
        self::assertNull($described['values']['token']);
        self::assertSame('42', $described['values']['chat']);
        self::assertArrayNotHasKey('token', $described['stored']);
        self::assertSame(['token' => true], $described['secrets']);

        // a client sends the form back with the secret empty: the one kept stays
        ModuleSettings::save(SecretModule::class, ['token' => '', 'chat' => '43']);
        self::assertSame('123:abc', SecretModule::settings()->token);
        ModuleSettings::save(SecretModule::class, ['token' => null, 'chat' => '44'], merge: false);
        self::assertSame('123:abc', SecretModule::settings()->token);
        self::assertSame('44', SecretModule::settings()->chat);

        // a form that leaves out what is at its default, in place of all the settings
        ModuleSettings::save(SecretModule::class, ['chat' => '45'], merge: false);
        self::assertSame('123:abc', SecretModule::settings()->token);
        self::assertSame('45', SecretModule::settings()->chat);

        ModuleSettings::save(SecretModule::class, ['token' => '999:new']);
        self::assertSame('999:new', SecretModule::settings()->token);
    }
}
