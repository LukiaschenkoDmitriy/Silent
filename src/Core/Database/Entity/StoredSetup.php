<?php declare(strict_types=1);

namespace Silent\Core\Database\Entity;

use Doctrine\ORM\Mapping as ORM;

/** A Setup made without code, by a client: a name, how it opens its session. Its modules: SetupModule, by its name */
#[ORM\Entity]
#[ORM\Table(name: 'silent_setup')]
#[ORM\UniqueConstraint(name: 'silent_setup_unique', columns: ['project', 'name'])]
class StoredSetup
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public private(set) ?int $id = null;

    #[ORM\Column(type: 'datetime_immutable')]
    public \DateTimeImmutable $updatedAt;

    public function __construct(
        /** Project::key(): of the project, or of one of its spaces */
        #[ORM\Column(length: 190)]
        public readonly string $project,
        #[ORM\Column(length: 64)]
        public readonly string $name,
        #[ORM\Column(length: 255)]
        public string $description = '',
        /** Flags of SetupOptions; 0: a new session each time */
        #[ORM\Column]
        public int $options = 0,
    ) {
        $this->updatedAt = new \DateTimeImmutable();
    }
}
