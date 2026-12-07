<?php declare(strict_types=1);

namespace Silent\Core\Automation;

/**
 * Names an Automation for the clients that list and run them (API, CRM, automation:run).
 *
 *   #[AsAutomation('action-replay.play', label: 'Replay a recording', description: 'Plays a recording in the session')]
 *   final class PlayRecording extends Automation { ... }
 *
 * Without the attribute: name <module-kebab>.<class-kebab>, label from the class name.
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final class AsAutomation
{
    public function __construct(
        /** Unique in the project, e.g. module.what: the name clients run it by */
        public readonly ?string $name = null,
        public readonly ?string $label = null,
        public readonly ?string $description = null,
    ) {}
}
