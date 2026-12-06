<?php declare(strict_types=1);

namespace Silent\Core\Session;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Types\Types;
use Silent\Core\Database\Database;

/**
 * The sessions table (silent_session): the open sessions of the hubs a project works with, the
 * capabilities to reach them (se:cdp) and the Setup that created each. WebDriverDBConnection keeps it
 * in step with the grid.
 *
 * @phpstan-type Row array{id: string, hub: string, project: ?string, owner: ?string, browser_name: ?string, browser_version: ?string, node: ?string, capabilities: array<string, mixed>, started_at: ?\DateTimeImmutable, created_at: \DateTimeImmutable, synced_at: \DateTimeImmutable}
 */
final class SessionStore
{
    public const TABLE = 'silent_session';

    private const TYPES = [
        'capabilities' => Types::JSON,
        'started_at' => Types::DATETIME_IMMUTABLE,
        'created_at' => Types::DATETIME_IMMUTABLE,
        'synced_at' => Types::DATETIME_IMMUTABLE,
    ];

    /** @var array<string, bool> by database URL */
    private static array $available = [];

    public function __construct(private readonly Connection $db) {}

    /** The store in the database of SILENT_DATABASE_URL */
    public static function forDatabase(): self
    {
        return new self(Database::entityManager()->getConnection());
    }

    /**
     * Whether the sessions can be kept in the database: it is configured, answers and is migrated.
     * Checked once per database in a process.
     */
    public static function available(?string &$error = null): bool
    {
        $url = Database::url();
        if ($url === null) {
            $error = sprintf('%s is not set', Database::ENV);
            return false;
        }
        if (isset(self::$available[$url])) {
            return self::$available[$url];
        }
        if (!Database::reachable($error)) {
            return self::$available[$url] = false;
        }
        try {
            $exists = Database::entityManager()->getConnection()->createSchemaManager()->tablesExist([self::TABLE]);
        } catch (\Throwable $e) {
            $error = $e->getMessage();
            return self::$available[$url] = false;
        }
        if (!$exists) {
            $error = sprintf('No %s table: run bin/silent db:migrate', self::TABLE);
        }

        return self::$available[$url] = $exists;
    }

    /** Forgets what available() found (after db:migrate, in tests) */
    public static function reset(): void
    {
        self::$available = [];
    }

    /** @return list<Row> */
    public function all(string $hub): array
    {
        $rows = $this->db->fetchAllAssociative(sprintf('SELECT * FROM %s WHERE hub = ? ORDER BY started_at, created_at', self::TABLE), [$hub]);

        return array_map($this->hydrate(...), $rows);
    }

    /** @return ?Row */
    public function get(string $id): ?array
    {
        $row = $this->db->fetchAssociative(sprintf('SELECT * FROM %s WHERE id = ?', self::TABLE), [$id]);

        return $row === false ? null : $this->hydrate($row);
    }

    /** @return ?Row the session of $owner in $project on $hub */
    public function owned(string $project, string $hub, string $owner): ?array
    {
        $row = $this->db->fetchAssociative(
            sprintf('SELECT * FROM %s WHERE project = ? AND hub = ? AND owner = ? ORDER BY created_at DESC', self::TABLE),
            [$project, $hub, $owner],
        );

        return $row === false ? null : $this->hydrate($row);
    }

    /**
     * Adds a session; false when another process added it first
     *
     * @param array<string, mixed> $capabilities
     */
    public function add(
        string $id,
        string $hub,
        array $capabilities,
        ?string $node = null,
        ?\DateTimeImmutable $startedAt = null,
        ?string $project = null,
        ?string $owner = null,
    ): bool {
        $now = new \DateTimeImmutable();
        try {
            $this->db->insert(self::TABLE, [
                'id' => $id,
                'hub' => $hub,
                'project' => $project,
                'owner' => $owner,
                'browser_name' => is_string($capabilities['browserName'] ?? null) ? $capabilities['browserName'] : null,
                'browser_version' => is_string($capabilities['browserVersion'] ?? null) ? $capabilities['browserVersion'] : null,
                'node' => $node,
                'capabilities' => $capabilities,
                'started_at' => $startedAt,
                'created_at' => $now,
                'synced_at' => $now,
            ], self::TYPES);
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return true;
    }

    /** What the grid tells about a session now */
    public function synced(string $id, ?string $node, ?\DateTimeImmutable $startedAt): void
    {
        $this->db->update(self::TABLE, ['node' => $node, 'started_at' => $startedAt, 'synced_at' => new \DateTimeImmutable()], ['id' => $id], self::TYPES);
    }

    /** Makes $id the session of $owner in $project on $hub: one session per owner */
    public function setOwner(string $id, string $project, string $hub, string $owner): void
    {
        $this->db->transactional(function (Connection $db) use ($id, $project, $hub, $owner): void {
            $db->update(self::TABLE, ['owner' => null], ['project' => $project, 'hub' => $hub, 'owner' => $owner]);
            $db->update(self::TABLE, ['project' => $project, 'owner' => $owner], ['id' => $id]);
        });
    }

    public function remove(string $id): void
    {
        $this->db->delete(self::TABLE, ['id' => $id]);
    }

    /**
     * @param array<string, mixed> $row
     * @return Row
     */
    private function hydrate(array $row): array
    {
        $platform = $this->db->getDatabasePlatform();
        foreach (self::TYPES as $column => $type) {
            $row[$column] = \Doctrine\DBAL\Types\Type::getType($type)->convertToPHPValue($row[$column], $platform);
        }
        $row['capabilities'] = is_array($row['capabilities']) ? $row['capabilities'] : [];

        return $row;
    }
}
