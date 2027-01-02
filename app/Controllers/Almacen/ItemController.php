<?php

declare(strict_types=1);

namespace App\Controllers\Almacen;

use App\Core\Response;
use App\Core\View;
use App\Repositories\Almacen\ItemCategoriaRepository;
use App\Repositories\Almacen\UnidadMedidaRepository;
use App\Services\Almacen\ItemService;
use App\Services\Almacen\UnidadMedidaService;
use App\Validators\Almacen\ItemValidator;
use Throwable;

class ItemController
{
    public function index(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);

        View::renderWithLayout('almacen/items', [
            'pageTitle'         => 'Catálogo de Ítems',
            'breadcrumbs'       => [
                ['etiqueta' => 'Almacén'],
                ['etiqueta' => 'Ítems'],
            ],
            'tiposItem'         => ItemService::TIPO_ITEM_META,
            'unidadesActivas'   => (new UnidadMedidaRepository())->listarActivas($empresaId),
            'categoriasActivas' => (new ItemCategoriaRepository())->listarActivas($empresaId),
            'sunatSugeridos'    => UnidadMedidaService::SUNAT_SUGERIDOS,
            'pageStyles'        => ['/assets/css/almacen/almacen.css'],
            'pageScripts'       => ['/assets/js/almacen/items.js'],
        ]);
    }

    public function listar(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $page = (int) ($_GET['page'] ?? 1);
        $perPage = (int) ($_GET['per_page'] ?? 25);
        $filtros = [
            'q'                => (string) ($_GET['q'] ?? ''),
            'tipo_item'        => (string) ($_GET['tipo_item'] ?? ''),
            'categoria_id'     => (int) ($_GET['categoria_id'] ?? 0),
            'comportamiento'   => (string) ($_GET['comportamiento'] ?? ''),
            'estado'           => (string) ($_GET['estado'] ?? ''),
            'solo_retornables' => filter_var($_GET['solo_retornables'] ?? false, FILTER_VALIDATE_BOOLEAN),
        ];

        try {
            $res = (new ItemService())->listarPaginado($empresaId, $filtros, $page, $perPage);
            Response::json(true, 'Ítems obtenidos correctamente.', [
                'items'   => $res['items'],
                'resumen' => $res['resumen'],
            ], [], $res['meta']);
        } catch (Throwable $e) {
            $this->logError('Error al listar ítems: ' . $e->getMessage());
            Response::json(false, 'No se pudo obtener el catálogo de ítems.', [], [], null, 500);
        }
    }

    public function detalle(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $id = (int) ($_GET['id'] ?? 0);
        if ($id <= 0) {
            Response::json(false, 'Identificador de ítem inválido.', [], [], null, 422);
        }

        try {
            $res = (new ItemService())->obtenerDetalle($id, $empresaId);
            if (!$res['ok']) {
                Response::json(false, $res['message'], [], [], null, 404);
            }
            Response::json(true, $res['message'], $res['data']);
        } catch (Throwable $e) {
            $this->logError('Error al obtener detalle de ítem: ' . $e->getMessage());
            Response::json(false, 'No se pudo obtener el detalle del ítem.', [], [], null, 500);
        }
    }

    /**
     * Historial y comparativo de compras confirmadas por proveedor para un ítem comprable.
     */
    public function historialCompras(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $id = (int) ($_GET['id'] ?? 0);
        if ($id <= 0) {
            Response::json(false, 'Identificador de ítem inválido.', [], [], null, 422);
        }

        try {
            $res = (new ItemService())->obtenerHistorialCompras($id, $empresaId);
            if (!$res['ok']) {
                Response::json(false, $res['message'], [], [], null, 404);
            }
            Response::json(true, $res['message'], $res['data']);
        } catch (Throwable $e) {
            $this->logError('Error al obtener historial de compras del ítem: ' . $e->getMessage());
            Response::json(false, 'No se pudo obtener el historial comparativo de proveedores.', [], [], null, 500);
        }
    }

    /**
     * Búsqueda acotada (LIMIT 20) para Tom Select remoto (`createRemoteSelect`).
     */
    public function buscar(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $q = (string) ($_GET['q'] ?? '');
        $limit = (int) ($_GET['limit'] ?? 20);
        $soloStock = filter_var($_GET['solo_stock'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $soloRetornables = filter_var($_GET['solo_retornables'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $soloComprables = filter_var($_GET['solo_comprables'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $soloVendibles = filter_var($_GET['solo_vendibles'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $terceroId = (int) ($_GET['tercero_id'] ?? 0);

        try {
            $items = (new ItemService())->buscarParaSelector($empresaId, $q, $limit, $soloStock, $soloRetornables, $terceroId, $soloComprables, $soloVendibles);
            Response::json(true, 'Resultados obtenidos.', ['items' => $items]);
        } catch (Throwable $e) {
            $this->logError('Error en búsqueda remota de ítems: ' . $e->getMessage());
            Response::json(false, 'No se pudieron buscar los ítems.', [], [], null, 500);
        }
    }

    public function crear(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $actorId = (int) ($_SESSION['user_id'] ?? 0);
        $input = $this->obtenerEntradaJsonOForm();

        $val = (new ItemValidator())->validateGuardar($input, false);
        if (!$val['valid']) {
            Response::json(false, $val['message'] ?? 'Revisa los datos ingresados.', [], $val['errors'], null, 422);
        }

        try {
            $res = (new ItemService())->crear($empresaId, $val['data'], $actorId);
            if (!$res['ok']) {
                Response::json(false, $res['message'], [], $res['errors'], null, 422);
            }
            Response::json(true, $res['message'], $res['data'], [], null, 201);
        } catch (Throwable $e) {
            $this->logError('Error al crear ítem: ' . $e->getMessage());
            Response::json(false, 'No se pudo registrar el ítem.', [], [], null, 500);
        }
    }

    public function editar(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $actorId = (int) ($_SESSION['user_id'] ?? 0);
        $input = $this->obtenerEntradaJsonOForm();

        $val = (new ItemValidator())->validateGuardar($input, true);
        if (!$val['valid']) {
            Response::json(false, $val['message'] ?? 'Revisa los datos ingresados.', [], $val['errors'], null, 422);
        }

        try {
            $res = (new ItemService())->editar($empresaId, $val['data'], $actorId);
            if (!$res['ok']) {
                Response::json(false, $res['message'], [], $res['errors'], null, 422);
            }
            Response::json(true, $res['message'], $res['data']);
        } catch (Throwable $e) {
            $this->logError('Error al editar ítem: ' . $e->getMessage());
            Response::json(false, 'No se pudo actualizar el ítem.', [], [], null, 500);
        }
    }

    public function cambiarEstado(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $actorId = (int) ($_SESSION['user_id'] ?? 0);
        $input = $this->obtenerEntradaJsonOForm();

        $val = (new ItemValidator())->validateEstado($input);
        if (!$val['valid']) {
            Response::json(false, $val['message'] ?? 'Datos inválidos.', [], $val['errors'], null, 422);
        }

        try {
            $res = (new ItemService())->cambiarEstado($empresaId, $val['data']['id'], $val['data']['estado'], $actorId);
            if (!$res['ok']) {
                Response::json(false, $res['message'], [], [], null, 422);
            }
            Response::json(true, $res['message'], $res['data']);
        } catch (Throwable $e) {
            $this->logError('Error al cambiar estado de ítem: ' . $e->getMessage());
            Response::json(false, 'No se pudo cambiar el estado del ítem.', [], [], null, 500);
        }
    }

    public function eliminar(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $actorId = (int) ($_SESSION['user_id'] ?? 0);
        $input = $this->obtenerEntradaJsonOForm();

        $val = (new ItemValidator())->validateEliminar($input);
        if (!$val['valid']) {
            Response::json(false, $val['message'] ?? 'Datos inválidos.', [], $val['errors'], null, 422);
        }

        try {
            $res = (new ItemService())->eliminar($empresaId, $val['data']['id'], $actorId);
            if (!$res['ok']) {
                Response::json(false, $res['message'], [], [], null, 422);
            }
            Response::json(true, $res['message'], $res['data']);
        } catch (Throwable $e) {
            $this->logError('Error al eliminar ítem: ' . $e->getMessage());
            Response::json(false, 'No se pudo eliminar el ítem.', [], [], null, 500);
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
        @file_put_contents($logDir . '/app.log', sprintf('[%s] [ITEMS] %s%s', date('Y-m-d H:i:s'), $message, PHP_EOL), FILE_APPEND | LOCK_EX);
    }
}
