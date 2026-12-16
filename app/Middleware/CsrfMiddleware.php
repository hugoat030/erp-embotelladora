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

        $esRutaPublica = in_array($route, ['/login', '/logout', '/activar-cuenta'], true);

        // Si la sesión PHP expiró en el servidor antes del envío, devolver 401 para redirección limpia al Login
        if ($sessionToken === '' && !$esRutaPublica) {
            $redirectPath = '/login?estado=sesion_expirada';
            if (Response::isJsonRequest()) {
                $base = defined('BASE_URL') ? (string) BASE_URL : '';
                Response::json(
                    false,
                    'Tu sesión ha expirado. Inicia sesión nuevamente.',
                    ['redirect' => $base . $redirectPath, 'reason' => 'expirada'],
                    ['csrf' => 'Sesión expirada.'],
                    null,
                    401
                );
            }

            Response::redirect($redirectPath);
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

        if ($route === '/activar-cuenta') {
            $token = trim((string) ($_POST['token'] ?? ''));
            $_SESSION['flash_activacion_error'] = 'La sesión del formulario expiró. Intenta nuevamente.';
            Response::redirect($token !== '' ? '/activar-cuenta?token=' . rawurlencode($token) : '/activar-cuenta');
        }

        View::renderError(403, 'Token de seguridad inválido o expirado. Recarga la página e intenta nuevamente.');
        exit;
    }
}
