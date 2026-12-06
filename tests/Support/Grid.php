<?php declare(strict_types=1);

namespace Tests\Support;

/** The grid tests run against: SILENT_HUB, else http://localhost:4444 */
final class Grid
{
    public static function hub(): string
    {
        return rtrim(getenv('SILENT_HUB') ?: 'http://localhost:4444', '/');
    }

    /** Whether the hub answers and is ready for sessions */
    public static function ready(): bool
    {
        $status = @file_get_contents(self::hub() . '/status', false, stream_context_create(['http' => ['timeout' => 2]]));

        return $status !== false && (bool) (json_decode($status, true)['value']['ready'] ?? false);
    }
}
