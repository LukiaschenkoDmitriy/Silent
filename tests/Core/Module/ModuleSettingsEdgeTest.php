<?php declare(strict_types=1);

namespace Tests\Core\Module;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Silent\Core\Database\DatabaseException;
use Silent\Core\Module\Module;
use Silent\Core\Module\ModuleSettings;
use Silent\Core\Module\Params\InvalidParamsException;
use Tests\Fixtures\ModuleAction\ActionModule;
use Tests\Fixtures\ModuleCollection\MemorySettings;
use Tests\Fixtures\ModuleCollection\SecretModule;
use Tests\Fixtures\ModuleSettings\EdgeSettingsModule;
use Tests\Fixtures\ModuleSettings\FailingStore;
use Tests\Fixtures\ModuleSettings\NestedSecretModule;
use Tests\Fixtures\Params\Priority;

/** ModuleSettings: defaults, save (merge / replace), reset, describe, secrets, stale values, a store that fails */
final class ModuleSettingsEdgeTest extends TestCase
{
    private MemorySettings $store;

    private const DEFAULTS = ['limit' => 5, 'name' => 'default', 'note' => null, 'priority' => 1, 'tags' => [], 'enabled' => true];

    protected function setUp(): void
    {
        ModuleSettings::useStore($this->store = new MemorySettings());
    }

    protected function tearDown(): void
    {
        ModuleSettings::useStore(null);
    }

    /** @return ?array<string, mixed> what the store keeps for the module */
    private function kept(string $module = EdgeSettingsModule::class): ?array
    {
        return $this->store->kept[$module] ?? null;
    }

    public function testTheStoreGiven(): void
    {
        self::assertSame($this->store, ModuleSettings::store());
    }

    public function testDefaultsWhenNothingIsKept(): void
    {
        self::assertSame(self::DEFAULTS, ModuleSettings::values(EdgeSettingsModule::class));
        self::assertSame([], ModuleSettings::stored(EdgeSettingsModule::class));
        $settings = EdgeSettingsModule::settings();
        self::assertSame([5, Priority::Low, true], [$settings->limit, $settings->priority, $settings->enabled]);
    }

    public function testAModuleWithoutSettings(): void
    {
        self::assertNull(ModuleSettings::of(ActionModule::class));
        self::assertNull(ModuleSettings::values(ActionModule::class));
        self::assertNull(ModuleSettings::describe(ActionModule::class));
        self::assertNull(Module::settings());
        self::assertNull(Module::settingsClass());

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('has no settings');
        ModuleSettings::save(ActionModule::class, ['x' => 1]);
    }

    public function testSaveKeepsTheGivenInTheirTypes(): void
    {
        $all = ModuleSettings::save(EdgeSettingsModule::class, ['enabled' => 'off', 'tags' => 'a', 'priority' => '2', 'limit' => '7', 'bogus' => 1]);

        self::assertSame(['limit' => 7, 'priority' => 2, 'tags' => ['a'], 'enabled' => false], $this->kept(), 'in the order of the class, unknown keys left out');
        self::assertSame(['limit' => 7, 'name' => 'default', 'note' => null, 'priority' => 2, 'tags' => ['a'], 'enabled' => false], $all);
        self::assertSame($all, ModuleSettings::values(EdgeSettingsModule::class));
        self::assertSame(Priority::High, EdgeSettingsModule::settings()->priority);
    }

    public function testMergeAndReplace(): void
    {
        ModuleSettings::save(EdgeSettingsModule::class, ['limit' => 2, 'name' => 'a']);
        ModuleSettings::save(EdgeSettingsModule::class, ['name' => 'b']);
        self::assertSame(['limit' => 2, 'name' => 'b'], $this->kept());

        ModuleSettings::save(EdgeSettingsModule::class, ['tags' => ['x', 'y']], merge: false);
        self::assertSame(['tags' => ['x', 'y']], $this->kept());

        ModuleSettings::save(EdgeSettingsModule::class, [], merge: false);
        self::assertNull($this->kept(), 'nothing given in place of all: nothing kept');
        self::assertArrayNotHasKey(EdgeSettingsModule::class, $this->store->kept);
    }

    public function testSaveNothingOverWhatIsKept(): void
    {
        ModuleSettings::save(EdgeSettingsModule::class, ['limit' => 9]);
        self::assertSame(['limit' => 9, 'name' => 'default', 'note' => null, 'priority' => 1, 'tags' => [], 'enabled' => true], ModuleSettings::save(EdgeSettingsModule::class, []));
        self::assertSame(['limit' => 9], $this->kept());
    }

    public function testNullForANullableSetting(): void
    {
        ModuleSettings::save(EdgeSettingsModule::class, ['note' => 'n']);
        ModuleSettings::save(EdgeSettingsModule::class, ['note' => null]);

        self::assertNull(EdgeSettingsModule::settings()->note);
    }

