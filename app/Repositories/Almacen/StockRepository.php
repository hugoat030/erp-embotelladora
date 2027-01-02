<?php

declare(strict_types=1);

namespace App\Repositories\Almacen;

use App\Repositories\BaseRepository;
use PDO;

class StockRepository extends BaseRepository
{
    /**
     * Lista saldos de stock paginados por almacén e ítem (respetando alcance físico de almacenes permitidos).
     *
     * @param array<int, int> $almacenesPermitidosIds
     * @param array{q?: string, almacen_id?: int, tipo_item?: string, nivel?: string} $filtros
     * @return array{
     *     items: array<int, array<string, mixed>>,
     *     meta: array{page: int, per_page: int, total: int, last_page: int},
     *     resumen: array{registros: int, con_stock: int, alerta_minimo: int, agotados: int, valor_total: float}
     * }
     */
    public function paginar(
        int $empresaId,
        array $almacenesPermitidosIds,
        array $filtros,
        int $page,
        int $perPage
    ): array {
        $pag = $this->normalizarPaginacion($page, $perPage);

        if (empty($almacenesPermitidosIds)) {
            return [
                'items'   => [],
                'meta'    => $this->construirMetaPaginacion(1, $pag['per_page'], 0),
                'resumen' => ['registros' => 0, 'con_stock' => 0, 'alerta_minimo' => 0, 'agotados' => 0, 'valor_total' => 0.0, 'peso_total_kg' => 0.0, 'toneladas_total' => 0.0],
            ];
        }

        [$whereSql, $params] = $this->construirWhere($empresaId, $almacenesPermitidosIds, $filtros);

        $stmtTotal = $this->pdo->prepare(
            "SELECT COUNT(*)
             FROM stock_almacen sa
             INNER JOIN items i ON i.id = sa.item_id
             INNER JOIN almacenes a ON a.id = sa.almacen_id
             INNER JOIN sucursales s ON s.id = a.sucursal_id
             WHERE {$whereSql}"
        );
        $stmtTotal->execute($params);
        $total = (int) $stmtTotal->fetchColumn();

        $meta = $this->construirMetaPaginacion($pag['page'], $pag['per_page'], $total);
        $offset = ($meta['page'] - 1) * $meta['per_page'];

        $sql = "SELECT
                    sa.id,
                    sa.almacen_id,
                    sa.item_id,
                    sa.stock_actual,
                    sa.stock_reservado,
                    COALESCE(sa.stock_minimo_almacen, i.stock_minimo) AS stock_minimo_efectivo,
                    i.stock_maximo AS stock_maximo_efectivo,
                    sa.costo_promedio,
                    sa.valor_total,
                    sa.ultimo_movimiento_at,
                    i.sku,
                    i.nombre AS item_nombre,
                    i.tipo_item,
                    i.controla_lote,
                    i.es_envase_retornable,
                    i.peso_unitario_kg,
                    u.codigo AS unidad_codigo,
                    u.abreviatura AS unidad_abrev,
                    a.codigo AS almacen_codigo,
                    a.nombre AS almacen_nombre,
                    s.nombre AS sucursal_nombre
                FROM stock_almacen sa
                INNER JOIN items i ON i.id = sa.item_id
                INNER JOIN unidades_medida u ON u.id = i.unidad_base_id
                INNER JOIN almacenes a ON a.id = sa.almacen_id
                INNER JOIN sucursales s ON s.id = a.sucursal_id
                WHERE {$whereSql}
                ORDER BY
                    CASE
                        WHEN COALESCE(sa.stock_minimo_almacen, i.stock_minimo) > 0
                             AND sa.stock_actual <= 0 THEN 0
                        WHEN COALESCE(sa.stock_minimo_almacen, i.stock_minimo) > 0
                             AND sa.stock_actual <= COALESCE(sa.stock_minimo_almacen, i.stock_minimo) THEN 1
                        ELSE 2
                    END ASC,
                    a.codigo ASC,
                    i.sku ASC
                LIMIT :limit OFFSET :offset";

        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue(':' . $k, $v);
        }
        $stmt->bindValue(':limit', $meta['per_page'], PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Resumen global sobre los almacenes permitidos (respetando filtro de almacén si aplica)
        [$almIn, $almParams] = $this->construirInAlmacenes($almacenesPermitidosIds, 'res_alm_');
        $resWhere = "sa.empresa_id = :res_emp AND i.deleted_at IS NULL AND a.deleted_at IS NULL AND sa.almacen_id IN ({$almIn})";
        $resParams = array_merge(['res_emp' => $empresaId], $almParams);

        $almFiltro = (int) ($filtros['almacen_id'] ?? 0);
        if ($almFiltro > 0 && in_array($almFiltro, $almacenesPermitidosIds, true)) {
            $resWhere .= ' AND sa.almacen_id = :res_alm_filtro';
            $resParams['res_alm_filtro'] = $almFiltro;
        }

        $stmtRes = $this->pdo->prepare(
            "SELECT
                COUNT(*) AS registros,
                SUM(CASE WHEN sa.stock_actual > 0 THEN 1 ELSE 0 END) AS con_stock,
                SUM(CASE WHEN sa.stock_actual > 0 AND COALESCE(sa.stock_minimo_almacen, i.stock_minimo) > 0 AND sa.stock_actual <= COALESCE(sa.stock_minimo_almacen, i.stock_minimo) THEN 1 ELSE 0 END) AS alerta_minimo,
                SUM(CASE WHEN sa.stock_actual <= 0 AND COALESCE(sa.stock_minimo_almacen, i.stock_minimo) > 0 THEN 1 ELSE 0 END) AS agotados,
                COALESCE(SUM(sa.valor_total), 0) AS valor_total,
                COALESCE(SUM(CASE WHEN i.peso_unitario_kg IS NOT NULL THEN sa.stock_actual * i.peso_unitario_kg ELSE 0 END), 0) AS peso_total_kg
             FROM stock_almacen sa
             INNER JOIN items i ON i.id = sa.item_id
             INNER JOIN almacenes a ON a.id = sa.almacen_id
             WHERE {$resWhere}"
        );
        $stmtRes->execute($resParams);
        $r = $stmtRes->fetch(PDO::FETCH_ASSOC) ?: [];

        $pesoTotalKg = round((float) ($r['peso_total_kg'] ?? 0), 4);

        return [
            'items'   => $items,
            'meta'    => $meta,
            'resumen' => [
                'registros'       => (int) ($r['registros'] ?? 0),
                'con_stock'       => (int) ($r['con_stock'] ?? 0),
                'alerta_minimo'   => (int) ($r['alerta_minimo'] ?? 0),
                'agotados'        => (int) ($r['agotados'] ?? 0),
                'valor_total'     => (float) ($r['valor_total'] ?? 0),
                'peso_total_kg'   => $pesoTotalKg,
                'toneladas_total' => round($pesoTotalKg / 1000, 4),
            ],
        ];
    }

