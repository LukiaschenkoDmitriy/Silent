<?php declare(strict_types=1);

namespace Silent\Core\ModuleCollection;

use Silent\Core\Module\ModuleInterface;
use Silent\Core\Module\Params\ParamsMapper;
use Silent\Core\ModuleAction\ActionContext;
use Silent\Core\ModuleAction\ActionFailedException;
use Silent\Core\ModuleAction\ActionResult;

/**
 * The collections of a set of modules (each lists its own: Module::collections()), by name: their
 * items and how an operation runs.
 *
 *   $collections = ModuleCollections::of($moduleClasses);
 *   $collections->items('action-replay.recordings');
 *   $collections->run('action-replay.recordings', 'rename', 'login', ['name' => 'login-2']);
 */
final class ModuleCollections
{
    /** @var array<string, CollectionDefinition> */
    private array $definitions = [];
    /** @var array<class-string, string> module => why its collections are left out */
    private array $errors = [];

    /** @param iterable<class-string> $modules */
    public static function of(iterable $modules): self
    {
        $collections = new self();
        foreach ($modules as $module) {
            $collections->add($module);
        }

        return $collections;
    }

    /** @param class-string $module */
    public function add(string $module): void
    {
        try {
            if (!is_subclass_of($module, ModuleInterface::class)) {
                return;
            }
            $found = [];
            foreach ($module::collections() as $class) {
                $definition = CollectionDefinition::of($class, $module);
                $other = $this->definitions[$definition->name] ?? $found[$definition->name] ?? null;
                if ($other !== null) {
                    throw new \LogicException(sprintf('collection "%s" is %s and %s too', $definition->name, $other->class, $class));
                }
                $found[$definition->name] = $definition;
            }
            $this->definitions += $found;
        } catch (\Throwable $e) {
            $this->errors[$module] = $e->getMessage();
        }
    }

    /** @return list<CollectionDefinition> by name */
    public function all(): array
    {
        $all = $this->definitions;
        ksort($all);

        return array_values($all);
    }

    /** @return list<CollectionDefinition> of one module */
    public function ofModule(string $module): array
    {
        return array_values(array_filter($this->all(), static fn (CollectionDefinition $c): bool => $c->module === ltrim($module, '\\')));
    }

    /** @return array<class-string, string> */
    public function errors(): array
    {
        return $this->errors;
    }

    public function find(string $name): ?CollectionDefinition
    {
        return $this->definitions[$name] ?? null;
    }

    public function get(string $name): CollectionDefinition
    {
        return $this->find($name) ?? throw new \OutOfBoundsException(sprintf('No collection "%s"%s', $name, $this->definitions === [] ? '' : ' (' . implode(', ', array_keys($this->definitions)) . ')'));
    }

    /**
     * The items of a collection, as JSON, each with an "id" (a string)
     *
     * @return list<array<string, mixed>>
     */
    public function items(string|CollectionDefinition $collection): array
    {
        $definition = is_string($collection) ? $this->get($collection) : $collection;
        $items = [];
        foreach ($definition->create()->items() as $item) {
            $items[] = self::export($definition, $item);
        }

        return $items;
    }

    /** @return ?array<string, mixed> one item, as JSON; null when there is none */
    public function item(string|CollectionDefinition $collection, string $id): ?array
    {
        $definition = is_string($collection) ? $this->get($collection) : $collection;
        $item = $definition->create()->item($id);

        return $item === null ? null : self::export($definition, $item);
    }

    /**
     * Runs an operation of a collection: on the item $id, or on the collection (AsOperation::$item false)
     *
     * @throws \InvalidArgumentException no id for an operation on an item
     * @throws \OutOfBoundsException no such collection, operation or item
     * @throws \Silent\Core\Module\Params\InvalidParamsException params that do not fit, before it runs
     * @throws ActionFailedException the operation threw
     */
    public function run(string|CollectionDefinition $collection, string $operation, ?string $id = null, mixed $params = null, ?ActionContext $context = null): ActionResult
    {
        $definition = is_string($collection) ? $this->get($collection) : $collection;
        $op = $definition->operation($operation);
        $instance = $definition->create();
        $item = null;
        if ($op->item) {
            if ($id === null || $id === '') {
                throw new \InvalidArgumentException(sprintf('%s %s: which item (an id)', $definition->name, $op->name));
            }
            $item = $instance->item($id) ?? throw new \OutOfBoundsException(sprintf('%s has no item "%s"', $definition->name, $id));
        }
        $typed = $op->paramsClass === null ? null : ParamsMapper::map($op->paramsClass, $params);
        $context ??= new ActionContext();
        $name = "$definition->name:$op->name";

        $started = hrtime(true);
        try {
            $result = $instance->{$op->method}($item, $typed, $context);
        } catch (\Throwable $e) {
            throw new ActionFailedException($name, $context->logs(), intdiv(hrtime(true) - $started, 1_000_000), $e);
        }

        return new ActionResult($name, ActionResult::export($result), $context->logs(), intdiv(hrtime(true) - $started, 1_000_000));
    }

    /**
     * @param array<string, mixed> $item
     * @return array<string, mixed>
     */
    private static function export(CollectionDefinition $definition, array $item): array
    {
        if (!isset($item['id']) || !is_scalar($item['id']) || (string) $item['id'] === '') {
            throw new \UnexpectedValueException(sprintf('%s: an item without an "id"', $definition->name));
        }
        $item['id'] = (string) $item['id'];

        return (array) ActionResult::export($item);
    }
}
