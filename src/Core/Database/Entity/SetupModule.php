<?php declare(strict_types=1);

namespace Silent\Core\Database\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * A module turned on or off for a Setup (module:on, module:off), over Setup::modules() of its code:
 * on adds the module (or replaces the params of the code), off removes it even when the code lists it.
 */
#[ORM\Entity]
#[ORM\Table(name: 'silent_setup_module')]
#[ORM\UniqueConstraint(name: 'silent_setup_module_unique', columns: ['project', 'setup', 'module'])]
class SetupModule
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public private(set) ?int $id = null;

    #[ORM\Column(type: 'datetime_immutable')]
    public \DateTimeImmutable $updatedAt;

    public function __construct(
        #[ORM\Column(length: 190)]
        public readonly string $project,
        /** Setup class (FQCN) */
        #[ORM\Column(length: 255)]
        public readonly string $setup,
        /** Module class (FQCN) */
        #[ORM\Column(length: 255)]
        public readonly string $module,
        #[ORM\Column]
        public bool $enabled = true,
        /** Params for the module (Module::getParams()); null keeps those of the code */
        #[ORM\Column(type: 'json', nullable: true)]
        public mixed $params = null,
        /** Order among the modules the database adds (after those of the code) */
        #[ORM\Column]
        public int $position = 0,
    ) {
        $this->updatedAt = new \DateTimeImmutable();
    }
}
