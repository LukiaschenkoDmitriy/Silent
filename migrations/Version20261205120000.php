<?php declare(strict_types=1);

namespace Silent\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

/** Module management: installed modules and modules turned on/off per Setup */
final class Version20261205120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Module management tables: silent_installed_module, silent_setup_module';
    }

    public function up(Schema $schema): void
    {
        $installed = $schema->createTable('silent_installed_module');
        $installed->addColumn('id', Types::INTEGER, ['autoincrement' => true]);
        $installed->addColumn('project', Types::STRING, ['length' => 190]);
        $installed->addColumn('class', Types::STRING, ['length' => 255]);
        $installed->addColumn('source', Types::STRING, ['length' => 16]);
        $installed->addColumn('package', Types::STRING, ['length' => 255, 'notnull' => false]);
        $installed->addColumn('version', Types::STRING, ['length' => 64, 'notnull' => false]);
        $installed->addColumn('path', Types::STRING, ['length' => 500, 'notnull' => false]);
        $installed->addColumn('installed_at', Types::DATETIME_IMMUTABLE);
        $installed->addColumn('updated_at', Types::DATETIME_IMMUTABLE);
        $installed->setPrimaryKey(['id']);
        $installed->addUniqueIndex(['project', 'class'], 'silent_installed_module_class');

        $setup = $schema->createTable('silent_setup_module');
        $setup->addColumn('id', Types::INTEGER, ['autoincrement' => true]);
        $setup->addColumn('project', Types::STRING, ['length' => 190]);
        $setup->addColumn('setup', Types::STRING, ['length' => 255]);
        $setup->addColumn('module', Types::STRING, ['length' => 255]);
        $setup->addColumn('enabled', Types::BOOLEAN);
        $setup->addColumn('params', Types::JSON, ['notnull' => false]);
        $setup->addColumn('position', Types::INTEGER);
        $setup->addColumn('updated_at', Types::DATETIME_IMMUTABLE);
        $setup->setPrimaryKey(['id']);
        $setup->addUniqueIndex(['project', 'setup', 'module'], 'silent_setup_module_unique');
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable('silent_setup_module');
        $schema->dropTable('silent_installed_module');
    }
}
