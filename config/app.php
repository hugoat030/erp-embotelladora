<?php

declare(strict_types=1);

return [
    'name'            => $_ENV['APP_NAME'] ?? 'ERP Embotelladora',
    'env'             => $_ENV['APP_ENV'] ?? 'local',
    'debug'           => filter_var($_ENV['APP_DEBUG'] ?? false, FILTER_VALIDATE_BOOLEAN),
    'url'             => $_ENV['APP_URL'] ?? '',
    'timezone'        => $_ENV['APP_TIMEZONE'] ?? 'America/Lima',
    'locale'          => 'es_PE',
    'currency'        => [
        'code'     => 'PEN',
        'symbol'   => 'S/',
        'decimals' => 2,
    ],
    'formats'         => [
        'date_db' => 'Y-m-d H:i:s',
        'date_ui' => 'd/m/Y H:i',
    ],
    'session'         => [
        'lifetime_minutes' => (int) ($_ENV['SESSION_LIFETIME'] ?? 30),
        'warning_minutes'  => 2,
        'save_path'        => dirname(__DIR__) . '/storage/sessions',
        'cookie_httponly'  => true,
        'cookie_samesite'  => 'Lax',
        'cookie_secure'    => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
    ],
    'pagination'      => [
        'default_per_page' => 25,
        'allowed_per_page' => [10, 25, 50, 100],
    ],
];
