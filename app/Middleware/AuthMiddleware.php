<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Response;
use App\Services\Configuracion\BrandingService;
use App\Services\Seguridad\SessionManager;

class AuthMiddleware implements MiddlewareInterface
{
    public function handle(string $route, string $method, array $options = []): void
    {
        $empresaId = isset($_SESSION['empresa_id']) ? (int) $_SESSION['empresa_id'] : 1;
        $brandingConfig = (new BrandingService())->obtenerConfiguracion($empresaId);
        $timeoutMinutes = (int) ($brandingConfig['session_timeout_minutes'] ?? 30);

        $sessionManager = new SessionManager();
        $check = $sessionManager->validarSesionActiva($timeoutMinutes);

        if ($check['valid']) {
            $_SERVER['ERP_SESSION_DB_ID'] = $check['session_id'];
            return;
        }

        $estado = match ($check['reason']) {
            'expirada' => 'sesion_expirada',
            'revocada' => 'sesion_revocada',
            default    => '',
        };

        $redirectPath = $estado !== '' ? '/login?estado=' . $estado : '/login';

        if (Response::isJsonRequest()) {
            $mensaje = $check['reason'] === 'revocada'
                ? 'Tu sesión fue cerrada desde otro dispositivo o por el Administrador.'
                : 'Tu sesión ha expirado. Inicia sesión nuevamente.';

            $base = defined('BASE_URL') ? (string) BASE_URL : '';
            Response::json(
                false,
                $mensaje,
                ['redirect' => $base . $redirectPath, 'reason' => $check['reason']],
                [],
                null,
                401
            );
        }

        Response::redirect($redirectPath);
    }
}
