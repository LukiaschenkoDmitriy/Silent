<?php declare(strict_types=1);

namespace Silent\Core\Database\Entity;

use Doctrine\ORM\Mapping as ORM;

/** The settings of a module in a project (Module::settingsClass()): one row per module, set by module:settings or a client */
#[ORM\Entity]
#[ORM\Table(name: 'silent_module_setting')]
#[ORM\UniqueConstraint(name: 'silent_module_setting_unique', columns: ['project', 'module'])]
class ModuleSetting
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public private(set) ?int $id = null;

    #[ORM\Column(type: 'datetime_immutable')]
    public \DateTimeImmutable $updatedAt;

    public function __construct(
        #[ORM\Column(length: 190)]
        public readonly string $project,
        /** Module class (FQCN) */
        #[ORM\Column(length: 255)]
        public readonly string $module,
        /** The settings given (ParamsMapper::normalize()): those not given keep the defaults of the class */
        #[ORM\Column(type: 'json')]
        public array $settings = [],
    ) {
        $this->updatedAt = new \DateTimeImmutable();
    }
}
