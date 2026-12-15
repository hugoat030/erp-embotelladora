<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Response;
use App\Core\View;

class CsrfMiddleware implements MiddlewareInterface
{
    private const MUTATING_METHODS = ['POST', 'PUT', 'PATCH', 'DELETE'];

    public function handle(string $route, string $method, array $options = []): void
    {
        if (!in_array(strtoupper($method), self::MUTATING_METHODS, true)) {
            return;
        }

        $sessionToken = (string) ($_SESSION['csrf_token'] ?? '');
        $requestToken = (string) ($_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));

        if ($sessionToken !== '' && $requestToken !== '' && hash_equals($sessionToken, $requestToken)) {
            return;
        }

        if (Response::isJsonRequest()) {
            Response::json(
                false,
                'Token de seguridad inválido o expirado. Recarga la página e intenta nuevamente.',
                [],
                ['csrf' => 'Token CSRF inválido.'],
                null,
                403
            );
        }

        if ($route === '/login') {
            $_SESSION['flash_error'] = 'Token de seguridad inválido. Recarga la página e intenta nuevamente.';
            Response::redirect('/login');
        }

        View::renderError(403, 'Token de seguridad inválido o expirado. Recarga la página e intenta nuevamente.');
        exit;
    }
}
