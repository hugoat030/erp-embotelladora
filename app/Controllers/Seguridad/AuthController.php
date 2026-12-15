<?php

declare(strict_types=1);

namespace App\Controllers\Seguridad;

use App\Core\Response;
use App\Core\View;
use App\Services\Configuracion\BrandingService;
use App\Services\Seguridad\AuthService;
use App\Services\Seguridad\SessionManager;
use App\Validators\Seguridad\LoginValidator;
use Throwable;

class AuthController
{
    public function showLogin(): void
    {
        $brandingService = new BrandingService();
        $branding = $brandingService->obtenerConfiguracion(1);
        $timeoutMinutes = (int) ($branding['session_timeout_minutes'] ?? 30);

        // Si ya tiene sesión activa válida en BD, redirigir al panel
        if (!empty($_SESSION['user_id']) && !empty($_SESSION['session_token'])) {
            $sessionManager = new SessionManager();
            $check = $sessionManager->validarSesionActiva($timeoutMinutes);
            if ($check['valid']) {
                Response::redirect(!empty($_SESSION['debe_cambiar_clave']) ? '/mi-cuenta' : '/dashboard');
            }
        }

        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }

        $error = $_SESSION['flash_error'] ?? null;
        $oldUsuario = $_SESSION['flash_old_usuario'] ?? '';
        $notice = $_SESSION['flash_notice'] ?? null;
        unset($_SESSION['flash_error'], $_SESSION['flash_old_usuario'], $_SESSION['flash_notice']);

        if ($notice === null) {
            $estado = (string) ($_GET['estado'] ?? '');
            $notice = match ($estado) {
                'sesion_cerrada'  => ['tipo' => 'exito', 'mensaje' => 'Has cerrado sesión correctamente.'],
                'sesion_expirada' => ['tipo' => 'advertencia', 'mensaje' => 'Tu sesión expiró por inactividad. Inicia sesión nuevamente.'],
                'sesion_revocada' => ['tipo' => 'advertencia', 'mensaje' => 'Tu sesión fue cerrada desde otro dispositivo o por el Administrador.'],
                default           => null,
            };
        }

        $icons = require dirname(__DIR__, 3) . '/config/ui_icons.php';
        $loginBgUrl = is_string($branding['login_bg_url'] ?? null) ? $branding['login_bg_url'] : null;

        View::render('seguridad/login', [
            'error'      => $error,
            'notice'     => $notice,
            'oldUsuario' => $oldUsuario,
            'branding'   => $branding,
            'icons'      => $icons,
            'loginBgUrl' => $loginBgUrl,
        ]);
    }

    public function login(): void
    {
        $validator = new LoginValidator();
        $validation = $validator->validate($_POST);
        $usuarioNormalizado = $validation['data']['usuario'];

        if (!$validation['valid']) {
            $_SESSION['flash_error'] = $validation['message'] ?? 'Ingresa tu usuario y contraseña.';
            $_SESSION['flash_old_usuario'] = $usuarioNormalizado;
            Response::redirect('/login');
        }

        try {
            $appConfig = require dirname(__DIR__, 3) . '/config/app.php';
            $security = $appConfig['security'] ?? [];

            $authService = new AuthService(
                null,
                (int) ($security['max_login_attempts'] ?? 5),
                (int) ($security['lockout_minutes'] ?? 15)
            );

            $resultado = $authService->autenticar(
                $usuarioNormalizado,
                $validation['data']['password']
            );
        } catch (Throwable $e) {
            $this->logError('Error al autenticar usuario: ' . $e->getMessage());
            $_SESSION['flash_error'] = 'No se pudo procesar el inicio de sesión en este momento. Intenta nuevamente.';
            $_SESSION['flash_old_usuario'] = $usuarioNormalizado;
            Response::redirect('/login');
        }

        if (!$resultado['ok'] || $resultado['user'] === null) {
            $_SESSION['flash_error'] = $resultado['message'];
            $_SESSION['flash_old_usuario'] = $usuarioNormalizado;
            Response::redirect('/login');
        }

        $user = $resultado['user'];

        $sessionManager = new SessionManager();
        $sessionManager->iniciarSesion($user);

        Response::redirect(!empty($user['debe_cambiar_clave']) ? '/mi-cuenta' : '/dashboard');
    }

    public function logout(): void
    {
        $porExpiracion = ((string) ($_POST['motivo'] ?? '')) === 'inactividad';

        $sessionManager = new SessionManager();
        $sessionManager->cerrarSesionActual($porExpiracion);

        $estado = $porExpiracion ? 'sesion_expirada' : 'sesion_cerrada';
        Response::redirect('/login?estado=' . $estado);
    }

    /**
     * Endpoint JSON para renovar la sesión activa desde el aviso de inactividad ("Seguir trabajando").
     */
    public function ping(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $appConfig = require dirname(__DIR__, 3) . '/config/app.php';
        $branding = (new BrandingService())->obtenerConfiguracion($empresaId);
        $lifetimeMinutes = (int) ($branding['session_timeout_minutes'] ?? 30);
        $warningMinutes = (int) ($appConfig['session']['warning_minutes'] ?? 2);

        Response::json(
            true,
            'Sesión renovada correctamente.',
            [
                'lifetime_minutes' => $lifetimeMinutes,
                'warning_minutes'  => $warningMinutes,
                'server_time'      => date('Y-m-d H:i:s'),
            ]
        );
    }

    private function logError(string $message): void
    {
        $logDir = dirname(__DIR__, 3) . '/storage/logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0775, true);
        }

        $entry = sprintf('[%s] [AUTH] %s%s', date('Y-m-d H:i:s'), $message, PHP_EOL);
        @file_put_contents($logDir . '/app.log', $entry, FILE_APPEND | LOCK_EX);
    }
}
