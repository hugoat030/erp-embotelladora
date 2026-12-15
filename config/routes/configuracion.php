<?php

declare(strict_types=1);

use App\Controllers\Configuracion\BrandingController;
use App\Middleware\AuthMiddleware;
use App\Middleware\CsrfMiddleware;
use App\Middleware\ForcePasswordChangeMiddleware;
use App\Middleware\PermissionMiddleware;
use App\Middleware\SessionTimeoutMiddleware;

return [
    'GET' => [
        '/media/branding' => [
            'handler'    => [BrandingController::class, 'servirMedia'],
            'middleware' => [],
        ],
        '/configuracion/branding' => [
            'handler'    => [BrandingController::class, 'index'],
            'middleware' => [
                AuthMiddleware::class,
                SessionTimeoutMiddleware::class,
                ForcePasswordChangeMiddleware::class,
                [PermissionMiddleware::class, ['permission' => 'configuracion.branding.ver', 'cargos' => ['ADMIN']]],
            ],
        ],
    ],
    'POST' => [
        '/configuracion/branding' => [
            'handler'    => [BrandingController::class, 'actualizar'],
            'middleware' => [
                CsrfMiddleware::class,
                AuthMiddleware::class,
                SessionTimeoutMiddleware::class,
                ForcePasswordChangeMiddleware::class,
                [PermissionMiddleware::class, ['permission' => 'configuracion.branding.editar', 'cargos' => ['ADMIN']]],
            ],
        ],
    ],
];
