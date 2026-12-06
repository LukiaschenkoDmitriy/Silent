<?php declare(strict_types=1);

namespace Silent\Console\Session;

use Silent\Core\Env\Env;
use Silent\Core\WebDriver\Connection\SessionInfo;
use Silent\Core\WebDriver\WebDriver;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Sessions of a Selenium grid for the commands: listed and closed through the connection of the hub
 * (WebDriver::connect()), the raw /status for the doctor.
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
     * The open sessions of the hub, through its connection (WebDriver::connect()): with a database
     * the sessions table, brought in step with the grid
     *
     * @return list<array{id: string, node: string, browser: string, version: string, platform: string, start: ?\DateTimeImmutable, owner: ?string, project: ?string}>
     */
    public function list(string $hub): array
    {
        try {
            $sessions = WebDriver::connect($hub)->sessions();
        } catch (TransportExceptionInterface $e) {
            throw new \RuntimeException("The hub $hub is not reachable: " . $e->getMessage(), 0, $e);
        } catch (\Throwable $e) {
            throw new \RuntimeException("Cannot read the sessions of $hub: " . $e->getMessage(), 0, $e);
        }

        return array_map(static fn (SessionInfo $info): array => [
            'id' => $info->id(),
            'node' => $info->node ?? '?',
            'browser' => $info->browserName() ?? '?',
            'version' => $info->browserVersion() ?? '?',
            'platform' => $info->session->capabilities?->platformName ?? '?',
            'start' => $info->start,
            'owner' => $info->owner,
            'project' => $info->project,
        ], $sessions);
    }

    /** Who created a session of list(): "Setup class (project)", "-" for another program */
    public static function owner(array $session): string
    {
        if (($session['owner'] ?? null) === null) {
            return '-';
        }
        $short = substr((string) strrchr('\\' . $session['owner'], '\\'), 1);

        return $session['project'] !== null ? "$short ({$session['project']})" : $short;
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

    /** Closes a session and forgets it where its connection keeps it */
    public function close(string $hub, string $sessionId): void
    {
        WebDriver::connect($hub)->closeById($sessionId);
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
