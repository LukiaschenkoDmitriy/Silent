<?php declare(strict_types=1);

namespace Silent\Core\Module;

/** Where the settings of the modules are kept (ModuleStore: the database) */
interface SettingsStore
{
    /** @return ?array<string, mixed> the settings given for a module, null: none */
    public function settings(string $module): ?array;

    /** @param ?array<string, mixed> $settings null forgets them: the defaults of the class again */
    public function saveSettings(string $module, ?array $settings): void;
}
