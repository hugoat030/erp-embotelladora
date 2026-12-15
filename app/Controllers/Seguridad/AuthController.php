<?php

declare(strict_types=1);

namespace App\Controllers\Seguridad;

use App\Core\View;
use App\Services\Seguridad\AuthService;
use App\Validators\Seguridad\LoginValidator;
use Throwable;

class AuthController
{
    public function showLogin(): void
    {
        if (!empty($_SESSION['user_id'])) {
            header('Location: ' . BASE_URL . '/dashboard');
            exit;
        }

        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }

        $error = $_SESSION['flash_error'] ?? null;
        $oldUsuario = $_SESSION['flash_old_usuario'] ?? '';
        unset($_SESSION['flash_error'], $_SESSION['flash_old_usuario']);

        $appConfig = require dirname(__DIR__, 3) . '/config/app.php';
        $branding = $appConfig['branding'] ?? [];
        $icons = require dirname(__DIR__, 3) . '/config/ui_icons.php';
        $loginBgUrl = $this->resolveLoginBackgroundUrl();

        View::render('seguridad/login', [
            'error'      => $error,
            'oldUsuario' => $oldUsuario,
            'branding'   => $branding,
            'icons'      => $icons,
            'loginBgUrl' => $loginBgUrl,
        ]);
    }

    public function login(): void
    {
        $token = (string) ($_POST['csrf_token'] ?? '');
        if (!hash_equals((string) ($_SESSION['csrf_token'] ?? ''), $token)) {
            $_SESSION['flash_error'] = 'Token de seguridad inválido. Recarga la página e intenta nuevamente.';
            header('Location: ' . BASE_URL . '/login');
            exit;
        }

        $validator = new LoginValidator();
        $validation = $validator->validate($_POST);
        $usuarioNormalizado = $validation['data']['usuario'];

        if (!$validation['valid']) {
            $_SESSION['flash_error'] = $validation['message'] ?? 'Ingresa tu usuario y contraseña.';
            $_SESSION['flash_old_usuario'] = $usuarioNormalizado;
            header('Location: ' . BASE_URL . '/login');
            exit;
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
            header('Location: ' . BASE_URL . '/login');
            exit;
        }

        if (!$resultado['ok'] || $resultado['user'] === null) {
            $_SESSION['flash_error'] = $resultado['message'];
            $_SESSION['flash_old_usuario'] = $usuarioNormalizado;
            header('Location: ' . BASE_URL . '/login');
            exit;
        }

        $user = $resultado['user'];

        session_regenerate_id(true);
        $_SESSION['user_id']            = $user['id'];
        $_SESSION['empresa_id']         = $user['empresa_id'];
        $_SESSION['cargo_id']           = $user['cargo_id'];
        $_SESSION['user_usuario']       = $user['usuario'];
        $_SESSION['user_name']          = $user['nombre_completo'];
        $_SESSION['user_role']          = $user['cargo_nombre'];
        $_SESSION['user_cargo_codigo']  = $user['cargo_codigo'];
        $_SESSION['debe_cambiar_clave'] = $user['debe_cambiar_clave'];
        $_SESSION['csrf_token']         = bin2hex(random_bytes(32));

        header('Location: ' . BASE_URL . '/dashboard');
        exit;
    }

    public function logout(): void
    {
        $token = (string) ($_POST['csrf_token'] ?? '');
        if (hash_equals((string) ($_SESSION['csrf_token'] ?? ''), $token)) {
            $_SESSION = [];

            if (ini_get('session.use_cookies')) {
                $params = session_get_cookie_params();
                setcookie(
                    session_name(),
                    '',
                    time() - 42000,
                    $params['path'],
                    $params['domain'],
                    (bool) $params['secure'],
                    (bool) $params['httponly']
                );
            }

            session_destroy();
        }

        header('Location: ' . BASE_URL . '/login');
        exit;
    }

    private function resolveLoginBackgroundUrl(): ?string
    {
        $imgDir = dirname(__DIR__, 3) . '/public/assets/img';
        foreach (['login-bg.jpg', 'login-bg.jpeg', 'login-bg.png', 'login-bg.webp'] as $filename) {
            $fullPath = $imgDir . '/' . $filename;
            if (is_file($fullPath)) {
                $version = (int) @filemtime($fullPath);
                return BASE_URL . '/assets/img/' . $filename . ($version > 0 ? '?v=' . $version : '');
            }
        }

        return null;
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
