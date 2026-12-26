<?php declare(strict_types=1);

namespace Silent\Core\Module;

use Doctrine\ORM\EntityManagerInterface;
use Silent\Core\Database\Database;
use Silent\Core\Database\Entity\InstalledModule;
use Silent\Core\Database\Entity\ModuleSetting;
use Silent\Core\Database\Entity\SetupModule;
use Silent\Core\Database\Entity\StoredSetup;
use Silent\Core\Project;

/**
 * Modules of a project in the database: which are installed (module:install) and which are turned
 * on or off for a Setup (module:on, module:off), over the Setup::modules() of the code, and the
 * settings of each (module:settings).
 */
final class ModuleStore implements SettingsStore
{
    /** turn(): keep the params stored before */
    public const KEEP = "\0keep";

    public function __construct(
        private readonly EntityManagerInterface $em,
        /** Whose Setups and settings: a space has its own */
        public readonly string $project,
        /** The project the modules are installed in, for all its spaces; null: $project */
        private readonly ?string $base = null,
    ) {}

    /** The store of the current project (Project::key()) in the database of SILENT_DATABASE_URL */
    public static function forProject(): self
    {
        return new self(Database::entityManager(), Project::key(), Project::baseKey());
    }

    /** @return list<InstalledModule> */
    public function installed(): array
    {
        return $this->fresh($this->em->getRepository(InstalledModule::class)->findBy(['project' => $this->base ?? $this->project], ['class' => 'ASC']));
    }

    public function findInstalled(string $class): ?InstalledModule
    {
        return $this->fresh($this->em->getRepository(InstalledModule::class)->findOneBy(['project' => $this->base ?? $this->project, 'class' => $class]));
    }

    public function saveInstalled(string $class, string $source, ?string $package = null, ?string $version = null, ?string $path = null): InstalledModule
    {
        $module = $this->findInstalled($class) ?? new InstalledModule($this->base ?? $this->project, $class, $source);
        $module->source = $source;
        $module->package = $package;
        $module->version = $version;
        $module->path = $path;
        $module->updatedAt = new \DateTimeImmutable();
        $this->em->persist($module);
        $this->em->flush();

        return $module;
    }

    /** Forgets the module: its installation, its settings and its state in every Setup, in the spaces too */
    public function removeInstalled(string $class): void
    {
        $base = $this->base ?? $this->project;
        foreach ([SetupModule::class, ModuleSetting::class] as $entity) {
            foreach ($this->em->getRepository($entity)->findBy(['module' => $class]) as $row) {
                if ($row->project === $base || str_starts_with($row->project, $base . '#')) {
                    $this->em->remove($row);
                }
            }
        }
        if (($module = $this->findInstalled($class)) !== null) {
            $this->em->remove($module);
        }
        $this->em->flush();
    }

    public function settings(string $module): ?array
    {
        return $this->settingRow($module)?->settings;
    }

    public function saveSettings(string $module, ?array $settings): void
    {
        $row = $this->settingRow($module);
        if ($settings === null) {
            if ($row !== null) {
                $this->em->remove($row);
                $this->em->flush();
            }

            return;
        }
        $row ??= new ModuleSetting($this->project, $module);
        $row->settings = $settings;
        $row->updatedAt = new \DateTimeImmutable();
        $this->em->persist($row);
        $this->em->flush();
    }

    private function settingRow(string $module): ?ModuleSetting
    {
        return $this->fresh($this->em->getRepository(ModuleSetting::class)->findOneBy(['project' => $this->project, 'module' => $module]));
    }

    /**
     * The rows as the database has them now. The entity manager is one per process and keeps the rows
     * it read: a long process (the bot, the API) would see the settings of its start, not what another
     * process (the CRM, a command) saved since.
     *
     * @template T of object|list<object>|null
     * @param T $rows
     * @return T
     */
    private function fresh(object|array|null $rows): object|array|null
    {
        foreach (is_array($rows) ? $rows : ($rows !== null ? [$rows] : []) as $row) {
            if ($this->em->contains($row)) {
                $this->em->refresh($row);
            }
        }

        return $rows;
    }

