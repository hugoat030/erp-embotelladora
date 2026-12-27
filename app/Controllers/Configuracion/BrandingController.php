<?php

declare(strict_types=1);

namespace App\Controllers\Configuracion;

use App\Core\Response;
use App\Core\View;
use App\Services\Configuracion\BrandingService;
use App\Validators\Configuracion\BrandingValidator;
use Throwable;

class BrandingController
{
    public function index(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $brandingService = new BrandingService();
        $config = $brandingService->obtenerConfiguracion($empresaId, true);

        $flashSuccess = $_SESSION['flash_branding_success'] ?? null;
        $flashError = $_SESSION['flash_branding_error'] ?? null;
        $flashErrors = $_SESSION['flash_branding_errors'] ?? [];
        $oldInput = $_SESSION['flash_branding_old'] ?? [];
        unset(
            $_SESSION['flash_branding_success'],
            $_SESSION['flash_branding_error'],
            $_SESSION['flash_branding_errors'],
            $_SESSION['flash_branding_old']
        );

        if (is_array($oldInput) && !empty($oldInput)) {
            $config = array_merge($config, $oldInput);
        }

        View::renderWithLayout('configuracion/branding', [
            'pageTitle'    => 'Branding y Login',
            'breadcrumbs'  => [
                ['etiqueta' => 'Configuración'],
                ['etiqueta' => 'Branding'],
            ],
            'config'       => $config,
            'flashSuccess' => $flashSuccess,
            'flashError'   => $flashError,
            'flashErrors'  => is_array($flashErrors) ? $flashErrors : [],
            'pageStyles'   => ['/assets/css/configuracion/branding.css'],
            'pageScripts'  => ['/assets/js/configuracion/branding.js'],
        ]);
    }

    public function actualizar(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $usuarioId = (int) ($_SESSION['user_id'] ?? 0);

        $validator = new BrandingValidator();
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

            $_SESSION['flash_branding_error'] = $validation['message'];
            $_SESSION['flash_branding_errors'] = $validation['errors'];
            $_SESSION['flash_branding_old'] = $validation['data'];
            Response::redirect('/configuracion/branding');
        }

        try {
            $brandingService = new BrandingService();
            $resultado = $brandingService->actualizarConfiguracion(
                $empresaId,
                $validation['data'],
                $_FILES,
                $usuarioId
            );
        } catch (Throwable $e) {
            $this->logError('Error al actualizar branding: ' . $e->getMessage());
            if (Response::isJsonRequest()) {
                Response::json(false, 'No se pudo guardar la configuración en este momento.', [], [], null, 500);
            }

            $_SESSION['flash_branding_error'] = 'No se pudo guardar la configuración en este momento. Intenta nuevamente.';
            $_SESSION['flash_branding_old'] = $validation['data'];
            Response::redirect('/configuracion/branding');
        }

        if (!$resultado['ok']) {
            if (Response::isJsonRequest()) {
                Response::json(false, $resultado['message'], [], $resultado['errors'], null, 422);
            }

            $_SESSION['flash_branding_error'] = $resultado['message'];
            $_SESSION['flash_branding_errors'] = $resultado['errors'];
            $_SESSION['flash_branding_old'] = $validation['data'];
            Response::redirect('/configuracion/branding');
        }

        if (Response::isJsonRequest()) {
            Response::json(true, $resultado['message']);
        }

        $_SESSION['flash_branding_success'] = $resultado['message'];
        Response::redirect('/configuracion/branding');
    }

    /**
     * Sirve de forma segura el logo, fondo de login o favicon almacenado en `storage/uploads/branding/`.
     */
    public function servirMedia(): void
    {
        $tipo = strtolower(trim((string) ($_GET['tipo'] ?? '')));
        $empresaId = isset($_SESSION['empresa_id']) ? (int) $_SESSION['empresa_id'] : 1;
        $overrideEmpresaId = isset($_GET['empresa_id']) && ctype_digit((string) $_GET['empresa_id'])
            ? (int) $_GET['empresa_id']
            : null;

        $brandingService = new BrandingService();
        $media = $brandingService->obtenerArchivoMedia($tipo, $empresaId, $overrideEmpresaId);

        if ($media === null || !is_file($media['path'])) {
            http_response_code(404);
            exit;
        }

        header('Content-Type: ' . $media['mime']);
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: public, max-age=86400');
        header('Content-Length: ' . (string) filesize($media['path']));
        readfile($media['path']);
        exit;
    }

    private function logError(string $message): void
    {
        $logDir = dirname(__DIR__, 3) . '/storage/logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0775, true);
        }

        $entry = sprintf('[%s] [BRANDING] %s%s', date('Y-m-d H:i:s'), $message, PHP_EOL);
        @file_put_contents($logDir . '/app.log', $entry, FILE_APPEND | LOCK_EX);
    }
}
