<?php declare(strict_types=1);

namespace Silent\Core\Automation;

/**
 * Names an Automation for the clients that list and run them (API, CRM, automation:run).
 *
 *   #[AsAutomation('action-replay.play', label: 'Replay a recording', description: 'Plays a recording in the session')]
 *   final class PlayRecording extends Automation { ... }
 *
 * Without the attribute: name <module-kebab>.<class-kebab>, label from the class name.
 *
 * An automation runs on any open session of the project when its module is installed. needsModuleOn:
 * it builds on what the module does as a session starts (its run(), its capabilities), so it runs only
 * on a session whose Setup has the module on.
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final class AsAutomation
{
    public function __construct(
        /** Unique in the project, e.g. module.what: the name clients run it by */
        public readonly ?string $name = null,
        public readonly ?string $label = null,
        public readonly ?string $description = null,
        /** Only on a session whose Setup has the module on (module:on): it needs what the module did */
        public readonly bool $needsModuleOn = false,
    ) {}
}
