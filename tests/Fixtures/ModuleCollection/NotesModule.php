<?php declare(strict_types=1);

namespace Tests\Fixtures\ModuleCollection;

use Silent\Core\Module\Module;

final class NotesModule extends Module
{
    public static function settingsClass(): ?string
    {
        return NotesSettings::class;
    }

    public static function settings(): NotesSettings
    {
        return parent::settings();
    }

    public static function collections(): array
    {
        return [Notes::class];
    }
}
