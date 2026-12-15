<?php

declare(strict_types=1);

use App\Controllers\Seguridad\AuthController;

return [
    'GET' => [
        '/'      => [AuthController::class, 'showLogin'],
        '/login' => [AuthController::class, 'showLogin'],
    ],
    'POST' => [
        '/login'  => [AuthController::class, 'login'],
        '/logout' => [AuthController::class, 'logout'],
    ],
];
