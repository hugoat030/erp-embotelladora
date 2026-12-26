<?php

declare(strict_types=1);

namespace App\Services\Almacen;

use App\Core\Database;
use App\Repositories\Almacen\StockLoteRepository;
use App\Repositories\Almacen\StockRepository;
use App\Repositories\Configuracion\AlmacenRepository;
use PDO;

class StockService
{
    private StockRepository $repository;
    private StockLoteRepository $stockLoteRepo;
    private AlmacenRepository $almacenRepo;

    public function __construct(
        ?StockRepository $repository = null,
        ?AlmacenRepository $almacenRepo = null,
        ?PDO $pdo = null,
        ?StockLoteRepository $stockLoteRepo = null
    ) {
        $conn = $pdo ?? Database::getConnection();
        $this->repository = $repository ?? new StockRepository($conn);
        $this->stockLoteRepo = $stockLoteRepo ?? new StockLoteRepository($conn);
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
            $almFiltro = -1;
        }

        // Vista consolidada por ítem cuando el filtro está en "Todos los almacenes" (almacen_id === 0)
        if ($almFiltro === 0) {
            $resCons = $this->repository->paginarConsolidadoPorItem($empresaId, $idsPermitidos, $filtros, $page, $perPage);
            $diasAlerta = StockLoteRepository::DIAS_ALERTA_POR_VENCER;
            $items = [];

            foreach ($resCons['items'] as $row) {
                $stockTotal = (float) $row['stock_total'];
                $valorTotal = (float) $row['valor_total'];
                $costoPromPonderado = $stockTotal > 0 ? round($valorTotal / $stockTotal, 4) : 0.0;
                $stockMin = (float) $row['item_stock_minimo'];
                $stockMax = isset($row['item_stock_maximo']) && $row['item_stock_maximo'] !== null
                    ? (float) $row['item_stock_maximo']
                    : null;
                $tipo = (string) $row['tipo_item'];
                $metaTipo = ItemService::TIPO_ITEM_META[$tipo] ?? ['etiqueta' => $tipo, 'badge' => 'info'];

                if ($stockMin <= 0) {
                    $nivel = 'SIN_UMBRAL';
                    $nivelEtiqueta = $stockTotal <= 0 ? 'Sin stock (sin umbral)' : 'Sin umbral';
                    $nivelBadge = 'secondary';
                } elseif ($stockTotal <= 0) {
                    $nivel = 'AGOTADO';
                    $nivelEtiqueta = 'Agotado';
                    $nivelBadge = 'danger';
                } elseif ($stockTotal <= $stockMin) {
                    $nivel = 'MINIMO';
                    $nivelEtiqueta = 'Stock mínimo';
                    $nivelBadge = 'warning';
                } elseif ($stockMax !== null && $stockMax > 0 && $stockTotal > $stockMax) {
                    $nivel = 'EXCEDENTE';
                    $nivelEtiqueta = 'Sobre máximo';
                    $nivelBadge = 'info';
                } else {
                    $nivel = 'SALUDABLE';
                    $nivelEtiqueta = 'Saludable';
                    $nivelBadge = 'success';
                }

                $pesoUnitKg = isset($row['peso_unitario_kg']) && $row['peso_unitario_kg'] !== null
                    ? (float) $row['peso_unitario_kg']
                    : null;
                $pesoTotalKg = round((float) ($row['peso_total_kg'] ?? 0), 4);

                $desglose = array_map(static function (array $d): array {
                    $pKg = round((float) ($d['peso_total_kg'] ?? 0), 4);
                    return [
                        'almacen_id'           => (int) $d['almacen_id'],
                        'almacen_codigo'       => (string) $d['almacen_codigo'],
                        'almacen_nombre'       => (string) $d['almacen_nombre'],
                        'sucursal_nombre'      => (string) ($d['sucursal_nombre'] ?? ''),
                        'stock_actual'         => (float) $d['stock_actual'],
                        'peso_total_kg'        => $pKg,
                        'toneladas'            => round($pKg / 1000, 4),
                        'costo_promedio'       => (float) ($d['costo_promedio'] ?? 0),
                        'valor_total'          => (float) $d['valor_total'],
                        'ultimo_movimiento_at' => !empty($d['ultimo_movimiento_at']) ? (string) $d['ultimo_movimiento_at'] : null,
                    ];
                }, $row['desglose'] ?? []);

                $unico = count($desglose) === 1 ? $desglose[0] : null;

                $items[] = [
                    'id'                   => (int) $row['item_id'],
                    'almacen_id'           => $unico !== null ? $unico['almacen_id'] : 0,
                    'almacen_codigo'       => $unico !== null ? $unico['almacen_codigo'] : '',
                    'almacen_nombre'       => $unico !== null ? $unico['almacen_nombre'] : '',
                    'sucursal_nombre'      => $unico !== null ? $unico['sucursal_nombre'] : '',
                    'almacenes_count'      => (int) $row['almacenes_count'],
                    'item_id'              => (int) $row['item_id'],
                    'sku'                  => (string) $row['sku'],
                    'item_nombre'          => (string) $row['item_nombre'],
                    'tipo_item'            => $tipo,
                    'tipo_etiqueta'        => $metaTipo['etiqueta'],
                    'controla_lote'        => (bool) ($row['controla_lote'] ?? false),
                    'es_envase_retornable' => (bool) ($row['es_envase_retornable'] ?? false),
                    'unidad_codigo'        => (string) $row['unidad_codigo'],
                    'unidad_abrev'         => (string) $row['unidad_abrev'],
                    'stock_actual'         => $stockTotal,
                    'stock_minimo'         => $stockMin,
                    'costo_promedio'       => $costoPromPonderado,
                    'valor_total'          => $valorTotal,
                    'peso_unitario_kg'     => $pesoUnitKg,
                    'peso_total_kg'        => $pesoTotalKg,
                    'toneladas'            => round($pesoTotalKg / 1000, 4),
                    'ultimo_movimiento_at' => $row['ultimo_movimiento_at'] !== null ? (string) $row['ultimo_movimiento_at'] : null,
                    'nivel'                => $nivel,
                    'nivel_etiqueta'       => $nivelEtiqueta,
                    'nivel_badge'          => $nivelBadge,
                    'desglose'             => $desglose,
                    'lotes'                => [],
                ];
            }

            $resumenLotes = $this->stockLoteRepo->obtenerResumenCaducidad(
                $empresaId,
                $idsPermitidos,
                0,
                $diasAlerta
            );

            return [
                'modo'          => 'consolidado',
                'items'         => $items,
                'meta'          => $resCons['meta'],
                'resumen'       => $resCons['resumen'],
                'resumen_lotes' => $resumenLotes,
            ];
        }

