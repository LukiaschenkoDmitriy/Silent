<?php declare(strict_types=1);

namespace Tests\Fixtures\ModuleSettings;

use Silent\Core\Module\Module;

final class EdgeSettingsModule extends Module
{
    public static function settingsClass(): ?string
    {
        return EdgeSettings::class;
    }

    public static function settings(): EdgeSettings
    {
        return parent::settings();
    }
}
