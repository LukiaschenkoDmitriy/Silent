<?php declare(strict_types=1);

namespace Silent\Core\ModuleAction;

/**
 * What a stoppable action (AsAction::$stoppable) does in a session now: running since a time, or
 * how its last run ended (finished with a result, failed with an error). ModuleAction::status().
 */
final class ActionStatus
{
    public const RUNNING = 'running';
    public const FINISHED = 'finished';
    public const FAILED = 'failed';

    /** @param array<string, mixed> $info what it tells of itself while it runs (a name, a count) */
    public function __construct(
        public readonly string $state,
        /** Unix time it started */
        public readonly int $since,
        /** Unix time it ended; null while it runs */
        public readonly ?int $endedAt = null,
        public readonly array $info = [],
        /** What it returned (scalars, arrays, objects with public properties) */
        public readonly mixed $result = null,
        public readonly ?string $error = null,
    ) {
        if (!in_array($state, [self::RUNNING, self::FINISHED, self::FAILED], true)) {
            throw new \InvalidArgumentException("No action state \"$state\"");
        }
    }

    /** @param array<string, mixed> $info */
    public static function running(int $since, array $info = []): self
    {
        return new self(self::RUNNING, $since, null, $info);
    }

    /** @param array<string, mixed> $info */
    public static function finished(int $since, int $endedAt, mixed $result = null, array $info = []): self
    {
        return new self(self::FINISHED, $since, $endedAt, $info, $result);
    }

    /** @param array<string, mixed> $info */
    public static function failed(int $since, int $endedAt, string $error, array $info = []): self
    {
        return new self(self::FAILED, $since, $endedAt, $info, null, $error);
    }

    public function isRunning(): bool
    {
        return $this->state === self::RUNNING;
    }

    /** @return array{state: string, since: int, endedAt: ?int, info: array<string, mixed>, result: mixed, error: ?string} */
    public function toArray(): array
    {
        return [
            'state' => $this->state,
            'since' => $this->since,
            'endedAt' => $this->endedAt,
            'info' => $this->info,
            'result' => ActionResult::export($this->result),
            'error' => $this->error,
        ];
    }
}
