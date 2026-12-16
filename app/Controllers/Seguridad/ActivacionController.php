<?php

declare(strict_types=1);

namespace App\Controllers\Seguridad;

use App\Core\Response;
use App\Core\View;
use App\Services\Configuracion\BrandingService;
use App\Services\Seguridad\ActivacionService;
use App\Validators\Seguridad\UsuarioValidator;
use Throwable;

class ActivacionController
{
    public function mostrar(): void
    {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }

        $rawToken = trim((string) ($_GET['token'] ?? ''));
        $service = new ActivacionService();
        $info = $service->inspeccionarToken($rawToken);

        $brandingService = new BrandingService();
        $branding = $brandingService->obtenerConfiguracion($info['empresa_id']);
        $icons = require dirname(__DIR__, 3) . '/config/ui_icons.php';
        $loginBgUrl = is_string($branding['login_bg_url'] ?? null) ? $branding['login_bg_url'] : null;

        $flashError = $_SESSION['flash_activacion_error'] ?? null;
        $flashErrors = is_array($_SESSION['flash_activacion_errors'] ?? null) ? $_SESSION['flash_activacion_errors'] : [];
        unset($_SESSION['flash_activacion_error'], $_SESSION['flash_activacion_errors']);

        View::render('seguridad/activar_cuenta', [
            'token'       => $rawToken,
            'info'        => $info,
            'branding'    => $branding,
            'icons'       => $icons,
            'loginBgUrl'  => $loginBgUrl,
            'flashError'  => $flashError,
            'flashErrors' => $flashErrors,
        ]);
    }

    public function procesar(): void
    {
        $rawToken = trim((string) ($_POST['token'] ?? ''));
        $validator = new UsuarioValidator();
        $validation = $validator->validateActivarCuenta($_POST);

        $redirectBack = $rawToken !== ''
            ? '/activar-cuenta?token=' . rawurlencode($rawToken)
            : '/activar-cuenta';

        if (!$validation['valid']) {
            $_SESSION['flash_activacion_error'] = $validation['message'] ?? 'Revisa la contraseña ingresada.';
            $_SESSION['flash_activacion_errors'] = $validation['errors'];
            Response::redirect($redirectBack);
        }

        try {
            $service = new ActivacionService();
            $resultado = $service->activarCuenta(
                $validation['data']['token'],
                $validation['data']['clave_nueva']
            );
        } catch (Throwable $e) {
            $this->logError('Error al activar cuenta por enlace: ' . $e->getMessage());
            $_SESSION['flash_activacion_error'] = 'No se pudo configurar tu contraseña en este momento. Intenta nuevamente.';
            Response::redirect($redirectBack);
        }

        if (!$resultado['ok']) {
            $_SESSION['flash_activacion_error'] = $resultado['message'];
            Response::redirect($redirectBack);
        }

        if (!empty($resultado['usuario'])) {
            $_SESSION['flash_old_usuario'] = (string) $resultado['usuario'];
        }
        $_SESSION['flash_notice'] = [
            'tipo'    => 'exito',
            'mensaje' => '¡Tu contraseña personal se configuró correctamente! Ya puedes iniciar sesión.',
        ];

        Response::redirect('/login?estado=cuenta_activada');
    }

    private function logError(string $message): void
    {
        $logDir = dirname(__DIR__, 3) . '/storage/logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0775, true);
        }

        $entry = sprintf('[%s] [ACTIVACION] %s%s', date('Y-m-d H:i:s'), $message, PHP_EOL);
        @file_put_contents($logDir . '/app.log', $entry, FILE_APPEND | LOCK_EX);
    }
}
