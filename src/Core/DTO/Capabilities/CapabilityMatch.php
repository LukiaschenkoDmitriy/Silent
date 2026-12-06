<?php declare(strict_types=1);

namespace Silent\Core\DTO\Capabilities;

use Silent\Core\DTO\Capabilities\Chrome\ChromeOptions;
use Silent\Core\DTO\Capabilities\Enum\BrowserName;
use Silent\Core\DTO\Capabilities\Enum\PageLoadStrategy;
use Silent\Core\DTO\Capabilities\Enum\PlatformName;
use Silent\Core\DTO\Capabilities\Enum\PromptBehavior;

/**
 * One set of capabilities: alwaysMatch, or one entry of firstMatch. The W3C ones are properties (and
 * setters of the same name); vendor ones (se:*, goog:loggingPrefs, ...) go through set().
 */
final class CapabilityMatch
{
    /** @var array<string, mixed> vendor capabilities by name */
    private array $extra = [];

    public function __construct(
        public ?BrowserName $browserName = BrowserName::CHROME,
        public ?ChromeOptions $chromeOptions = new ChromeOptions(),
        public ?PageLoadStrategy $pageLoadStrategy = null,
        public ?Proxy $proxy = null,
        public ?string $browserVersion = null,
        public ?Timeouts $timeouts = null,
        public ?PromptBehavior $unhandledPromptBehavior = null,
        public ?bool $acceptInsecureCerts = null,
        public ?bool $strictFileInteractability = null,
        public ?bool $setWindowRect = null,
        public ?bool $webSocketUrl = null,
        public ?string $platformVersion = null,
        public ?PlatformName $platformName = null,
    ) {}

    /** goog:chromeOptions, created on first use */
    public function chrome(): ChromeOptions
    {
        return $this->chromeOptions ??= new ChromeOptions();
    }

    public function browserName(?BrowserName $browserName): self
    {
        $this->browserName = $browserName;
        return $this;
    }

    /** "156", "stable", ...: on a grid it picks the node */
    public function browserVersion(?string $version): self
    {
        $this->browserVersion = $version;
        return $this;
    }

    public function platformName(?PlatformName $platform): self
    {
        $this->platformName = $platform;
        return $this;
    }

    public function pageLoadStrategy(?PageLoadStrategy $strategy): self
    {
        $this->pageLoadStrategy = $strategy;
        return $this;
    }

    /** In milliseconds; null keeps the default of the driver */
    public function timeouts(?int $script = null, ?int $pageLoad = null, ?int $implicit = null): self
    {
        $this->timeouts = new Timeouts($script, $pageLoad, $implicit);
        return $this;
    }

    public function acceptInsecureCerts(bool $accept = true): self
    {
        $this->acceptInsecureCerts = $accept;
        return $this;
    }

    public function unhandledPromptBehavior(?PromptBehavior $behavior): self
    {
        $this->unhandledPromptBehavior = $behavior;
        return $this;
    }

    public function proxy(?Proxy $proxy): self
    {
        $this->proxy = $proxy;
        return $this;
    }

    /** A vendor capability: set('se:name', 'checkout'); null removes it */
    public function set(string $name, mixed $value): self
    {
        if ($value === null) {
            unset($this->extra[$name]);
        } else {
            $this->extra[$name] = $value;
        }

        return $this;
    }

    public function get(string $name): mixed
    {
        return $this->toArray()[$name] ?? null;
    }

    /** @return array<string, mixed> as the session gets it, without what is not set */
    public function toArray(): array
    {
        $chrome = $this->chromeOptions?->toArray() ?? [];

        return array_filter([
            'browserName' => $this->browserName?->value,
            'browserVersion' => $this->browserVersion,
            'platformName' => $this->platformName?->value,
            'platformVersion' => $this->platformVersion,
            'pageLoadStrategy' => $this->pageLoadStrategy?->value,
            'acceptInsecureCerts' => $this->acceptInsecureCerts,
            'strictFileInteractability' => $this->strictFileInteractability,
            'setWindowRect' => $this->setWindowRect,
            'webSocketUrl' => $this->webSocketUrl,
            'unhandledPromptBehavior' => $this->unhandledPromptBehavior?->value,
            'timeouts' => $this->timeouts?->toArray() ?: null,
            'proxy' => $this->proxy?->toArray() ?: null,
            'goog:chromeOptions' => $chrome !== [] ? $chrome : null,
        ], static fn (mixed $v): bool => $v !== null) + $this->extra;
    }
}
