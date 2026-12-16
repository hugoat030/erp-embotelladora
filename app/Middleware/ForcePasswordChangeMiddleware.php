<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Response;

class ForcePasswordChangeMiddleware implements MiddlewareInterface
{
    private const ALLOWED_ROUTES = [
        '/mi-cuenta',
        '/mi-cuenta/cambiar-clave',
        '/logout',
        '/sesion/ping',
        '/sesion/estado',
    ];

    public function handle(string $route, string $method, array $options = []): void
    {
        if (empty($_SESSION['debe_cambiar_clave'])) {
            return;
        }

        if (in_array($route, self::ALLOWED_ROUTES, true)) {
            return;
        }

        if (Response::isJsonRequest()) {
            $base = defined('BASE_URL') ? (string) BASE_URL : '';
            Response::json(
                false,
                'Debes cambiar tu contraseña temporal antes de continuar.',
                ['redirect' => $base . '/mi-cuenta'],
                [],
                null,
                403
            );
        }

        Response::redirect('/mi-cuenta');
    }
}
