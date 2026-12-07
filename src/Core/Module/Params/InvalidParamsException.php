<?php declare(strict_types=1);

namespace Silent\Core\Module\Params;

/** Params that do not fit their class: what is wrong, by path (mode, window.width, domains[2]) */
final class InvalidParamsException extends \InvalidArgumentException
{
    /** @param array<string, string> $errors path => message ('' : the params as a whole) */
    public function __construct(public readonly string $class, public readonly array $errors)
    {
        parent::__construct(sprintf(
            'Invalid params (%s): %s',
            substr((string) strrchr('\\' . $class, '\\'), 1),
            implode('; ', array_map(static fn (string $path, string $message): string => $path !== '' ? "$path: $message" : $message, array_keys($errors), $errors)),
        ));
    }
}
