<?php declare(strict_types=1);

namespace Silent\Core\Module\Params;

/**
 * The params of a params class, from its constructor: name, type, default, required, and what #[Param]
 * or the doc comment of the property adds. Types: string, int, float, bool, a backed enum, a params
 * class of its own (an object), an array (a list: #[Param(items: ...)]), each of them nullable.
 */
final class ParamsSchema
{
    /** @var array<class-string, list<ParamField>> */
    private static array $cache = [];

    /**
     * @param class-string $class
     * @return list<ParamField>
     */
    public static function fields(string $class): array
    {
        if (isset(self::$cache[$class])) {
            return self::$cache[$class];
        }
        $constructor = (new \ReflectionClass($class))->getConstructor();
        $fields = [];
        foreach ($constructor?->getParameters() ?? [] as $parameter) {
            $fields[] = self::field($class, $parameter);
        }

        return self::$cache[$class] = $fields;
    }

    /** @return list<array<string, mixed>> as JSON describes them */
    public static function describe(string $class): array
    {
        return array_map(static fn (ParamField $f): array => $f->toArray(), self::fields($class));
    }

    private static function field(string $class, \ReflectionParameter $parameter): ParamField
    {
        $name = $parameter->getName();
        $type = $parameter->getType();
        if (!$type instanceof \ReflectionNamedType) {
            throw new \LogicException(sprintf('%s::$%s: a param has one type (and maybe null), not %s', $class, $name, (string) $type));
        }
        $attribute = ($parameter->getAttributes(Param::class)[0] ?? null)?->newInstance() ?? new Param();
        $hasDefault = $parameter->isDefaultValueAvailable();
        $description = $attribute->description;
        if ($description === null && $parameter->isPromoted()) {
            $description = self::docText((string) (new \ReflectionProperty($class, $name))->getDocComment());
        }

        $kind = self::kind("$class::\$$name", $type->getName(), $attribute);

        return new ParamField(
            name: $name,
            type: $kind['type'],
            label: $attribute->label ?? self::words($name),
            required: !$hasDefault && !$type->allowsNull(),
            nullable: $type->allowsNull(),
            description: $description,
            placeholder: $attribute->placeholder,
            options: $kind['options'] ?? null,
            default: $hasDefault ? ParamsMapper::export($parameter->getDefaultValue()) : null,
            hasDefault: $hasDefault,
            min: $attribute->min,
            max: $attribute->max,
            items: $kind['items'] ?? null,
            fields: $kind['fields'] ?? null,
            class: $kind['class'] ?? null,
            choicesFrom: $attribute->choices !== null ? self::choices($class, $name, $attribute->choices) : null,
            secret: $attribute->secret,
            visible: $attribute->visible,
            source: $attribute->source,
            editor: $attribute->editor,
        );
    }

    /** @return array{0: class-string, 1: string} */
    private static function choices(string $class, string $name, string $method): array
    {
        if (!method_exists($class, $method) || !(new \ReflectionMethod($class, $method))->isStatic()) {
            throw new \LogicException(sprintf('%s::$%s: choices "%s" is not a static method of %s', $class, $name, $method, $class));
        }

        return [$class, $method];
    }

    /** @return ?class-string the enum or params class of a field */
    public static function classOf(ParamField $field): ?string
    {
        return $field->class;
    }

    /**
     * The type of a field for a PHP type
     *
     * @return array{type: string, options?: array<string|int, string>, items?: ParamField, fields?: list<ParamField>, class?: class-string}
     */
    public static function kind(string $where, string $type, Param $attribute): array
    {
        return match (true) {
            $type === 'string' => ['type' => $attribute->multiline ? ParamField::TEXT : ParamField::STRING],
            $type === 'int' => ['type' => ParamField::INTEGER],
            $type === 'float' => ['type' => ParamField::NUMBER],
            $type === 'bool' => ['type' => ParamField::BOOLEAN],
            $type === 'array' => ['type' => ParamField::LIST, 'items' => self::items($where, $attribute->items ?? 'string')],
            enum_exists($type) && is_subclass_of($type, \BackedEnum::class) => ['type' => ParamField::ENUM, 'options' => self::options($type), 'class' => $type],
            class_exists($type) => ['type' => ParamField::OBJECT, 'fields' => self::fields($type), 'class' => $type],
            default => throw new \LogicException("$where: no param of type $type (string, int, float, bool, array, a backed enum or a params class)"),
        };
    }

    private static function items(string $where, string $type): ParamField
    {
        $kind = self::kind("$where items", $type === 'integer' ? 'int' : $type, new Param());

        return new ParamField(
            name: 'item',
            type: $kind['type'],
            label: 'Item',
            required: true,
            options: $kind['options'] ?? null,
            fields: $kind['fields'] ?? null,
            class: $kind['class'] ?? null,
        );
    }

    /**
     * @param class-string<\BackedEnum> $enum
     * @return array<string|int, string> value => label: its label() when the enum has one, else the name of
     *     the case in words
     */
    private static function options(string $enum): array
    {
        $options = [];
        $labelled = method_exists($enum, 'label');
        foreach ($enum::cases() as $case) {
            $options[$case->value] = $labelled ? (string) $case->label() : self::words($case->name);
        }

        return $options;
    }

    /** navigationTimeout, NavigationTimeout, navigation_timeout: Navigation timeout */
    public static function words(string $name): string
    {
        $words = strtolower(trim((string) preg_replace(['/(?<=[a-z0-9])(?=[A-Z])/', '/[_\-]+/'], ' ', $name)));

        return ucfirst($words);
    }

    /** The text of a doc comment, without its tags */
    private static function docText(string $doc): ?string
    {
        if ($doc === '') {
            return null;
        }
        $lines = [];
        foreach (preg_split('/\R/', $doc) ?: [] as $line) {
            $line = trim((string) preg_replace('#^\s*(/\*\*|\*/|\*)?#', '', $line));
            $line = trim((string) preg_replace('#\*/$#', '', $line));
            if ($line === '' || str_starts_with($line, '@')) {
                continue;
            }
            $lines[] = $line;
        }

        return $lines !== [] ? implode(' ', $lines) : null;
    }
}
