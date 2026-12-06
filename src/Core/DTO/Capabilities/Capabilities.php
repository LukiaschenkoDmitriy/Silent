<?php declare(strict_types=1);

namespace Silent\Core\DTO\Capabilities;

use Silent\Core\DTO\Capabilities\Chrome\ChromeOptions;
use Silent\Core\DTO\Capabilities\Enum\BrowserName;
use Silent\Core\DTO\Capabilities\Enum\PageLoadStrategy;
use Silent\Core\DTO\Capabilities\Enum\PlatformName;
use Silent\Core\DTO\Capabilities\Enum\PromptBehavior;

/**
 * Capabilities of a new session: alwaysMatch, and firstMatch entries the driver tries in order.
 * The setters change alwaysMatch:
 *
 *   $capabilities = Capabilities::chrome('156')
 *       ->pageLoadStrategy(PageLoadStrategy::EAGER)
 *       ->acceptInsecureCerts()
 *       ->set('se:name', 'checkout');
 *   $capabilities->chromeOptions()->arg(ChromeSwitches::WindowSize, '1920', '1080');
 *   $capabilities->firstMatch(fn (CapabilityMatch $m) => $m->browserVersion('155'));
 */
final class Capabilities
{
    public CapabilityMatch $alwaysMatch;
    /** @var list<CapabilityMatch> */
    private array $firstMatch = [];

    /** @param list<CapabilityMatch> $firstMatch */
    public function __construct(?CapabilityMatch $alwaysMatch = null, array $firstMatch = [])
    {
        $this->alwaysMatch = $alwaysMatch ?? new CapabilityMatch();
        foreach ($firstMatch as $match) {
            $this->firstMatch($match);
        }
    }

    /** Capabilities of a browser, without Chrome options for another browser */
    public static function create(BrowserName $browser = BrowserName::CHROME): self
    {
        return new self(new CapabilityMatch($browser, $browser === BrowserName::CHROME ? new ChromeOptions() : null));
    }

    /** Chrome; $version picks the node on a grid */
    public static function chrome(?string $version = null): self
    {
        return self::create()->browserVersion($version);
    }

    /** goog:chromeOptions of alwaysMatch */
    public function chromeOptions(): ChromeOptions
    {
        return $this->alwaysMatch->chrome();
    }

    public function browserName(?BrowserName $browserName): self
    {
        $this->alwaysMatch->browserName($browserName);
        return $this;
    }

    public function browserVersion(?string $version): self
    {
        $this->alwaysMatch->browserVersion($version);
        return $this;
    }

    public function platformName(?PlatformName $platform): self
    {
        $this->alwaysMatch->platformName($platform);
        return $this;
    }

    public function pageLoadStrategy(?PageLoadStrategy $strategy): self
    {
        $this->alwaysMatch->pageLoadStrategy($strategy);
        return $this;
    }

    /** In milliseconds; null keeps the default of the driver */
    public function timeouts(?int $script = null, ?int $pageLoad = null, ?int $implicit = null): self
    {
        $this->alwaysMatch->timeouts($script, $pageLoad, $implicit);
        return $this;
    }

    public function acceptInsecureCerts(bool $accept = true): self
    {
        $this->alwaysMatch->acceptInsecureCerts($accept);
        return $this;
    }

    public function unhandledPromptBehavior(?PromptBehavior $behavior): self
    {
        $this->alwaysMatch->unhandledPromptBehavior($behavior);
        return $this;
    }

    public function proxy(?Proxy $proxy): self
    {
        $this->alwaysMatch->proxy($proxy);
        return $this;
    }

    /** A vendor capability of alwaysMatch: set('se:name', 'checkout'); null removes it */
    public function set(string $name, mixed $value): self
    {
        $this->alwaysMatch->set($name, $value);
        return $this;
    }

    public function get(string $name): mixed
    {
        return $this->alwaysMatch->get($name);
    }

    /**
     * Adds a firstMatch entry: a CapabilityMatch, or a closure that fills an empty one
     * (without browserName and Chrome options: alwaysMatch has them)
     *
     * @param CapabilityMatch|\Closure(CapabilityMatch): mixed $match
     */
    public function firstMatch(CapabilityMatch|\Closure $match): self
    {
        if ($match instanceof \Closure) {
            $closure = $match;
            $closure($match = new CapabilityMatch(null, null));
        }
        $this->firstMatch[] = $match;

        return $this;
    }

    /** @return list<CapabilityMatch> */
    public function firstMatches(): array
    {
        return $this->firstMatch;
    }

    /** @return array{alwaysMatch: array<string, mixed>|object, firstMatch?: list<array<string, mixed>>} */
    public function toArray(): array
    {
        $always = $this->alwaysMatch->toArray();
        $capabilities = ['alwaysMatch' => $always === [] ? new \stdClass() : $always];
        if ($this->firstMatch !== []) {
            $capabilities['firstMatch'] = array_map(static fn (CapabilityMatch $m): array|object => $m->toArray() ?: new \stdClass(), $this->firstMatch);
        }

        return $capabilities;
    }
}
