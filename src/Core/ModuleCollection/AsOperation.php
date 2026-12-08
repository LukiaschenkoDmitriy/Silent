<?php declare(strict_types=1);

namespace Silent\Core\ModuleCollection;

/**
 * Makes a method of a ModuleCollection an operation clients can run: on one item (rename, delete,
 * ...: it gets the item) or on the whole collection (item: false; import, clear, ...).
 *
 *   #[AsOperation(label: 'Rename', params: RenameParams::class)]
 *   public function rename(array $item, RenameParams $params, ActionContext $context): mixed
 *
 * The method takes, in order: the item (array; null for item: false), the params (in their class;
 * null without one), the ActionContext. What it returns goes back to the client, as JSON.
 */
#[\Attribute(\Attribute::TARGET_METHOD)]
final class AsOperation
{
    public function __construct(
        /** Unique in its collection (default: the method name, kebab-case) */
        public readonly ?string $name = null,
        public readonly ?string $label = null,
        /** default: the first lines of the doc comment of the method */
        public readonly ?string $description = null,
        /** @var ?class-string the params it takes (see Module\Params\Param), null: none */
        public readonly ?string $params = null,
        /** Runs on one item (true) or on the collection */
        public readonly bool $item = true,
        /** It destroys something: clients show it in red */
        public readonly bool $danger = false,
        /** Clients ask this before running it (default for a danger one: "<label>?"); {name} etc. come from the item */
        public readonly ?string $confirm = null,
        /** An icon name of Ui::ICONS */
        public readonly ?string $icon = null,
    ) {}
}
