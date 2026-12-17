<?php

declare(strict_types=1);

namespace App\Controllers\Configuracion;

use App\Core\Response;
use App\Core\View;
use App\Repositories\Configuracion\SucursalRepository;
use App\Services\Configuracion\AlmacenService;
use App\Validators\Configuracion\AlmacenValidator;
use Throwable;

class AlmacenController
{
    public function index(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $sucRepo = new SucursalRepository();

        View::renderWithLayout('configuracion/almacenes', [
            'pageTitle'         => 'Almacenes Físicos',
            'breadcrumbs'       => [
                ['etiqueta' => 'Configuración'],
                ['etiqueta' => 'Almacenes'],
            ],
            'sucursalesActivas' => $sucRepo->listarActivas($empresaId),
            'sucursalesTodas'   => $sucRepo->listarTodasEmpresa($empresaId),
            'tiposIndustriales' => AlmacenService::TIPO_INDUSTRIAL_META,
            'pageStyles'        => ['/assets/css/configuracion/organizacion.css'],
            'pageScripts'       => ['/assets/js/configuracion/almacenes.js'],
        ]);
    }

    public function listar(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $page = (int) ($_GET['page'] ?? 1);
        $perPage = (int) ($_GET['per_page'] ?? 25);
        $filtros = [
            'q'               => (string) ($_GET['q'] ?? ''),
            'sucursal_id'     => (int) ($_GET['sucursal_id'] ?? 0),
            'tipo_industrial' => (string) ($_GET['tipo_industrial'] ?? ''),
            'estado'          => (string) ($_GET['estado'] ?? ''),
        ];

        try {
            $res = (new AlmacenService())->listarPaginado($empresaId, $filtros, $page, $perPage);
            Response::json(true, 'Almacenes obtenidos correctamente.', [
                'items'   => $res['items'],
                'resumen' => $res['resumen'],
            ], [], $res['meta']);
        } catch (Throwable $e) {
            $this->logError('Error al listar almacenes: ' . $e->getMessage());
            Response::json(false, 'No se pudieron obtener los almacenes.', [], [], null, 500);
        }
    }

    public function crear(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $actorId = (int) ($_SESSION['user_id'] ?? 0);
        $input = $this->obtenerEntradaJsonOForm();

        $validation = (new AlmacenValidator())->validateGuardar($input, false);
        if (!$validation['valid']) {
            Response::json(false, $validation['message'] ?? 'Revisa los datos ingresados.', [], $validation['errors'], null, 422);
        }

        try {
            $res = (new AlmacenService())->crear($empresaId, $validation['data'], $actorId);
            if (!$res['ok']) {
                Response::json(false, $res['message'], [], $res['errors'], null, 422);
            }
            Response::json(true, $res['message'], $res['data'], [], null, 201);
        } catch (Throwable $e) {
            $this->logError('Error al crear almacén: ' . $e->getMessage());
            Response::json(false, 'No se pudo registrar el almacén.', [], [], null, 500);
        }
    }

    public function editar(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $actorId = (int) ($_SESSION['user_id'] ?? 0);
        $input = $this->obtenerEntradaJsonOForm();

        $validation = (new AlmacenValidator())->validateGuardar($input, true);
        if (!$validation['valid']) {
            Response::json(false, $validation['message'] ?? 'Revisa los datos ingresados.', [], $validation['errors'], null, 422);
        }

        try {
            $res = (new AlmacenService())->editar($empresaId, $validation['data'], $actorId);
            if (!$res['ok']) {
                Response::json(false, $res['message'], [], $res['errors'], null, 422);
            }
            Response::json(true, $res['message'], $res['data']);
        } catch (Throwable $e) {
            $this->logError('Error al editar almacén: ' . $e->getMessage());
            Response::json(false, 'No se pudo actualizar el almacén.', [], [], null, 500);
        }
    }

    public function cambiarEstado(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $actorId = (int) ($_SESSION['user_id'] ?? 0);
        $input = $this->obtenerEntradaJsonOForm();

        $validation = (new AlmacenValidator())->validateEstado($input);
        if (!$validation['valid']) {
            Response::json(false, $validation['message'] ?? 'Datos inválidos.', [], $validation['errors'], null, 422);
        }

        try {
            $res = (new AlmacenService())->cambiarEstado(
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
            $this->logError('Error al cambiar estado de almacén: ' . $e->getMessage());
            Response::json(false, 'No se pudo cambiar el estado del almacén.', [], [], null, 500);
        }
    }

    public function eliminar(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $actorId = (int) ($_SESSION['user_id'] ?? 0);
        $input = $this->obtenerEntradaJsonOForm();

        $validation = (new AlmacenValidator())->validateEliminar($input);
        if (!$validation['valid']) {
            Response::json(false, $validation['message'] ?? 'Datos inválidos.', [], $validation['errors'], null, 422);
        }

        try {
            $res = (new AlmacenService())->eliminar($empresaId, $validation['data']['id'], $actorId);
            if (!$res['ok']) {
                Response::json(false, $res['message'], [], [], null, 422);
            }
            Response::json(true, $res['message'], $res['data']);
        } catch (Throwable $e) {
            $this->logError('Error al eliminar almacén: ' . $e->getMessage());
            Response::json(false, 'No se pudo eliminar el almacén en este momento.', [], [], null, 500);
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
        $entry = sprintf('[%s] [ALMACENES] %s%s', date('Y-m-d H:i:s'), $message, PHP_EOL);
        @file_put_contents($logDir . '/app.log', $entry, FILE_APPEND | LOCK_EX);
    }
}
