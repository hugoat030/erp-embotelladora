<?php

declare(strict_types=1);

namespace App\Controllers\Almacen;

use App\Core\Response;
use App\Core\View;
use App\Services\Almacen\UnidadMedidaService;
use App\Validators\Almacen\UnidadMedidaValidator;
use Throwable;

class UnidadMedidaController
{
    public function index(): void
    {
        View::renderWithLayout('almacen/unidades', [
            'pageTitle'      => 'Unidades de Medida',
            'breadcrumbs'    => [
                ['etiqueta' => 'Almacén'],
                ['etiqueta' => 'Unidades de Medida'],
            ],
            'sunatSugeridos' => UnidadMedidaService::SUNAT_SUGERIDOS,
            'pageStyles'     => ['/assets/css/almacen/almacen.css'],
            'pageScripts'    => ['/assets/js/almacen/unidades.js'],
        ]);
    }

    public function listar(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $page = (int) ($_GET['page'] ?? 1);
        $perPage = (int) ($_GET['per_page'] ?? 25);
        $filtros = [
            'q'      => (string) ($_GET['q'] ?? ''),
            'estado' => (string) ($_GET['estado'] ?? ''),
        ];

        try {
            $res = (new UnidadMedidaService())->listarPaginado($empresaId, $filtros, $page, $perPage);
            Response::json(true, 'Unidades de medida obtenidas correctamente.', [
                'items'   => $res['items'],
                'resumen' => $res['resumen'],
            ], [], $res['meta']);
        } catch (Throwable $e) {
            $this->logError('Error al listar unidades: ' . $e->getMessage());
            Response::json(false, 'No se pudieron obtener las unidades de medida.', [], [], null, 500);
        }
    }

    public function crear(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $actorId = (int) ($_SESSION['user_id'] ?? 0);
        $input = $this->obtenerEntradaJsonOForm();

        $val = (new UnidadMedidaValidator())->validateGuardar($input, false);
        if (!$val['valid']) {
            Response::json(false, $val['message'] ?? 'Revisa los datos ingresados.', [], $val['errors'], null, 422);
        }

        try {
            $res = (new UnidadMedidaService())->crear($empresaId, $val['data'], $actorId);
            if (!$res['ok']) {
                Response::json(false, $res['message'], [], $res['errors'], null, 422);
            }
            Response::json(true, $res['message'], $res['data'], [], null, 201);
        } catch (Throwable $e) {
            $this->logError('Error al crear unidad: ' . $e->getMessage());
            Response::json(false, 'No se pudo registrar la unidad de medida.', [], [], null, 500);
        }
    }

    public function editar(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $actorId = (int) ($_SESSION['user_id'] ?? 0);
        $input = $this->obtenerEntradaJsonOForm();

        $val = (new UnidadMedidaValidator())->validateGuardar($input, true);
        if (!$val['valid']) {
            Response::json(false, $val['message'] ?? 'Revisa los datos ingresados.', [], $val['errors'], null, 422);
        }

        try {
            $res = (new UnidadMedidaService())->editar($empresaId, $val['data'], $actorId);
            if (!$res['ok']) {
                Response::json(false, $res['message'], [], $res['errors'], null, 422);
            }
            Response::json(true, $res['message'], $res['data']);
        } catch (Throwable $e) {
            $this->logError('Error al editar unidad: ' . $e->getMessage());
            Response::json(false, 'No se pudo actualizar la unidad de medida.', [], [], null, 500);
        }
    }

    public function cambiarEstado(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $actorId = (int) ($_SESSION['user_id'] ?? 0);
        $input = $this->obtenerEntradaJsonOForm();

        $val = (new UnidadMedidaValidator())->validateEstado($input);
        if (!$val['valid']) {
            Response::json(false, $val['message'] ?? 'Datos inválidos.', [], $val['errors'], null, 422);
        }

        try {
            $res = (new UnidadMedidaService())->cambiarEstado($empresaId, $val['data']['id'], $val['data']['estado'], $actorId);
            if (!$res['ok']) {
                Response::json(false, $res['message'], [], [], null, 422);
            }
            Response::json(true, $res['message'], $res['data']);
        } catch (Throwable $e) {
            $this->logError('Error al cambiar estado de unidad: ' . $e->getMessage());
            Response::json(false, 'No se pudo cambiar el estado de la unidad.', [], [], null, 500);
        }
    }

    public function eliminar(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $actorId = (int) ($_SESSION['user_id'] ?? 0);
        $input = $this->obtenerEntradaJsonOForm();

        $val = (new UnidadMedidaValidator())->validateEliminar($input);
        if (!$val['valid']) {
            Response::json(false, $val['message'] ?? 'Datos inválidos.', [], $val['errors'], null, 422);
        }

        try {
            $res = (new UnidadMedidaService())->eliminar($empresaId, $val['data']['id'], $actorId);
            if (!$res['ok']) {
                Response::json(false, $res['message'], [], [], null, 422);
            }
            Response::json(true, $res['message'], $res['data']);
        } catch (Throwable $e) {
            $this->logError('Error al eliminar unidad: ' . $e->getMessage());
            Response::json(false, 'No se pudo eliminar la unidad de medida.', [], [], null, 500);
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
        @file_put_contents($logDir . '/app.log', sprintf('[%s] [UNIDADES] %s%s', date('Y-m-d H:i:s'), $message, PHP_EOL), FILE_APPEND | LOCK_EX);
    }
}
