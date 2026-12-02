<?php

declare(strict_types=1);

namespace OCA\\Garage\\Migration;

use Closure;
use OCP\\DB\\ISchemaWrapper;
use OCP\\DB\\Types;
use OCP\\Migration\\IOutput;
use OCP\\Migration\\SimpleMigrationStep;

final class Version000000Date20261202120000 extends SimpleMigrationStep {
    public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
        $schema = $schemaClosure();

        if ($schema->hasTable('garage_vehicles')) {
            $vehicles = $schema->getTable('garage_vehicles');
            $columns = [
                'brand' => [Types::STRING, ['notnull' => false, 'length' => 80]],
                'model' => [Types::STRING, ['notnull' => false, 'length' => 100]],
                'fuel_type' => [Types::STRING, ['notnull' => false, 'length' => 32]],
                'engine' => [Types::STRING, ['notnull' => false, 'length' => 100]],
                'vin' => [Types::STRING, ['notnull' => false, 'length' => 32]],
                'first_registration' => [Types::DATE, ['notnull' => false]],
                'purchase_date' => [Types::DATE, ['notnull' => false]],
                'purchase_price_cents' => [Types::BIGINT, ['notnull' => false]],
                'current_odometer_km' => [Types::INTEGER, ['notnull' => false]],
                'notes' => [Types::TEXT, ['notnull' => false]],
                'photo_file_id' => [Types::BIGINT, ['notnull' => false]],
            ];
            foreach ($columns as $name => [$type, $definition]) {
                if (!$vehicles->hasColumn($name)) {
                    $vehicles->addColumn($name, $type, $definition);
                }
            }
        }

        $this->createTable($schema, 'garage_services', [
            'vehicle_id' => [Types::BIGINT, ['notnull' => true]],
            'service_date' => [Types::DATE, ['notnull' => true]],
            'odometer_km' => [Types::INTEGER, ['notnull' => false]],
            'service_type' => [Types::STRING, ['notnull' => true, 'length' => 64]],
            'title' => [Types::STRING, ['notnull' => true, 'length' => 160]],
            'provider' => [Types::STRING, ['notnull' => false, 'length' => 160]],
            'description' => [Types::TEXT, ['notnull' => false]],
            'labor_cents' => [Types::BIGINT, ['notnull' => true, 'default' => 0]],
            'parts_cents' => [Types::BIGINT, ['notnull' => true, 'default' => 0]],
            'total_cents' => [Types::BIGINT, ['notnull' => true, 'default' => 0]],
            'next_due_date' => [Types::DATE, ['notnull' => false]],
            'next_due_km' => [Types::INTEGER, ['notnull' => false]],
            'budget_transaction_id' => [Types::BIGINT, ['notnull' => false]],
            'file_id' => [Types::BIGINT, ['notnull' => false]],
        ]);

        $this->createTable($schema, 'garage_fuel', [
            'vehicle_id' => [Types::BIGINT, ['notnull' => true]],
            'fill_date' => [Types::DATE, ['notnull' => true]],
            'odometer_km' => [Types::INTEGER, ['notnull' => true]],
            'liters_milli' => [Types::INTEGER, ['notnull' => true]],
            'unit_price_cents' => [Types::INTEGER, ['notnull' => true]],
            'total_cents' => [Types::BIGINT, ['notnull' => true]],
            'full_tank' => [Types::BOOLEAN, ['notnull' => true, 'default' => false]],
            'station' => [Types::STRING, ['notnull' => false, 'length' => 160]],
            'budget_transaction_id' => [Types::BIGINT, ['notnull' => false]],
            'notes' => [Types::TEXT, ['notnull' => false]],
        ]);

        $this->createTable($schema, 'garage_expenses', [
            'vehicle_id' => [Types::BIGINT, ['notnull' => true]],
            'expense_date' => [Types::DATE, ['notnull' => true]],
            'category' => [Types::STRING, ['notnull' => true, 'length' => 64]],
            'description' => [Types::STRING, ['notnull' => true, 'length' => 180]],
            'amount_cents' => [Types::BIGINT, ['notnull' => true]],
            'budget_transaction_id' => [Types::BIGINT, ['notnull' => false]],
            'file_id' => [Types::BIGINT, ['notnull' => false]],
            'notes' => [Types::TEXT, ['notnull' => false]],
        ]);

        $this->createTable($schema, 'garage_reminders', [
            'vehicle_id' => [Types::BIGINT, ['notnull' => true]],
            'title' => [Types::STRING, ['notnull' => true, 'length' => 160]],
            'reminder_type' => [Types::STRING, ['notnull' => true, 'length' => 64]],
            'due_date' => [Types::DATE, ['notnull' => false]],
            'due_odometer_km' => [Types::INTEGER, ['notnull' => false]],
            'status' => [Types::STRING, ['notnull' => true, 'length' => 24, 'default' => 'open']],
            'notes' => [Types::TEXT, ['notnull' => false]],
        ]);

        foreach (['garage_services', 'garage_fuel', 'garage_expenses', 'garage_reminders'] as $name) {
            $table = $schema->getTable($name);
            $table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true, 'length' => 20]);
            $table->addColumn('uid', Types::STRING, ['notnull' => true, 'length' => 64]);
            $table->addColumn('created_at', Types::BIGINT, ['notnull' => true]);
            $table->addColumn('updated_at', Types::BIGINT, ['notnull' => true]);
            $table->setPrimaryKey(['id']);
            $table->addIndex(['uid', 'vehicle_id'], 'garage_' . substr($name, 7, 7) . '_uid_vehicle_idx');
        }

        return $schema;
    }

    private function createTable(ISchemaWrapper $schema, string $name, array $columns): void {
        if ($schema->hasTable($name)) {
            return;
        }
        $table = $schema->createTable($name);
        foreach ($columns as $column => [$type, $definition]) {
            $table->addColumn($column, $type, $definition);
        }
    }
}
