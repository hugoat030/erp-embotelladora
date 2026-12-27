<?php

declare(strict_types=1);

namespace App\Controllers\Configuracion;

use App\Core\Response;
use App\Core\View;
use App\Services\Configuracion\EmpresaService;
use App\Validators\Configuracion\EmpresaValidator;
use Throwable;

class EmpresaController
{
    public function index(): void
    {
        View::renderWithLayout('configuracion/empresas', [
            'pageTitle'   => 'Empresas',
            'breadcrumbs' => [
                ['etiqueta' => 'Configuración'],
                ['etiqueta' => 'Empresas'],
            ],
            'pageStyles'  => ['/assets/css/configuracion/organizacion.css'],
            'pageScripts' => ['/assets/js/configuracion/empresas.js'],
        ]);
    }

    public function listar(): void
    {
        $page = (int) ($_GET['page'] ?? 1);
        $perPage = (int) ($_GET['per_page'] ?? 25);
        $filtros = [
            'q'      => (string) ($_GET['q'] ?? ''),
            'estado' => (string) ($_GET['estado'] ?? ''),
        ];

        try {
            $service = new EmpresaService();
            $resultado = $service->listarPaginado($filtros, $page, $perPage);

            Response::json(
                true,
                'Empresas obtenidas correctamente.',
                [
                    'items'   => $resultado['items'],
                    'resumen' => $resultado['resumen'],
                ],
                [],
                $resultado['meta']
            );
        } catch (Throwable $e) {
            $this->logError('Error al listar empresas: ' . $e->getMessage());
            Response::json(false, 'No se pudieron obtener las empresas en este momento.', [], [], null, 500);
        }
    }

    public function crear(): void
    {
        $actorId = (int) ($_SESSION['user_id'] ?? 0);
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $input = $this->obtenerEntradaJsonOForm();

        $validation = (new EmpresaValidator())->validateGuardar($input, false);
        if (!$validation['valid']) {
            Response::json(false, $validation['message'] ?? 'Revisa los datos ingresados.', [], $validation['errors'], null, 422);
        }

        try {
            $res = (new EmpresaService())->crear($validation['data'], $actorId, $empresaId, $_FILES);
            if (!$res['ok']) {
                Response::json(false, $res['message'], [], $res['errors'], null, 422);
            }
            Response::json(true, $res['message'], $res['data'], [], null, 201);
        } catch (Throwable $e) {
            $this->logError('Error al crear empresa: ' . $e->getMessage());
            Response::json(false, 'No se pudo registrar la empresa.', [], [], null, 500);
        }
    }

    public function editar(): void
    {
        $actorId = (int) ($_SESSION['user_id'] ?? 0);
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $input = $this->obtenerEntradaJsonOForm();

        $validation = (new EmpresaValidator())->validateGuardar($input, true);
        if (!$validation['valid']) {
            Response::json(false, $validation['message'] ?? 'Revisa los datos ingresados.', [], $validation['errors'], null, 422);
        }

        try {
            $res = (new EmpresaService())->editar($validation['data'], $actorId, $empresaId, $_FILES);
            if (!$res['ok']) {
                Response::json(false, $res['message'], [], $res['errors'], null, 422);
            }
            Response::json(true, $res['message'], $res['data']);
        } catch (Throwable $e) {
            $this->logError('Error al editar empresa: ' . $e->getMessage());
            Response::json(false, 'No se pudo actualizar la empresa.', [], [], null, 500);
        }
    }

    public function cambiarEstado(): void
    {
        $actorId = (int) ($_SESSION['user_id'] ?? 0);
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $input = $this->obtenerEntradaJsonOForm();

        $validation = (new EmpresaValidator())->validateEstado($input);
        if (!$validation['valid']) {
            Response::json(false, $validation['message'] ?? 'Datos inválidos.', [], $validation['errors'], null, 422);
        }

        try {
            $res = (new EmpresaService())->cambiarEstado(
                $validation['data']['id'],
                $validation['data']['estado'],
                $actorId,
                $empresaId
            );
            if (!$res['ok']) {
                Response::json(false, $res['message'], [], [], null, 422);
            }
            Response::json(true, $res['message'], $res['data']);
        } catch (Throwable $e) {
            $this->logError('Error al cambiar estado de empresa: ' . $e->getMessage());
            Response::json(false, 'No se pudo cambiar el estado de la empresa.', [], [], null, 500);
        }
    }

    public function eliminar(): void
    {
        $actorId = (int) ($_SESSION['user_id'] ?? 0);
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $input = $this->obtenerEntradaJsonOForm();

        $validation = (new EmpresaValidator())->validateEliminar($input);
        if (!$validation['valid']) {
            Response::json(false, $validation['message'] ?? 'Datos inválidos.', [], $validation['errors'], null, 422);
        }

        try {
            $res = (new EmpresaService())->eliminar($validation['data']['id'], $actorId, $empresaId);
            if (!$res['ok']) {
                Response::json(false, $res['message'], [], [], null, 422);
            }
            Response::json(true, $res['message'], $res['data']);
        } catch (Throwable $e) {
            $this->logError('Error al eliminar empresa: ' . $e->getMessage());
            Response::json(false, 'No se pudo eliminar la empresa en este momento.', [], [], null, 500);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function obtenerEntradaJsonOForm(): array
    {
        $contentType = (string) ($_SERVER['CONTENT_TYPE'] ?? '');
        if (str_contains($contentType, 'application/json')) {
            $raw = file_get_contents('php://input');
            $decoded = is_string($raw) ? json_decode($raw, true) : null;
            return is_array($decoded) ? $decoded : [];
        }
        return $_POST;
    }

    private function logError(string $message): void
    {
        $logDir = dirname(__DIR__, 3) . '/storage/logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0775, true);
        }
        $entry = sprintf('[%s] [EMPRESAS] %s%s', date('Y-m-d H:i:s'), $message, PHP_EOL);
        @file_put_contents($logDir . '/app.log', $entry, FILE_APPEND | LOCK_EX);
    }
}
