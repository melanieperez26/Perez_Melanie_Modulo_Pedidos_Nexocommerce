<?php

declare(strict_types=1);

return [
    'instance_id' => env('INSTANCE_ID'),
    'postgres' => [
        'enabled' => env('PRACTICA44_READY_ENABLED', false),
        'database' => env('PRACTICA44_POSTGRES_DB'),
        'username' => env('PRACTICA44_POSTGRES_USER'),
        'password_file' => env('PRACTICA44_POSTGRES_PASSWORD_FILE'),
    ],
];
