<?php declare(strict_types=1);

namespace Silent\Core\ModuleCollection;

/**
 * A list of things a module keeps (its recordings, its profiles, ...) that clients show as a table
 * and act on: columns() says the table, items() the rows, the #[AsOperation] methods what can be
 * done (rename, delete, ...). A module lists its collections in Module::collections().
 *
 *   #[AsCollection(name: 'action-replay.recordings', label: 'Recordings')]
 *   final class Recordings extends ModuleCollection
 *   {
 *       public static function columns(): array { return [Column::text('name'), Column::date('modified')]; }
 *       public function items(): iterable { yield ['id' => 'login', 'name' => 'login', 'modified' => 1765190000]; }
 *
 *       #[AsOperation(danger: true)]
 *       public function delete(array $item): void { unlink(...); }
 *   }
 *
 * Each item is an array with an "id" (a string, unique in the collection) and the keys of the columns.
 */
abstract class ModuleCollection
{
    /** @return list<Column> */
    abstract public static function columns(): array;

    /** @return iterable<array<string, mixed>> each with an "id" */
    abstract public function items(): iterable;

    /**
     * One item by its id, null when there is none. By default the one of items() with that id: a
     * collection that can find one faster says so here
     *
     * @return ?array<string, mixed>
     */
    public function item(string $id): ?array
    {
        foreach ($this->items() as $item) {
            if ((string) ($item['id'] ?? '') === $id) {
                return $item;
            }
        }

        return null;
    }
}
