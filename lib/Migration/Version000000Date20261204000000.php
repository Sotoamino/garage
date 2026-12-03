<?php

declare(strict_types=1);

namespace OCA\Garage\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

final class Version000000Date20261204000000 extends SimpleMigrationStep {
    public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
        $schema = $schemaClosure();
        if (!$schema->hasTable('garage_documents')) {
            $table = $schema->createTable('garage_documents');
            $table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true, 'length' => 20]);
            $table->addColumn('uid', Types::STRING, ['notnull' => true, 'length' => 64]);
            $table->addColumn('vehicle_id', Types::BIGINT, ['notnull' => true]);
            $table->addColumn('target_type', Types::STRING, ['notnull' => true, 'length' => 24, 'default' => 'vehicle']);
            $table->addColumn('target_id', Types::BIGINT, ['notnull' => false]);
            $table->addColumn('label', Types::STRING, ['notnull' => false, 'length' => 160]);
            $table->addColumn('file_id', Types::BIGINT, ['notnull' => true]);
            $table->addColumn('file_path', Types::STRING, ['notnull' => true, 'length' => 1024]);
            $table->addColumn('file_name', Types::STRING, ['notnull' => true, 'length' => 255]);
            $table->addColumn('mime_type', Types::STRING, ['notnull' => true, 'length' => 160]);
            $table->addColumn('file_size', Types::BIGINT, ['notnull' => true, 'default' => 0]);
            $table->addColumn('created_at', Types::BIGINT, ['notnull' => true]);
            $table->setPrimaryKey(['id']);
            $table->addIndex(['uid', 'vehicle_id'], 'garage_docs_uid_vehicle_idx');
            $table->addIndex(['file_id'], 'garage_docs_file_idx');
        }
        return $schema;
    }
}
