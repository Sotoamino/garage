<?php

declare(strict_types=1);

return [
    'routes' => [
        ['name' => 'page#index', 'url' => '/', 'verb' => 'GET'],
    ],
    'ocs' => [
        ['name' => 'Vehicle#index', 'url' => '/api/v1/vehicles', 'verb' => 'GET'],
        ['name' => 'Vehicle#create', 'url' => '/api/v1/vehicles', 'verb' => 'POST'],
        ['name' => 'Vehicle#show', 'url' => '/api/v1/vehicles/{id}', 'verb' => 'GET'],
        ['name' => 'Vehicle#update', 'url' => '/api/v1/vehicles/{id}', 'verb' => 'PUT'],
        ['name' => 'Vehicle#destroy', 'url' => '/api/v1/vehicles/{id}', 'verb' => 'DELETE'],
        ['name' => 'GarageData#dashboard', 'url' => '/api/v1/dashboard', 'verb' => 'GET'],
        ['name' => 'GarageData#services', 'url' => '/api/v1/services', 'verb' => 'GET'],
        ['name' => 'GarageData#createService', 'url' => '/api/v1/services', 'verb' => 'POST'],
        ['name' => 'GarageData#updateService', 'url' => '/api/v1/services/{id}', 'verb' => 'PUT'],
        ['name' => 'GarageData#deleteService', 'url' => '/api/v1/services/{id}', 'verb' => 'DELETE'],
        ['name' => 'GarageData#fuel', 'url' => '/api/v1/fuel', 'verb' => 'GET'],
        ['name' => 'GarageData#createFuel', 'url' => '/api/v1/fuel', 'verb' => 'POST'],
        ['name' => 'GarageData#updateFuel', 'url' => '/api/v1/fuel/{id}', 'verb' => 'PUT'],
        ['name' => 'GarageData#deleteFuel', 'url' => '/api/v1/fuel/{id}', 'verb' => 'DELETE'],
        ['name' => 'GarageData#expenses', 'url' => '/api/v1/expenses', 'verb' => 'GET'],
        ['name' => 'GarageData#createExpense', 'url' => '/api/v1/expenses', 'verb' => 'POST'],
        ['name' => 'GarageData#updateExpense', 'url' => '/api/v1/expenses/{id}', 'verb' => 'PUT'],
        ['name' => 'GarageData#deleteExpense', 'url' => '/api/v1/expenses/{id}', 'verb' => 'DELETE'],
        ['name' => 'GarageData#reminders', 'url' => '/api/v1/reminders', 'verb' => 'GET'],
        ['name' => 'GarageData#createReminder', 'url' => '/api/v1/reminders', 'verb' => 'POST'],
        ['name' => 'GarageData#updateReminder', 'url' => '/api/v1/reminders/{id}', 'verb' => 'PUT'],
        ['name' => 'GarageData#deleteReminder', 'url' => '/api/v1/reminders/{id}', 'verb' => 'DELETE'],
    ],
];
