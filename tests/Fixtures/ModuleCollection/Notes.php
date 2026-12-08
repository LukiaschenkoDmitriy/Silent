<?php declare(strict_types=1);

namespace Tests\Fixtures\ModuleCollection;

use Silent\Core\ModuleAction\ActionContext;
use Silent\Core\ModuleCollection\AsCollection;
use Silent\Core\ModuleCollection\AsOperation;
use Silent\Core\ModuleCollection\Column;
use Silent\Core\ModuleCollection\ModuleCollection;

/** The notes kept in memory */
#[AsCollection(itemLabel: 'Note')]
final class Notes extends ModuleCollection
{
    /** @var array<string, array{size: int, state: string}> */
    public static array $notes = [];

    public static function columns(): array
    {
        return [Column::text('name', searchable: true), Column::size('size'), Column::badge('state', tones: ['new' => 'success'])];
    }

    public function items(): iterable
    {
        foreach (self::$notes as $name => $note) {
            yield ['id' => $name, 'name' => $name] + $note;
        }
    }

    /** Gives the note another name */
    #[AsOperation(params: RenameParams::class, icon: 'pencil')]
    public function rename(array $item, RenameParams $params, ActionContext $context): array
    {
        self::$notes[$params->name] = self::$notes[$item['id']];
        unset(self::$notes[$item['id']]);
        $context->log("renamed {$item['id']}");

        return ['id' => $params->name];
    }

    #[AsOperation(danger: true)]
    public function delete(array $item): void
    {
        unset(self::$notes[$item['id']]);
    }

    /** Adds a note named by the settings */
    #[AsOperation(item: false)]
    public function add(): string
    {
        $settings = NotesModule::settings();
        $name = $settings->prefix . (count(self::$notes) + 1);
        self::$notes[$name] = ['size' => 0, 'state' => 'new'];
        if (count(self::$notes) > $settings->keep) {
            throw new \RuntimeException('too many notes');
        }

        return $name;
    }
}
