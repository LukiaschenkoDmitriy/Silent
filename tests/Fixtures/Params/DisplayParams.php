<?php declare(strict_types=1);

namespace Tests\Fixtures\Params;

use Silent\Core\Module\Params\Param;

final class DisplayParams
{
    public function __construct(
        #[Param('Server', 'Which X server')]
        public Backend $backend = Backend::Xorg,
        /** Fail the session without a display */
        public bool $required = false,
        #[Param(min: 0.1, max: 10)]
        public float $speed = 1.0,
        public ?Size $window = null,
        #[Param(items: 'string')]
        public array $domains = [],
        #[Param(multiline: true)]
        public string $script = '',
        public int $retries = 2,
    ) {
        if ($this->retries > 5 && !$this->required) {
            throw new \InvalidArgumentException('more than 5 retries only when required');
        }
    }

    /** {"size": [w, h]} was the window before */
    public static function upgrade(array $raw): array
    {
        if (isset($raw['size']) && is_array($raw['size'])) {
            $raw['window'] = ['width' => $raw['size'][0], 'height' => $raw['size'][1]];
            unset($raw['size']);
        }

        return $raw;
    }
}
