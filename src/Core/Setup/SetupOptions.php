<?php declare(strict_types=1);

namespace Silent\Core\Setup;

/**
 * How a Setup gets its session. Only sessions the Setup created itself (kept in var/sessions.json)
 * are reused or closed: a session of another program on the grid is never touched.
 * Without the attribute every run creates a new session.
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final class SetupOptions {
    /** The session this Setup created before, while it is open on the grid; else a new one */
    public const REUSE_OR_CREATE = 1;
    /** The session this Setup created before; fails when it is closed */
    public const ONLY_REUSE = 2;
    /** Closes the session this Setup created before, then creates a new one */
    public const REPLACE = 4;

    /** @deprecated REUSE_OR_CREATE: it reused the first session of the grid, now only one of this Setup */
    public const GET_EXISTED_SESSION_OR_CREATE = self::REUSE_OR_CREATE;
    /** @deprecated ONLY_REUSE */
    public const ONLY_GET_EXISTED = self::ONLY_REUSE;
    /** @deprecated REPLACE: it closed every session of the grid, now only the one of this Setup */
    public const CLOSE_ALL_AND_CREATE_NEW = self::REPLACE;

    public function __construct(public int $flags = SetupOptions::REUSE_OR_CREATE) {}
}
