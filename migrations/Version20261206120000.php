<?php declare(strict_types=1);

namespace Silent\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

/** Sessions of the grid, kept in step with it by WebDriverDBConnection */
final class Version20261206120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Sessions table: silent_session';
    }

    public function up(Schema $schema): void
    {
        $sessions = $schema->createTable('silent_session');
        $sessions->addColumn('id', Types::STRING, ['length' => 64]);
        $sessions->addColumn('hub', Types::STRING, ['length' => 255]);
        $sessions->addColumn('project', Types::STRING, ['length' => 190, 'notnull' => false]);
        $sessions->addColumn('owner', Types::STRING, ['length' => 255, 'notnull' => false]);
        $sessions->addColumn('browser_name', Types::STRING, ['length' => 64, 'notnull' => false]);
        $sessions->addColumn('browser_version', Types::STRING, ['length' => 64, 'notnull' => false]);
        $sessions->addColumn('node', Types::STRING, ['length' => 255, 'notnull' => false]);
        $sessions->addColumn('capabilities', Types::JSON);
        $sessions->addColumn('started_at', Types::DATETIME_IMMUTABLE, ['notnull' => false]);
        $sessions->addColumn('created_at', Types::DATETIME_IMMUTABLE);
        $sessions->addColumn('synced_at', Types::DATETIME_IMMUTABLE);
        $sessions->setPrimaryKey(['id']);
        $sessions->addIndex(['hub'], 'silent_session_hub');
        $sessions->addIndex(['project', 'hub', 'owner'], 'silent_session_owner');
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable('silent_session');
    }
}