    /**
     * Lista ítems consolidados con saldo total y desglose por almacén permitido (sin N+1).
     *
     * @param array<int, int> $almacenesPermitidosIds
     * @param array{q?: string, almacen_id?: int, tipo_item?: string, nivel?: string} $filtros
     * @return array{
     *     items: array<int, array<string, mixed>>,
     *     meta: array{page: int, per_page: int, total: int, last_page: int}
     * }
     */
    public function paginarConsolidadoPorItem(
        int $empresaId,
        array $almacenesPermitidosIds,
        array $filtros,
        int $page,
        int $perPage
    ): array {
        $pag = $this->normalizarPaginacion($page, $perPage);

        if (empty($almacenesPermitidosIds)) {
            return [
                'items'   => [],
                'meta'    => $this->construirMetaPaginacion(1, $pag['per_page'], 0),
                'resumen' => [
                    'registros'       => 0,
                    'con_stock'       => 0,
                    'alerta_minimo'   => 0,
                    'agotados'        => 0,
                    'valor_total'     => 0.0,
                    'peso_total_kg'   => 0.0,
                    'toneladas_total' => 0.0,
                ],
            ];
        }

        // Separar filtro 'nivel' para evaluarlo sobre el stock TOTAL consolidado por ítem (evita falsas alertas)
        $nivelFiltro = strtoupper(trim((string) ($filtros['nivel'] ?? '')));
        $filtrosBase = $filtros;
        if (in_array($nivelFiltro, ['AGOTADO', 'MINIMO', 'ALERTA', 'SALUDABLE', 'SIN_UMBRAL'], true)) {
            $filtrosBase['nivel'] = '';
        }

        [$whereSql, $params] = $this->construirWhere($empresaId, $almacenesPermitidosIds, $filtrosBase);

        $havingSql = match ($nivelFiltro) {
            'AGOTADO'    => 'HAVING i.stock_minimo > 0 AND SUM(sa.stock_actual) <= 0',
            'MINIMO'     => 'HAVING SUM(sa.stock_actual) > 0 AND i.stock_minimo > 0 AND SUM(sa.stock_actual) <= i.stock_minimo',
            'ALERTA'     => 'HAVING i.stock_minimo > 0 AND SUM(sa.stock_actual) <= i.stock_minimo',
            'SALUDABLE'  => 'HAVING SUM(sa.stock_actual) > 0 AND i.stock_minimo > 0 AND SUM(sa.stock_actual) > i.stock_minimo',
            'SIN_UMBRAL' => 'HAVING i.stock_minimo <= 0',
            default      => '',
        };

        $baseGroupSql = "SELECT
                            i.id AS item_id,
                            i.sku,
                            i.nombre AS item_nombre,
                            i.tipo_item,
                            i.stock_minimo AS item_stock_minimo,
                            i.stock_maximo AS item_stock_maximo,
                            i.controla_lote,
                            i.es_envase_retornable,
                            i.peso_unitario_kg,
                            u.codigo AS unidad_codigo,
                            u.abreviatura AS unidad_abrev,
                            SUM(sa.stock_actual) AS stock_total,
                            SUM(sa.valor_total) AS valor_total,
                            COALESCE(SUM(CASE WHEN i.peso_unitario_kg IS NOT NULL THEN sa.stock_actual * i.peso_unitario_kg ELSE 0 END), 0) AS peso_total_kg,
                            COUNT(DISTINCT sa.almacen_id) AS almacenes_count,
                            MAX(sa.ultimo_movimiento_at) AS ultimo_movimiento_at
                        FROM stock_almacen sa
                        INNER JOIN items i ON i.id = sa.item_id
                        INNER JOIN unidades_medida u ON u.id = i.unidad_base_id
                        INNER JOIN almacenes a ON a.id = sa.almacen_id
                        INNER JOIN sucursales s ON s.id = a.sucursal_id
                        WHERE {$whereSql}
                        GROUP BY i.id, i.sku, i.nombre, i.tipo_item, i.stock_minimo, i.stock_maximo, i.controla_lote, i.es_envase_retornable, i.peso_unitario_kg, u.codigo, u.abreviatura
                        {$havingSql}";

        $stmtTotal = $this->pdo->prepare("SELECT COUNT(*) FROM ({$baseGroupSql}) AS cons_cnt");
        $stmtTotal->execute($params);
        $total = (int) $stmtTotal->fetchColumn();

        $meta = $this->construirMetaPaginacion($pag['page'], $pag['per_page'], $total);
        $offset = ($meta['page'] - 1) * $meta['per_page'];

        $sql = "SELECT *
                FROM ({$baseGroupSql}) AS cons_ord
                ORDER BY
                    CASE
                        WHEN item_stock_minimo > 0 AND stock_total <= 0 THEN 0
                        WHEN item_stock_minimo > 0 AND stock_total <= item_stock_minimo THEN 1
                        ELSE 2
                    END ASC,
                    sku ASC
                LIMIT :limit OFFSET :offset";

        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue(':' . $k, $v);
        }
        $stmt->bindValue(':limit', $meta['per_page'], PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // KPIs consolidados por ítem único (consistentes con los almacenes permitidos y filtros activos)
        $stmtRes = $this->pdo->prepare(
            "SELECT
                COUNT(*) AS items_unicos,
                COALESCE(SUM(almacenes_count), 0) AS registros_ubicaciones,
                SUM(CASE WHEN stock_total > 0 THEN 1 ELSE 0 END) AS con_stock,
                SUM(CASE WHEN stock_total > 0 AND item_stock_minimo > 0 AND stock_total <= item_stock_minimo THEN 1 ELSE 0 END) AS alerta_minimo,
                SUM(CASE WHEN stock_total <= 0 AND item_stock_minimo > 0 THEN 1 ELSE 0 END) AS agotados,
                COALESCE(SUM(valor_total), 0) AS valor_total,
                COALESCE(SUM(peso_total_kg), 0) AS peso_total_kg
             FROM ({$baseGroupSql}) AS cons_res"
        );
        $stmtRes->execute($params);
        $r = $stmtRes->fetch(PDO::FETCH_ASSOC) ?: [];
        $pesoTotalKg = round((float) ($r['peso_total_kg'] ?? 0), 4);

        $resumen = [
            'registros'       => (int) ($r['registros_ubicaciones'] ?? 0),
            'items_unicos'    => (int) ($r['items_unicos'] ?? 0),
            'con_stock'       => (int) ($r['con_stock'] ?? 0),
            'alerta_minimo'   => (int) ($r['alerta_minimo'] ?? 0),
            'agotados'        => (int) ($r['agotados'] ?? 0),
            'valor_total'     => (float) ($r['valor_total'] ?? 0),
            'peso_total_kg'   => $pesoTotalKg,
            'toneladas_total' => round($pesoTotalKg / 1000, 4),
        ];

        if (empty($items)) {
            return ['items' => [], 'meta' => $meta, 'resumen' => $resumen];
        }

        // Batch query para desglose exacto por almacén (evita N+1)
        $itemIds = array_map(static fn (array $rItem): int => (int) $rItem['item_id'], $items);
        [$itemInSql, $itemParams] = $this->construirInAlmacenes($itemIds, 'ci_');
        [$almInSql, $almParams] = $this->construirInAlmacenes($almacenesPermitidosIds, 'ca_');

        $desgloseWhere = [
            'sa.empresa_id = :d_emp',
            'a.deleted_at IS NULL',
            "sa.item_id IN ({$itemInSql})",
            "sa.almacen_id IN ({$almInSql})",
        ];
        $desgloseParams = array_merge(['d_emp' => $empresaId], $itemParams, $almParams);

        $almFiltro = (int) ($filtros['almacen_id'] ?? 0);
        if ($almFiltro > 0) {
            $desgloseWhere[] = 'sa.almacen_id = :d_alm_f';
            $desgloseParams['d_alm_f'] = $almFiltro;
        }

        $sqlDesg = sprintf(
            'SELECT
                sa.item_id,
                sa.almacen_id,
                a.codigo AS almacen_codigo,
                a.nombre AS almacen_nombre,
                s.nombre AS sucursal_nombre,
                sa.stock_actual,
                sa.costo_promedio,
                sa.valor_total,
                sa.ultimo_movimiento_at,
                COALESCE(CASE WHEN i.peso_unitario_kg IS NOT NULL THEN sa.stock_actual * i.peso_unitario_kg ELSE 0 END, 0) AS peso_total_kg
             FROM stock_almacen sa
             INNER JOIN items i ON i.id = sa.item_id
             INNER JOIN almacenes a ON a.id = sa.almacen_id
             INNER JOIN sucursales s ON s.id = a.sucursal_id
             WHERE %s
             ORDER BY a.codigo ASC',
            implode(' AND ', $desgloseWhere)
        );

        $stmtDesg = $this->pdo->prepare($sqlDesg);
        $stmtDesg->execute($desgloseParams);

        $desglosePorItem = [];
        foreach ($stmtDesg->fetchAll(PDO::FETCH_ASSOC) as $d) {
            $desglosePorItem[(int) $d['item_id']][] = $d;
        }

        foreach ($items as &$it) {
            $it['desglose'] = $desglosePorItem[(int) $it['item_id']] ?? [];
        }
        unset($it);

        return [
            'items'   => $items,
            'meta'    => $meta,
            'resumen' => $resumen,
        ];
    }

