<?php declare(strict_types=1);

namespace Silent\Console\Node;

use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Selenium server releases from GitHub, and the version of a running grid.
 */
final class SeleniumReleases
{
    private const RELEASES_URL = 'https://api.github.com/repos/SeleniumHQ/selenium/releases?per_page=30';
    private const JAR_URL = 'https://github.com/SeleniumHQ/selenium/releases/download/selenium-%1$s/selenium-server-%1$s.jar';

    public function __construct(private readonly HttpClientInterface $http) {}

    /** @return list<string> released versions (no nightly), newest first */
    public function versions(int $limit = 10): array
    {
        $releases = $this->http->request('GET', self::RELEASES_URL, [
            'headers' => ['Accept' => 'application/vnd.github+json', 'User-Agent' => 'silent-console'],
        ])->toArray();

        $versions = [];
        foreach ($releases as $release) {
            if (($release['prerelease'] ?? false) || !preg_match('/^selenium-(\d+\.\d+\.\d+)$/', $release['tag_name'] ?? '', $m)) {
                continue;
            }
            $versions[] = $m[1];
        }
        usort($versions, version_compare(...));

        return array_slice(array_reverse($versions), 0, $limit);
    }

    public function jarUrl(string $version): string
    {
        return sprintf(self::JAR_URL, $version);
    }

    /**
     * Selenium version of a running grid: the hub itself (GraphQL), else its registered nodes.
     * Null when the hub is unreachable.
     */
    public function gridVersion(string $hubUrl): ?string
    {
        $hubUrl = rtrim($hubUrl, '/');

        try {
            $graphql = $this->http->request('POST', $hubUrl . '/graphql', [
                'json' => ['query' => '{ grid { version } }'],
                'timeout' => 3,
            ])->toArray();
            if (preg_match('/^(\d+\.\d+\.\d+)/', $graphql['data']['grid']['version'] ?? '', $m)) {
                return $m[1];
            }
        } catch (\Throwable) {
        }

        try {
            $status = $this->http->request('GET', $hubUrl . '/status', ['timeout' => 3])->toArray();
        } catch (\Throwable) {
            return null;
        }

        foreach ($status['value']['nodes'] ?? [] as $node) {
            if (preg_match('/^(\d+\.\d+\.\d+)/', $node['version'] ?? '', $m)) {
                return $m[1];
            }
        }

        return null;
    }

    public function isHubReachable(string $hubUrl): bool
    {
        try {
            return $this->http->request('GET', rtrim($hubUrl, '/') . '/status', ['timeout' => 3])->getStatusCode() === 200;
        } catch (\Throwable) {
            return false;
        }
    }
}
