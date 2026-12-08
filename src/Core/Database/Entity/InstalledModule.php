<?php declare(strict_types=1);

namespace Silent\Core\Database\Entity;

use Doctrine\ORM\Mapping as ORM;

/** A module installed in a project (module:install) */
#[ORM\Entity]
#[ORM\Table(name: 'silent_installed_module')]
#[ORM\UniqueConstraint(name: 'silent_installed_module_class', columns: ['project', 'class'])]
class InstalledModule
{
    public const SOURCE_COMPOSER = 'composer';
    public const SOURCE_LOCAL = 'local';
    public const SOURCE_GIT = 'git';
    /** A zip archive (a file, or an https URL to one), unpacked into modules/ */
    public const SOURCE_ZIP = 'zip';

    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public private(set) ?int $id = null;

    #[ORM\Column(type: 'datetime_immutable')]
    public private(set) \DateTimeImmutable $installedAt;

    #[ORM\Column(type: 'datetime_immutable')]
    public \DateTimeImmutable $updatedAt;

    public function __construct(
        /** Project key (Project::key()): one database can serve several projects */
        #[ORM\Column(length: 190)]
        public readonly string $project,
        /** Module class (FQCN) */
        #[ORM\Column(length: 255)]
        public readonly string $class,
        /** composer, local or git */
        #[ORM\Column(length: 16)]
        public string $source,
        /** Composer package (vendor/name), or the git URL for git */
        #[ORM\Column(length: 255, nullable: true)]
        public ?string $package = null,
        #[ORM\Column(length: 64, nullable: true)]
        public ?string $version = null,
        /** Module root, relative to the project when inside it */
        #[ORM\Column(length: 500, nullable: true)]
        public ?string $path = null,
    ) {
        $this->installedAt = $this->updatedAt = new \DateTimeImmutable();
    }

    public function shortName(): string
    {
        return substr(strrchr('\\' . $this->class, '\\'), 1);
    }
}