    /**
     * Lista completa sin paginación (acotada a 5000 filas) para reportes PDF/Excel.
     *
     * @param array<int, int> $almacenesPermitidosIds
     * @param array{q?: string, almacen_id?: int, tipo_item?: string, nivel?: string} $filtros
     * @return array<int, array<string, mixed>>
     */
    public function listarParaReporte(
        int $empresaId,
        array $almacenesPermitidosIds,
        array $filtros = [],
        int $limit = 5000
    ): array {
        if (empty($almacenesPermitidosIds)) {
            return [];
        }

        [$whereSql, $params] = $this->construirWhere($empresaId, $almacenesPermitidosIds, $filtros);

        $sql = "SELECT
                    sa.almacen_id,
                    sa.item_id,
                    sa.stock_actual,
                    COALESCE(sa.stock_minimo_almacen, i.stock_minimo) AS stock_minimo_efectivo,
                    sa.costo_promedio,
                    sa.valor_total,
                    sa.ultimo_movimiento_at,
                    i.sku,
                    i.nombre AS item_nombre,
                    i.tipo_item,
                    i.peso_unitario_kg,
                    u.abreviatura AS unidad_abrev,
                    a.codigo AS almacen_codigo,
                    a.nombre AS almacen_nombre,
                    s.nombre AS sucursal_nombre
                FROM stock_almacen sa
                INNER JOIN items i ON i.id = sa.item_id
                INNER JOIN unidades_medida u ON u.id = i.unidad_base_id
                INNER JOIN almacenes a ON a.id = sa.almacen_id
                INNER JOIN sucursales s ON s.id = a.sucursal_id
                WHERE {$whereSql}
                ORDER BY a.codigo ASC, i.sku ASC
                LIMIT :limit";

        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue(':' . $k, $v);
        }
        $stmt->bindValue(':limit', max(1, min(5000, $limit)), PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Consulta de solo lectura para la hoja de Toma Física de Inventario.
     * Si se elige un almacén específico y `incluir_cero = true`, incluye también los ítems
     * activos con `controla_stock = 1` aunque aún no tengan fila en `stock_almacen`.
     *
     * @param array<int, int> $almacenesPermitidosIds
     * @param array{almacen_id?: int, tipo_item?: string, categoria_id?: int, incluir_cero?: bool} $filtros
     * @return array<int, array<string, mixed>>
     */
    public function listarParaTomaFisica(
        int $empresaId,
        array $almacenesPermitidosIds,
        array $filtros = [],
        int $limit = 5000
    ): array {
        if (empty($almacenesPermitidosIds)) {
            return [];
        }

        $almFiltro = (int) ($filtros['almacen_id'] ?? 0);
        if ($almFiltro > 0 && !in_array($almFiltro, $almacenesPermitidosIds, true)) {
            return [];
        }

        $tipo = strtoupper(trim((string) ($filtros['tipo_item'] ?? '')));
        $categoriaId = (int) ($filtros['categoria_id'] ?? 0);
        $incluirCero = !empty($filtros['incluir_cero']);

        $params = ['empresa_id' => $empresaId];

        if ($almFiltro > 0 && $incluirCero) {
            $where = [
                'i.empresa_id = :empresa_id',
                'i.deleted_at IS NULL',
                "i.estado = 'ACTIVO'",
                'i.controla_stock = 1',
            ];
            $params['emp_sa'] = $empresaId;
            $params['alm_id'] = $almFiltro;
            $params['alm_info_id'] = $almFiltro;
            $params['emp_alm'] = $empresaId;

            if ($tipo !== '') {
                $where[] = 'i.tipo_item = :tipo_item';
                $params['tipo_item'] = $tipo;
            }
            if ($categoriaId > 0) {
                $where[] = 'i.categoria_id = :categoria_id';
                $params['categoria_id'] = $categoriaId;
            }

            $whereSql = implode(' AND ', $where);
            $sql = "SELECT
                        a.id AS almacen_id,
                        a.codigo AS almacen_codigo,
                        a.nombre AS almacen_nombre,
                        s.nombre AS sucursal_nombre,
                        i.id AS item_id,
                        i.sku,
                        i.nombre AS item_nombre,
                        i.tipo_item,
                        i.categoria_id,
                        COALESCE(c.nombre, '') AS categoria_nombre,
                        u.abreviatura AS unidad_abrev,
                        u.nombre AS unidad_nombre,
                        COALESCE(sa.stock_actual, 0.0000) AS stock_actual
                    FROM items i
                    INNER JOIN unidades_medida u ON u.id = i.unidad_base_id
                    LEFT JOIN item_categorias c ON c.id = i.categoria_id AND c.deleted_at IS NULL
                    INNER JOIN almacenes a ON a.id = :alm_info_id AND a.empresa_id = :emp_alm AND a.deleted_at IS NULL
                    INNER JOIN sucursales s ON s.id = a.sucursal_id
                    LEFT JOIN stock_almacen sa
                        ON sa.empresa_id = :emp_sa
                        AND sa.almacen_id = :alm_id
                        AND sa.item_id = i.id
                    WHERE {$whereSql}
                    ORDER BY i.nombre ASC, i.sku ASC
                    LIMIT :limit";
        } else {
            [$inSql, $inParams] = $this->construirInAlmacenes($almacenesPermitidosIds, 'tf_alm_');
            $where = [
                'sa.empresa_id = :empresa_id',
                'i.deleted_at IS NULL',
                'a.deleted_at IS NULL',
                "sa.almacen_id IN ({$inSql})",
            ];
            $params = array_merge($params, $inParams);

            if ($almFiltro > 0) {
                $where[] = 'sa.almacen_id = :alm_id';
                $params['alm_id'] = $almFiltro;
            }
            if ($tipo !== '') {
                $where[] = 'i.tipo_item = :tipo_item';
                $params['tipo_item'] = $tipo;
            }
            if ($categoriaId > 0) {
                $where[] = 'i.categoria_id = :categoria_id';
                $params['categoria_id'] = $categoriaId;
            }
            if (!$incluirCero) {
                $where[] = 'sa.stock_actual <> 0';
            }

            $whereSql = implode(' AND ', $where);
            $sql = "SELECT
                        a.id AS almacen_id,
                        a.codigo AS almacen_codigo,
                        a.nombre AS almacen_nombre,
                        s.nombre AS sucursal_nombre,
                        i.id AS item_id,
                        i.sku,
                        i.nombre AS item_nombre,
                        i.tipo_item,
                        i.categoria_id,
                        COALESCE(c.nombre, '') AS categoria_nombre,
                        u.abreviatura AS unidad_abrev,
                        u.nombre AS unidad_nombre,
                        sa.stock_actual
                    FROM stock_almacen sa
                    INNER JOIN items i ON i.id = sa.item_id
                    INNER JOIN unidades_medida u ON u.id = i.unidad_base_id
                    LEFT JOIN item_categorias c ON c.id = i.categoria_id AND c.deleted_at IS NULL
                    INNER JOIN almacenes a ON a.id = sa.almacen_id
                    INNER JOIN sucursales s ON s.id = a.sucursal_id
                    WHERE {$whereSql}
                    ORDER BY i.nombre ASC, a.codigo ASC, i.sku ASC
                    LIMIT :limit";
        }

        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue(':' . $k, $v);
        }
        $stmt->bindValue(':limit', max(1, min(5000, $limit)), PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Obtiene el saldo actual puntual de un ítem en un almacén (para vista rápida en Kardex).
     *
     * @return array{stock_actual: float, costo_promedio: float}|null
     */
    public function obtenerSaldoActual(int $empresaId, int $almacenId, int $itemId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT stock_actual, costo_promedio
             FROM stock_almacen
             WHERE empresa_id = :empresa_id AND almacen_id = :almacen_id AND item_id = :item_id
             LIMIT 1'
        );
        $stmt->execute([
            'empresa_id' => $empresaId,
            'almacen_id' => $almacenId,
            'item_id'    => $itemId,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            return null;
        }
        return [
            'stock_actual'   => (float) $row['stock_actual'],
            'costo_promedio' => (float) $row['costo_promedio'],
        ];
    }

    /**
     * Obtiene un mapa [item_id => [almacen_id => stock_actual]] en una sola consulta (sin N+1).
     *
     * @param array<int, int> $itemIds
     * @param array<int, int> $almacenIds
     * @return array<int, array<int, float>>
     */
    public function obtenerMapaStockPorAlmacenes(int $empresaId, array $itemIds, array $almacenIds): array
    {
        $itemIds = array_values(array_unique(array_filter(array_map('intval', $itemIds), static fn (int $v): bool => $v > 0)));
        $almacenIds = array_values(array_unique(array_filter(array_map('intval', $almacenIds), static fn (int $v): bool => $v > 0)));

        if (empty($itemIds) || empty($almacenIds)) {
            return [];
        }

        [$itemIn, $itemParams] = $this->construirInAlmacenes($itemIds, 'stk_i_');
        [$almIn, $almParams] = $this->construirInAlmacenes($almacenIds, 'stk_a_');

        $sql = "SELECT item_id, almacen_id, stock_actual
                FROM stock_almacen
                WHERE empresa_id = :empresa_id
                  AND item_id IN ({$itemIn})
                  AND almacen_id IN ({$almIn})";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(array_merge(['empresa_id' => $empresaId], $itemParams, $almParams));

        $mapa = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $mapa[(int) $row['item_id']][(int) $row['almacen_id']] = (float) $row['stock_actual'];
        }

        return $mapa;
    }

    /**
     * Asegura existencia de fila en `stock_almacen` y la bloquea con `SELECT ... FOR UPDATE` (ACID).
     * DEBE ejecutarse dentro de una transacción activa.
     *
     * @return array{id: int, stock_actual: float, costo_promedio: float}
     */
    public function bloquearOInicializarSaldo(
        int $empresaId,
        int $sucursalId,
        int $almacenId,
        int $itemId,
        int $actorId
    ): array {
        $stmtIns = $this->pdo->prepare(
            'INSERT IGNORE INTO stock_almacen (
                empresa_id, sucursal_id, almacen_id, item_id, stock_actual, stock_reservado,
                costo_promedio, valor_total, updated_by
            ) VALUES (
                :empresa_id, :sucursal_id, :almacen_id, :item_id, 0.0000, 0.0000,
                0.0000, 0.00, :updated_by
            )'
        );
        $stmtIns->execute([
            'empresa_id'  => $empresaId,
            'sucursal_id' => $sucursalId,
            'almacen_id'  => $almacenId,
            'item_id'     => $itemId,
            'updated_by'  => $actorId,
        ]);

        $stmtLock = $this->pdo->prepare(
            'SELECT id, stock_actual, costo_promedio
             FROM stock_almacen
             WHERE empresa_id = :empresa_id
               AND almacen_id = :almacen_id
               AND item_id = :item_id
             FOR UPDATE'
        );
        $stmtLock->execute([
            'empresa_id' => $empresaId,
            'almacen_id' => $almacenId,
            'item_id'    => $itemId,
        ]);

        $row = $stmtLock->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            throw new \RuntimeException('No se pudo bloquear el saldo de stock en almacén.');
        }

