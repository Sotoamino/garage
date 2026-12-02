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
    ],
];
