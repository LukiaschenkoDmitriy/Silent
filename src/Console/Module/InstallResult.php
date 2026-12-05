<?php declare(strict_types=1);

namespace Silent\Console\Module;

final readonly class InstallResult
{
    public function __construct(
        /** @var list<ModuleInfo> */
        public array $modules,
        public string $source,
        public ?string $package,
        public ?string $version,
        /** Module root, relative to the project when inside it */
        public string $path,
    ) {}
}