        return [
            'id'             => (int) $row['id'],
            'stock_actual'   => (float) $row['stock_actual'],
            'costo_promedio' => (float) $row['costo_promedio'],
        ];
    }

    public function actualizarSaldoBloqueado(
        int $stockId,
        float $nuevoStock,
        float $nuevoCostoPromedio,
        string $fechaMovimiento,
        int $actorId
    ): void {
        $valorTotal = round($nuevoStock * $nuevoCostoPromedio, 2);

        $stmt = $this->pdo->prepare(
            'UPDATE stock_almacen
             SET stock_actual = :stock_actual,
                 costo_promedio = :costo_promedio,
                 valor_total = :valor_total,
                 ultimo_movimiento_at = :fecha,
                 updated_by = :updated_by
             WHERE id = :id'
        );
        $stmt->execute([
            'stock_actual'   => number_format($nuevoStock, 4, '.', ''),
            'costo_promedio' => number_format($nuevoCostoPromedio, 4, '.', ''),
            'valor_total'    => number_format($valorTotal, 2, '.', ''),
            'fecha'          => $fechaMovimiento,
            'updated_by'     => $actorId,
            'id'             => $stockId,
        ]);
    }

    /**
     * @param array<int, int> $almacenesPermitidosIds
     * @param array<string, mixed> $filtros
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function construirWhere(int $empresaId, array $almacenesPermitidosIds, array $filtros): array
    {
        [$inSql, $inParams] = $this->construirInAlmacenes($almacenesPermitidosIds, 'alm_p_');
        $where = [
            'sa.empresa_id = :empresa_id',
            'i.deleted_at IS NULL',
            'a.deleted_at IS NULL',
            "sa.almacen_id IN ({$inSql})",
        ];
        $params = array_merge(['empresa_id' => $empresaId], $inParams);

        $q = trim((string) ($filtros['q'] ?? ''));
        if ($q !== '') {
            $where[] = '(i.sku LIKE :q_sku OR i.nombre LIKE :q_nom OR a.nombre LIKE :q_alm OR a.codigo LIKE :q_acod OR EXISTS (
                SELECT 1 FROM stock_lotes slq
                WHERE slq.empresa_id = sa.empresa_id
                  AND slq.almacen_id = sa.almacen_id
                  AND slq.item_id = sa.item_id
                  AND slq.stock_actual > 0
                  AND slq.lote_codigo LIKE :q_lot
            ))';
            $like = '%' . $q . '%';
            $params['q_sku'] = $like;
            $params['q_nom'] = $like;
            $params['q_alm'] = $like;
            $params['q_acod'] = $like;
            $params['q_lot'] = $like;
        }

        $almId = (int) ($filtros['almacen_id'] ?? 0);
        if ($almId > 0) {
            $where[] = 'sa.almacen_id = :almacen_id';
            $params['almacen_id'] = $almId;
        }

        $tipo = strtoupper(trim((string) ($filtros['tipo_item'] ?? '')));
        if ($tipo !== '') {
            $where[] = 'i.tipo_item = :tipo_item';
            $params['tipo_item'] = $tipo;
        }

        $nivel = strtoupper(trim((string) ($filtros['nivel'] ?? '')));
        if ($nivel === 'AGOTADO') {
            $where[] = 'COALESCE(sa.stock_minimo_almacen, i.stock_minimo) > 0 AND sa.stock_actual <= 0';
        } elseif ($nivel === 'MINIMO') {
            $where[] = 'sa.stock_actual > 0 AND COALESCE(sa.stock_minimo_almacen, i.stock_minimo) > 0 AND sa.stock_actual <= COALESCE(sa.stock_minimo_almacen, i.stock_minimo)';
        } elseif ($nivel === 'ALERTA') {
            $where[] = 'COALESCE(sa.stock_minimo_almacen, i.stock_minimo) > 0 AND sa.stock_actual <= COALESCE(sa.stock_minimo_almacen, i.stock_minimo)';
        } elseif ($nivel === 'SALUDABLE') {
            $where[] = 'sa.stock_actual > 0 AND COALESCE(sa.stock_minimo_almacen, i.stock_minimo) > 0 AND sa.stock_actual > COALESCE(sa.stock_minimo_almacen, i.stock_minimo)';
        } elseif ($nivel === 'SIN_UMBRAL') {
            $where[] = 'COALESCE(sa.stock_minimo_almacen, i.stock_minimo) <= 0';
        } elseif ($nivel === 'CON_LOTES') {
            $where[] = 'EXISTS (SELECT 1 FROM stock_lotes slf WHERE slf.empresa_id = sa.empresa_id AND slf.almacen_id = sa.almacen_id AND slf.item_id = sa.item_id AND slf.stock_actual > 0)';
        } elseif ($nivel === 'LOTE_VENCIDO') {
            $where[] = 'EXISTS (SELECT 1 FROM stock_lotes slf WHERE slf.empresa_id = sa.empresa_id AND slf.almacen_id = sa.almacen_id AND slf.item_id = sa.item_id AND slf.stock_actual > 0 AND slf.fecha_vencimiento IS NOT NULL AND slf.fecha_vencimiento < :niv_hoy)';
            $params['niv_hoy'] = date('Y-m-d');
        } elseif ($nivel === 'LOTE_POR_VENCER') {
            $where[] = 'EXISTS (SELECT 1 FROM stock_lotes slf WHERE slf.empresa_id = sa.empresa_id AND slf.almacen_id = sa.almacen_id AND slf.item_id = sa.item_id AND slf.stock_actual > 0 AND slf.fecha_vencimiento IS NOT NULL AND slf.fecha_vencimiento >= :niv_hoy AND slf.fecha_vencimiento <= :niv_lim)';
            $params['niv_hoy'] = date('Y-m-d');
            $params['niv_lim'] = date('Y-m-d', strtotime('+' . StockLoteRepository::DIAS_ALERTA_POR_VENCER . ' days'));
        } elseif ($nivel === 'LOTE_ALERTA') {
            $where[] = 'EXISTS (SELECT 1 FROM stock_lotes slf WHERE slf.empresa_id = sa.empresa_id AND slf.almacen_id = sa.almacen_id AND slf.item_id = sa.item_id AND slf.stock_actual > 0 AND slf.fecha_vencimiento IS NOT NULL AND slf.fecha_vencimiento <= :niv_lim)';
            $params['niv_lim'] = date('Y-m-d', strtotime('+' . StockLoteRepository::DIAS_ALERTA_POR_VENCER . ' days'));
        } elseif ($nivel === 'LOTE_VIGENTE') {
            $where[] = 'EXISTS (SELECT 1 FROM stock_lotes slf WHERE slf.empresa_id = sa.empresa_id AND slf.almacen_id = sa.almacen_id AND slf.item_id = sa.item_id AND slf.stock_actual > 0 AND (slf.fecha_vencimiento IS NULL OR slf.fecha_vencimiento > :niv_lim))';
            $params['niv_lim'] = date('Y-m-d', strtotime('+' . StockLoteRepository::DIAS_ALERTA_POR_VENCER . ' days'));
        }

        return [implode(' AND ', $where), $params];
    }

    /**
     * @param array<int, int> $ids
     * @return array{0: string, 1: array<string, int>}
     */
    private function construirInAlmacenes(array $ids, string $prefix): array
    {
        $phs = [];
        $params = [];
        foreach (array_values($ids) as $idx => $id) {
            $k = $prefix . $idx;
            $phs[] = ':' . $k;
            $params[$k] = (int) $id;
        }
        return [implode(', ', $phs), $params];
    }
}
