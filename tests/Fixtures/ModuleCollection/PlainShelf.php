<?php declare(strict_types=1);

namespace Tests\Fixtures\ModuleCollection;

use Silent\Core\ModuleAction\ActionContext;
use Silent\Core\ModuleCollection\AsOperation;
use Silent\Core\ModuleCollection\Column;
use Silent\Core\ModuleCollection\ModuleCollection;
use Tests\Fixtures\Params\Priority;

/**
 * Things on a shelf, without AsCollection
 * on two lines
 *
 * Not this
 */
final class PlainShelf extends ModuleCollection
{
    /** @var list<array<string, mixed>> what items() yields, as is */
    public static array $items = [];

    public static function columns(): array
    {
        return [Column::text('title'), Column::date('createdAt'), Column::bool('fragile')];
    }

    public function items(): iterable
    {
        yield from self::$items;
    }

    #[AsOperation(label: 'Look at', confirm: 'Look at {title}?')]
    public function inspect(array $item, ?object $params, ActionContext $context): array
    {
        $context->log('session ' . ($context->sessionId ?? 'none'));

        return ['item' => $item, 'params' => $params, 'priority' => Priority::High, 'at' => new \DateTimeImmutable('2026-01-01T00:00:00Z')];
    }

    /**
     * Adds things
     * @param int $count
     *
     * More text
     */
    #[AsOperation(name: 'fill-up', params: FillParams::class, item: false, danger: true, confirm: 'Sure?', icon: 'plus')]
    public function fill(?array $item, FillParams $params): int
    {
        for ($i = 0; $i < $params->count; $i++) {
            self::$items[] = ['id' => 'f' . $i, 'title' => $params->title];
        }

        return count(self::$items);
    }

    #[AsOperation(danger: true)]
    public function breakIt(array $item, ?object $params, ActionContext $context): void
    {
        $context->log('breaking ' . $item['id']);

        throw new \LogicException('it broke');
    }

    /** A public method without AsOperation: not an operation */
    public function helper(): void {}
}
