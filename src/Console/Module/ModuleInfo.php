<?php declare(strict_types=1);

namespace Silent\Console\Module;

final readonly class ModuleInfo
{
    public const SOURCE_LOCAL = 'local';
    public const SOURCE_VENDOR = 'vendor';

    public function __construct(
        /** Fully qualified class name */
        public string $class,
        /** Module root directory (the one holding config/) */
        public string $dir,
        /** local (modules/) or vendor (composer package of type silent-module) */
        public string $source,
        public string $description = '',
        /** Why the module class could not be used, null when it is fine */
        public ?string $error = null,
    ) {}

    public function shortName(): string
    {
        $pos = strrpos($this->class, '\\');

        return $pos === false ? $this->class : substr($this->class, $pos + 1);
    }
}
