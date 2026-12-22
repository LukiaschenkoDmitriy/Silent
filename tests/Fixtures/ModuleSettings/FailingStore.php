<?php declare(strict_types=1);

namespace Tests\Fixtures\ModuleSettings;

use Silent\Core\Database\DatabaseException;
use Silent\Core\Module\SettingsStore;

/** A store whose database cannot be read */
final class FailingStore implements SettingsStore
{
    public function settings(string $module): ?array
    {
        throw new DatabaseException('down');
    }

    public function saveSettings(string $module, ?array $settings): void
    {
        throw new DatabaseException('down');
    }
}
