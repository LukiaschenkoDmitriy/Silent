<?php declare(strict_types=1);

namespace Silent\Core\ModuleCollection;

use Silent\Core\Module\Params\ParamsSchema;

/**
 * A column of a collection: which key of the items, and what kind of value it holds.
 *
 *   text      a string
 *   number    a number, with thousands separated
 *   duration  milliseconds, as 1m 05s
 *   date      a Unix timestamp (seconds) or an ISO 8601 string, as a date and time
 *   size      bytes, as 1.2 MB
 *   badge     a short value out of a few (a state: allowed, pending, blocked)
 *   url       a link
 *   bool      yes / no
 */
final class Column
{
    public const TYPES = ['text', 'number', 'duration', 'date', 'size', 'badge', 'url', 'bool'];

    public function __construct(
        /** The key of the items */
        public readonly string $name,
        public readonly string $type = 'text',
        /** default: from the name */
        public readonly ?string $label = null,
        public readonly bool $sortable = true,
        /** Clients search in it */
        public readonly bool $searchable = false,
        /** Clients hide it until asked */
        public readonly bool $hidden = false,
        /** A line under the title in a client */
        public readonly ?string $description = null,
    ) {
        if (!in_array($type, self::TYPES, true)) {
            throw new \InvalidArgumentException(sprintf('Column %s: type "%s" (%s)', $name, $type, implode(', ', self::TYPES)));
        }
    }

    public static function text(string $name, ?string $label = null, bool $searchable = false): self
    {
        return new self($name, 'text', $label, searchable: $searchable);
    }

    public static function number(string $name, ?string $label = null): self
    {
        return new self($name, 'number', $label);
    }

    public static function duration(string $name, ?string $label = null): self
    {
        return new self($name, 'duration', $label);
    }

    public static function date(string $name, ?string $label = null): self
    {
        return new self($name, 'date', $label);
    }

    public static function size(string $name, ?string $label = null): self
    {
        return new self($name, 'size', $label);
    }

    public static function badge(string $name, ?string $label = null): self
    {
        return new self($name, 'badge', $label);
    }

    public static function url(string $name, ?string $label = null): self
    {
        return new self($name, 'url', $label);
    }

    public static function bool(string $name, ?string $label = null): self
    {
        return new self($name, 'bool', $label);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'type' => $this->type,
            'label' => $this->label ?? ucfirst(ParamsSchema::words($this->name)),
            'sortable' => $this->sortable,
            'searchable' => $this->searchable,
            'hidden' => $this->hidden,
            'description' => $this->description,
        ];
    }
}
