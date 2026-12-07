<?php declare(strict_types=1);

namespace Silent\Core\Module\Params;

/**
 * Params as stored (JSON: from Setup::modules(), the database, the API, --param) to their class and
 * back. Strings are taken for numbers and booleans ("1280", "true": what a form or a command line
 * gives), a single value for a list of one. What does not fit throws InvalidParamsException with
 * every error by path; keys the class has not are left out (unknown() lists them).
 *
 * A class may change params of an older shape first: public static function upgrade(array $raw): array
 */
final class ParamsMapper
{
    /**
     * @template T of object
     * @param class-string<T> $class
     * @return T
     * @throws InvalidParamsException
     */
    public static function map(string $class, mixed $raw): object
    {
        $errors = [];
        $object = self::object($class, self::input($class, $raw, '', $errors), '', $errors);
        if ($errors !== [] || $object === null) {
            throw new InvalidParamsException($class, $errors ?: ['' => 'not built']);
        }

        return $object;
    }

    /**
     * The params given, checked and in their types: only the keys given (the defaults stay the
     * class's), what the database keeps
     *
     * @param class-string $class
     * @return array<string, mixed>
     * @throws InvalidParamsException
     */
    public static function normalize(string $class, mixed $raw): array
    {
        $errors = [];
        $given = self::input($class, $raw, '', $errors);
        $all = self::toArray(self::map($class, $raw));

        return array_intersect_key($all, $given);
    }

    /**
     * Keys of the params the class has not (a renamed or removed param)
     *
     * @param class-string $class
     * @return list<string>
     */
    public static function unknown(string $class, mixed $raw): array
    {
        $errors = [];
        $given = self::input($class, $raw, '', $errors);
        $known = array_map(static fn (ParamField $f): string => $f->name, ParamsSchema::fields($class));

        return array_values(array_diff(array_map('strval', array_keys($given)), $known));
    }

    /** @return array<string, mixed> every param of the object, as JSON */
    public static function toArray(object $params): array
    {
        $array = [];
        foreach (ParamsSchema::fields($params::class) as $field) {
            $array[$field->name] = self::export($params->{$field->name});
        }

        return $array;
    }

    /** A value as JSON: an enum by its value, a params object as its array */
    public static function export(mixed $value): mixed
    {
        return match (true) {
            $value instanceof \BackedEnum => $value->value,
            $value instanceof \UnitEnum => $value->name,
            is_object($value) => self::toArray($value),
            is_array($value) => array_map(self::export(...), $value),
            default => $value,
        };
    }

    /**
     * @param array<string, string> $errors
     * @return array<string, mixed>
     */
    private static function input(string $class, mixed $raw, string $path, array &$errors): array
    {
        if ($raw === null) {
            $raw = [];
        } elseif ($raw instanceof \stdClass) {
            $raw = (array) $raw;
        }
        if (!is_array($raw) || ($raw !== [] && array_is_list($raw))) {
            $errors[$path] = 'an object of params ({"name": value})';

            return [];
        }
        if (method_exists($class, 'upgrade')) {
            $raw = $class::upgrade($raw);
        }

        return $raw;
    }

    /**
     * @param array<string, string> $errors
     */
    private static function object(string $class, array $raw, string $path, array &$errors): ?object
    {
        $args = [];
        $before = count($errors);
        foreach (ParamsSchema::fields($class) as $field) {
            $at = $path === '' ? $field->name : "$path.{$field->name}";
            $given = array_key_exists($field->name, $raw) && !($raw[$field->name] === null && !$field->nullable);
            if (!$given) {
                if ($field->required) {
                    $errors[$at] = 'required';
                }
                continue;
            }
            $value = self::value($field, $raw[$field->name], $at, $errors);
            if (count($errors) === $before) {
                $args[$field->name] = $value;
            }
        }
        if (count($errors) > $before) {
            return null;
        }
        try {
            return new $class(...$args);
        } catch (\InvalidArgumentException | \TypeError | \ValueError $e) {
            $errors[$path] = $e->getMessage();

            return null;
        }
    }

    /** @param array<string, string> $errors */
    private static function value(ParamField $field, mixed $value, string $path, array &$errors): mixed
    {
        if ($value === null) {
            return null;
        }
        $fail = static function (string $message) use (&$errors, $path): mixed {
            $errors[$path] = $message;

            return null;
        };

        switch ($field->type) {
            case ParamField::STRING:
            case ParamField::TEXT:
                return is_string($value) || is_int($value) || is_float($value) ? (string) $value : $fail('a string');

            case ParamField::INTEGER:
                if (is_float($value) && floor($value) === $value) {
                    $value = (int) $value;
                } elseif (is_string($value) && preg_match('/^\s*-?\d+\s*$/', $value)) {
                    $value = (int) $value;
                }

                return is_int($value) ? self::range($field, $value, $fail) : $fail('a whole number');

            case ParamField::NUMBER:
                if (is_string($value) && is_numeric(trim($value))) {
                    $value = (float) $value;
                }

                return is_int($value) || is_float($value) ? self::range($field, (float) $value, $fail) : $fail('a number');

            case ParamField::BOOLEAN:
                if (is_bool($value)) {
                    return $value;
                }
                $bool = filter_var($value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE);

                return $bool ?? $fail('true or false');

            case ParamField::ENUM:
                $options = $field->options ?? [];
                foreach (array_keys($options) as $option) {
                    if ((string) $option === (string) $value) {
                        return self::enumCase($field, $option);
                    }
                }

                return $fail('one of ' . implode(', ', array_map('strval', array_keys($options))));

            case ParamField::LIST:
                if (!is_array($value)) {
                    $value = [$value];
                } elseif ($value !== [] && !array_is_list($value)) {
                    return $fail('a list ([...])');
                }
                $items = [];
                foreach ($value as $i => $item) {
                    $items[] = self::value($field->items ?? new ParamField('item', ParamField::STRING, 'Item'), $item, "{$path}[$i]", $errors);
                }

                return $items;

            case ParamField::OBJECT:
                $class = self::classOf($field);
                $raw = self::input($class, $value, $path, $errors);

                return self::object($class, $raw, $path, $errors);
        }

        return $fail("no type {$field->type}");
    }

    private static function range(ParamField $field, int|float $value, \Closure $fail): mixed
    {
        if ($field->min !== null && $value < $field->min) {
            return $fail("at least {$field->min}");
        }
        if ($field->max !== null && $value > $field->max) {
            return $fail("at most {$field->max}");
        }

        return $value;
    }

    private static function enumCase(ParamField $field, string|int $value): \BackedEnum
    {
        $enum = ParamsSchema::classOf($field) ?? throw new \LogicException("No enum for {$field->name}");

        return $enum::from(is_numeric($value) && (new \ReflectionEnum($enum))->getBackingType()?->getName() === 'int' ? (int) $value : (string) $value);
    }

    /** @return class-string */
    private static function classOf(ParamField $field): string
    {
        return ParamsSchema::classOf($field) ?? throw new \LogicException("No class for {$field->name}");
    }
}