    public function testASaveThatDoesNotFitKeepsWhatWasKept(): void
    {
        ModuleSettings::save(EdgeSettingsModule::class, ['limit' => 3]);

        foreach ([['limit' => 11], ['limit' => 0], ['limit' => 'many'], ['priority' => 5], ['enabled' => 'perhaps'], ['tags' => ['k' => 'v']], ['name' => ['x']]] as $bad) {
            try {
                ModuleSettings::save(EdgeSettingsModule::class, $bad);
                self::fail('saved ' . json_encode($bad));
            } catch (InvalidParamsException $e) {
                self::assertSame([array_key_first($bad)], array_keys($e->errors));
            }
        }
        self::assertSame(['limit' => 3], $this->kept());
    }

    public function testReset(): void
    {
        ModuleSettings::save(EdgeSettingsModule::class, ['limit' => 3]);
        ModuleSettings::reset(EdgeSettingsModule::class);

        self::assertNull($this->kept());
        self::assertSame(self::DEFAULTS, ModuleSettings::values(EdgeSettingsModule::class));
        ModuleSettings::reset(EdgeSettingsModule::class); // nothing kept: still fine
        self::assertSame([], $this->store->kept);
    }

    public function testModulesKeepTheirOwn(): void
    {
        ModuleSettings::save(EdgeSettingsModule::class, ['limit' => 3]);
        ModuleSettings::save(SecretModule::class, ['chat' => '1']);
        ModuleSettings::reset(SecretModule::class);

        self::assertSame(['limit' => 3], $this->kept());
    }

    public function testDescribe(): void
    {
        ModuleSettings::save(EdgeSettingsModule::class, ['limit' => '4', 'tags' => ['t']]);
        $described = ModuleSettings::describe(EdgeSettingsModule::class);

        self::assertSame(['limit', 'name', 'note', 'priority', 'tags', 'enabled'], array_column($described['fields'], 'name'));
        self::assertSame(['limit' => 4, 'name' => 'default', 'note' => null, 'priority' => 1, 'tags' => ['t'], 'enabled' => true], $described['values']);
        self::assertSame(['limit' => 4, 'tags' => ['t']], $described['stored']);
        self::assertArrayNotHasKey('secrets', $described, 'no secrets: no key');
        self::assertSame([1 => 'Not urgent', 2 => 'Urgent'], $described['fields'][3]['options']);
    }

    public function testRenamedSettingIsLeftOutAtTheNextSave(): void
    {
        $this->store->kept[EdgeSettingsModule::class] = ['old' => 'x', 'limit' => 2];

        self::assertSame(2, EdgeSettingsModule::settings()->limit, 'an unknown key does not stop a read');
        ModuleSettings::save(EdgeSettingsModule::class, ['name' => 'n']);
        self::assertSame(['limit' => 2, 'name' => 'n'], $this->kept());
    }

    public function testAStaleValueIsToldAndCanBeFixed(): void
    {
        $this->store->kept[EdgeSettingsModule::class] = ['limit' => 99, 'name' => 'kept'];

        try {
            ModuleSettings::of(EdgeSettingsModule::class);
            self::fail('a stale value read');
        } catch (InvalidParamsException $e) {
            self::assertSame(['limit' => 'at most 10'], $e->errors);
        }
        // describe() still answers, with what is kept
        $described = ModuleSettings::describe(EdgeSettingsModule::class);
        self::assertSame(['limit' => 99, 'name' => 'kept'], $described['stored']);
        self::assertSame(99, $described['values']['limit']);

        // giving the stale one a value that fits, in place of all or over the others, mends it
        ModuleSettings::save(EdgeSettingsModule::class, ['limit' => 10]);
        self::assertSame(['limit' => 10, 'name' => 'kept'], $this->kept());

        $this->store->kept[EdgeSettingsModule::class] = ['priority' => 9];
        ModuleSettings::save(EdgeSettingsModule::class, ['name' => 'x'], merge: false);
        self::assertSame(['name' => 'x'], $this->kept());

        $this->store->kept[EdgeSettingsModule::class] = ['priority' => 9];
        ModuleSettings::reset(EdgeSettingsModule::class);
        self::assertSame(self::DEFAULTS, ModuleSettings::values(EdgeSettingsModule::class));
    }

    // Bug: ModuleSettings::save() merges the stale stored value and ModuleSettings::of() maps it: one stale value blocks every later save and read
    #[Group('known-bug')]
    public function testOneStaleValueDoesNotBlockTheOthers(): void
    {
        $this->store->kept[EdgeSettingsModule::class] = ['limit' => 99];

        ModuleSettings::save(EdgeSettingsModule::class, ['name' => 'x']);
        self::assertSame('x', EdgeSettingsModule::settings()->name);
    }

