<?php declare(strict_types=1);

namespace Tests\Fixtures\ModuleSettings;

use Silent\Core\Module\Module;

final class NestedSecretModule extends Module
{
    public static function settingsClass(): ?string
    {
        return NestedSecretSettings::class;
    }
}
