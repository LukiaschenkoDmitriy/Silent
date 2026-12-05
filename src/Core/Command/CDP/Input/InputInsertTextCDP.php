<?php declare(strict_types=1);

namespace Silent\Core\Command\CDP\Input;

use Silent\Core\Command\CDP\CDPCommand;

/** Types text into the focused element as one input, like an IME or a paste */
class InputInsertTextCDP extends CDPCommand {
    public function __construct(
        public string $text,
    ) {}

    public function command(): string
    {
        return "Input.insertText";
    }
}
