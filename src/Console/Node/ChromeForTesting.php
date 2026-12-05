<?php declare(strict_types=1);

namespace Silent\Console\Node;

use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Versions and download URLs of Chrome for Testing (chrome, chromedriver),
 * https://github.com/GoogleChromeLabs/chrome-for-testing
 */
final class ChromeForTesting
{
    private const MILESTONES_URL = 'https://googlechromelabs.github.io/chrome-for-testing/latest-versions-per-milestone-with-downloads.json';
    private const CHANNELS_URL = 'https://googlechromelabs.github.io/chrome-for-testing/last-known-good-versions.json';

    /** @var array<int, array{version: string, downloads: array<string, list<array{platform: string, url: string}>>}>|null */
    private ?array $milestones = null;

    public function __construct(private readonly HttpClientInterface $http) {}

    /**
     * Latest version of every milestone, newest first.
     *
     * @return array<int, string> milestone => full version
     */
    public function milestones(int $limit = 12): array
    {
        $versions = array_map(static fn (array $m): string => $m['version'], $this->load());
        krsort($versions);

        return array_slice($versions, 0, $limit, true);
    }

    /** @return array<string, string> channel (Stable, Beta, Dev, Canary) => full version */
    public function channels(): array
    {
        $channels = $this->http->request('GET', self::CHANNELS_URL)->toArray()['channels'] ?? [];

        return array_map(static fn (array $c): string => $c['version'], $channels);
    }

    public function version(int $milestone): string
    {
        return $this->load()[$milestone]['version']
            ?? throw new \InvalidArgumentException("Chrome for Testing has no milestone $milestone");
    }

    /** @param 'chrome'|'chromedriver'|'chrome-headless-shell' $component */
    public function downloadUrl(int $milestone, string $component, string $platform): string
    {
        foreach ($this->load()[$milestone]['downloads'][$component] ?? [] as $download) {
            if ($download['platform'] === $platform) {
                return $download['url'];
            }
        }

        throw new \InvalidArgumentException("No $component $milestone download for platform $platform");
    }

    /** Platform name used by Chrome for Testing for this machine */
    public static function platform(): string
    {
        $arm = in_array(strtolower(php_uname('m')), ['arm64', 'aarch64'], true);

        return match (PHP_OS_FAMILY) {
            'Linux' => $arm ? 'linux-arm64' : 'linux64',
            'Darwin' => $arm ? 'mac-arm64' : 'mac-x64',
            'Windows' => PHP_INT_SIZE === 8 ? 'win64' : 'win32',
            default => throw new \RuntimeException('Unsupported OS: ' . PHP_OS_FAMILY),
        };
    }

    /** @return array<int, array{version: string, downloads: array<string, mixed>}> */
    private function load(): array
    {
        if ($this->milestones === null) {
            $data = $this->http->request('GET', self::MILESTONES_URL)->toArray();
            $this->milestones = [];
            foreach ($data['milestones'] ?? [] as $milestone => $info) {
                $this->milestones[(int) $milestone] = $info;
            }
        }

        return $this->milestones;
    }
}
