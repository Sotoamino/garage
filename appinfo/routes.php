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
        ['name' => 'VehiclePhoto#search', 'url' => '/api/v1/vehicles/{id}/photo/search', 'verb' => 'GET'],
        ['name' => 'VehiclePhoto#select', 'url' => '/api/v1/vehicles/{id}/photo', 'verb' => 'POST'],
        ['name' => 'VehiclePhoto#remove', 'url' => '/api/v1/vehicles/{id}/photo', 'verb' => 'DELETE'],
        ['name' => 'GarageData#dashboard', 'url' => '/api/v1/dashboard', 'verb' => 'GET'],
        ['name' => 'GarageData#services', 'url' => '/api/v1/services', 'verb' => 'GET'],
        ['name' => 'GarageData#createService', 'url' => '/api/v1/services', 'verb' => 'POST'],
        ['name' => 'GarageData#updateService', 'url' => '/api/v1/services/{id}', 'verb' => 'PUT'],
        ['name' => 'GarageData#deleteService', 'url' => '/api/v1/services/{id}', 'verb' => 'DELETE'],
        ['name' => 'GarageData#fuel', 'url' => '/api/v1/fuel', 'verb' => 'GET'],
        ['name' => 'GarageData#createFuel', 'url' => '/api/v1/fuel', 'verb' => 'POST'],
        ['name' => 'GarageData#updateFuel', 'url' => '/api/v1/fuel/{id}', 'verb' => 'PUT'],
        ['name' => 'GarageData#linkFuelBudget', 'url' => '/api/v1/fuel/{id}/budget', 'verb' => 'POST'],
        ['name' => 'GarageData#deleteFuel', 'url' => '/api/v1/fuel/{id}', 'verb' => 'DELETE'],
        ['name' => 'GarageData#expenses', 'url' => '/api/v1/expenses', 'verb' => 'GET'],
        ['name' => 'GarageData#createExpense', 'url' => '/api/v1/expenses', 'verb' => 'POST'],
        ['name' => 'GarageData#updateExpense', 'url' => '/api/v1/expenses/{id}', 'verb' => 'PUT'],
        ['name' => 'GarageData#deleteExpense', 'url' => '/api/v1/expenses/{id}', 'verb' => 'DELETE'],
        ['name' => 'GarageData#reminders', 'url' => '/api/v1/reminders', 'verb' => 'GET'],
        ['name' => 'GarageData#createReminder', 'url' => '/api/v1/reminders', 'verb' => 'POST'],
        ['name' => 'GarageData#updateReminder', 'url' => '/api/v1/reminders/{id}', 'verb' => 'PUT'],
        ['name' => 'GarageData#deleteReminder', 'url' => '/api/v1/reminders/{id}', 'verb' => 'DELETE'],
        ['name' => 'Budget#status', 'url' => '/api/v1/budget/status', 'verb' => 'GET'],
        ['name' => 'Budget#connect', 'url' => '/api/v1/budget/connect', 'verb' => 'POST'],
        ['name' => 'Budget#disconnect', 'url' => '/api/v1/budget/connect', 'verb' => 'DELETE'],
        ['name' => 'Budget#accounts', 'url' => '/api/v1/budget/accounts', 'verb' => 'GET'],
        ['name' => 'Budget#categories', 'url' => '/api/v1/budget/categories', 'verb' => 'GET'],
        ['name' => 'Budget#transactions', 'url' => '/api/v1/budget/transactions', 'verb' => 'GET'],
        ['name' => 'Budget#createTransaction', 'url' => '/api/v1/budget/transactions', 'verb' => 'POST'],
    ],
];
