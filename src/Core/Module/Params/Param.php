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
    ) {}
}
