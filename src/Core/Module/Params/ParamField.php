<?php declare(strict_types=1);

namespace Silent\Core\Module\Params;

/**
 * A param of a module as a client sees it (ParamsSchema): the type says which input, options the
 * choices of an enum, items the type of the items of a list, fields those of an object.
 */
final class ParamField
{
    public const STRING = 'string';
    /** A string of several lines */
    public const TEXT = 'text';
    public const INTEGER = 'integer';
    public const NUMBER = 'number';
    public const BOOLEAN = 'boolean';
    /** One of options */
    public const ENUM = 'enum';
    /** A list of items */
    public const LIST = 'list';
    /** Fields of its own */
    public const OBJECT = 'object';

    /**
     * @param ?array<string|int, string> $options value => label, for an enum
     * @param ?list<ParamField> $fields of an object
     */
    public function __construct(
        public readonly string $name,
        public readonly string $type,
        public readonly string $label,
        /** No default and not nullable: it has to be given */
        public readonly bool $required = false,
        /** null is a value of its own */
        public readonly bool $nullable = false,
        public readonly ?string $description = null,
        public readonly ?string $placeholder = null,
        public readonly ?array $options = null,
        /** As JSON: an enum by its value, an object as an array */
        public readonly mixed $default = null,
        public readonly bool $hasDefault = false,
        public readonly int|float|null $min = null,
        public readonly int|float|null $max = null,
        /** The type of the items of a list (its name is the list's) */
        public readonly ?ParamField $items = null,
        public readonly ?array $fields = null,
        /** The PHP class of an enum or an object: not in toArray(), clients know them by type */
        public readonly ?string $class = null,
        /** @var ?array{0: class-string, 1: string} where the choices come from (Param::$choices) */
        public readonly ?array $choicesFrom = null,
        /** A secret (Param::$secret): a password field; its value is not given out */
        public readonly bool $secret = false,
        /** When clients show it (Param::$visible) */
        public readonly ?string $visible = null,
        /** Choices of the client (Param::$source) */
        public readonly ?string $source = null,
        /** An editor of the client (Param::$editor) */
        public readonly ?string $editor = null,
    ) {}

    /** @return ?array<string|int, string> the values to pick from: an enum's, or Param::$choices asked now */
    public function options(): ?array
    {
        if ($this->options !== null || $this->choicesFrom === null) {
            return $this->options;
        }
        try {
            $choices = ($this->choicesFrom[0])::{$this->choicesFrom[1]}();
        } catch (\Throwable) {
            return [];
        }
        // a list of values (['a', 'b']) is value => value; value => label otherwise, also when the
        // values are numbers (chat ids: PHP makes their keys ints)
        $choices = is_iterable($choices) ? (is_array($choices) ? $choices : iterator_to_array($choices)) : [];
        $list = array_is_list($choices);
        $options = [];
        foreach ($choices as $value => $label) {
            $options[$list && is_string($label) ? $label : $value] = (string) $label;
        }

        return $options;
    }

    /** @return array<string, mixed> as JSON describes it: the keys without a value left out */
    public function toArray(): array
    {
        $hasDefault = $this->hasDefault;

        return array_filter([
            'name' => $this->name,
            'type' => $this->type,
            'label' => $this->label,
            'required' => $this->required,
            'nullable' => $this->nullable,
            'description' => $this->description,
            'placeholder' => $this->placeholder,
            'options' => $this->options(),
            'default' => $this->default,
            'hasDefault' => $this->hasDefault,
            'min' => $this->min,
            'max' => $this->max,
            'items' => $this->items?->toArray(),
            'fields' => $this->fields !== null ? array_map(static fn (ParamField $f): array => $f->toArray(), $this->fields) : null,
            'secret' => $this->secret ?: null,
            'visible' => $this->visible,
            'source' => $this->source,
            'editor' => $this->editor,
        ], static fn (mixed $value, string $key): bool => $value !== null || $key === 'default' && $hasDefault, ARRAY_FILTER_USE_BOTH);
    }
}