    /** @return list<SetupModule> of one Setup, or of all when null */
    public function setupModules(?string $setup = null): array
    {
        $criteria = ['project' => $this->project] + ($setup !== null ? ['setup' => $setup] : []);

        return $this->fresh($this->em->getRepository(SetupModule::class)->findBy($criteria, ['setup' => 'ASC', 'position' => 'ASC', 'id' => 'ASC']));
    }

    public function setupModule(string $setup, string $module): ?SetupModule
    {
        return $this->fresh($this->em->getRepository(SetupModule::class)->findOneBy(['project' => $this->project, 'setup' => $setup, 'module' => $module]));
    }

    /**
     * Turns a module on or off for a Setup.
     *
     * @param mixed $params params for the module; self::KEEP keeps those stored, null uses those of the code
     */
    public function turn(string $setup, string $module, bool $enabled, mixed $params = self::KEEP, ?int $position = null): SetupModule
    {
        $row = $this->setupModule($setup, $module);
        if ($row === null) {
            $row = new SetupModule($this->project, $setup, $module, $enabled, $params === self::KEEP ? null : $params, $position ?? $this->nextPosition($setup));
        } else {
            $row->enabled = $enabled;
            if ($params !== self::KEEP) {
                $row->params = $params;
            }
            if ($position !== null) {
                $row->position = $position;
            }
            $row->updatedAt = new \DateTimeImmutable();
        }
        $this->em->persist($row);
        $this->em->flush();

        return $row;
    }

    /** Drops what the database says about the module in a Setup: the code decides again */
    public function reset(string $setup, string $module): bool
    {
        $row = $this->setupModule($setup, $module);
        if ($row === null) {
            return false;
        }
        $this->em->remove($row);
        $this->em->flush();

        return true;
    }

    /**
     * Setup::modules() of the code with the database applied: off removes a module, on adds it (after
     * those of the code, by position) or replaces its params when the database has some.
     *
     * @param array<int|string, mixed> $code [Module::class, Module::class => params, ...]
     * @param list<SetupModule> $rows
     * @return array<string, mixed> module class => params (null: none)
     */
    public static function merge(array $code, array $rows): array
    {
        $modules = [];
        foreach ($code as $key => $value) {
            is_int($key) ? $modules[(string) $value] = null : $modules[$key] = $value;
        }

        usort($rows, static fn (SetupModule $a, SetupModule $b): int => [$a->position, (int) $a->id] <=> [$b->position, (int) $b->id]);
        foreach ($rows as $row) {
            if (!$row->enabled) {
                unset($modules[$row->module]);
            } elseif (array_key_exists($row->module, $modules)) {
                $modules[$row->module] = $row->params ?? $modules[$row->module];
            } else {
                $modules[$row->module] = $row->params;
            }
        }

        return $modules;
    }

    /** @return list<StoredSetup> the Setups made here, without code (Setup\DatabaseSetup), by name */
    public function setups(): array
    {
        return $this->fresh($this->em->getRepository(StoredSetup::class)->findBy(['project' => $this->project], ['name' => 'ASC']));
    }

    public function saveSetup(StoredSetup $setup): void
    {
        $setup->updatedAt = new \DateTimeImmutable();
        $this->em->persist($setup);
        $this->em->flush();
    }

    /** With what is turned on in it */
    public function removeSetup(StoredSetup $setup): void
    {
        foreach ($this->setupModules($setup->name) as $row) {
            $this->em->remove($row);
        }
        $this->em->remove($setup);
        $this->em->flush();
    }

    private function nextPosition(string $setup): int
    {
        $positions = array_map(static fn (SetupModule $row): int => $row->position, $this->setupModules($setup));

        return $positions === [] ? 0 : max($positions) + 1;
    }
}
