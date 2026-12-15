<?php

declare(strict_types=1);

namespace App\Controllers\Seguridad;

use App\Core\Response;
use App\Core\View;
use App\Services\Configuracion\BrandingService;
use App\Services\Seguridad\CuentaService;
use App\Services\Seguridad\SessionManager;
use App\Validators\Seguridad\CambiarClaveValidator;
use Throwable;

class CuentaController
{
    public function index(): void
    {
        $usuarioId = (int) ($_SESSION['user_id'] ?? 0);
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $branding = (new BrandingService())->obtenerConfiguracion($empresaId);
        $timeoutMinutes = (int) ($branding['session_timeout_minutes'] ?? 30);

        $cuentaService = new CuentaService();
        $datos = $cuentaService->obtenerDatosCuenta($usuarioId, $timeoutMinutes);

        if ($datos['usuario'] === null) {
            Response::redirect('/login');
        }

        $flashSuccess = $_SESSION['flash_cuenta_success'] ?? null;
        $flashError = $_SESSION['flash_cuenta_error'] ?? null;
        $flashErrors = $_SESSION['flash_cuenta_errors'] ?? [];
        unset(
            $_SESSION['flash_cuenta_success'],
            $_SESSION['flash_cuenta_error'],
            $_SESSION['flash_cuenta_errors']
        );

        View::renderWithLayout('seguridad/mi_cuenta', [
            'pageTitle'    => 'Mi Cuenta',
            'breadcrumbs'  => [
                ['etiqueta' => 'Cuenta'],
                ['etiqueta' => 'Mi Cuenta'],
            ],
            'perfil'       => $datos['usuario'],
            'sesiones'     => $datos['sesiones'],
            'flashSuccess' => $flashSuccess,
            'flashError'   => $flashError,
            'flashErrors'  => is_array($flashErrors) ? $flashErrors : [],
            'pageScripts'  => ['/assets/js/seguridad/mi_cuenta.js'],
        ]);
    }

    public function cambiarClave(): void
    {
        $usuarioId = (int) ($_SESSION['user_id'] ?? 0);
        $validator = new CambiarClaveValidator();
        $validation = $validator->validate($_POST);

        if (!$validation['valid']) {
            if (Response::isJsonRequest()) {
                Response::json(
                    false,
                    $validation['message'] ?? 'Revisa los datos ingresados.',
                    [],
                    $validation['errors'],
                    null,
                    422
                );
            }

            $_SESSION['flash_cuenta_error'] = $validation['message'];
            $_SESSION['flash_cuenta_errors'] = $validation['errors'];
            Response::redirect('/mi-cuenta');
        }

        try {
            $cuentaService = new CuentaService();
            $resultado = $cuentaService->cambiarClave(
                $usuarioId,
                $validation['data']['clave_actual'],
                $validation['data']['clave_nueva'],
                $validation['data']['cerrar_otras']
            );
        } catch (Throwable $e) {
            $this->logError('Error al cambiar contraseña: ' . $e->getMessage());
            if (Response::isJsonRequest()) {
                Response::json(false, 'No se pudo actualizar tu contraseña en este momento.', [], [], null, 500);
            }
            $_SESSION['flash_cuenta_error'] = 'No se pudo actualizar tu contraseña en este momento. Intenta nuevamente.';
            Response::redirect('/mi-cuenta');
        }

        if (!$resultado['ok']) {
            if (Response::isJsonRequest()) {
                Response::json(false, $resultado['message'], [], ['clave_actual' => $resultado['message']], null, 422);
            }
            $_SESSION['flash_cuenta_error'] = $resultado['message'];
            Response::redirect('/mi-cuenta');
        }

        if (Response::isJsonRequest()) {
            Response::json(true, $resultado['message'], [
                'sesiones_cerradas' => $resultado['sesiones_cerradas'],
            ]);
        }

        $_SESSION['flash_cuenta_success'] = $resultado['message'];
        Response::redirect('/mi-cuenta');
    }

    public function cerrarTodosLosDispositivos(): void
    {
        $usuarioId = (int) ($_SESSION['user_id'] ?? 0);
        $mantenerActual = filter_var($_POST['mantener_actual'] ?? false, FILTER_VALIDATE_BOOLEAN);

        try {
            $sessionManager = new SessionManager();
            $revocadas = $sessionManager->cerrarTodasLasSesiones($usuarioId, $mantenerActual);
        } catch (Throwable $e) {
            $this->logError('Error al cerrar sesiones en todos los dispositivos: ' . $e->getMessage());
            if (Response::isJsonRequest()) {
                Response::json(false, 'No se pudieron cerrar las sesiones en este momento.', [], [], null, 500);
            }
            $_SESSION['flash_cuenta_error'] = 'No se pudieron cerrar las sesiones en este momento.';
            Response::redirect('/mi-cuenta');
        }

        if (!$mantenerActual) {
            if (Response::isJsonRequest()) {
                Response::json(true, 'Se cerraron todas tus sesiones activas.', [
                    'redirect' => BASE_URL . '/login?estado=sesion_cerrada',
                ]);
            }
            Response::redirect('/login?estado=sesion_cerrada');
        }

        $mensaje = $revocadas > 0
            ? sprintf('Se cerraron %d sesiones activas en otros dispositivos.', $revocadas)
            : 'No había otras sesiones activas que cerrar.';

        if (Response::isJsonRequest()) {
            Response::json(true, $mensaje, ['sesiones_revocadas' => $revocadas]);
        }

        $_SESSION['flash_cuenta_success'] = $mensaje;
        Response::redirect('/mi-cuenta');
    }

    private function logError(string $message): void
    {
        $logDir = dirname(__DIR__, 3) . '/storage/logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0775, true);
        }

        $entry = sprintf('[%s] [CUENTA] %s%s', date('Y-m-d H:i:s'), $message, PHP_EOL);
        @file_put_contents($logDir . '/app.log', $entry, FILE_APPEND | LOCK_EX);
    }
}
