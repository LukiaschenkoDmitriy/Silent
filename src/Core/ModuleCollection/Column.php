<?php declare(strict_types=1);

namespace Silent\Core\ModuleCollection;

use Silent\Core\Module\Params\ParamsSchema;
use Silent\Core\ModuleAction\Ui;

/**
 * A column of a collection: which key of the items, and how a client shows its value.
 *
 *   text      a string
 *   number    a number, with thousands separated
 *   duration  milliseconds, as 1m 05s
 *   date      a Unix timestamp (seconds) or an ISO 8601 string, as a date and time
 *   size      bytes, as 1.2 MB
 *   badge     a string in a coloured badge: tones maps values to Ui tones (gray for the others)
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
        /** @var array<string, string> badge: value => tone of Ui::TONES */
        public readonly array $tones = [],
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
        foreach ($tones as $value => $tone) {
            if (!in_array($tone, Ui::TONES, true)) {
                throw new \InvalidArgumentException(sprintf('Column %s: tone "%s" of %s (%s)', $name, $tone, $value, implode(', ', Ui::TONES)));
            }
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

    /** @param array<string, string> $tones value => tone of Ui::TONES */
    public static function badge(string $name, ?string $label = null, array $tones = []): self
    {
        return new self($name, 'badge', $label, $tones);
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
            'tones' => (object) $this->tones,
            'sortable' => $this->sortable,
            'searchable' => $this->searchable,
            'hidden' => $this->hidden,
            'description' => $this->description,
        ];
    }
}
