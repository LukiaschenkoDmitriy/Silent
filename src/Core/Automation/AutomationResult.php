<?php declare(strict_types=1);

namespace Silent\Core\Automation;

/** How a run of an automation went */
final class AutomationResult
{
    public function __construct(
        public readonly string $name,
        /** What run() returned, as JSON (see export()) */
        public readonly mixed $result,
        /** @var list<array{t: int, message: string}> */
        public readonly array $logs,
        public readonly int $durationMs,
    ) {}

    /** A value as JSON: enums by value, dates as RFC 3339, objects as their public properties */
    public static function export(mixed $value, int $depth = 0): mixed
    {
        if ($depth > 32) {
            return null;
        }

        return match (true) {
            $value instanceof \BackedEnum => $value->value,
            $value instanceof \UnitEnum => $value->name,
            $value instanceof \DateTimeInterface => $value->format(\DateTimeInterface::RFC3339_EXTENDED),
            $value instanceof \JsonSerializable => self::export($value->jsonSerialize(), $depth + 1),
            $value instanceof \Closure, is_resource($value) => null,
            is_object($value) => array_map(static fn (mixed $v): mixed => self::export($v, $depth + 1), get_object_vars($value)),
            is_array($value) => array_map(static fn (mixed $v): mixed => self::export($v, $depth + 1), $value),
            is_float($value) && !is_finite($value) => null,
            default => $value,
        };
    }
}
