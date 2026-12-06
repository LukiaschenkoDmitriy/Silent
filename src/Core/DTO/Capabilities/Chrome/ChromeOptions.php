<?php declare(strict_types=1);

namespace Silent\Core\DTO\Capabilities\Chrome;

/**
 * goog:chromeOptions of a new session:
 *
 *   $capabilities->chromeOptions()
 *       ->arg(ChromeSwitches::WindowSize, '1920', '1080')   // --window-size=1920,1080
 *       ->arg('--headless')                                // a switch without a value
 *       ->enableFeature(ChromeFeatures::X)                  // --enable-features=X
 *       ->disableFeature('AutomationControlled')            // --disable-features=AutomationControlled
 *       ->pref('intl.accept_languages', 'uk')
 *       ->excludeSwitch('enable-automation')
 *       ->experimental('mobileEmulation', ['deviceName' => 'Pixel 7']);
 *
 * Setting a switch again replaces its value; --enable-features and --disable-features given to arg()
 * go to the features, so features from several modules add up.
 */
final class ChromeOptions
{
    private const ENABLE_FEATURES = '--enable-features';
    private const DISABLE_FEATURES = '--disable-features';

    /** @var array<string, list<string>> switch => its values (none for a switch without a value) */
    private array $args = [];
    /** @var array<string, true> */
    private array $enabledFeatures = [];
    /** @var array<string, true> */
    private array $disabledFeatures = [];
    /** @var array<string, mixed> */
    private array $prefs = [];
    /** @var array<string, mixed> other keys of goog:chromeOptions (mobileEmulation, detach, localState, ...) */
    private array $experimental = [];

    /**
     * @param list<string> $args raw arguments: --switch or --switch=value
     * @param list<string> $excludeSwitches switches of chromedriver's defaults to leave out (without --)
     * @param list<string> $extensions packed extensions (.crx), base64
     */
    public function __construct(
        array $args = [],
        public array $excludeSwitches = [],
        public ?string $binary = null,
        public array $extensions = [],
        public ?string $debuggerAddress = null,
    ) {
        foreach ($args as $arg) {
            $this->arg($arg);
        }
    }

    /** Adds a switch, or replaces its value: arg(ChromeSwitches::Lang, 'uk'), arg('--lang=uk'), arg('--headless') */
    public function arg(ChromeSwitches|string $switch, string ...$values): self
    {
        [$name, $inline] = self::split($switch);
        $values = $inline !== null ? [$inline, ...$values] : $values;

        if ($name === self::ENABLE_FEATURES || $name === self::DISABLE_FEATURES) {
            $features = array_filter(explode(',', implode(',', $values)), static fn (string $f): bool => $f !== '');
            $name === self::ENABLE_FEATURES ? $this->enableFeature(...$features) : $this->disableFeature(...$features);

            return $this;
        }

        $this->args[$name] = array_values($values);

        return $this;
    }

    public function removeArg(ChromeSwitches|string $switch): self
    {
        unset($this->args[self::split($switch)[0]]);

        return $this;
    }

    public function hasArg(ChromeSwitches|string $switch): bool
    {
        return isset($this->args[self::split($switch)[0]]);
    }

    /** @return ?list<string> the values of a switch, null when it is not set */
    public function argValues(ChromeSwitches|string $switch): ?array
    {
        return $this->args[self::split($switch)[0]] ?? null;
    }

    public function enableFeature(ChromeFeatures|string ...$features): self
    {
        foreach ($features as $feature) {
            $name = self::feature($feature);
            unset($this->disabledFeatures[$name]);
            $this->enabledFeatures[$name] = true;
        }

        return $this;
    }

    public function disableFeature(ChromeFeatures|string ...$features): self
    {
        foreach ($features as $feature) {
            $name = self::feature($feature);
            unset($this->enabledFeatures[$name]);
            $this->disabledFeatures[$name] = true;
        }

        return $this;
    }

    /** Neither enabled nor disabled: Chrome's default */
    public function removeFeature(ChromeFeatures|string ...$features): self
    {
        foreach ($features as $feature) {
            unset($this->enabledFeatures[self::feature($feature)], $this->disabledFeatures[self::feature($feature)]);
        }

        return $this;
    }

    /** @return list<string> */
    public function enabledFeatures(): array
    {
        return array_keys($this->enabledFeatures);
    }

