<?php declare(strict_types=1);

namespace Silent\Core\Module;

/**
 * On the class of a module that is a part of the project (the API, the bridge to a CRM): always on,
 * for every space, with nothing to install. Clients do not list it among the modules to choose from.
 *
 *   #[BaseModule]
 *   class Api extends Module
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final class BaseModule
{
    public static function is(string $class): bool
    {
        return class_exists($class) && (new \ReflectionClass($class))->getAttributes(self::class) !== [];
    }
}