        $res = $this->repository->paginar($empresaId, $idsPermitidos, $filtros, $page, $perPage);
        $pares = array_map(static fn (array $r): array => [
            'almacen_id' => (int) $r['almacen_id'],
            'item_id'    => (int) $r['item_id'],
        ], $res['items']);
        $lotesBatch = $this->stockLoteRepo->listarLotesActivosBatch($empresaId, $pares);
        $diasAlerta = StockLoteRepository::DIAS_ALERTA_POR_VENCER;
        $items = [];

        foreach ($res['items'] as $row) {
            $stockActual = (float) $row['stock_actual'];
            $stockMin = (float) $row['stock_minimo_efectivo'];
            $stockMax = isset($row['stock_maximo_efectivo']) && $row['stock_maximo_efectivo'] !== null
                ? (float) $row['stock_maximo_efectivo']
                : null;
            $tipo = (string) $row['tipo_item'];
            $metaTipo = ItemService::TIPO_ITEM_META[$tipo] ?? ['etiqueta' => $tipo, 'badge' => 'info'];

            if ($stockMin <= 0) {
                $nivel = 'SIN_UMBRAL';
                $nivelEtiqueta = $stockActual <= 0 ? 'Sin stock (sin umbral)' : 'Sin umbral';
                $nivelBadge = 'secondary';
            } elseif ($stockActual <= 0) {
                $nivel = 'AGOTADO';
                $nivelEtiqueta = 'Agotado';
                $nivelBadge = 'danger';
            } elseif ($stockActual <= $stockMin) {
                $nivel = 'MINIMO';
                $nivelEtiqueta = 'Stock mínimo';
                $nivelBadge = 'warning';
            } elseif ($stockMax !== null && $stockMax > 0 && $stockActual > $stockMax) {
                $nivel = 'EXCEDENTE';
                $nivelEtiqueta = 'Sobre máximo';
                $nivelBadge = 'info';
            } else {
                $nivel = 'SALUDABLE';
                $nivelEtiqueta = 'Saludable';
                $nivelBadge = 'success';
            }

            $pesoUnitKg = isset($row['peso_unitario_kg']) && $row['peso_unitario_kg'] !== null
                ? (float) $row['peso_unitario_kg']
                : null;
            $pesoTotalKg = $pesoUnitKg !== null ? round($stockActual * $pesoUnitKg, 4) : 0.0;

            $clavePar = ((int) $row['almacen_id']) . ':' . ((int) $row['item_id']);
            $lotesFormateados = array_map(static function (array $l) use ($diasAlerta): array {
                $dias = $l['dias_restantes'] !== null ? (int) $l['dias_restantes'] : null;
                if ($dias !== null && $dias < 0) {
                    $est = 'VENCIDO';
                    $etq = 'Vencido';
                    $badge = 'danger';
                } elseif ($dias !== null && $dias <= $diasAlerta) {
                    $est = 'POR_VENCER';
                    $etq = $dias === 0 ? 'Vence hoy' : sprintf('Vence en %dd', $dias);
                    $badge = 'warning';
                } else {
                    $est = 'VIGENTE';
                    $etq = $dias === null ? 'Sin fecha' : 'Vigente';
                    $badge = 'success';
                }
                return [
                    'lote_codigo'          => (string) $l['lote_codigo'],
                    'fecha_vencimiento'    => $l['fecha_vencimiento'] !== null ? (string) $l['fecha_vencimiento'] : null,
                    'dias_restantes'       => $dias,
                    'stock_actual'         => (float) $l['stock_actual'],
                    'estado_caducidad'     => $est,
                    'estado_etiqueta'      => $etq,
                    'estado_badge'         => $badge,
                    'ultimo_movimiento_at' => $l['ultimo_movimiento_at'] !== null ? (string) $l['ultimo_movimiento_at'] : null,
                ];
            }, $lotesBatch[$clavePar] ?? []);

            $items[] = [
                'id'                      => (int) $row['id'],
                'almacen_id'              => (int) $row['almacen_id'],
                'almacen_codigo'       => (string) $row['almacen_codigo'],
                'almacen_nombre'       => (string) $row['almacen_nombre'],
                'sucursal_nombre'      => (string) $row['sucursal_nombre'],
                'item_id'                 => (int) $row['item_id'],
                'sku'                     => (string) $row['sku'],
                'item_nombre'             => (string) $row['item_nombre'],
                'tipo_item'               => $tipo,
                'tipo_etiqueta'           => $metaTipo['etiqueta'],
                'controla_lote'           => (bool) ($row['controla_lote'] ?? false),
                'es_envase_retornable'    => (bool) $row['es_envase_retornable'],
                'unidad_codigo'           => (string) $row['unidad_codigo'],
                'unidad_abrev'            => (string) $row['unidad_abrev'],
                'stock_actual'            => $stockActual,
                'stock_minimo'            => $stockMin,
                'costo_promedio'          => (float) $row['costo_promedio'],
                'valor_total'             => (float) $row['valor_total'],
                'peso_unitario_kg'        => $pesoUnitKg,
                'peso_total_kg'           => $pesoTotalKg,
                'toneladas'               => round($pesoTotalKg / 1000, 4),
                'ultimo_movimiento_at'    => $row['ultimo_movimiento_at'] !== null ? (string) $row['ultimo_movimiento_at'] : null,
                'nivel'                   => $nivel,
                'nivel_etiqueta'          => $nivelEtiqueta,
                'nivel_badge'             => $nivelBadge,
                'lotes'                   => $lotesFormateados,
            ];
        }

