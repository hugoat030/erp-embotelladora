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
    'security'        => [
        'max_login_attempts' => 5,
        'lockout_minutes'    => 15,
    ],
    'branding'        => [
        'nombre_comercial' => $_ENV['APP_BRAND_NAME'] ?? ($_ENV['APP_NAME'] ?? 'ERP Embotelladora'),
        'subtitulo'        => $_ENV['APP_BRAND_SUBTITLE'] ?? 'Gestión Industrial y Almacén',
        'pie'              => $_ENV['APP_BRAND_FOOTER'] ?? 'Plataforma interna de uso exclusivo para personal autorizado',
        'soporte_nombre'   => $_ENV['SUPPORT_NAME'] ?? 'Administración de Sistemas',
        'soporte_telefono' => $_ENV['SUPPORT_PHONE'] ?? '+51 999 999 999',
        'soporte_correo'   => $_ENV['SUPPORT_EMAIL'] ?? 'soporte@embotelladora.local',
        'soporte_horario'  => $_ENV['SUPPORT_HOURS'] ?? 'Lunes a Sábado, 08:00 – 18:00',
    ],
    'documento_lookup' => [
        'enabled'            => filter_var($_ENV['DOC_LOOKUP_ENABLED'] ?? true, FILTER_VALIDATE_BOOLEAN),
        'provider'           => strtolower(trim((string) ($_ENV['DOC_LOOKUP_PROVIDER'] ?? 'decolecta'))),
        'base_url'           => rtrim(trim((string) ($_ENV['DOC_LOOKUP_BASE_URL'] ?? 'https://api.decolecta.com')), '/'),
        'token'              => trim((string) ($_ENV['DOC_LOOKUP_TOKEN'] ?? '')),
        'timeout'            => max(2, min(15, (int) ($_ENV['DOC_LOOKUP_TIMEOUT'] ?? 5))),
        'connect_timeout'    => max(1, min(10, (int) ($_ENV['DOC_LOOKUP_CONNECT_TIMEOUT'] ?? 3))),
        'ssl_verify'         => filter_var($_ENV['DOC_LOOKUP_SSL_VERIFY'] ?? true, FILTER_VALIDATE_BOOLEAN),
        'cache_days_dni'     => max(0, (int) ($_ENV['DOC_LOOKUP_CACHE_DAYS_DNI'] ?? 30)),
        'cache_days_ruc'     => max(0, (int) ($_ENV['DOC_LOOKUP_CACHE_DAYS_RUC'] ?? 7)),
        'rate_limit_per_min' => max(1, (int) ($_ENV['DOC_LOOKUP_RATE_LIMIT_PER_MIN'] ?? 20)),
    ],
    'terceros'         => [
        'sin_doc_permitir_credito' => filter_var($_ENV['TERCEROS_SIN_DOC_PERMITIR_CREDITO'] ?? false, FILTER_VALIDATE_BOOLEAN),
        'sin_doc_limite_credito'   => max(0.0, (float) ($_ENV['TERCEROS_SIN_DOC_LIMITE_CREDITO'] ?? 0)),
    ],
    'ventas_ia'        => [
        'enabled'            => filter_var($_ENV['IA_ENABLED'] ?? false, FILTER_VALIDATE_BOOLEAN),
        'provider'           => strtolower(trim((string) ($_ENV['IA_PROVIDER'] ?? 'gemini'))),
        'api_key'            => trim((string) ($_ENV['IA_API_KEY'] ?? '')),
        'model'              => trim((string) ($_ENV['IA_MODEL'] ?? 'gemini-3.5-flash-lite')),
        'base_url'           => rtrim(trim((string) ($_ENV['IA_BASE_URL'] ?? 'https://generativelanguage.googleapis.com/v1beta')), '/'),
        'timeout'            => max(5, min(45, (int) ($_ENV['IA_TIMEOUT'] ?? 20))),
        'connect_timeout'    => max(2, min(15, (int) ($_ENV['IA_CONNECT_TIMEOUT'] ?? 5))),
        'ssl_verify'         => filter_var($_ENV['IA_SSL_VERIFY'] ?? true, FILTER_VALIDATE_BOOLEAN),
        'max_image_mb'       => max(1, min(10, (int) ($_ENV['IA_MAX_IMAGE_MB'] ?? 4))),
        'rate_limit_per_min' => max(1, min(60, (int) ($_ENV['IA_RATE_LIMIT_PER_MIN'] ?? 10))),
    ],
];
