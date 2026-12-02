<?php

declare(strict_types=1);

namespace OCA\\Garage\\Migration;

use Closure;
use OCP\\DB\\ISchemaWrapper;
use OCP\\DB\\Types;
use OCP\\Migration\\IOutput;
use OCP\\Migration\\SimpleMigrationStep;

final class Version000000Date20261202233500 extends SimpleMigrationStep {
    public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
        $schema = $schemaClosure();
        if (!$schema->hasTable('garage_vehicles')) {
            return $schema;
        }
        $vehicles = $schema->getTable('garage_vehicles');
        $columns = [
            'photo_url' => [Types::TEXT, ['notnull' => false]],
            'photo_page_url' => [Types::TEXT, ['notnull' => false]],
            'photo_title' => [Types::STRING, ['notnull' => false, 'length' => 255]],
            'photo_author' => [Types::TEXT, ['notnull' => false]],
            'photo_license' => [Types::STRING, ['notnull' => false, 'length' => 120]],
            'photo_license_url' => [Types::TEXT, ['notnull' => false]],
        ];
        foreach ($columns as $name => [$type, $definition]) {
            if (!$vehicles->hasColumn($name)) {
                $vehicles->addColumn($name, $type, $definition);
            }
        }
        return $schema;
    }
}
