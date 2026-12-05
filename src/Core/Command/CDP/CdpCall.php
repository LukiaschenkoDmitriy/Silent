<?php declare(strict_types=1);

namespace Silent\Core\Command\CDP;

/**
 * Any CDP method with raw params, for methods without a command class of their own:
 *
 *   $webdriver->executeCDP(new CdpCall('Emulation.setTimezoneOverride', ['timezoneId' => 'Europe/Kyiv']));
 *   $webdriver->devtools()->call(new CdpCall('Network.enable'));
 */
final class CdpCall extends CDPCommand {
    /** @param array<string, mixed> $params */
    public function __construct(
        private readonly string $method,
        private readonly array $params = [],
    ) {}

    public function command(): string
    {
        return $this->method;
    }

    public function transformParams(array $params): mixed
    {
        return $this->params;
    }
}
