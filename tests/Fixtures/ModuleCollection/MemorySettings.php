<?php declare(strict_types=1);

namespace Tests\Fixtures\ModuleCollection;

use Silent\Core\Module\SettingsStore;

final class MemorySettings implements SettingsStore
{
    /** @var array<string, array<string, mixed>> */
    public array $kept = [];

    public function settings(string $module): ?array
    {
        return $this->kept[$module] ?? null;
    }

    public function saveSettings(string $module, ?array $settings): void
    {
        if ($settings === null) {
            unset($this->kept[$module]);
        } else {
            $this->kept[$module] = $settings;
        }
    }
}
