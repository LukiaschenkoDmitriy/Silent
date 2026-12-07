<?php declare(strict_types=1);

namespace Silent\Core\Automation;

/** What an automation tells about its run: log lines, returned with its result */
final class AutomationContext
{
    /** @var list<array{t: int, message: string}> */
    private array $logs = [];
    private readonly float $started;

    public function __construct(
        /** The open session the automation runs on, when known */
        public readonly ?string $sessionId = null,
        /** @var ?\Closure(string): void also told of each line as it comes (a console, ...) */
        private readonly ?\Closure $onLog = null,
    ) {
        $this->started = microtime(true);
    }

    public function log(string $message): void
    {
        $this->logs[] = ['t' => (int) round((microtime(true) - $this->started) * 1000), 'message' => $message];
        if ($this->onLog !== null) {
            ($this->onLog)($message);
        }
    }

    /** @return list<array{t: int, message: string}> t: ms since the start of the run */
    public function logs(): array
    {
        return $this->logs;
    }
}
