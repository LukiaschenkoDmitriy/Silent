<?php declare(strict_types=1);

namespace Silent\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

/** Settings of the modules (Module::settingsClass()) */
final class Version20261208120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Module settings table: silent_module_setting';
    }

    public function up(Schema $schema): void
    {
        $table = $schema->createTable('silent_module_setting');
        $table->addColumn('id', Types::INTEGER, ['autoincrement' => true]);
        $table->addColumn('project', Types::STRING, ['length' => 190]);
        $table->addColumn('module', Types::STRING, ['length' => 255]);
        $table->addColumn('settings', Types::JSON);
        $table->addColumn('updated_at', Types::DATETIME_IMMUTABLE);
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['project', 'module'], 'silent_module_setting_unique');
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable('silent_module_setting');
    }
}
