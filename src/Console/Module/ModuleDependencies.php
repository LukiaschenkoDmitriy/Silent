<?php declare(strict_types=1);

namespace Silent\Console\Module;

/**
 * The modules a module needs: extra.silent.requires of its composer.json, short names of modules
 * ({"extra": {"silent": {"requires": ["Crm"]}}}). module:install registers a module only when they
 * are installed; module:remove does not take away one that another installed module needs.
 *
 * Not composer's require: a module in modules/ is no composer package, composer would look for it
 * on Packagist. A composer package of type silent-module requires the packages it needs there too.
 */
final class ModuleDependencies
{
    /** @return list<string> the short names of the modules it needs */
    public static function requires(ModuleInfo $module): array
    {
        $file = $module->dir . '/composer.json';
        $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        $requires = is_array($data) ? ($data['extra']['silent']['requires'] ?? []) : [];
        if (!is_array($requires)) {
            return [];
        }

        return array_values(array_unique(array_filter(
            array_map(static fn (mixed $name): string => self::short(is_string($name) ? trim($name) : ''), $requires),
            static fn (string $name): bool => $name !== '',
        )));
    }

    /**
     * What a module needs and is not installed (case ignored)
     *
     * @param list<string> $installed short names or classes of the installed modules
     * @return list<string>
     */
    public static function missing(ModuleInfo $module, array $installed): array
    {
        $have = array_map(static fn (string $name): string => strtolower(self::short($name)), $installed);

        return array_values(array_filter(self::requires($module), static fn (string $name): bool => !in_array(strtolower($name), $have, true)));
    }

    /**
     * The modules of a list that need the given one
     *
     * @param iterable<ModuleInfo> $modules
     * @return list<string> their short names
     */
    public static function dependents(string $module, iterable $modules): array
    {
        $name = strtolower(self::short($module));
        $found = [];
        foreach ($modules as $other) {
            if (strtolower($other->shortName()) === $name) {
                continue;
            }
            if (in_array($name, array_map('strtolower', self::requires($other)), true)) {
                $found[] = $other->shortName();
            }
        }

        return $found;
    }

    private static function short(string $name): string
    {
        $pos = strrpos($name, '\\');

        return $pos === false ? $name : substr($name, $pos + 1);
    }
}