    // Bug: ModuleSettings::save() keeps a null given for a non-nullable setting as the default of today, not as "not kept"
    #[Group('known-bug')]
    public function testNullForANonNullableSettingForgetsIt(): void
    {
        ModuleSettings::save(EdgeSettingsModule::class, ['name' => 'mine', 'limit' => 2]);
        ModuleSettings::save(EdgeSettingsModule::class, ['name' => null]);

        self::assertSame(['limit' => 2], $this->kept(), 'null: back to the default of the class, whatever it becomes');
    }

    public function testAStoreThatCannotBeRead(): void
    {
        ModuleSettings::useStore(new FailingStore());

        self::assertSame([], ModuleSettings::stored(EdgeSettingsModule::class));
        self::assertSame(self::DEFAULTS, ModuleSettings::values(EdgeSettingsModule::class));
        self::assertSame([], ModuleSettings::describe(EdgeSettingsModule::class)['stored']);

        $this->expectException(DatabaseException::class);
        ModuleSettings::save(EdgeSettingsModule::class, ['limit' => 2]);
    }

    public function testResetOnAStoreThatCannotWrite(): void
    {
        ModuleSettings::useStore(new FailingStore());

        $this->expectException(DatabaseException::class);
        ModuleSettings::reset(EdgeSettingsModule::class);
    }

    public function testTopLevelSecretEdges(): void
    {
        // nothing kept and none given: nothing kept, even in place of all
        ModuleSettings::save(SecretModule::class, ['token' => ''], merge: false);
        self::assertNull($this->kept(SecretModule::class));
        self::assertSame(['token' => false], ModuleSettings::describe(SecretModule::class)['secrets']);

        // "0" is a value, not empty
        ModuleSettings::save(SecretModule::class, ['token' => '0']);
        self::assertSame('0', SecretModule::settings()->token);
        self::assertSame(['token' => true], ModuleSettings::describe(SecretModule::class)['secrets']);

        // the values of describe() never have it, the result of save() does (the client asked)
        self::assertNull(ModuleSettings::describe(SecretModule::class)['values']['token']);
        self::assertSame('0', ModuleSettings::save(SecretModule::class, ['chat' => 'c'])['token']);

        // reset forgets it
        ModuleSettings::reset(SecretModule::class);
        self::assertNull(SecretModule::settings()->token);
        self::assertSame(['token' => false], ModuleSettings::describe(SecretModule::class)['secrets']);
    }

    public function testASecretKeptEmptyIsNotSet(): void
    {
        $this->store->kept[SecretModule::class] = ['token' => '', 'chat' => 'x'];

        self::assertSame(['token' => false], ModuleSettings::describe(SecretModule::class)['secrets']);
        ModuleSettings::save(SecretModule::class, ['token' => 'new']);
        self::assertSame('new', SecretModule::settings()->token);
    }

    public function testATopLevelSecretBesideAnObject(): void
    {
        ModuleSettings::save(NestedSecretModule::class, ['apiKey' => 'k-1', 'host' => 'h']);
        $described = ModuleSettings::describe(NestedSecretModule::class);

        self::assertSame(['apiKey' => true], $described['secrets']);
        self::assertNull($described['values']['apiKey']);
        self::assertArrayNotHasKey('apiKey', $described['stored']);
        self::assertSame('h', $described['values']['host']);

        ModuleSettings::save(NestedSecretModule::class, ['apiKey' => '', 'host' => 'h2']);
        self::assertSame('k-1', ModuleSettings::of(NestedSecretModule::class)->apiKey);
        self::assertTrue($described['fields'][1]['fields'][1]['secret'], 'the secret of the object is described as one');
    }

    // Bug: ModuleSettings::describe() hides only top-level secrets (secrets() reads the top fields): the password of an object is given out
    #[Group('known-bug')]
    public function testASecretInsideAnObjectIsNotGivenOut(): void
    {
        ModuleSettings::save(NestedSecretModule::class, ['login' => ['user' => 'ann', 'password' => 'p@ss']]);
        $described = ModuleSettings::describe(NestedSecretModule::class);

        self::assertStringNotContainsString('p@ss', (string) json_encode($described));
    }

    // Bug: ModuleSettings::save() keeps only top-level secrets: an object sent back with its secret empty wipes the one kept
    #[Group('known-bug')]
    public function testASecretInsideAnObjectIsKeptWhenSentEmpty(): void
    {
        ModuleSettings::save(NestedSecretModule::class, ['login' => ['user' => 'ann', 'password' => 'p@ss']]);
        ModuleSettings::save(NestedSecretModule::class, ['login' => ['user' => 'bob', 'password' => '']]);

        $login = ModuleSettings::of(NestedSecretModule::class)->login;
        self::assertSame('bob', $login?->user);
        self::assertSame('p@ss', $login?->password);
    }
}
