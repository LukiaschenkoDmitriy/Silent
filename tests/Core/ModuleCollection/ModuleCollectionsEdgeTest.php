<?php declare(strict_types=1);

namespace Tests\Core\ModuleCollection;

use PHPUnit\Framework\TestCase;
use Silent\Core\Module\Params\InvalidParamsException;
use Silent\Core\ModuleAction\ActionContext;
use Silent\Core\ModuleAction\ActionFailedException;
use Silent\Core\ModuleCollection\CollectionDefinition;
use Silent\Core\ModuleCollection\Column;
use Silent\Core\ModuleCollection\ModuleCollections;
use Tests\Fixtures\ModuleCollection\BadColumnModule;
use Tests\Fixtures\ModuleCollection\BadIconModule;
use Tests\Fixtures\ModuleCollection\ClashingNotesModule;
use Tests\Fixtures\ModuleCollection\FillParams;
use Tests\Fixtures\ModuleCollection\MissingParamsModule;
use Tests\Fixtures\ModuleCollection\NotACollectionModule;
use Tests\Fixtures\ModuleCollection\Notes;
use Tests\Fixtures\ModuleCollection\NotesModule;
use Tests\Fixtures\ModuleCollection\PlainShelf;
use Tests\Fixtures\ModuleCollection\ShelfModule;
use Tests\Fixtures\ModuleCollection\TwiceShelfModule;
use Tests\Fixtures\ModuleCollection\TwoOperationsModule;
use Tests\Fixtures\ModuleAction\ActionModule;
use Tests\Fixtures\Params\Priority;

/** ModuleCollections: definitions and what they refuse, items as JSON, operations, columns */
final class ModuleCollectionsEdgeTest extends TestCase
{
    private const SHELF = 'shelf-module.plain-shelf';

    protected function setUp(): void
    {
        PlainShelf::$items = [
            ['id' => 5, 'title' => 'vase', 'createdAt' => new \DateTimeImmutable('2026-02-03T04:05:06Z'), 'fragile' => true, 'priority' => Priority::High],
            ['id' => 'b', 'title' => 'book'],
        ];
        Notes::$notes = [];
    }

    private static function shelf(): ModuleCollections
    {
        return ModuleCollections::of([ShelfModule::class]);
    }

    public function testADefinitionWithoutTheAttribute(): void
    {
        $array = self::shelf()->get(self::SHELF)->toArray();

        self::assertSame(['Plain shelf', 'Plain shelf', 'Things on a shelf, without AsCollection on two lines', ShelfModule::class],
            [$array['label'], $array['itemLabel'], $array['description'], $array['module']]);
        self::assertSame(['inspect', 'fill-up', 'break-it'], array_column($array['operations'], 'name'), 'a public method without AsOperation is none');
        self::assertSame(['Created at', 'date'], [$array['columns'][1]['label'], $array['columns'][1]['type']]);
    }

    public function testOperationsAsDescribed(): void
    {
        $ops = [];
        foreach (self::shelf()->get(self::SHELF)->toArray()['operations'] as $op) {
            $ops[$op['name']] = $op;
        }

        self::assertSame(['Look at', '', true, false, 'Look at {title}?', null, null], [$ops['inspect']['label'], $ops['inspect']['description'], $ops['inspect']['item'], $ops['inspect']['danger'], $ops['inspect']['confirm'], $ops['inspect']['icon'], $ops['inspect']['params']]);
        self::assertSame(['Fill', 'Adds things', false, true, 'Sure?', 'plus'], [$ops['fill-up']['label'], $ops['fill-up']['description'], $ops['fill-up']['item'], $ops['fill-up']['danger'], $ops['fill-up']['confirm'], $ops['fill-up']['icon']]);
        self::assertSame(['count', 'title'], array_column($ops['fill-up']['params'], 'name'));
        self::assertSame(['Break it', 'Break it?'], [$ops['break-it']['label'], $ops['break-it']['confirm']], 'a danger one is confirmed by default');
        self::assertSame(FillParams::class, self::shelf()->get(self::SHELF)->operation('fill-up')->paramsClass);
    }

