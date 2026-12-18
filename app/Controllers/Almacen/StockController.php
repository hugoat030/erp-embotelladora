<?php

declare(strict_types=1);

namespace App\Controllers\Almacen;

use App\Core\Response;
use App\Core\View;
use App\Services\Almacen\ItemService;
use App\Services\Almacen\StockService;
use Throwable;

class StockController
{
    public function index(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $usuarioId = (int) ($_SESSION['user_id'] ?? 0);
        $stockService = new StockService();

        View::renderWithLayout('almacen/stock', [
            'pageTitle'           => 'Stock en Tiempo Real',
            'breadcrumbs'         => [
                ['etiqueta' => 'Almacén'],
                ['etiqueta' => 'Stock'],
            ],
            'almacenesPermitidos' => $stockService->obtenerAlmacenesPermitidos($usuarioId, $empresaId),
            'tiposItem'           => ItemService::TIPO_ITEM_META,
            'pageStyles'          => ['/assets/css/almacen/almacen.css'],
            'pageScripts'         => ['/assets/js/almacen/stock.js'],
        ]);
    }

    public function listar(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $usuarioId = (int) ($_SESSION['user_id'] ?? 0);
        $page = (int) ($_GET['page'] ?? 1);
        $perPage = (int) ($_GET['per_page'] ?? 25);
        $filtros = [
            'q'          => (string) ($_GET['q'] ?? ''),
            'almacen_id' => (int) ($_GET['almacen_id'] ?? 0),
            'tipo_item'  => (string) ($_GET['tipo_item'] ?? ''),
            'nivel'      => (string) ($_GET['nivel'] ?? ''),
        ];

        try {
            $res = (new StockService())->listarPaginado($empresaId, $usuarioId, $filtros, $page, $perPage);
            Response::json(true, 'Saldos de stock obtenidos correctamente.', [
                'items'   => $res['items'],
                'resumen' => $res['resumen'],
            ], [], $res['meta']);
        } catch (Throwable $e) {
            $this->logError('Error al listar stock: ' . $e->getMessage());
            Response::json(false, 'No se pudo consultar el stock en tiempo real.', [], [], null, 500);
        }
    }

    public function saldoPuntual(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $usuarioId = (int) ($_SESSION['user_id'] ?? 0);
        $almacenId = (int) ($_GET['almacen_id'] ?? 0);
        $itemId = (int) ($_GET['item_id'] ?? 0);

        if ($almacenId <= 0 || $itemId <= 0) {
            Response::json(false, 'Parámetros incompletos.', [], [], null, 422);
        }

        try {
            $res = (new StockService())->consultarSaldoPuntual($empresaId, $usuarioId, $almacenId, $itemId);
            if (!$res['ok']) {
                Response::json(false, $res['message'], [], [], null, 403);
            }
            Response::json(true, $res['message'], $res['data']);
        } catch (Throwable $e) {
            $this->logError('Error al consultar saldo puntual: ' . $e->getMessage());
            Response::json(false, 'No se pudo consultar el saldo.', [], [], null, 500);
        }
    }

    private function logError(string $message): void
    {
        $logDir = dirname(__DIR__, 3) . '/storage/logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0775, true);
        }
        @file_put_contents($logDir . '/app.log', sprintf('[%s] [STOCK] %s%s', date('Y-m-d H:i:s'), $message, PHP_EOL), FILE_APPEND | LOCK_EX);
    }
}
