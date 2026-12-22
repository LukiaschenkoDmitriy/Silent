<?php declare(strict_types=1);

namespace Silent\Core\Module\Params;

/**
 * What a param of a module is: on a promoted constructor param of the class of Module::paramsClass().
 * Facts about the value only: how a client shows it is the client's. The type, default and whether it is required come from PHP; without a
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
        /** A value as it could be: "https://example.com", "{{ item.title }}" */
        public readonly ?string $example = null,
        public readonly int|float|null $min = null,
        public readonly int|float|null $max = null,
        /** The items of an array param: string, int, float, bool, or a class (enum, params object). Default string */
        public readonly ?string $items = null,
        /** A string of several lines (a script, a list of lines): its type is text, not string */
        public readonly bool $multiline = false,
        /**
         * A public static method of the params class that gives the values to pick from, value => label
         * (the recordings there are now): asked each time the params are described, so a client shows
         * a list; the value is not limited to them
         */
        public readonly ?string $choices = null,
        /**
         * A secret (a token, a password): the settings of a module are given out without its value
         * (ModuleSettings::describe()); saving it empty keeps the one kept
         */
        public readonly bool $secret = false,
        /**
         * It counts only when another param of the same params is so: "does=link" (that value),
         * "does=scenario|link" (one of them), "wait" (on, not empty), "!wait" (off, empty). When it
         * does not, its value is kept and not used
         */
        public readonly ?string $relevantWhen = null,
        /**
         * The markup of a text: "markdown" or "html", or "@format": the value of the param format of the
         * same params (plain, markdown, html)
         */
        public readonly ?string $markup = null,
    ) {
        if ($relevantWhen !== null && !preg_match('/^!?[A-Za-z_]\w*(=[^|]+(\|[^|]+)*)?$/', $relevantWhen)) {
            throw new \LogicException("Param relevantWhen: \"$relevantWhen\" is not name, !name, name=value or name=a|b");
        }
        if ($markup !== null && !preg_match('/^(markdown|html|@[A-Za-z_]\w*)$/', $markup)) {
            throw new \LogicException("Param markup: \"$markup\" is not markdown, html or @param");
        }
    }
}