    /** @return list<string> */
    public function disabledFeatures(): array
    {
        return array_keys($this->disabledFeatures);
    }

    /** A preference of the profile: pref('intl.accept_languages', 'uk') */
    public function pref(string $name, mixed $value): self
    {
        $this->prefs[$name] = $value;

        return $this;
    }

    /** @return array<string, mixed> */
    public function prefs(): array
    {
        return $this->prefs;
    }

    /** Leaves out switches chromedriver adds by default: excludeSwitch('enable-automation') */
    public function excludeSwitch(string ...$switches): self
    {
        foreach ($switches as $switch) {
            $switch = ltrim($switch, '-');
            if (!in_array($switch, $this->excludeSwitches, true)) {
                $this->excludeSwitches[] = $switch;
            }
        }

        return $this;
    }

    public function binary(string $path): self
    {
        $this->binary = $path;

        return $this;
    }

    /** A packed extension (.crx) from a file */
    public function extension(string $crxPath): self
    {
        $content = @file_get_contents($crxPath);
        if ($content === false) {
            throw new \InvalidArgumentException("Unable to read the extension $crxPath");
        }
        $this->extensions[] = base64_encode($content);

        return $this;
    }

    /** Any other key of goog:chromeOptions: mobileEmulation, detach, localState, windowTypes, ... */
    public function experimental(string $name, mixed $value): self
    {
        $this->experimental[$name] = $value;

        return $this;
    }

    /** @return list<string> the command line arguments, features last */
    public function getArgs(): array
    {
        $args = [];
        foreach ($this->args as $name => $values) {
            $args[] = $values === [] ? $name : $name . '=' . implode(',', $values);
        }
        if ($this->enabledFeatures !== []) {
            $args[] = self::ENABLE_FEATURES . '=' . implode(',', array_keys($this->enabledFeatures));
        }
        if ($this->disabledFeatures !== []) {
            $args[] = self::DISABLE_FEATURES . '=' . implode(',', array_keys($this->disabledFeatures));
        }

        return $args;
    }

    public function isEmpty(): bool
    {
        return $this->toArray() === [];
    }

    /** @return array<string, mixed> goog:chromeOptions as the session gets it */
    public function toArray(): array
    {
        return array_filter([
            'args' => $this->getArgs(),
            'binary' => $this->binary,
            'extensions' => $this->extensions,
            'excludeSwitches' => $this->excludeSwitches,
            'prefs' => $this->prefs,
            'debuggerAddress' => $this->debuggerAddress,
        ], static fn (mixed $v): bool => $v !== null && $v !== []) + $this->experimental;
    }

    /** @deprecated arg() */
    public function setSwitch(ChromeSwitches $switch, array $params = []): void
    {
        $this->arg($switch, ...array_map('strval', $params));
    }

    /** @deprecated removeArg() */
    public function removeSwitch(ChromeSwitches $switch): void
    {
        $this->removeArg($switch);
    }

    /** @deprecated enableFeature() */
    public function setFeature(ChromeFeatures $feature): void
    {
        $this->enableFeature($feature);
    }

    /** @deprecated binary() */
    public function setBinary(string $binary): void
    {
        $this->binary = $binary;
    }

    /** @deprecated the public $extensions, or extension() */
    public function setExtensions(array $extensions): void
    {
        $this->extensions = $extensions;
    }

    /** @deprecated the public $excludeSwitches, or excludeSwitch() */
    public function setExcludeSwitches(array $switches): void
    {
        $this->excludeSwitches = $switches;
    }

    /** @return array{0: string, 1: ?string} the switch with its leading --, the value written after = */
    private static function split(ChromeSwitches|string $switch): array
    {
        $switch = $switch instanceof ChromeSwitches ? $switch->value : trim($switch);
        [$name, $value] = str_contains($switch, '=') ? explode('=', $switch, 2) : [$switch, null];
        if ($name === '' || $name === '-' || $name === '--') {
            throw new \InvalidArgumentException('Empty Chrome switch');
        }

        return ['--' . ltrim($name, '-'), $value];
    }

    private static function feature(ChromeFeatures|string $feature): string
    {
        return $feature instanceof ChromeFeatures ? $feature->value : trim($feature);
    }
}
