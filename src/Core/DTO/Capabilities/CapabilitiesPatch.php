<?php declare(strict_types=1);

namespace Silent\Core\DTO\Capabilities;

use Silent\Core\DTO\Capabilities\Enum\PageLoadStrategy;
use Silent\Core\DTO\Capabilities\Enum\PromptBehavior;
use Silent\Core\DTO\Capabilities\Enum\ProxyType;

/**
 * Capabilities given as plain data (a client, a command, a file), checked once and put on the
 * capabilities of a new session after the Setup and its modules gave theirs: what is given here wins.
 *
 *   CapabilitiesPatch::fromArray([
 *       'args' => ['--window-size=1280,800', '--lang=uk'],
 *       'prefs' => ['intl.accept_languages' => 'uk'],
 *       'excludeSwitches' => ['enable-automation'],
 *       'enableFeatures' => [], 'disableFeatures' => ['Translate'],
 *       'chrome' => ['mobileEmulation' => ['deviceName' => 'Pixel 7']],  // other keys of goog:chromeOptions
 *       'pageLoadStrategy' => 'eager',
 *       'acceptInsecureCerts' => true,
 *       'unhandledPromptBehavior' => 'accept',
 *       'timeouts' => ['script' => 30000, 'pageLoad' => 60000, 'implicit' => 0],
 *       'proxy' => ['proxyType' => 'manual', 'httpProxy' => 'host:3128', 'sslProxy' => 'host:3128'],
 *       'browserVersion' => '156',
 *       'vendor' => ['se:name' => 'checkout'],                            // capabilities with a prefix
 *   ])->applyTo($capabilities);
 *
 * A key it does not know, or a value of the wrong type, is an \InvalidArgumentException naming it.
 */
final class CapabilitiesPatch
{
    public const KEYS = [
        'args', 'prefs', 'excludeSwitches', 'enableFeatures', 'disableFeatures', 'chrome',
        'pageLoadStrategy', 'acceptInsecureCerts', 'unhandledPromptBehavior', 'timeouts', 'proxy',
        'browserVersion', 'vendor',
    ];
    private const TIMEOUTS = ['script', 'pageLoad', 'implicit'];
    private const PROXY = ['proxyType', 'proxyAutoconfigUrl', 'httpProxy', 'sslProxy', 'ftpProxy', 'socksProxy', 'socksVersion', 'noProxy'];
    /** keys of goog:chromeOptions that have their own key here or are not for a client */
    private const CHROME_OWN = ['args', 'prefs', 'excludeSwitches', 'binary', 'extensions', 'debuggerAddress'];

    /**
     * @param list<string> $args
     * @param array<string, mixed> $prefs
     * @param list<string> $excludeSwitches
     * @param list<string> $enableFeatures
     * @param list<string> $disableFeatures
     * @param array<string, mixed> $chrome
     * @param array<string, mixed> $vendor
     */
    private function __construct(
        public readonly array $args = [],
        public readonly array $prefs = [],
        public readonly array $excludeSwitches = [],
        public readonly array $enableFeatures = [],
        public readonly array $disableFeatures = [],
        public readonly array $chrome = [],
        public readonly ?PageLoadStrategy $pageLoadStrategy = null,
        public readonly ?bool $acceptInsecureCerts = null,
        public readonly ?PromptBehavior $unhandledPromptBehavior = null,
        public readonly ?Timeouts $timeouts = null,
        public readonly ?Proxy $proxy = null,
        public readonly ?string $browserVersion = null,
        public readonly array $vendor = [],
    ) {}

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        if ($unknown = array_diff(array_keys($data), self::KEYS)) {
            throw new \InvalidArgumentException(sprintf('capabilities: unknown %s (known: %s)', implode(', ', $unknown), implode(', ', self::KEYS)));
        }