        $resumenLotes = $this->stockLoteRepo->obtenerResumenCaducidad(
            $empresaId,
            $idsPermitidos,
            $almFiltro > 0 ? $almFiltro : 0,
            $diasAlerta
        );

        return [
            'items'         => $items,
            'meta'          => $res['meta'],
            'resumen'       => $res['resumen'],
            'resumen_lotes' => $resumenLotes,
        ];
    }

    /**
     * Devuelve el stock consolidado por ítem con el desglose exacto por almacén permitido.
     *
     * @param array{q?: string, almacen_id?: int, tipo_item?: string, nivel?: string} $filtros
     * @return array<string, mixed>
     */
    public function listarConsolidado(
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

        $res = $this->repository->paginarConsolidadoPorItem($empresaId, $idsPermitidos, $filtros, $page, $perPage);
        $items = [];

        foreach ($res['items'] as $row) {
            $tipo = (string) $row['tipo_item'];
            $metaTipo = ItemService::TIPO_ITEM_META[$tipo] ?? ['etiqueta' => $tipo, 'badge' => 'info'];
            $stockTotal = (float) $row['stock_total'];
            $stockMin = (float) $row['item_stock_minimo'];

            if ($stockTotal <= 0) {
                $nivel = 'AGOTADO';
                $nivelEtiqueta = 'Agotado';
                $nivelBadge = 'danger';
            } elseif ($stockMin > 0 && $stockTotal <= $stockMin) {
                $nivel = 'MINIMO';
                $nivelEtiqueta = 'Stock mínimo';
                $nivelBadge = 'warning';
            } else {
                $nivel = 'SALUDABLE';
                $nivelEtiqueta = 'Saludable';
                $nivelBadge = 'success';
            }

            $desglose = array_map(static function (array $d): array {
                return [
                    'almacen_id'     => (int) $d['almacen_id'],
                    'almacen_codigo' => (string) $d['almacen_codigo'],
                    'almacen_nombre' => (string) $d['almacen_nombre'],
                    'stock_actual'   => (float) $d['stock_actual'],
                    'valor_total'    => (float) $d['valor_total'],
                ];
            }, $row['desglose'] ?? []);

            $pesoUnitCons = isset($row['peso_unitario_kg']) && $row['peso_unitario_kg'] !== null
                ? (float) $row['peso_unitario_kg']
                : null;
            $pesoTotalCons = round((float) ($row['peso_total_kg'] ?? 0), 4);

            $items[] = [
                'item_id'              => (int) $row['item_id'],
                'sku'                  => (string) $row['sku'],
                'item_nombre'          => (string) $row['item_nombre'],
                'tipo_item'            => $tipo,
                'tipo_etiqueta'        => $metaTipo['etiqueta'],
                'unidad_codigo'        => (string) $row['unidad_codigo'],
                'unidad_abrev'         => (string) $row['unidad_abrev'],
                'stock_total'          => $stockTotal,
                'valor_total'          => (float) $row['valor_total'],
                'peso_unitario_kg'     => $pesoUnitCons,
                'peso_total_kg'        => $pesoTotalCons,
                'toneladas'            => round($pesoTotalCons / 1000, 4),
                'almacenes_count'      => (int) $row['almacenes_count'],
                'ultimo_movimiento_at' => $row['ultimo_movimiento_at'] !== null ? (string) $row['ultimo_movimiento_at'] : null,
                'nivel'                => $nivel,
                'nivel_etiqueta'       => $nivelEtiqueta,
                'nivel_badge'          => $nivelBadge,
                'desglose'             => $desglose,
            ];
        }

        return [
            'items' => $items,
            'meta'  => $res['meta'],
        ];
    }

    /**
     * Lista saldos por lote ordenados por FEFO (separado de alertas de stock mínimo).
     *
     * @param array{q?: string, almacen_id?: int, estado_caducidad?: string, incluir_sin_stock?: bool} $filtros
     * @return array<string, mixed>
     */
    public function listarLotesPaginado(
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

        $diasAlerta = StockLoteRepository::DIAS_ALERTA_POR_VENCER;
        $res = $this->stockLoteRepo->paginarLotes($empresaId, $idsPermitidos, $filtros, $page, $perPage, $diasAlerta);
        $items = [];

        foreach ($res['items'] as $row) {
            $dias = $row['dias_restantes'] !== null ? (int) $row['dias_restantes'] : null;

            if ($dias !== null && $dias < 0) {
                $est = 'VENCIDO';
                $etq = 'Vencido';
                $badge = 'danger';
            } elseif ($dias !== null && $dias <= $diasAlerta) {
                $est = 'POR_VENCER';
                $etq = $dias === 0 ? 'Vence hoy' : sprintf('Vence en %dd', $dias);
                $badge = 'warning';
            } else {
                $est = 'VIGENTE';
                $etq = $dias === null ? 'Sin fecha' : 'Vigente';
                $badge = 'success';
            }

            $items[] = [
                'id'                      => (int) $row['id'],
                'almacen_id'              => (int) $row['almacen_id'],
                'almacen_codigo'       => (string) $row['almacen_codigo'],
                'almacen_nombre'       => (string) $row['almacen_nombre'],
                'sucursal_nombre'      => (string) $row['sucursal_nombre'],
                'item_id'                 => (int) $row['item_id'],
                'sku'                     => (string) $row['sku'],
                'item_nombre'             => (string) $row['item_nombre'],
                'unidad_abrev'            => (string) $row['unidad_abrev'],
                'lote_codigo'             => (string) $row['lote_codigo'],
                'fecha_vencimiento'       => $row['fecha_vencimiento'] !== null ? (string) $row['fecha_vencimiento'] : null,
                'dias_restantes'          => $dias,
                'stock_actual'            => (float) $row['stock_actual'],
                'estado_caducidad'        => $est,
                'estado_etiqueta'         => $etq,
                'estado_badge'            => $badge,
                'ultimo_movimiento_at'    => $row['ultimo_movimiento_at'] !== null ? (string) $row['ultimo_movimiento_at'] : null,
            ];
        }

        return [
            'items'       => $items,
            'meta'        => $res['meta'],
            'resumen'     => $res['resumen'],
            'dias_alerta' => $diasAlerta,
        ];
    }

    /**
     * Devuelve los lotes activos (FEFO) de un ítem en un almacén autorizado para sugerencia en Kardex.
     *
     * @return array{ok: bool, message: string, data: array<string, mixed>}
     */
    public function listarLotesParaItem(int $empresaId, int $usuarioId, int $almacenId, int $itemId): array
    {
        $permitidos = $this->obtenerAlmacenesPermitidos($usuarioId, $empresaId);
        $idsPermitidos = array_map(static fn (array $a): int => (int) $a['id'], $permitidos);
        if (!in_array($almacenId, $idsPermitidos, true)) {
            return ['ok' => false, 'message' => 'No tienes acceso al almacén seleccionado.', 'data' => []];
        }

        $lotes = $this->stockLoteRepo->listarLotesActivosParaItem($empresaId, $almacenId, $itemId);
        $items = array_map(static function (array $l): array {
            $dias = $l['dias_restantes'] !== null ? (int) $l['dias_restantes'] : null;
            return [
                'lote_codigo'       => (string) $l['lote_codigo'],
                'fecha_vencimiento' => $l['fecha_vencimiento'] !== null ? (string) $l['fecha_vencimiento'] : null,
                'stock_actual'      => (float) $l['stock_actual'],
                'dias_restantes'    => $dias,
                'vencido'           => $dias !== null && $dias < 0,
            ];
        }, $lotes);

        return [
            'ok'      => true,
            'message' => 'Lotes activos obtenidos (orden FEFO).',
            'data'    => ['lotes' => $items],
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
