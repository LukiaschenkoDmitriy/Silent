<?php declare(strict_types=1);

namespace Silent\Core\Scope\W3C;

use Silent\Core\Scope\AbstractScope;
use Silent\Core\Command\W3C\Actions\PerformActionsCommand;
use Silent\Core\Command\W3C\Actions\ReleaseActionsCommand;
use Silent\Core\DTO\Actions\Actions;

class W3CActionsScope extends AbstractScope {
    /** @param Actions|list<array<string, mixed>> $actions the DTO, or input sources as plain arrays */
    public function performActions(Actions|array $actions): void
    {
        $this->e->execute(new PerformActionsCommand($actions, $this->s));
    }

    /** Releases every key and button still held */
    public function releaseActions(): void
    {
        $this->e->execute(new ReleaseActionsCommand($this->s));
    }
}