        $vendor = self::map($data, 'vendor');
        foreach (array_keys($vendor) as $name) {
            if (!str_contains((string) $name, ':')) {
                throw new \InvalidArgumentException("capabilities.vendor: $name has no prefix (vendor:name, e.g. se:name)");
            }
        }
        $chrome = self::map($data, 'chrome');
        if ($own = array_intersect(array_keys($chrome), self::CHROME_OWN)) {
            throw new \InvalidArgumentException(sprintf('capabilities.chrome: %s not here (args, prefs and excludeSwitches have their own keys)', implode(', ', $own)));
        }

        $timeouts = null;
        if (($t = self::map($data, 'timeouts')) !== []) {
            if ($unknown = array_diff(array_keys($t), self::TIMEOUTS)) {
                throw new \InvalidArgumentException('capabilities.timeouts: unknown ' . implode(', ', $unknown));
            }
            $timeouts = new Timeouts(...array_map(static fn (string $k): ?int => self::milliseconds($t, $k), array_combine(self::TIMEOUTS, self::TIMEOUTS)));
        }

        $proxy = null;
        if (($p = self::map($data, 'proxy')) !== []) {
            if ($unknown = array_diff(array_keys($p), self::PROXY)) {
                throw new \InvalidArgumentException('capabilities.proxy: unknown ' . implode(', ', $unknown));
            }
            $type = isset($p['proxyType']) ? ProxyType::tryFrom((string) $p['proxyType']) : null;
            if (isset($p['proxyType']) && $type === null) {
                throw new \InvalidArgumentException('capabilities.proxy.proxyType: one of ' . implode(', ', array_column(ProxyType::cases(), 'value')));
            }
            $proxy = new Proxy(
                $type,
                self::string($p, 'proxyAutoconfigUrl', 'proxy.'),
                self::string($p, 'httpProxy', 'proxy.'),
                self::string($p, 'sslProxy', 'proxy.'),
                self::string($p, 'ftpProxy', 'proxy.'),
                self::string($p, 'socksProxy', 'proxy.'),
                isset($p['socksVersion']) ? (int) $p['socksVersion'] : null,
                isset($p['noProxy']) ? (is_array($p['noProxy']) ? array_values(array_map('strval', $p['noProxy'])) : (string) $p['noProxy']) : null,
            );
        }

