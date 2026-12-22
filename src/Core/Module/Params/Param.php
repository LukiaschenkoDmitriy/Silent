<?php declare(strict_types=1);

namespace Silent\Core\Module\Params;

/**
 * What a client shows for a param of a module: on a promoted constructor param of the class of
 * Module::paramsClass(). The type, default and whether it is required come from PHP; without a
 * description the doc comment of the property is taken.
 *
 *   public function __construct(
 *       #[Param('Mode', 'accept or reject the banners')]
 *       public ConsentMode $mode = ConsentMode::Accept,
 *       #[Param(items: 'string')]
 *       public array $domains = [],
 *   ) {}
 */
#[\Attribute(\Attribute::TARGET_PARAMETER | \Attribute::TARGET_PROPERTY)]
final class Param
{
    public function __construct(
        /** Default: the name, in words (navigationTimeout: Navigation timeout) */
        public readonly ?string $label = null,
        public readonly ?string $description = null,
        public readonly ?string $placeholder = null,
        public readonly int|float|null $min = null,
        public readonly int|float|null $max = null,
        /** The items of an array param: string, int, float, bool, or a class (enum, params object). Default string */
        public readonly ?string $items = null,
        /** A string of several lines (a script, a list of lines) */
        public readonly bool $multiline = false,
        /**
         * A public static method of the params class that gives the values to pick from, value => label
         * (the recordings there are now): asked each time the params are described, so a client shows
         * a list; the value is not limited to them
         */
        public readonly ?string $choices = null,
        /**
         * A secret (a token, a password): clients show a password field, and the settings of a module
         * are given out without its value (ModuleSettings::describe()); saving it empty keeps the one kept
         */
        public readonly bool $secret = false,
        /**
         * When clients show it, by another param of the same params: "does=link" (that value),
         * "does=scenario|link" (one of them), "wait" (on, not empty), "!wait" (off, empty).
         * A hidden one keeps its value; it is only a matter of the form
         */
        public readonly ?string $visible = null,
        /**
         * The values to pick from are of the client, not of the module: "scenarios" (the scenarios of
         * the CRM). A client that has none shows a plain field
         */
        public readonly ?string $source = null,
        /**
         * An editor of its own for a text, if the client has one: "message" (a message with formatting:
         * a toolbar, and how it will look by the params format, buttons, imageUrl, screenshot)
         */
        public readonly ?string $editor = null,
    ) {
        if ($visible !== null && !preg_match('/^!?[A-Za-z_]\w*(=[^|]+(\|[^|]+)*)?$/', $visible)) {
            throw new \LogicException("Param visible: \"$visible\" is not name, !name, name=value or name=a|b");
        }
    }
}
