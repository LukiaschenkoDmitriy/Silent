<?php declare(strict_types=1);

namespace Silent\Core\ModuleCollection;

/** Names a collection of a module (ModuleCollection) for clients */
#[\Attribute(\Attribute::TARGET_CLASS)]
final class AsCollection
{
    public function __construct(
        /** Unique among all modules, e.g. action-replay.recordings (default: <module>.<class>, kebab-case) */
        public readonly ?string $name = null,
        /** Its title in a client (default: from the class name) */
        public readonly ?string $label = null,
        /** What it lists (default: the first lines of the doc comment of the class) */
        public readonly ?string $description = null,
        /** The label of one item, e.g. Recording (default: the label) */
        public readonly ?string $itemLabel = null,
    ) {}
}
