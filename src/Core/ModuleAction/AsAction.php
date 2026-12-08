<?php declare(strict_types=1);

namespace Silent\Core\ModuleAction;

/**
 * Names a ModuleAction for the clients that list and run them (API, CRM, action:run).
 *
 *   #[AsAction('action-replay.play', label: 'Replay a recording', description: 'Plays a recording in the session')]
 *   final class PlayRecording extends ModuleAction { ... }
 *
 * Without the attribute: name <module-kebab>.<class-kebab>, label from the class name.
 *
 * An action runs on any open session of the project when its module is installed. needsModuleOn:
 * it builds on what the module does as a session starts (its run(), its capabilities), so it runs only
 * on a session whose Setup has the module on.
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final class AsAction
{
    public function __construct(
        /** Unique in the project, e.g. module.what: the name clients run it by */
        public readonly ?string $name = null,
        public readonly ?string $label = null,
        public readonly ?string $description = null,
        /** Only on a session whose Setup has the module on (module:on): it needs what the module did */
        public readonly bool $needsModuleOn = false,
        /**
         * run() starts something that goes on in the background (a recording) until stop(): the
         * action has status() and stop(); clients show a Stop while it runs
         */
        public readonly bool $stoppable = false,
        /**
         * A stoppable action that ends by itself (a replay): run() starts it and returns, a client that
         * needs it done (a scenario, action:run) waits until status() is no longer running; the result
         * of the step is then that of status() (resultClass() describes it)
         */
        public readonly bool $awaitable = false,
    ) {}
}
