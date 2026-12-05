<?php declare(strict_types=1);

namespace Silent\Console\Session;

use Silent\Core\Env\Env;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Sessions of a Selenium grid, read from the hub /status.
 */
final class GridSessions
{
    public const DEFAULT_HUB = 'http://localhost:4444';

    public function __construct(private readonly HttpClientInterface $http) {}

    /** --hub option, else SILENT_HUB, else http://localhost:4444 */
    public static function hubUrl(?string $option = null): string
    {
        return rtrim($option ?: Env::get(Env::HUB, self::DEFAULT_HUB), '/');
    }

    /**
     * @return list<array{id: string, node: string, browser: string, version: string, platform: string, start: ?\DateTimeImmutable}>
     */
    public function list(string $hub): array
    {
        $sessions = [];
        foreach ($this->status($hub)['nodes'] ?? [] as $node) {
            foreach ($node['slots'] ?? [] as $slot) {
                $session = $slot['session'] ?? null;
                if (!is_array($session)) {
                    continue;
                }
                $capabilities = $session['capabilities'] ?? [];
                $start = self::parseTime($session['start'] ?? null);

                $sessions[] = [
                    'id' => (string) $session['sessionId'],
                    'node' => (string) ($node['uri'] ?? '?'),
                    'browser' => (string) ($capabilities['browserName'] ?? '?'),
                    'version' => (string) ($capabilities['browserVersion'] ?? '?'),
                    'platform' => (string) ($capabilities['platformName'] ?? '?'),
                    'start' => $start,
                ];
            }
        }

        usort($sessions, static fn (array $a, array $b): int => ($a['start'] <=> $b['start']));

        return $sessions;
    }

    /** Current page of a session, null when the session does not answer */
    public function currentUrl(string $hub, string $sessionId): ?string
    {
        try {
            $value = $this->http->request('GET', "$hub/session/$sessionId/url", ['timeout' => 5])->toArray()['value'] ?? null;
        } catch (\Throwable) {
            return null;
        }

        return is_string($value) ? $value : null;
    }

    public function close(string $hub, string $sessionId): void
    {
        $response = $this->http->request('DELETE', "$hub/session/$sessionId", ['timeout' => 30]);
        if ($response->getStatusCode() >= 400) {
            throw new \RuntimeException(sprintf('Hub answered %d: %s', $response->getStatusCode(), $response->getContent(false)));
        }
    }

    /** @return array<string, mixed> the "value" of /status */
    public function status(string $hub): array
    {
        try {
            return $this->http->request('GET', "$hub/status", ['timeout' => 5])->toArray()['value'] ?? [];
        } catch (\Throwable $e) {
            throw new \RuntimeException("The hub $hub is not reachable: " . $e->getMessage(), 0, $e);
        }
    }

    public static function age(?\DateTimeImmutable $start): string
    {
        if ($start === null) {
            return '?';
        }
        $seconds = max(0, time() - $start->getTimestamp());

        return match (true) {
            $seconds < 60 => "{$seconds}s",
            $seconds < 3600 => intdiv($seconds, 60) . 'm',
            $seconds < 86400 => sprintf('%dh %02dm', intdiv($seconds, 3600), intdiv($seconds % 3600, 60)),
            default => sprintf('%dd %dh', intdiv($seconds, 86400), intdiv($seconds % 86400, 3600)),
        };
    }

    private static function parseTime(mixed $time): ?\DateTimeImmutable
    {
        if (!is_string($time) || $time === '') {
            return null;
        }

        try {
            // the hub sends nanoseconds, more than DateTime parses
            return new \DateTimeImmutable((string) preg_replace('/(\.\d{6})\d+/', '$1', $time));
        } catch (\Exception) {
            return null;
        }
    }

    /** Timezone to show times in: TZ, else the system one (/etc/localtime), else date.timezone */
    public static function localTimezone(): \DateTimeZone
    {
        $candidates = [getenv('TZ') ?: null];
        if (is_link('/etc/localtime') && preg_match('#zoneinfo/(.+)$#', (string) readlink('/etc/localtime'), $m)) {
            $candidates[] = $m[1];
        }
        $candidates[] = ini_get('date.timezone') ?: null;

        foreach (array_filter($candidates) as $name) {
            try {
                return new \DateTimeZone(ltrim((string) $name, ':'));
            } catch (\Exception) {
            }
        }

        return new \DateTimeZone(date_default_timezone_get());
    }

    /** Parses 30s, 15m, 2h, 1d into seconds */
    public static function parseDuration(string $duration): int
    {
        if (!preg_match('/^(\d+)\s*([smhd])$/i', trim($duration), $m)) {
            throw new \InvalidArgumentException("Invalid duration \"$duration\": use 30s, 15m, 2h or 1d");
        }

        return (int) $m[1] * ['s' => 1, 'm' => 60, 'h' => 3600, 'd' => 86400][strtolower($m[2])];
    }
}
