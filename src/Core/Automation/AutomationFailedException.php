<?php declare(strict_types=1);

namespace Silent\Core\Automation;

/** run() of an automation threw: the message of what it threw, with the lines it logged until then */
final class AutomationFailedException extends \RuntimeException
{
    /** @param list<array{t: int, message: string}> $logs */
    public function __construct(
        public readonly string $name,
        public readonly array $logs,
        public readonly int $durationMs,
        \Throwable $previous,
    ) {
        parent::__construct(sprintf('%s failed: %s', $name, $previous->getMessage()), 0, $previous);
    }
}