    public function testWhatIsRefusedByModule(): void
    {
        $collections = ModuleCollections::of([BadColumnModule::class, TwoOperationsModule::class, BadIconModule::class, MissingParamsModule::class,
            NotACollectionModule::class, TwiceShelfModule::class, NotesModule::class, ClashingNotesModule::class, ActionModule::class, \stdClass::class]);
        $errors = $collections->errors();

        self::assertSame(['notes-module.notes'], array_map(static fn (CollectionDefinition $c): string => $c->name, $collections->all()));
        self::assertSame(Notes::class, $collections->get('notes-module.notes')->class, 'the first keeps its name');
        self::assertStringContainsString('is not a ' . Column::class, $errors[BadColumnModule::class]);
        self::assertStringContainsString('two operations "go"', $errors[TwoOperationsModule::class]);
        self::assertStringContainsString('no icon "skull"', $errors[BadIconModule::class]);
        self::assertStringContainsString('no params class No\Such\Params', $errors[MissingParamsModule::class]);
        self::assertStringContainsString('does not extend', $errors[NotACollectionModule::class]);
        self::assertStringContainsString('"twice-shelf-module.plain-shelf"', $errors[TwiceShelfModule::class]);
        self::assertStringContainsString('"notes-module.notes"', $errors[ClashingNotesModule::class]);
        self::assertArrayNotHasKey(ActionModule::class, $errors, 'a module without collections');
        self::assertArrayNotHasKey(\stdClass::class, $errors, 'not a module: left out quietly');
    }

    public function testFindAndGet(): void
    {
        $collections = self::shelf();

        self::assertNull($collections->find('nope'));
        self::assertCount(1, $collections->ofModule('\\' . ShelfModule::class));
        self::assertSame([], $collections->ofModule(NotesModule::class));
        try {
            $collections->get('nope');
            self::fail('no exception');
        } catch (\OutOfBoundsException $e) {
            self::assertStringContainsString(self::SHELF, $e->getMessage(), 'names those there are');
        }
        $this->expectExceptionMessage('No collection "nope"');
        ModuleCollections::of([])->get('nope');
    }

    public function testAnUnknownOperation(): void
    {
        $this->expectException(\OutOfBoundsException::class);
        $this->expectExceptionMessage('has no operation "nope" (inspect, fill-up, break-it)');
        self::shelf()->get(self::SHELF)->operation('nope');
    }

    public function testItemsAsJsonWithStringIds(): void
    {
        $items = self::shelf()->items(self::SHELF);

        self::assertSame(['5', 'b'], array_column($items, 'id'));
        self::assertSame(['2026-02-03T04:05:06.000+00:00', 2], [$items[0]['createdAt'], $items[0]['priority']]);
        self::assertSame($items, self::shelf()->items(self::shelf()->get(self::SHELF)));
        self::assertSame('vase', self::shelf()->item(self::SHELF, '5')['title'], 'an int id found by its string');
        self::assertSame('5', self::shelf()->item(self::SHELF, '5')['id']);
        self::assertNull(self::shelf()->item(self::SHELF, ''));
    }

    public function testAZeroIdIsAnId(): void
    {
        PlainShelf::$items = [['id' => 0, 'title' => 'zero']];

        self::assertSame(['0'], array_column(self::shelf()->items(self::SHELF), 'id'));
        self::assertSame('zero', self::shelf()->item(self::SHELF, '0')['title']);
    }

