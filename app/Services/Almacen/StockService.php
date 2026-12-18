<?php

declare(strict_types=1);

namespace App\Services\Almacen;

use App\Core\Database;
use App\Repositories\Almacen\StockRepository;
use App\Repositories\Configuracion\AlmacenRepository;
use PDO;

class StockService
{
    private StockRepository $repository;
    private AlmacenRepository $almacenRepo;

    public function __construct(
        ?StockRepository $repository = null,
        ?AlmacenRepository $almacenRepo = null,
        ?PDO $pdo = null
    ) {
        $conn = $pdo ?? Database::getConnection();
        $this->repository = $repository ?? new StockRepository($conn);
        $this->almacenRepo = $almacenRepo ?? new AlmacenRepository($conn);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function obtenerAlmacenesPermitidos(int $usuarioId, int $empresaId): array
    {
        return $this->almacenRepo->obtenerAlmacenesPermitidosUsuario($usuarioId, $empresaId);
    }

    /**
     * @param array{q?: string, almacen_id?: int, tipo_item?: string, nivel?: string} $filtros
     * @return array<string, mixed>
     */
    public function listarPaginado(
        int $empresaId,
        int $usuarioId,
        array $filtros,
        int $page,
        int $perPage
    ): array {
        $permitidos = $this->obtenerAlmacenesPermitidos($usuarioId, $empresaId);
        $idsPermitidos = array_map(static fn (array $a): int => (int) $a['id'], $permitidos);

        $almFiltro = (int) ($filtros['almacen_id'] ?? 0);
        if ($almFiltro > 0 && !in_array($almFiltro, $idsPermitidos, true)) {
            $filtros['almacen_id'] = -1;
        }

        $res = $this->repository->paginar($empresaId, $idsPermitidos, $filtros, $page, $perPage);
        $items = [];

        foreach ($res['items'] as $row) {
            $stockActual = (float) $row['stock_actual'];
            $stockMin = (float) $row['stock_minimo_efectivo'];
            $tipo = (string) $row['tipo_item'];
            $metaTipo = ItemService::TIPO_ITEM_META[$tipo] ?? ['etiqueta' => $tipo, 'badge' => 'info'];

            if ($stockActual <= 0) {
                $nivel = 'AGOTADO';
                $nivelEtiqueta = 'Agotado';
                $nivelBadge = 'danger';
            } elseif ($stockMin > 0 && $stockActual <= $stockMin) {
                $nivel = 'MINIMO';
                $nivelEtiqueta = 'Stock mínimo';
                $nivelBadge = 'warning';
            } else {
                $nivel = 'SALUDABLE';
                $nivelEtiqueta = 'Saludable';
                $nivelBadge = 'success';
            }

            $items[] = [
                'id'                   => (int) $row['id'],
                'almacen_id'           => (int) $row['almacen_id'],
                'almacen_codigo'       => (string) $row['almacen_codigo'],
                'almacen_nombre'       => (string) $row['almacen_nombre'],
                'sucursal_nombre'      => (string) $row['sucursal_nombre'],
                'item_id'              => (int) $row['item_id'],
                'sku'                  => (string) $row['sku'],
                'item_nombre'          => (string) $row['item_nombre'],
                'tipo_item'            => $tipo,
                'tipo_etiqueta'        => $metaTipo['etiqueta'],
                'es_envase_retornable' => (bool) $row['es_envase_retornable'],
                'unidad_codigo'        => (string) $row['unidad_codigo'],
                'unidad_abrev'         => (string) $row['unidad_abrev'],
                'stock_actual'         => $stockActual,
                'stock_minimo'         => $stockMin,
                'costo_promedio'       => (float) $row['costo_promedio'],
                'valor_total'          => (float) $row['valor_total'],
                'ultimo_movimiento_at' => $row['ultimo_movimiento_at'] !== null ? (string) $row['ultimo_movimiento_at'] : null,
                'nivel'                => $nivel,
                'nivel_etiqueta'       => $nivelEtiqueta,
                'nivel_badge'          => $nivelBadge,
            ];
        }

        return [
            'items'   => $items,
            'meta'    => $res['meta'],
            'resumen' => $res['resumen'],
        ];
    }

    /**
     * Consulta rápida de saldo puntual (usado en el modal de Kardex al seleccionar ítem + almacén).
     *
     * @return array{ok: bool, message: string, data: array<string, mixed>}
     */
    public function consultarSaldoPuntual(int $empresaId, int $usuarioId, int $almacenId, int $itemId): array
    {
        $permitidos = $this->obtenerAlmacenesPermitidos($usuarioId, $empresaId);
        $idsPermitidos = array_map(static fn (array $a): int => (int) $a['id'], $permitidos);
        if (!in_array($almacenId, $idsPermitidos, true)) {
            return ['ok' => false, 'message' => 'No tienes acceso al almacén seleccionado.', 'data' => []];
        }

        $saldo = $this->repository->obtenerSaldoActual($empresaId, $almacenId, $itemId);
        return [
            'ok'      => true,
            'message' => 'Saldo consultado.',
            'data'    => [
                'stock_actual'   => $saldo['stock_actual'] ?? 0.0,
                'costo_promedio' => $saldo['costo_promedio'] ?? 0.0,
            ],
        ];
    }
}
