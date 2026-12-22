<?php

declare(strict_types=1);

use App\Controllers\Documentos\DocumentoAdjuntoController;
use App\Middleware\AuthMiddleware;
use App\Middleware\CsrfMiddleware;
use App\Middleware\ForcePasswordChangeMiddleware;
use App\Middleware\PermissionMiddleware;
use App\Middleware\SessionTimeoutMiddleware;

$guardGet = static fn (string $permission): array => [
    AuthMiddleware::class,
    SessionTimeoutMiddleware::class,
    ForcePasswordChangeMiddleware::class,
    [PermissionMiddleware::class, ['permission' => $permission]],
];

$guardPost = static fn (string $permission): array => [
    AuthMiddleware::class,
    CsrfMiddleware::class,
    SessionTimeoutMiddleware::class,
    ForcePasswordChangeMiddleware::class,
    [PermissionMiddleware::class, ['permission' => $permission]],
];

return [
    'GET' => [
        '/adjuntos/listar' => [
            'handler'    => [DocumentoAdjuntoController::class, 'listar'],
            'middleware' => $guardGet('adjuntos.documentos.ver'),
        ],
        '/adjuntos/ver' => [
            'handler'    => [DocumentoAdjuntoController::class, 'ver'],
            'middleware' => $guardGet('adjuntos.documentos.ver'),
        ],
        '/adjuntos/descargar' => [
            'handler'    => [DocumentoAdjuntoController::class, 'descargar'],
            'middleware' => $guardGet('adjuntos.documentos.ver'),
        ],
    ],
    'POST' => [
        '/adjuntos/subir' => [
            'handler'    => [DocumentoAdjuntoController::class, 'subir'],
            'middleware' => $guardPost('adjuntos.documentos.subir'),
        ],
        '/adjuntos/eliminar' => [
            'handler'    => [DocumentoAdjuntoController::class, 'eliminar'],
            'middleware' => $guardPost('adjuntos.documentos.eliminar'),
        ],
    ],
];
