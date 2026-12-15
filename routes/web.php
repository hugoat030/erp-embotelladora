<?php

declare(strict_types=1);

use App\Controllers\AuthController;
use App\Controllers\DashboardController;

return [
    'GET' => [
        '/'          => [AuthController::class, 'showLogin'],
        '/login'     => [AuthController::class, 'showLogin'],
        '/dashboard' => [DashboardController::class, 'index'],
    ],
    'POST' => [
        '/login'  => [AuthController::class, 'login'],
        '/logout' => [AuthController::class, 'logout'],
    ],
];