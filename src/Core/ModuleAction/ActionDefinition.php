<?php declare(strict_types=1);

namespace Silent\Core\ModuleAction;

use Silent\Core\Module\Params\ParamsSchema;

/** An action as clients see it: its name, what it does, its module and its params */
final class ActionDefinition
{
    public function __construct(
        public readonly string $name,
        public readonly string $label,
        public readonly string $description,
        /** @var class-string<ModuleAction> */
        public readonly string $class,
        /** @var class-string the module that lists it */
        public readonly string $module,
        /** Runs only on a session whose Setup has the module on (AsAction::$needsModuleOn) */
        public readonly bool $needsModuleOn = false,
        /** Goes on in the background until stop() (AsAction::$stoppable) */
        public readonly bool $stoppable = false,
        /** Ends by itself: clients wait for status() to end (AsAction::$awaitable) */
        public readonly bool $awaitable = false,
    ) {}

    /**
     * @param class-string<ModuleAction> $class
     * @param class-string $module
     */
    public static function of(string $class, string $module): self
    {
        if (!is_subclass_of($class, ModuleAction::class)) {
            throw new \InvalidArgumentException(sprintf('%s::actions(): %s does not extend %s', $module, $class, ModuleAction::class));
        }
        $attribute = ((new \ReflectionClass($class))->getAttributes(AsAction::class)[0] ?? null)?->newInstance();
        $short = self::short($class);

        return new self(
            name: $attribute?->name ?? self::kebab(self::short($module)) . '.' . self::kebab($short),
            label: $attribute?->label ?? ucfirst(ParamsSchema::words($short)),
            description: $attribute?->description ?? self::docSummary($class),
            class: $class,
            module: $module,
            needsModuleOn: $attribute?->needsModuleOn ?? false,
            stoppable: ($attribute?->stoppable ?? false) || ($attribute?->awaitable ?? false),
            awaitable: $attribute?->awaitable ?? false,
        );
    }

    /** @return ?class-string */
    public function paramsClass(): ?string
    {
        return ($this->class)::paramsClass();
    }

    /** @return list<array<string, mixed>> the params, as Module\Params\ParamField::toArray() */
    public function paramsSchema(): ?array
    {
        $class = $this->paramsClass();

        return $class === null ? null : ParamsSchema::describe($class);
    }

    /**
     * What a run gives to the steps after it (ResultSchema); [] when the result is not described
     *
     * @return list<array<string, mixed>>
     */
    public function outputs(): array
    {
        $class = ($this->class)::resultClass();

        return $class === null ? [] : ResultSchema::describe($class);
    }

    /** What it shows in the clients (ModuleAction::ui()), null: nothing */
    public function ui(): ?Ui
    {
        return ($this->class)::ui();
    }

    /** What it does in the session now (stoppable ones): null when it never ran there */
    public function status(string $sessionId): ?ActionStatus
    {
        return $this->stoppable ? ($this->class)::status($sessionId) : null;
    }

    public function create(): ModuleAction
    {
        return new ($this->class)();
    }

    private static function short(string $class): string
    {
        return substr((string) strrchr('\\' . $class, '\\'), 1);
    }

    private static function kebab(string $name): string
    {
        return strtolower((string) preg_replace('/(?<!^)[A-Z]/', '-$0', $name));
    }

    private static function docSummary(string $class): string
    {
        $doc = (string) (new \ReflectionClass($class))->getDocComment();
        $doc = (string) preg_replace(['#^\s*/\*\*#', '#\*/\s*$#'], '', $doc);
        $lines = array_map(static fn (string $l): string => trim(ltrim(trim($l), '*')), explode("\n", $doc));
        $text = [];
        foreach ($lines as $line) {
            if ($line === '' && $text !== []) {
                break;
            }
            if ($line !== '' && !str_starts_with($line, '@')) {
                $text[] = $line;
            }
        }

        return implode(' ', $text);
    }
}
