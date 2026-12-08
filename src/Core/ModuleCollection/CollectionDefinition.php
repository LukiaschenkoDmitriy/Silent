<?php declare(strict_types=1);

namespace Silent\Core\ModuleCollection;

use Silent\Core\Module\Params\ParamsSchema;
use Silent\Core\ModuleAction\ActionDefinition;

/** A collection as clients see it: its name, columns and operations */
final class CollectionDefinition
{
    /**
     * @param class-string<ModuleCollection> $class
     * @param class-string $module
     * @param array<string, OperationDefinition> $operations by name
     */
    public function __construct(
        public readonly string $name,
        public readonly string $label,
        public readonly string $itemLabel,
        public readonly string $description,
        public readonly string $class,
        public readonly string $module,
        public readonly array $operations,
    ) {}

    /**
     * @param class-string<ModuleCollection> $class
     * @param class-string $module
     */
    public static function of(string $class, string $module): self
    {
        if (!is_subclass_of($class, ModuleCollection::class)) {
            throw new \InvalidArgumentException(sprintf('%s::collections(): %s does not extend %s', $module, $class, ModuleCollection::class));
        }
        $reflection = new \ReflectionClass($class);
        $attribute = ($reflection->getAttributes(AsCollection::class)[0] ?? null)?->newInstance();
        $short = ActionDefinition::short($class);
        $label = $attribute?->label ?? ucfirst(ParamsSchema::words($short));

        $operations = [];
        foreach ($reflection->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
            $as = ($method->getAttributes(AsOperation::class)[0] ?? null)?->newInstance();
            if ($as === null) {
                continue;
            }
            $operation = OperationDefinition::of($method, $as);
            if (isset($operations[$operation->name])) {
                throw new \LogicException(sprintf('%s: two operations "%s"', $class, $operation->name));
            }
            $operations[$operation->name] = $operation;
        }
        foreach ($class::columns() as $column) {
            if (!$column instanceof Column) {
                throw new \InvalidArgumentException(sprintf('%s::columns(): %s is not a %s', $class, get_debug_type($column), Column::class));
            }
        }

        return new self(
            name: $attribute?->name ?? ActionDefinition::kebab(ActionDefinition::short($module)) . '.' . ActionDefinition::kebab($short),
            label: $label,
            itemLabel: $attribute?->itemLabel ?? $label,
            description: $attribute?->description ?? ActionDefinition::docSummary($class),
            class: $class,
            module: $module,
            operations: $operations,
        );
    }

    /** @return list<Column> */
    public function columns(): array
    {
        return ($this->class)::columns();
    }

    public function operation(string $name): OperationDefinition
    {
        return $this->operations[$name] ?? throw new \OutOfBoundsException(sprintf('%s has no operation "%s" (%s)', $this->name, $name, implode(', ', array_keys($this->operations)) ?: 'none'));
    }

    public function create(): ModuleCollection
    {
        return new ($this->class)();
    }

    /** @return array<string, mixed> without the items */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'label' => $this->label,
            'itemLabel' => $this->itemLabel,
            'description' => $this->description,
            'module' => $this->module,
            'columns' => array_map(static fn (Column $c): array => $c->toArray(), $this->columns()),
            'operations' => array_values(array_map(static fn (OperationDefinition $o): array => $o->toArray(), $this->operations)),
        ];
    }
}
