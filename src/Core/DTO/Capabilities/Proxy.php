<?php declare(strict_types=1);

namespace Silent\Core\DTO\Capabilities;

use Silent\Core\DTO\Capabilities\Enum\ProxyType;

final class Proxy {
    public function __construct(
        public ?ProxyType $proxyType = null,
        public ?string $proxyAutoconfigUrl = null,
        public ?string $httpProxy = null,
        public ?string $sslProxy = null,
        public ?string $ftpProxy = null,
        public ?string $socksProxy = null,
        public ?int $socksVersion = null,
        public null|array|string $noProxy = null
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return array_filter([
            'proxyType' => $this->proxyType?->value,
            'proxyAutoconfigUrl' => $this->proxyAutoconfigUrl,
            'httpProxy' => $this->httpProxy,
            'sslProxy' => $this->sslProxy,
            'ftpProxy' => $this->ftpProxy,
            'socksProxy' => $this->socksProxy,
            'socksVersion' => $this->socksVersion,
            'noProxy' => $this->noProxy,
        ], static fn (mixed $v): bool => $v !== null);
    }
}