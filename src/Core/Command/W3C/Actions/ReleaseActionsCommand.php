<?php declare(strict_types=1);

namespace Silent\Core\Command\W3C\Actions;

use Silent\Core\Command\W3C\W3CSessionCommand;

/** DELETE /session/{id}/actions: releases every key and button still held by earlier actions */
final class ReleaseActionsCommand extends W3CSessionCommand {
    public function method(): string
    {
        return static::DELETE_METHOD;
    }

    public function url(): string
    {
        return sprintf("/session/%s/actions", $this->sessionId);
    }
}
