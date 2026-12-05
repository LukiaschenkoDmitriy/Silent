<?php declare(strict_types=1);

namespace Silent\Core\Command\CDP\Runtime;

use Silent\Core\Cdp\CdpException;
use Silent\Core\Command\CDP\CDPCommand;

/**
 * Evaluates JavaScript in the page without the WebDriver script machinery. Returns the value
 * (returnByValue), and throws on an exception of the script.
 */
class RuntimeEvaluateCDP extends CDPCommand {
    public function __construct(
        public string $expression,
        public bool $returnByValue = true,
        public bool $awaitPromise = false,
        public ?int $contextId = null,
    ) {}

    public function command(): string
    {
        return "Runtime.evaluate";
    }

    public function transformResult(array $data): mixed
    {
        if (isset($data['exceptionDetails'])) {
            throw new CdpException('Runtime.evaluate: ' . ($data['exceptionDetails']['exception']['description'] ?? $data['exceptionDetails']['text'] ?? 'exception'));
        }

        return $data['result']['value'] ?? null;
    }
}
