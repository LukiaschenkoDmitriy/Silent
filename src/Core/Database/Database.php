<?php declare(strict_types=1);

namespace Silent\Core\Database;

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\Migrations\Configuration\EntityManager\ExistingEntityManager;
use Doctrine\Migrations\Configuration\Migration\ConfigurationArray;
use Doctrine\Migrations\DependencyFactory;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\UnderscoreNamingStrategy;
use Doctrine\ORM\ORMSetup;
use Silent\Core\Env\Env;

/**
 * The database of a project: SILENT_DATABASE_URL (else DATABASE_URL) in .env, e.g.
 *
 *   SILENT_DATABASE_URL=postgresql://silent:silent@localhost:5432/silent
 *
 * Without a URL the database is off: Setups use only the modules of their code.
 * Entities: Silent's own (src/Core/Database/Entity) and those of addEntityDir(), before the first
 * entityManager() call. Migrations: Silent's in migrations/ (bin/silent db:migrate).
 */
final class Database
{
    public const ENV = 'SILENT_DATABASE_URL';
    public const MIGRATIONS_TABLE = 'silent_migrations';

    /** @var array<string, EntityManagerInterface> */
    private static array $managers = [];
    /** @var list<string> */
    private static array $entityDirs = [__DIR__ . '/Entity'];
    /** @var array<string, string> migration namespace => directory */
    private static array $migrationDirs = ['Silent\Migrations' => __DIR__ . '/../../../migrations'];

    public static function url(): ?string
    {
        return Env::get(self::ENV) ?? Env::get('DATABASE_URL');
    }

    public static function configured(): bool
    {
        return self::url() !== null;
    }

    /** Entities of a module (attribute mapping), registered before the entity manager is built */
    public static function addEntityDir(string $dir): void
    {
        if (!in_array($dir, self::$entityDirs, true)) {
            self::$entityDirs[] = $dir;
            self::$managers = [];
        }
    }

    /** Migrations of a module: classes of $namespace in $dir, run by db:migrate with Silent's */
    public static function addMigrations(string $namespace, string $dir): void
    {
        self::$migrationDirs[$namespace] = $dir;
    }

    /** One entity manager per URL; it connects on first use, not here */
    public static function entityManager(?string $url = null): EntityManagerInterface
    {
        $url ??= self::url() ?? throw new DatabaseException(sprintf('No database: set %s in .env, e.g. %s=postgresql://silent:silent@localhost:5432/silent', self::ENV, self::ENV));
        if (isset(self::$managers[$url]) && self::$managers[$url]->isOpen()) {
            return self::$managers[$url];
        }

        $config = ORMSetup::createAttributeMetadataConfig(self::$entityDirs, isDevMode: true);
        // PHP 8.4 lazy objects for the proxies: no generated proxy classes, no symfony/var-exporter
        $config->enableNativeLazyObjects(true);
        // installedAt -> installed_at, as in the migrations
        $config->setNamingStrategy(new UnderscoreNamingStrategy(CASE_LOWER, true));
        $params = (new DsnParser([
            'postgresql' => 'pdo_pgsql',
            'postgres' => 'pdo_pgsql',
            'pgsql' => 'pdo_pgsql',
            'mysql' => 'pdo_mysql',
            'sqlite' => 'pdo_sqlite',
        ]))->parse($url);
        $connection = DriverManager::getConnection($params, $config);

        return self::$managers[$url] = new EntityManager($connection, $config);
    }

    /** Doctrine Migrations for the entity manager (migrate, status, ...) */
    public static function migrations(?EntityManagerInterface $em = null): DependencyFactory
    {
        return DependencyFactory::fromEntityManager(
            new ConfigurationArray([
                'table_storage' => ['table_name' => self::MIGRATIONS_TABLE],
                'migrations_paths' => self::$migrationDirs,
                'transactional' => true,
                'all_or_nothing' => true,
            ]),
            new ExistingEntityManager($em ?? self::entityManager()),
        );
    }

    /** Whether the database answers (configured and reachable) */
    public static function reachable(?string &$error = null): bool
    {
        if (!self::configured()) {
            $error = sprintf('%s is not set', self::ENV);
            return false;
        }
        try {
            self::entityManager()->getConnection()->executeQuery('SELECT 1');
            return true;
        } catch (\Throwable $e) {
            $error = $e->getMessage();
            return false;
        }
    }
}