    public function testNoItems(): void
    {
        PlainShelf::$items = [];

        self::assertSame([], self::shelf()->items(self::SHELF));
        self::assertNull(self::shelf()->item(self::SHELF, 'x'));
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function itemsWithoutAnId(): iterable
    {
        yield 'none' => [['title' => 'x']];
        yield 'empty' => [['id' => '']];
        yield 'null' => [['id' => null]];
        yield 'false' => [['id' => false]];
        yield 'an array' => [['id' => ['a']]];
    }

    /** @param array<string, mixed> $item */
    #[\PHPUnit\Framework\Attributes\DataProvider('itemsWithoutAnId')]
    public function testAnItemWithoutAnId(array $item): void
    {
        PlainShelf::$items = [['id' => 'ok'], $item];

        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionMessage('an item without an "id"');
        self::shelf()->items(self::SHELF);
    }

    public function testRunOnAnItem(): void
    {
        $result = self::shelf()->run(self::SHELF, 'inspect', '5', ['ignored' => 1], new ActionContext('s7'));

        self::assertSame('shelf-module.plain-shelf:inspect', $result->name);
        self::assertSame(['session s7'], array_column($result->logs, 'message'));
        self::assertSame(5, $result->result['item']['id'], 'the operation gets the item as items() gives it');
        self::assertNull($result->result['params'], 'no params class: null, whatever is given');
        self::assertSame([2, '2026-01-01T00:00:00.000+00:00'], [$result->result['priority'], $result->result['at']]);
    }

    public function testRunOnTheCollection(): void
    {
        $collections = self::shelf();
        $definition = $collections->get(self::SHELF);

        self::assertSame(4, $collections->run($definition, 'fill-up', 'ignored', ['count' => '2', 'title' => 'cup'])->result);
        self::assertSame(['5', 'b', 'f0', 'f1'], array_column($collections->items(self::SHELF), 'id'));
        self::assertSame(5, $collections->run($definition, 'fill-up')->result, 'no params: the defaults');

        try {
            $collections->run($definition, 'fill-up', null, ['count' => 4]);
            self::fail('count above max');
        } catch (InvalidParamsException $e) {
            self::assertSame(['count' => 'at most 3'], $e->errors);
        }
        self::assertCount(5, PlainShelf::$items, 'params that do not fit: it does not run');
    }

    public function testAFailingOperationKeepsItsLogs(): void
    {
        try {
            self::shelf()->run(self::SHELF, 'break-it', 'b');
            self::fail('no exception');
        } catch (ActionFailedException $e) {
            self::assertSame('shelf-module.plain-shelf:break-it failed: it broke', $e->getMessage());
            self::assertSame(['breaking b'], array_column($e->logs, 'message'));
            self::assertInstanceOf(\LogicException::class, $e->getPrevious());
        }
    }

    public function testAnOperationOnAnItemNeedsOne(): void
    {
        foreach ([null, ''] as $id) {
            try {
                self::shelf()->run(self::SHELF, 'inspect', $id);
                self::fail('no exception');
            } catch (\InvalidArgumentException $e) {
                self::assertStringContainsString('which item', $e->getMessage());
            }
        }
        $this->expectException(\OutOfBoundsException::class);
        $this->expectExceptionMessage('has no item "zz"');
        self::shelf()->run(self::SHELF, 'inspect', 'zz');
    }

    public function testColumns(): void
    {
        $column = new Column('sizeBytes', 'size', tones: [], sortable: false, searchable: true, hidden: true, description: 'd');

        self::assertSame(['name' => 'sizeBytes', 'type' => 'size', 'label' => 'Size bytes', 'sortable' => false, 'searchable' => true, 'hidden' => true, 'description' => 'd'],
            array_diff_key($column->toArray(), ['tones' => 0]));
        self::assertEquals(new \stdClass(), $column->toArray()['tones'], 'no tones: {} in JSON');
        self::assertSame('{}', json_encode($column->toArray()['tones']));
        self::assertSame('Mine', Column::url('u', 'Mine')->toArray()['label']);

        $types = array_map(static fn (Column $c): string => $c->type, [Column::text('a'), Column::number('a'), Column::duration('a'), Column::date('a'), Column::size('a'), Column::badge('a'), Column::url('a'), Column::bool('a')]);
        self::assertSame(Column::TYPES, $types);
        self::assertTrue(Column::text('a', searchable: true)->searchable);
        self::assertSame(['done' => 'success'], Column::badge('s', tones: ['done' => 'success'])->tones);
    }

    public function testColumnsRefused(): void
    {
        foreach ([fn () => new Column('a', 'image'), fn () => Column::badge('a', tones: ['x' => 'pink']), fn () => new Column('a', 'TEXT')] as $i => $bad) {
            try {
                $bad();
                self::fail("case $i");
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testDefinitionOfANonCollection(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        CollectionDefinition::of(\stdClass::class, ShelfModule::class);
    }

    public function testCreateGivesANewOneEachTime(): void
    {
        $definition = self::shelf()->get(self::SHELF);

        self::assertInstanceOf(PlainShelf::class, $definition->create());
        self::assertNotSame($definition->create(), $definition->create());
        self::assertCount(3, $definition->columns());
    }
}
