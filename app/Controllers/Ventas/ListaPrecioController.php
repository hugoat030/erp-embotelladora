<?php

declare(strict_types=1);

namespace App\Controllers\Ventas;

use App\Core\Response;
use App\Core\View;
use App\Services\Ventas\ListaPrecioService;
use Throwable;

class ListaPrecioController
{
    public function index(): void
    {
        View::renderWithLayout('ventas/listas_precios', [
            'pageTitle'   => 'Listas de Precios',
            'breadcrumbs' => [
                ['etiqueta' => 'Ventas'],
                ['etiqueta' => 'Listas de Precios'],
            ],
            'pageStyles'  => ['/assets/css/almacen/almacen.css'],
            'pageScripts' => ['/assets/js/ventas/listas_precios.js'],
        ]);
    }

    public function listar(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $perPage = max(1, min(100, (int) ($_GET['per_page'] ?? 25)));
        $filtros = [
            'q'      => (string) ($_GET['q'] ?? ''),
            'estado' => (string) ($_GET['estado'] ?? ''),
        ];

        try {
            $res = (new ListaPrecioService())->listarPaginado($empresaId, $filtros, $page, $perPage);
            Response::json(true, 'Listas de precios obtenidas.', ['items' => $res['items']], [], $res['meta']);
        } catch (Throwable $e) {
            Response::json(false, 'No se pudieron obtener las listas de precios.', [], [], null, 500);
        }
    }

    public function detalle(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $id = (int) ($_GET['id'] ?? 0);
        if ($id <= 0) {
            Response::json(false, 'Identificador inválido.', [], [], null, 422);
        }

        try {
            $res = (new ListaPrecioService())->obtenerDetalle($id, $empresaId);
            Response::json($res['ok'], $res['message'], $res['data'], [], null, $res['ok'] ? 200 : 404);
        } catch (Throwable $e) {
            Response::json(false, 'No se pudo obtener la lista de precios.', [], [], null, 500);
        }
    }

    public function crear(): void
    {
        $this->guardar(false);
    }

    public function editar(): void
    {
        $this->guardar(true);
    }

    public function cambiarEstado(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $usuarioId = (int) ($_SESSION['user_id'] ?? 0);
        $input = $this->obtenerPayload();
        $id = (int) ($input['id'] ?? 0);
        $estado = (string) ($input['estado'] ?? '');

        try {
            $res = (new ListaPrecioService())->cambiarEstado($id, $empresaId, $estado, $usuarioId);
            Response::json($res['ok'], $res['message'], $res['data'], [], null, $res['ok'] ? 200 : 422);
        } catch (Throwable $e) {
            Response::json(false, 'No se pudo actualizar el estado.', [], [], null, 500);
        }
    }

    public function eliminar(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $usuarioId = (int) ($_SESSION['user_id'] ?? 0);
        $input = $this->obtenerPayload();
        $id = (int) ($input['id'] ?? 0);

        try {
            $res = (new ListaPrecioService())->eliminar($id, $empresaId, $usuarioId);
            Response::json($res['ok'], $res['message'], $res['data'], [], null, $res['ok'] ? 200 : 422);
        } catch (Throwable $e) {
            Response::json(false, 'No se pudo eliminar la lista de precios.', [], [], null, 500);
        }
    }

    public function guardarItem(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $usuarioId = (int) ($_SESSION['user_id'] ?? 0);
        $input = $this->obtenerPayload();
        $listaId = (int) ($input['lista_precio_id'] ?? 0);
        $itemId = (int) ($input['item_id'] ?? 0);
        $precio = (float) ($input['precio_unitario'] ?? 0);
        $cantMin = isset($input['cantidad_minima']) && is_numeric($input['cantidad_minima'])
            ? (float) $input['cantidad_minima']
            : 1.0;

        try {
            $res = (new ListaPrecioService())->guardarItem($empresaId, $listaId, $itemId, $precio, $usuarioId, $cantMin);
            Response::json($res['ok'], $res['message'], $res['data'], [], null, $res['ok'] ? 200 : 422);
        } catch (Throwable $e) {
            Response::json(false, 'No se pudo guardar el precio en la lista.', [], [], null, 500);
        }
    }

