<?php

declare(strict_types=1);

namespace OCA\Garage\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\Attributes\CreateTable;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

#[CreateTable(
    table: 'garage_vehicles',
    description: 'Stores vehicles owned by individual Nextcloud users.',
)]
final class Version000000Date20261202000000 extends SimpleMigrationStep {
    public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
        $schema = $schemaClosure();

        if ($schema->hasTable('garage_vehicles')) {
            return null;
        }

        $table = $schema->createTable('garage_vehicles');
        $table->addColumn('id', Types::BIGINT, [
            'autoincrement' => true,
            'notnull' => true,
            'unsigned' => true,
            'length' => 20,
        ]);
        $table->addColumn('uid', Types::STRING, [
            'notnull' => true,
            'length' => 64,
        ]);
        $table->addColumn('name', Types::STRING, [
            'notnull' => true,
            'length' => 128,
        ]);
        $table->addColumn('registration', Types::STRING, [
            'notnull' => false,
            'length' => 32,
        ]);
        $table->addColumn('year', Types::INTEGER, [
            'notnull' => false,
        ]);
        $table->addColumn('created_at', Types::BIGINT, [
            'notnull' => true,
        ]);
        $table->addColumn('updated_at', Types::BIGINT, [
            'notnull' => true,
        ]);
        $table->addColumn('deleted_at', Types::BIGINT, [
            'notnull' => false,
        ]);
        $table->setPrimaryKey(['id']);
        $table->addIndex(['uid', 'deleted_at'], 'garage_uid_deleted_idx');

        return $schema;
    }
}
