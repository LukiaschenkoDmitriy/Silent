<?php declare(strict_types=1);

namespace Silent\Core\ModuleCollection;

use Silent\Core\Module\Params\ParamsSchema;
use Silent\Core\ModuleAction\ActionDefinition;

/** An operation of a collection as clients see it (AsOperation on a method) */
final class OperationDefinition
{
    public function __construct(
        public readonly string $name,
        public readonly string $label,
        public readonly string $description,
        public readonly string $method,
        /** @var ?class-string */
        public readonly ?string $paramsClass,
        public readonly bool $item,
        public readonly bool $danger,
        public readonly ?string $confirm,
        public readonly ?string $icon,
    ) {}

    public static function of(\ReflectionMethod $method, AsOperation $attribute): self
    {
        if ($attribute->params !== null && !class_exists($attribute->params)) {
            throw new \InvalidArgumentException(sprintf('%s::%s(): no params class %s', $method->class, $method->name, $attribute->params));
        }
        if ($attribute->icon !== null && !in_array($attribute->icon, \Silent\Core\ModuleAction\Ui::ICONS, true)) {
            throw new \InvalidArgumentException(sprintf('%s::%s(): no icon "%s" (%s)', $method->class, $method->name, $attribute->icon, implode(', ', \Silent\Core\ModuleAction\Ui::ICONS)));
        }
        $label = $attribute->label ?? ucfirst(ParamsSchema::words($method->name));

        return new self(
            name: $attribute->name ?? ActionDefinition::kebab($method->name),
            label: $label,
            description: $attribute->description ?? self::docSummary((string) $method->getDocComment()),
            method: $method->name,
            paramsClass: $attribute->params,
            item: $attribute->item,
            danger: $attribute->danger,
            confirm: $attribute->confirm ?? ($attribute->danger ? "$label?" : null),
            icon: $attribute->icon,
        );
    }

    /** @return ?list<array<string, mixed>> */
    public function paramsSchema(): ?array
    {
        return $this->paramsClass === null ? null : ParamsSchema::describe($this->paramsClass);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'label' => $this->label,
            'description' => $this->description,
            'item' => $this->item,
            'danger' => $this->danger,
            'confirm' => $this->confirm,
            'icon' => $this->icon,
            'params' => $this->paramsSchema(),
        ];
    }

    private static function docSummary(string $doc): string
    {
        $doc = (string) preg_replace(['#^\s*/\*\*#', '#\*/\s*$#'], '', $doc);
        $text = [];
        foreach (explode("\n", $doc) as $line) {
            $line = trim(ltrim(trim($line), '*'));
            if ($line === '' && $text !== []) {
                break;
            }
            if ($line !== '' && !str_starts_with($line, '@')) {
                $text[] = $line;
            }
        }

        return implode(' ', $text);
    }
}