    public function eliminarItem(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $input = $this->obtenerPayload();
        $listaId = (int) ($input['lista_precio_id'] ?? 0);
        $itemId = (int) ($input['item_id'] ?? 0);
        $tramoId = isset($input['id']) && (int) $input['id'] > 0 ? (int) $input['id'] : null;
        $cantMin = isset($input['cantidad_minima']) && is_numeric($input['cantidad_minima'])
            ? number_format((float) $input['cantidad_minima'], 4, '.', '')
            : null;

        try {
            $res = (new ListaPrecioService())->eliminarItem($empresaId, $listaId, $itemId, $tramoId, $cantMin);
            Response::json($res['ok'], $res['message'], $res['data'], [], null, 200);
        } catch (Throwable $e) {
            Response::json(false, 'No se pudo retirar el ítem de la lista.', [], [], null, 500);
        }
    }

    public function historial(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $origen = strtoupper(trim((string) ($_GET['origen'] ?? 'LISTA'))) === 'CLIENTE' ? 'CLIENTE' : 'LISTA';
        $itemId = (int) ($_GET['item_id'] ?? 0);
        $listaId = (int) ($_GET['lista_precio_id'] ?? 0);
        $terceroId = (int) ($_GET['tercero_id'] ?? 0);

        if ($itemId <= 0) {
            Response::json(false, 'Ítem inválido para consultar historial.', [], [], null, 422);
        }

        try {
            $items = (new ListaPrecioService())->obtenerHistorial(
                $empresaId,
                $origen,
                $itemId,
                $listaId > 0 ? $listaId : null,
                $terceroId > 0 ? $terceroId : null
            );
            Response::json(true, 'Historial de precios obtenido.', ['items' => $items]);
        } catch (Throwable $e) {
            $this->logError('Error al obtener historial de precios: ' . $e->getMessage());
            Response::json(false, 'No se pudo obtener el historial de precios.', [], [], null, 500);
        }
    }

    public function listaDefault(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);

