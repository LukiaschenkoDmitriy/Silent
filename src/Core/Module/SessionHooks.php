<?php declare(strict_types=1);

namespace Silent\Core\Module;

/**
 * Whether a module does anything when a session starts: run(), listeners(), capabilities() or load()
 * of its own. One without (only automations, commands) is installed and used, never turned on.
 */
final class SessionHooks
{
    private const HOOKS = ['run', 'listeners', 'capabilities', 'load'];

    /** @param class-string $class */
    public static function of(string $class): bool
    {
        if (!class_exists($class) || !is_subclass_of($class, ModuleInterface::class)) {
            return false;
        }
        if (!is_subclass_of($class, Module::class)) {
            return true; // its own implementation of ModuleInterface: every hook is its own
        }
        foreach (self::HOOKS as $hook) {
            if ((new \ReflectionMethod($class, $hook))->getDeclaringClass()->getName() !== Module::class) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param class-string $class
     * @return list<string> the hooks it has of its own
     */
    public static function list(string $class): array
    {
        if (!class_exists($class) || !is_subclass_of($class, Module::class)) {
            return [];
        }

        return array_values(array_filter(
            self::HOOKS,
            static fn (string $hook): bool => (new \ReflectionMethod($class, $hook))->getDeclaringClass()->getName() !== Module::class,
        ));
    }
}
