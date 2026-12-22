<?php declare(strict_types=1);

namespace Tests\Core\ModuleCollection;

use PHPUnit\Framework\TestCase;
use Silent\Core\Module\ModuleSettings;
use Silent\Core\Module\Params\InvalidParamsException;
use Silent\Core\ModuleAction\ActionFailedException;
use Silent\Core\ModuleCollection\ModuleCollections;
use Tests\Fixtures\ModuleAction\ActionModule;
use Tests\Fixtures\ModuleCollection\MemorySettings;
use Tests\Fixtures\ModuleCollection\Notes;
use Tests\Fixtures\ModuleCollection\NotesModule;

final class ModuleCollectionsTest extends TestCase
{
    private MemorySettings $store;

    protected function setUp(): void
    {
        Notes::$notes = ['a' => ['size' => 2048, 'state' => 'old'], 'b' => ['size' => 1, 'state' => 'new']];
        ModuleSettings::useStore($this->store = new MemorySettings());
    }

    protected function tearDown(): void
    {
        ModuleSettings::useStore(null);
    }

    public function testSettings(): void
    {
        self::assertSame(['keep' => 10, 'prefix' => 'note'], ModuleSettings::values(NotesModule::class));
        self::assertNull(ModuleSettings::values(ActionModule::class));

        self::assertSame(['keep' => 3, 'prefix' => 'note'], ModuleSettings::save(NotesModule::class, ['keep' => '3']));
        self::assertSame([NotesModule::class => ['keep' => 3]], $this->store->kept, 'only what was given is kept');
        ModuleSettings::save(NotesModule::class, ['prefix' => 'n']);
        self::assertSame(3, NotesModule::settings()->keep, 'merged over what was kept');
        ModuleSettings::save(NotesModule::class, ['prefix' => 'x'], merge: false);
        self::assertSame(10, NotesModule::settings()->keep);

        $described = ModuleSettings::describe(NotesModule::class);
        self::assertSame(['keep', 'prefix'], array_column($described['fields'], 'name'));
        self::assertSame(['prefix' => 'x'], $described['stored']);

        try {
            ModuleSettings::save(NotesModule::class, ['keep' => 0]);
            self::fail('keep below its min');
        } catch (InvalidParamsException $e) {
            self::assertArrayHasKey('keep', $e->errors);
        }
        ModuleSettings::reset(NotesModule::class);
        self::assertSame([], $this->store->kept);
    }

    public function testDescribeAndItems(): void
    {
        $collections = ModuleCollections::of([NotesModule::class, ActionModule::class]);
        self::assertSame([], $collections->errors());
        $notes = $collections->get('notes-module.notes');
        $array = $notes->toArray();
        self::assertSame('Notes', $array['label']);
        self::assertSame('Note', $array['itemLabel']);
        self::assertSame('The notes kept in memory', $array['description']);
        self::assertSame(['name', 'size', 'state'], array_column($array['columns'], 'name'));
        self::assertSame('badge', $array['columns'][2]['type']);
        self::assertArrayNotHasKey('tones', $array['columns'][2]);
        self::assertSame(['rename', 'delete', 'add'], array_column($array['operations'], 'name'));
        self::assertSame('Gives the note another name', $array['operations'][0]['description']);
        self::assertSame('name', $array['operations'][0]['params'][0]['name']);
        self::assertSame('Delete?', $array['operations'][1]['confirm'], 'a danger operation is confirmed');
        self::assertFalse($array['operations'][2]['item']);

        self::assertSame(['a', 'b'], array_column($collections->items('notes-module.notes'), 'id'));
        self::assertSame(2048, $collections->item('notes-module.notes', 'a')['size']);
        self::assertNull($collections->item('notes-module.notes', 'zz'));
        self::assertCount(1, $collections->ofModule(NotesModule::class));
    }

    public function testOperations(): void
    {
        $collections = ModuleCollections::of([NotesModule::class]);
        $result = $collections->run('notes-module.notes', 'rename', 'a', ['name' => 'c']);
        self::assertSame(['id' => 'c'], $result->result);
        self::assertSame('renamed a', $result->logs[0]['message']);
        self::assertSame(['b', 'c'], array_keys(Notes::$notes));

        $collections->run('notes-module.notes', 'delete', 'b');
        self::assertSame(['c'], array_keys(Notes::$notes));

        ModuleSettings::save(NotesModule::class, ['prefix' => 'n-', 'keep' => 2]);
        self::assertSame('n-2', $collections->run('notes-module.notes', 'add')->result);
        try {
            $collections->run('notes-module.notes', 'add');
            self::fail('more than keep');
        } catch (ActionFailedException $e) {
            self::assertStringContainsString('too many notes', $e->getMessage());
        }

        foreach ([
            fn () => $collections->run('notes-module.notes', 'delete'),
            fn () => $collections->run('notes-module.notes', 'delete', 'zz'),
            fn () => $collections->run('notes-module.notes', 'nope', 'c'),
            fn () => $collections->run('notes-module.notes', 'rename', 'c', []),
        ] as $i => $bad) {
            try {
                $bad();
                self::fail("call $i");
            } catch (\InvalidArgumentException | \OutOfBoundsException | InvalidParamsException) {
                self::addToAssertionCount(1);
            }
        }
    }
}