        return new self(
            args: self::strings($data, 'args'),
            prefs: self::map($data, 'prefs'),
            excludeSwitches: array_map(static fn (string $s): string => ltrim($s, '-'), self::strings($data, 'excludeSwitches')),
            enableFeatures: self::strings($data, 'enableFeatures'),
            disableFeatures: self::strings($data, 'disableFeatures'),
            chrome: $chrome,
            pageLoadStrategy: self::enum($data, 'pageLoadStrategy', PageLoadStrategy::class),
            acceptInsecureCerts: self::bool($data, 'acceptInsecureCerts'),
            unhandledPromptBehavior: self::enum($data, 'unhandledPromptBehavior', PromptBehavior::class),
            timeouts: $timeouts,
            proxy: $proxy,
            browserVersion: self::string($data, 'browserVersion'),
            vendor: $vendor,
        );
    }

    public function isEmpty(): bool
    {
        return $this->toArray() === [];
    }

    /** Puts what is given on the capabilities (alwaysMatch): a switch given again replaces its value */
    public function applyTo(Capabilities $capabilities): Capabilities
    {
        $options = $capabilities->chromeOptions();
        foreach ($this->args as $arg) {
            $options->arg($arg);
        }
        foreach ($this->prefs as $name => $value) {
            $options->pref((string) $name, $value);
        }
        if ($this->excludeSwitches !== []) {
            $options->excludeSwitch(...$this->excludeSwitches);
        }
        if ($this->enableFeatures !== []) {
            $options->enableFeature(...$this->enableFeatures);
        }
        if ($this->disableFeatures !== []) {
            $options->disableFeature(...$this->disableFeatures);
        }
        foreach ($this->chrome as $name => $value) {
            $options->experimental((string) $name, $value);
        }
        if ($this->pageLoadStrategy !== null) $capabilities->pageLoadStrategy($this->pageLoadStrategy);
        if ($this->acceptInsecureCerts !== null) $capabilities->acceptInsecureCerts($this->acceptInsecureCerts);
        if ($this->unhandledPromptBehavior !== null) $capabilities->unhandledPromptBehavior($this->unhandledPromptBehavior);
        if ($this->timeouts !== null) {
            // the timeouts not given keep the ones the Setup or a module set
            $had = $capabilities->alwaysMatch->timeouts;
            $capabilities->timeouts($this->timeouts->script ?? $had?->script, $this->timeouts->pageLoad ?? $had?->pageLoad, $this->timeouts->implicit ?? $had?->implicit);
        }
        if ($this->proxy !== null) $capabilities->proxy($this->proxy);
        if ($this->browserVersion !== null) $capabilities->browserVersion($this->browserVersion);
        foreach ($this->vendor as $name => $value) {
            $capabilities->set((string) $name, $value);
        }

        return $capabilities;
    }

    /** @return array<string, mixed> the patch as fromArray() takes it, without what is not given */
    public function toArray(): array
    {
        return array_filter([
            'args' => $this->args,
            'prefs' => $this->prefs,
            'excludeSwitches' => $this->excludeSwitches,
            'enableFeatures' => $this->enableFeatures,
            'disableFeatures' => $this->disableFeatures,
            'chrome' => $this->chrome,
            'pageLoadStrategy' => $this->pageLoadStrategy?->value,
            'acceptInsecureCerts' => $this->acceptInsecureCerts,
            'unhandledPromptBehavior' => $this->unhandledPromptBehavior?->value,
            'timeouts' => $this->timeouts?->toArray() ?: null,
            'proxy' => $this->proxy?->toArray() ?: null,
            'browserVersion' => $this->browserVersion,
            'vendor' => $this->vendor,
        ], static fn (mixed $v): bool => $v !== null && $v !== []);
    }

    /** @return list<string> */
    private static function strings(array $data, string $key): array
    {
        $value = $data[$key] ?? [];
        if (is_string($value)) $value = preg_split('/\R/', $value) ?: [];
        if (!is_array($value) || !array_is_list($value)) {
            throw new \InvalidArgumentException("capabilities.$key: a list of strings");
        }
        $out = [];
        foreach ($value as $item) {
            if (!is_scalar($item)) throw new \InvalidArgumentException("capabilities.$key: a list of strings");
            if (($item = trim((string) $item)) !== '') $out[] = $item;
        }

        return $out;
    }

    /** @return array<string, mixed> */
    private static function map(array $data, string $key): array
    {
        $value = $data[$key] ?? [];
        if ($value instanceof \stdClass) $value = (array) $value;
        if (!is_array($value) || ($value !== [] && array_is_list($value))) {
            throw new \InvalidArgumentException("capabilities.$key: an object (name => value)");
        }

        return $value;
    }

    private static function string(array $data, string $key, string $path = ''): ?string
    {
        if (!isset($data[$key]) || $data[$key] === '') return null;
        if (!is_scalar($data[$key])) throw new \InvalidArgumentException("capabilities.$path$key: a string");

        return trim((string) $data[$key]);
    }

    private static function bool(array $data, string $key): ?bool
    {
        if (!isset($data[$key])) return null;
        $bool = filter_var($data[$key], FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE);
        if ($bool === null) throw new \InvalidArgumentException("capabilities.$key: true or false");

        return $bool;
    }

    private static function milliseconds(array $data, string $key): ?int
    {
        if (!isset($data[$key]) || $data[$key] === '') return null;
        if (!is_numeric($data[$key]) || (int) $data[$key] < 0) {
            throw new \InvalidArgumentException("capabilities.timeouts.$key: milliseconds, 0 or more");
        }

        return (int) $data[$key];
    }

    /**
     * @template T of \BackedEnum
     * @param class-string<T> $enum
     * @return ?T
     */
    private static function enum(array $data, string $key, string $enum): ?\BackedEnum
    {
        if (!isset($data[$key]) || $data[$key] === '') return null;
        return $enum::tryFrom((string) $data[$key])
            ?? throw new \InvalidArgumentException("capabilities.$key: one of " . implode(', ', array_column($enum::cases(), 'value')));
    }
}
