<?php declare(strict_types=1);

namespace Silent\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

/** Setups made without code (Setup\DatabaseSetup) */
final class Version20261226120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Setups kept in the database: silent_setup';
    }

    public function up(Schema $schema): void
    {
        $table = $schema->createTable('silent_setup');
        $table->addColumn('id', Types::INTEGER, ['autoincrement' => true]);
        $table->addColumn('project', Types::STRING, ['length' => 190]);
        $table->addColumn('name', Types::STRING, ['length' => 64]);
        $table->addColumn('description', Types::STRING, ['length' => 255]);
        $table->addColumn('options', Types::INTEGER);
        $table->addColumn('updated_at', Types::DATETIME_IMMUTABLE);
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['project', 'name'], 'silent_setup_unique');
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable('silent_setup');
    }
}
