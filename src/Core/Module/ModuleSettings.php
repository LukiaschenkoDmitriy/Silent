<?php declare(strict_types=1);

namespace Silent\Core\Module;

use Silent\Core\Database\Database;
use Silent\Core\Module\Params\InvalidParamsException;
use Silent\Core\Module\Params\ParamsMapper;
use Silent\Core\Module\Params\ParamsSchema;

/**
 * The settings of a module: module-wide, unlike its params (which a Setup gives), described like
 * them by a class (Module::settingsClass(), see Params\Param) and kept in the database.
 *
 *   ActionReplay::settings()->maxRecordingSeconds
 *   ModuleSettings::save(ActionReplay::class, ['defaultSpeed' => 2]);
 *
 * Only the settings given are kept: the others follow the defaults of the class.
 */
final class ModuleSettings
{
    private static ?SettingsStore $store = null;

    /** The store to use instead of the database of the project (tests, a client with its own); null: the database again */
    public static function useStore(?SettingsStore $store): void
    {
        self::$store = $store;
    }

    /** The store used: the one given, else the database of the project when there is one */
    public static function store(): ?SettingsStore
    {
        return self::$store ?? (Database::configured() ? ModuleStore::forProject() : null);
    }

    /**
     * The settings of a module in their class: the defaults of the class for those not kept, the
     * defaults only when there is no database. null for a module without settings
     *
     * @param class-string<ModuleInterface> $module
     * @throws InvalidParamsException settings kept that no longer fit the class
     */
    public static function of(string $module): ?object
    {
        $class = $module::settingsClass();

        return $class === null ? null : ParamsMapper::map($class, self::stored($module));
    }

    /**
     * The settings kept for a module, [] when none (or the database cannot be read)
     *
     * @return array<string, mixed>
     */
    public static function stored(string $module): array
    {
        try {
            return self::store()?->settings($module) ?? [];
        } catch (\Doctrine\DBAL\Exception | \Silent\Core\Database\DatabaseException) {
            return [];
        }
    }

    /**
     * Every setting of a module, as JSON: those kept, the defaults for the others
     *
     * @param class-string<ModuleInterface> $module
     * @return ?array<string, mixed> null for a module without settings
     */
    public static function values(string $module): ?array
    {
        $settings = self::of($module);

        return $settings === null ? null : ParamsMapper::toArray($settings);
    }

    /**
     * Keeps settings of a module, checked against its class.
     *
     * @param class-string<ModuleInterface> $module
     * @param array<string, mixed> $settings
     * @param bool $merge over those kept (true), or in place of them
     * @return array<string, mixed> every setting now, as values() gives them
     * @throws InvalidParamsException
     */
    public static function save(string $module, array $settings, bool $merge = true): array
    {
        $class = $module::settingsClass() ?? throw new \LogicException(sprintf('%s has no settings (Module::settingsClass())', $module));
        $store = self::store() ?? throw new \RuntimeException(sprintf('No database to keep settings in: set %s', Database::ENV));
        // a secret given empty or not given (a client does not know it: describe() leaves it out, and
        // a form leaves out what is at its default) keeps the one kept: only a new value changes it,
        // reset() forgets it
        $stored = self::stored($module);
        foreach (self::secrets($class) as $name) {
            if (($settings[$name] ?? null) === null || $settings[$name] === '') {
                unset($settings[$name]);
            }
            if (!isset($settings[$name]) && isset($stored[$name]) && $stored[$name] !== '') {
                $settings[$name] = $stored[$name];
            }
        }
        if ($merge) {
            $settings = $settings + $stored;
        }
        $kept = ParamsMapper::normalize($class, $settings);
        $store->saveSettings($module, $kept === [] ? null : $kept);

        return ParamsMapper::toArray(ParamsMapper::map($class, $kept));
    }

    /** Forgets the settings kept for a module: the defaults of its class again */
    public static function reset(string $module): void
    {
        (self::store() ?? throw new \RuntimeException(sprintf('No database: set %s', Database::ENV)))->saveSettings($module, null);
    }

    /**
     * The settings of a module as JSON describes them: each field (ParamsSchema) with its value now
     *
     * @param class-string<ModuleInterface> $module
     * @return ?array{fields: list<array<string, mixed>>, values: array<string, mixed>, stored: array<string, mixed>, secrets?: array<string, bool>} a secret: null in values, left out of stored, whether it is set in secrets
     */
    public static function describe(string $module): ?array
    {
        $class = $module::settingsClass();
        if ($class === null) {
            return null;
        }
        $stored = self::stored($module);
        try {
            $values = ParamsMapper::toArray(ParamsMapper::map($class, $stored));
        } catch (InvalidParamsException) {
            $values = $stored;
        }
        // a secret is not given out: whether it is set, in secrets
        $secrets = [];
        foreach (self::secrets($class) as $name) {
            $secrets[$name] = isset($stored[$name]) && $stored[$name] !== '';
            if (array_key_exists($name, $values)) {
                $values[$name] = null;
            }
            unset($stored[$name]);
        }

        return ['fields' => ParamsSchema::describe($class), 'values' => $values, 'stored' => $stored] + ($secrets !== [] ? ['secrets' => $secrets] : []);
    }

    /** @return list<string> the names of the secret settings of a class (Param::$secret) */
    private static function secrets(string $class): array
    {
        $names = [];
        foreach (ParamsSchema::fields($class) as $field) {
            if ($field->secret) {
                $names[] = $field->name;
            }
        }

        return $names;
    }
}
