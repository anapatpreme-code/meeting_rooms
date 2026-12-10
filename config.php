<?php
declare(strict_types=1);

return [
    'app_name' => getenv('APP_NAME') ?: 'MeetSpace',
    'timezone' => getenv('APP_TIMEZONE') ?: 'Asia/Bangkok',
    'db' => [
        'host' => getenv('DB_HOST') ?: '127.0.0.1',
        'port' => getenv('DB_PORT') ?: '3306',
        'name' => getenv('DB_NAME') ?: 'meeting_rooms',
        'user' => getenv('DB_USER') ?: 'root',
        'password' => getenv('DB_PASSWORD') ?: '',
        'charset' => 'utf8mb4',
    ],
];
