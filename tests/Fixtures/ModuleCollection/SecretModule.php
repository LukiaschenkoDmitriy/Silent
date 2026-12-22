<?php declare(strict_types=1);

namespace Tests\Fixtures\ModuleCollection;

use Silent\Core\Module\Module;

final class SecretModule extends Module
{
    public static function settingsClass(): ?string
    {
        return SecretSettings::class;
    }
}
