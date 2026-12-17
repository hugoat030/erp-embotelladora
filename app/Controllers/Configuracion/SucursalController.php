<?php

declare(strict_types=1);

namespace App\Controllers\Configuracion;

use App\Core\Response;
use App\Core\View;
use App\Services\Configuracion\SucursalService;
use App\Validators\Configuracion\SucursalValidator;
use Throwable;

class SucursalController
{
    public function index(): void
    {
        View::renderWithLayout('configuracion/sucursales', [
            'pageTitle'     => 'Sucursales y Plantas',
            'breadcrumbs'   => [
                ['etiqueta' => 'Configuración'],
                ['etiqueta' => 'Sucursales'],
            ],
            'tiposSucursal' => SucursalService::TIPO_ETIQUETAS,
            'pageStyles'    => ['/assets/css/configuracion/organizacion.css'],
            'pageScripts'   => ['/assets/js/configuracion/sucursales.js'],
        ]);
    }

    public function listar(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $page = (int) ($_GET['page'] ?? 1);
        $perPage = (int) ($_GET['per_page'] ?? 25);
        $filtros = [
            'q'      => (string) ($_GET['q'] ?? ''),
            'tipo'   => (string) ($_GET['tipo'] ?? ''),
            'estado' => (string) ($_GET['estado'] ?? ''),
        ];

        try {
            $res = (new SucursalService())->listarPaginado($empresaId, $filtros, $page, $perPage);
            Response::json(true, 'Sucursales obtenidas correctamente.', [
                'items'   => $res['items'],
                'resumen' => $res['resumen'],
            ], [], $res['meta']);
        } catch (Throwable $e) {
            $this->logError('Error al listar sucursales: ' . $e->getMessage());
            Response::json(false, 'No se pudieron obtener las sucursales.', [], [], null, 500);
        }
    }

    public function crear(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $actorId = (int) ($_SESSION['user_id'] ?? 0);
        $input = $this->obtenerEntradaJsonOForm();

        $validation = (new SucursalValidator())->validateGuardar($input, false);
        if (!$validation['valid']) {
            Response::json(false, $validation['message'] ?? 'Revisa los datos ingresados.', [], $validation['errors'], null, 422);
        }

        try {
            $res = (new SucursalService())->crear($empresaId, $validation['data'], $actorId);
            if (!$res['ok']) {
                Response::json(false, $res['message'], [], $res['errors'], null, 422);
            }
            Response::json(true, $res['message'], $res['data'], [], null, 201);
        } catch (Throwable $e) {
            $this->logError('Error al crear sucursal: ' . $e->getMessage());
            Response::json(false, 'No se pudo registrar la sucursal.', [], [], null, 500);
        }
    }

    public function editar(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $actorId = (int) ($_SESSION['user_id'] ?? 0);
        $input = $this->obtenerEntradaJsonOForm();

        $validation = (new SucursalValidator())->validateGuardar($input, true);
        if (!$validation['valid']) {
            Response::json(false, $validation['message'] ?? 'Revisa los datos ingresados.', [], $validation['errors'], null, 422);
        }

        try {
            $res = (new SucursalService())->editar($empresaId, $validation['data'], $actorId);
            if (!$res['ok']) {
                Response::json(false, $res['message'], [], $res['errors'], null, 422);
            }
            Response::json(true, $res['message'], $res['data']);
        } catch (Throwable $e) {
            $this->logError('Error al editar sucursal: ' . $e->getMessage());
            Response::json(false, 'No se pudo actualizar la sucursal.', [], [], null, 500);
        }
    }

    public function cambiarEstado(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $actorId = (int) ($_SESSION['user_id'] ?? 0);
        $input = $this->obtenerEntradaJsonOForm();

        $validation = (new SucursalValidator())->validateEstado($input);
        if (!$validation['valid']) {
            Response::json(false, $validation['message'] ?? 'Datos inválidos.', [], $validation['errors'], null, 422);
        }

        try {
            $res = (new SucursalService())->cambiarEstado(
                $empresaId,
                $validation['data']['id'],
                $validation['data']['estado'],
                $actorId
            );
            if (!$res['ok']) {
                Response::json(false, $res['message'], [], [], null, 422);
            }
            Response::json(true, $res['message'], $res['data']);
        } catch (Throwable $e) {
            $this->logError('Error al cambiar estado de sucursal: ' . $e->getMessage());
            Response::json(false, 'No se pudo cambiar el estado de la sucursal.', [], [], null, 500);
        }
    }

    public function eliminar(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $actorId = (int) ($_SESSION['user_id'] ?? 0);
        $input = $this->obtenerEntradaJsonOForm();

        $validation = (new SucursalValidator())->validateEliminar($input);
        if (!$validation['valid']) {
            Response::json(false, $validation['message'] ?? 'Datos inválidos.', [], $validation['errors'], null, 422);
        }

        try {
            $res = (new SucursalService())->eliminar($empresaId, $validation['data']['id'], $actorId);
            if (!$res['ok']) {
                Response::json(false, $res['message'], [], [], null, 422);
            }
            Response::json(true, $res['message'], $res['data']);
        } catch (Throwable $e) {
            $this->logError('Error al eliminar sucursal: ' . $e->getMessage());
            Response::json(false, 'No se pudo eliminar la sucursal en este momento.', [], [], null, 500);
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
        $entry = sprintf('[%s] [SUCURSALES] %s%s', date('Y-m-d H:i:s'), $message, PHP_EOL);
        @file_put_contents($logDir . '/app.log', $entry, FILE_APPEND | LOCK_EX);
    }
}