        try {
            $data = (new ListaPrecioService())->obtenerListaDefault($empresaId);
            Response::json(true, 'Lista de precios por defecto obtenida.', $data);
        } catch (Throwable $e) {
            $this->logError('Error al obtener lista default: ' . $e->getMessage());
            Response::json(false, 'No se pudo obtener la lista de precios por defecto.', [], [], null, 500);
        }
    }

    public function reportePdf(): void
    {
        $this->autorizarExportacionTarifario();
        $this->descargarReporteTarifario(false);
    }

    public function reporteExcel(): void
    {
        $this->autorizarExportacionTarifario();
        $this->descargarReporteTarifario(true);
    }

    private function descargarReporteTarifario(bool $esExcel): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $usuarioId = (int) ($_SESSION['user_id'] ?? 0);
        $modo = strtoupper(trim((string) ($_GET['modo'] ?? 'LISTA'))) === 'CLIENTE' ? 'CLIENTE' : 'LISTA';
        $listaId = (int) ($_GET['lista_id'] ?? 0);
        $terceroId = (int) ($_GET['tercero_id'] ?? 0);

        try {
            $service = new ListaPrecioService();
            $res = $esExcel
                ? $service->exportarTarifarioExcel($empresaId, $usuarioId, $modo, $listaId, $terceroId)
                : $service->exportarTarifarioPdf($empresaId, $usuarioId, $modo, $listaId, $terceroId);

            if (ob_get_length() > 0) {
                @ob_end_clean();
            }

            $mime = $esExcel
                ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
                : 'application/pdf';
            $disposition = $esExcel ? 'attachment' : 'inline';

            header('Content-Type: ' . $mime);
            header('Content-Disposition: ' . $disposition . '; filename="' . $res['filename'] . '"');
            header('Cache-Control: no-store, no-cache, must-revalidate');
            echo $res['content'];
            exit;
        } catch (\RuntimeException $e) {
            http_response_code(422);
            echo htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
            exit;
        } catch (Throwable $e) {
            $this->logError('Error al exportar tarifario: ' . $e->getMessage());
            http_response_code(500);
            echo 'No se pudo generar el reporte de tarifario solicitado.';
            exit;
        }
    }

    private function autorizarExportacionTarifario(): void
    {
        $cargoCodigos = [];
        if (isset($_SESSION['user_cargo_codigos']) && is_array($_SESSION['user_cargo_codigos'])) {
            $cargoCodigos = array_map(static fn ($c): string => strtoupper((string) $c), $_SESSION['user_cargo_codigos']);
        } elseif (!empty($_SESSION['user_cargo_codigo'])) {
            $cargoCodigos = [strtoupper((string) $_SESSION['user_cargo_codigo'])];
        }

        if (isset($_SESSION['user_permissions']) && is_array($_SESSION['user_permissions'])) {
            $permitidos = ['ventas.listas_precios.ver', 'ventas.ordenes.exportar', 'almacen.reportes.exportar'];
            if (!empty(array_intersect($permitidos, $_SESSION['user_permissions']))) {
                return;
            }
        } elseif (in_array('ADMIN', $cargoCodigos, true)) {
            return;
        }

        View::renderError(403);
        exit;
    }

    public function listarExcepciones(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $terceroId = (int) ($_GET['tercero_id'] ?? 0);

        try {
            $items = (new \App\Repositories\Terceros\TerceroPrecioRepository())->listarPorEmpresa($empresaId, $terceroId);
            Response::json(true, 'Excepciones por cliente obtenidas.', ['items' => $items]);
        } catch (Throwable $e) {
            Response::json(false, 'No se pudieron obtener las excepciones por cliente.', [], [], null, 500);
        }
    }

    public function guardarExcepcion(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $actorId = (int) ($_SESSION['user_id'] ?? 0);
        $input = $this->obtenerPayload();
        $terceroId = (int) ($input['tercero_id'] ?? 0);
        $itemId = (int) ($input['item_id'] ?? 0);
        $precio = (float) ($input['precio_pactado'] ?? -1);

        if ($terceroId <= 0 || $itemId <= 0 || $precio <= 0) {
            Response::json(false, 'Selecciona un cliente, un ítem vendible y un precio mayor a 0.', [], [], null, 422);
        }

        try {
            $repo = new \App\Repositories\Terceros\TerceroPrecioRepository();
            $repo->guardarUpsert($empresaId, $terceroId, $itemId, number_format($precio, 4, '.', ''), $actorId);
            Response::json(true, 'Precio especial guardado correctamente.', [
                'items' => $repo->listarPorEmpresa($empresaId, (int) ($input['filtro_tercero_id'] ?? 0)),
            ]);
        } catch (Throwable $e) {
            Response::json(false, 'No se pudo guardar el precio especial.', [], [], null, 500);
        }
    }

    public function eliminarExcepcion(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $input = $this->obtenerPayload();
        $terceroId = (int) ($input['tercero_id'] ?? 0);
        $itemId = (int) ($input['item_id'] ?? 0);

        if ($terceroId <= 0 || $itemId <= 0) {
            Response::json(false, 'Parámetros inválidos.', [], [], null, 422);
        }

        try {
            $repo = new \App\Repositories\Terceros\TerceroPrecioRepository();
            $repo->eliminar($empresaId, $terceroId, $itemId);
            Response::json(true, 'Precio especial eliminado.', [
                'items' => $repo->listarPorEmpresa($empresaId, (int) ($input['filtro_tercero_id'] ?? 0)),
            ]);
        } catch (Throwable $e) {
            Response::json(false, 'No se pudo eliminar el precio especial.', [], [], null, 500);
        }
    }

    private function guardar(bool $esEdicion): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $usuarioId = (int) ($_SESSION['user_id'] ?? 0);
        $input = $this->obtenerPayload();

        try {
            $res = (new ListaPrecioService())->guardar($empresaId, $usuarioId, $input, $esEdicion);
            Response::json($res['ok'], $res['message'], $res['data'], $res['errors'], null, $res['ok'] ? ($esEdicion ? 200 : 201) : 422);
        } catch (Throwable $e) {
            $this->logError('Error al guardar lista de precios: ' . $e->getMessage());
            Response::json(false, 'No se pudo guardar la lista de precios.', [], [], null, 500);
        }
    }

    private function logError(string $mensaje): void
    {
        $logDir = dirname(__DIR__, 3) . '/storage/logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0775, true);
        }
        @file_put_contents($logDir . '/app.log', '[' . date('Y-m-d H:i:s') . '] [LISTAS_PRECIOS] ' . $mensaje . PHP_EOL, FILE_APPEND | LOCK_EX);
    }

    /**
     * @return array<string, mixed>
     */
    private function obtenerPayload(): array
    {
        $ct = (string) ($_SERVER['CONTENT_TYPE'] ?? '');
        if (str_contains($ct, 'application/json')) {
            $raw = file_get_contents('php://input');
            $decoded = is_string($raw) ? json_decode($raw, true) : null;
            return is_array($decoded) ? $decoded : [];
        }
        return $_POST;
    }
}
