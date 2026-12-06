<?php declare(strict_types=1);

namespace Silent\Core\Normalizer;

use Silent\Core\DTO\Capabilities\Capabilities;
use Silent\Core\DTO\Capabilities\CapabilityMatch;
use Silent\Core\DTO\Capabilities\Chrome\ChromeOptions;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/** Capabilities of a new session as the driver reads them: their toArray(), nothing that is not set */
final class CapabilitiesNormalizer implements NormalizerInterface
{
    public function normalize(mixed $data, ?string $format = null, array $context = []): array|\ArrayObject
    {
        $array = $data->toArray();

        // an empty set is a JSON object, not []
        return $array === [] ? new \ArrayObject() : $array;
    }

    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof Capabilities || $data instanceof CapabilityMatch || $data instanceof ChromeOptions;
    }

    public function getSupportedTypes(?string $format): array
    {
        return [Capabilities::class => true, CapabilityMatch::class => true, ChromeOptions::class => true];
    }
}
