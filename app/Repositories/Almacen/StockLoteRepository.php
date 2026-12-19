<?php

declare(strict_types=1);

namespace App\Repositories\Almacen;

use App\Repositories\BaseRepository;
use PDO;

class StockLoteRepository extends BaseRepository
{
    public const DIAS_ALERTA_POR_VENCER = 30;

    /**
     * Asegura existencia de fila en `stock_lotes` y la bloquea con `SELECT ... FOR UPDATE` (ACID).
     * DEBE ejecutarse dentro de una transacción activa.
     *
     * @return array{id: int, stock_actual: float, fecha_vencimiento: ?string}
     */
    public function bloquearOInicializarLote(
        int $empresaId,
        int $sucursalId,
        int $almacenId,
        int $itemId,
        string $loteCodigo,
        ?string $fechaVencimiento,
        int $actorId
    ): array {
        $loteNorm = strtoupper(trim($loteCodigo));

        $stmtIns = $this->pdo->prepare(
            'INSERT IGNORE INTO stock_lotes (
                empresa_id, sucursal_id, almacen_id, item_id, lote_codigo,
                fecha_vencimiento, stock_actual, updated_by
             ) VALUES (
                :empresa_id, :sucursal_id, :almacen_id, :item_id, :lote_codigo,
                :fecha_vencimiento, 0.0000, :updated_by
             )'
        );
        $stmtIns->execute([
            'empresa_id'        => $empresaId,
            'sucursal_id'       => $sucursalId,
            'almacen_id'        => $almacenId,
            'item_id'           => $itemId,
            'lote_codigo'       => $loteNorm,
            'fecha_vencimiento' => $fechaVencimiento,
            'updated_by'        => $actorId,
        ]);

        $stmtLock = $this->pdo->prepare(
            'SELECT id, stock_actual, fecha_vencimiento
             FROM stock_lotes
             WHERE empresa_id = :empresa_id
               AND almacen_id = :almacen_id
               AND item_id = :item_id
               AND lote_codigo = :lote_codigo
             FOR UPDATE'
        );
        $stmtLock->execute([
            'empresa_id'  => $empresaId,
            'almacen_id'  => $almacenId,
            'item_id'     => $itemId,
            'lote_codigo' => $loteNorm,
        ]);

        $row = $stmtLock->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            throw new \RuntimeException('No se pudo bloquear el saldo del lote en almacén.');
        }

        return [
            'id'                => (int) $row['id'],
            'stock_actual'      => (float) $row['stock_actual'],
            'fecha_vencimiento' => $row['fecha_vencimiento'] !== null ? (string) $row['fecha_vencimiento'] : null,
        ];
    }

    public function actualizarSaldoLoteBloqueado(
        int $loteId,
        float $nuevoStock,
        ?string $fechaVencimiento,
        string $fechaMovimiento,
        int $actorId
    ): void {
        $stmt = $this->pdo->prepare(
            'UPDATE stock_lotes
             SET stock_actual = :stock_actual,
                 fecha_vencimiento = COALESCE(:fecha_vencimiento, fecha_vencimiento),
                 ultimo_movimiento_at = :fecha_mov,
                 updated_by = :updated_by
             WHERE id = :id'
        );
        $stmt->execute([
            'stock_actual'      => number_format($nuevoStock, 4, '.', ''),
            'fecha_vencimiento' => $fechaVencimiento,
            'fecha_mov'         => $fechaMovimiento,
            'updated_by'        => $actorId,
            'id'                => $loteId,
        ]);
    }

    /**
     * Lista lotes con stock > 0 para un (almacén, ítem) ordenados por FEFO (primero el más próximo a vencer).
     *
     * @return array<int, array<string, mixed>>
     */
    public function listarLotesActivosParaItem(int $empresaId, int $almacenId, int $itemId): array
    {
        $sql = 'SELECT
                    lote_codigo,
                    fecha_vencimiento,
                    stock_actual,
                    CASE
                        WHEN fecha_vencimiento IS NULL THEN NULL
                        ELSE DATEDIFF(fecha_vencimiento, CURDATE())
                    END AS dias_restantes
                FROM stock_lotes
                WHERE empresa_id = :empresa_id
                  AND almacen_id = :almacen_id
                  AND item_id = :item_id
                  AND stock_actual > 0
                ORDER BY
                    fecha_vencimiento IS NULL ASC,
                    fecha_vencimiento ASC,
                    lote_codigo ASC
                LIMIT 30';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'empresa_id' => $empresaId,
            'almacen_id' => $almacenId,
            'item_id'    => $itemId,
        ]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Carga en una sola consulta los lotes activos (FEFO) para los pares (almacen_id, item_id) de una página.
     *
     * @param array<int, array{almacen_id: int, item_id: int}> $pares
     * @return array<string, array<int, array<string, mixed>>> Mapa indexado por "almacenId:itemId"
     */
    public function listarLotesActivosBatch(int $empresaId, array $pares): array
    {
        if (empty($pares)) {
            return [];
        }

        $conds = [];
        $params = [
            'empresa_id' => $empresaId,
            'hoy'        => date('Y-m-d'),
        ];
        $vistos = [];
        $i = 0;

        foreach ($pares as $par) {
            $aId = (int) ($par['almacen_id'] ?? 0);
            $iId = (int) ($par['item_id'] ?? 0);
            if ($aId <= 0 || $iId <= 0) {
                continue;
            }
            $clave = $aId . ':' . $iId;
            if (isset($vistos[$clave])) {
                continue;
            }
            $vistos[$clave] = true;
            $conds[] = "(sl.almacen_id = :a_{$i} AND sl.item_id = :i_{$i})";
            $params["a_{$i}"] = $aId;
            $params["i_{$i}"] = $iId;
            $i++;
        }

        if (empty($conds)) {
            return [];
        }

        $sql = sprintf(
            'SELECT
                sl.almacen_id,
                sl.item_id,
                sl.lote_codigo,
                sl.fecha_vencimiento,
                sl.stock_actual,
                sl.ultimo_movimiento_at,
                CASE
                    WHEN sl.fecha_vencimiento IS NULL THEN NULL
                    ELSE DATEDIFF(sl.fecha_vencimiento, :hoy)
                END AS dias_restantes
             FROM stock_lotes sl
             WHERE sl.empresa_id = :empresa_id
               AND sl.stock_actual > 0
               AND (%s)
             ORDER BY
                sl.fecha_vencimiento IS NULL ASC,
                sl.fecha_vencimiento ASC,
                sl.lote_codigo ASC',
            implode(' OR ', $conds)
        );

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $agrupado = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $clave = ((int) $row['almacen_id']) . ':' . ((int) $row['item_id']);
            $agrupado[$clave][] = $row;
        }

        return $agrupado;
    }

    /**
     * Resumen global de caducidad (FEFO) sobre almacenes permitidos (solo lotes con stock > 0).
     *
     * @param array<int, int> $almacenesPermitidosIds
     * @return array{total_activos: int, vencidos: int, por_vencer: int, vigentes: int, en_cuarentena: int}
     */
    public function obtenerResumenCaducidad(
        int $empresaId,
        array $almacenesPermitidosIds,
        int $almacenFiltro = 0,
        int $diasAlerta = self::DIAS_ALERTA_POR_VENCER
    ): array {
        if (empty($almacenesPermitidosIds)) {
            return ['total_activos' => 0, 'vencidos' => 0, 'por_vencer' => 0, 'vigentes' => 0, 'en_cuarentena' => 0];
        }

        $hoy = date('Y-m-d');
        $fechaLimite = date('Y-m-d', strtotime('+' . max(1, $diasAlerta) . ' days'));
        [$rInSql, $rInParams] = $this->construirIn($almacenesPermitidosIds, 'res_cad_');

        $resWhere = "sl.empresa_id = :r_emp AND sl.stock_actual > 0 AND i.deleted_at IS NULL AND a.deleted_at IS NULL AND sl.almacen_id IN ({$rInSql})";
        $resParams = array_merge([
            'r_emp'  => $empresaId,
            'r_hoy1' => $hoy,
            'r_hoy2' => $hoy,
            'r_lim1' => $fechaLimite,
            'r_lim2' => $fechaLimite,
        ], $rInParams);

        if ($almacenFiltro > 0 && in_array($almacenFiltro, $almacenesPermitidosIds, true)) {
            $resWhere .= ' AND sl.almacen_id = :r_alm_f';
            $resParams['r_alm_f'] = $almacenFiltro;
        }

        $stmtRes = $this->pdo->prepare(
            "SELECT
                COUNT(*) AS total_activos,
                SUM(CASE WHEN a.tipo_industrial = 'MERMA_CUARENTENA' THEN 1 ELSE 0 END) AS en_cuarentena,
                SUM(CASE WHEN a.tipo_industrial <> 'MERMA_CUARENTENA' AND sl.fecha_vencimiento IS NOT NULL AND sl.fecha_vencimiento < :r_hoy1 THEN 1 ELSE 0 END) AS vencidos,
                SUM(CASE WHEN a.tipo_industrial <> 'MERMA_CUARENTENA' AND sl.fecha_vencimiento IS NOT NULL AND sl.fecha_vencimiento >= :r_hoy2 AND sl.fecha_vencimiento <= :r_lim1 THEN 1 ELSE 0 END) AS por_vencer,
                SUM(CASE WHEN a.tipo_industrial <> 'MERMA_CUARENTENA' AND (sl.fecha_vencimiento IS NULL OR sl.fecha_vencimiento > :r_lim2) THEN 1 ELSE 0 END) AS vigentes
             FROM stock_lotes sl
             INNER JOIN items i ON i.id = sl.item_id
             INNER JOIN almacenes a ON a.id = sl.almacen_id
             WHERE {$resWhere}"
        );
        $stmtRes->execute($resParams);
        $r = $stmtRes->fetch(PDO::FETCH_ASSOC) ?: [];

        return [
            'total_activos' => (int) ($r['total_activos'] ?? 0),
            'vencidos'      => (int) ($r['vencidos'] ?? 0),
            'por_vencer'    => (int) ($r['por_vencer'] ?? 0),
            'vigentes'      => (int) ($r['vigentes'] ?? 0),
            'en_cuarentena' => (int) ($r['en_cuarentena'] ?? 0),
        ];
    }

    /**
     * Contadores independientes de caducidad (vencidos y por vencer) fuera de almacenes de cuarentena.
     *
     * @param array<int, int> $almacenesPermitidosIds
     * @return array{vencidos: int, por_vencer: int, total: int}
     */
    public function contarAlertasCaducidad(
        int $empresaId,
        array $almacenesPermitidosIds,
        int $diasAlerta = self::DIAS_ALERTA_POR_VENCER
    ): array {
        if (empty($almacenesPermitidosIds)) {
            return ['vencidos' => 0, 'por_vencer' => 0, 'total' => 0];
        }

        [$inSql, $inParams] = $this->construirIn($almacenesPermitidosIds, 'cad_a_');
        $fechaLimite = date('Y-m-d', strtotime('+' . max(1, $diasAlerta) . ' days'));
        $hoy = date('Y-m-d');

        $sql = "SELECT
                    SUM(CASE WHEN sl.fecha_vencimiento < :hoy1 THEN 1 ELSE 0 END) AS vencidos,
                    SUM(CASE WHEN sl.fecha_vencimiento >= :hoy2 AND sl.fecha_vencimiento <= :limite THEN 1 ELSE 0 END) AS por_vencer
                FROM stock_lotes sl
                INNER JOIN items i ON i.id = sl.item_id
                INNER JOIN almacenes a ON a.id = sl.almacen_id
                WHERE sl.empresa_id = :empresa_id
                  AND sl.stock_actual > 0
                  AND sl.fecha_vencimiento IS NOT NULL
                  AND i.controla_lote = 1
                  AND i.deleted_at IS NULL
                  AND a.deleted_at IS NULL
                  AND a.tipo_industrial <> 'MERMA_CUARENTENA'
                  AND sl.almacen_id IN ({$inSql})";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(array_merge([
            'empresa_id' => $empresaId,
            'hoy1'       => $hoy,
            'hoy2'       => $hoy,
            'limite'     => $fechaLimite,
        ], $inParams));

        $r = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
        $vencidos = (int) ($r['vencidos'] ?? 0);
        $porVencer = (int) ($r['por_vencer'] ?? 0);

        return [
            'vencidos'   => $vencidos,
            'por_vencer' => $porVencer,
            'total'      => $vencidos + $porVencer,
        ];
    }

    /**
     * Pagina saldos por lote ordenados por FEFO con filtros de almacén y estado de caducidad.
     *
     * @param array<int, int> $almacenesPermitidosIds
     * @param array{q?: string, almacen_id?: int, estado_caducidad?: string, incluir_sin_stock?: bool} $filtros
     * @return array{
     *     items: array<int, array<string, mixed>>,
     *     meta: array{page: int, per_page: int, total: int, last_page: int},
     *     resumen: array{total_activos: int, vencidos: int, por_vencer: int, vigentes: int, en_cuarentena: int}
     * }
     */
    public function paginarLotes(
        int $empresaId,
        array $almacenesPermitidosIds,
        array $filtros,
        int $page,
        int $perPage,
        int $diasAlerta = self::DIAS_ALERTA_POR_VENCER
    ): array {
        $pag = $this->normalizarPaginacion($page, $perPage);

        if (empty($almacenesPermitidosIds)) {
            return [
                'items'   => [],
                'meta'    => $this->construirMetaPaginacion(1, $pag['per_page'], 0),
                'resumen' => ['total_activos' => 0, 'vencidos' => 0, 'por_vencer' => 0, 'vigentes' => 0, 'en_cuarentena' => 0],
            ];
        }

        $hoy = date('Y-m-d');
        $fechaLimite = date('Y-m-d', strtotime('+' . max(1, $diasAlerta) . ' days'));
        [$inSql, $inParams] = $this->construirIn($almacenesPermitidosIds, 'lot_a_');

        $where = [
            'sl.empresa_id = :empresa_id',
            'i.controla_lote = 1',
            'i.deleted_at IS NULL',
            'a.deleted_at IS NULL',
            "sl.almacen_id IN ({$inSql})",
        ];
        $params = array_merge(['empresa_id' => $empresaId], $inParams);

        if (empty($filtros['incluir_sin_stock'])) {
            $where[] = 'sl.stock_actual > 0';
        }

        $q = trim((string) ($filtros['q'] ?? ''));
        if ($q !== '') {
            $where[] = '(i.sku LIKE :q_sku OR i.nombre LIKE :q_nom OR sl.lote_codigo LIKE :q_lot OR a.nombre LIKE :q_alm)';
            $like = '%' . $q . '%';
            $params['q_sku'] = $like;
            $params['q_nom'] = $like;
            $params['q_lot'] = $like;
            $params['q_alm'] = $like;
        }

        $almId = (int) ($filtros['almacen_id'] ?? 0);
        if ($almId > 0) {
            $where[] = 'sl.almacen_id = :almacen_id';
            $params['almacen_id'] = $almId;
        }

        $estCad = strtoupper(trim((string) ($filtros['estado_caducidad'] ?? '')));
        if ($estCad === 'VENCIDO') {
            $where[] = "a.tipo_industrial <> 'MERMA_CUARENTENA' AND sl.fecha_vencimiento IS NOT NULL AND sl.fecha_vencimiento < :f_hoy";
            $params['f_hoy'] = $hoy;
        } elseif ($estCad === 'POR_VENCER') {
            $where[] = "a.tipo_industrial <> 'MERMA_CUARENTENA' AND sl.fecha_vencimiento IS NOT NULL AND sl.fecha_vencimiento >= :f_hoy AND sl.fecha_vencimiento <= :f_lim";
            $params['f_hoy'] = $hoy;
            $params['f_lim'] = $fechaLimite;
        } elseif ($estCad === 'ALERTA') {
            $where[] = "a.tipo_industrial <> 'MERMA_CUARENTENA' AND sl.fecha_vencimiento IS NOT NULL AND sl.fecha_vencimiento <= :f_lim";
            $params['f_lim'] = $fechaLimite;
        } elseif ($estCad === 'VIGENTE') {
            $where[] = "a.tipo_industrial <> 'MERMA_CUARENTENA' AND (sl.fecha_vencimiento IS NULL OR sl.fecha_vencimiento > :f_lim)";
            $params['f_lim'] = $fechaLimite;
        } elseif ($estCad === 'CUARENTENA') {
            $where[] = "a.tipo_industrial = 'MERMA_CUARENTENA'";
        }

        $whereSql = implode(' AND ', $where);

        $stmtTotal = $this->pdo->prepare(
            "SELECT COUNT(*)
             FROM stock_lotes sl
             INNER JOIN items i ON i.id = sl.item_id
             INNER JOIN almacenes a ON a.id = sl.almacen_id
             WHERE {$whereSql}"
        );
        $stmtTotal->execute($params);
        $total = (int) $stmtTotal->fetchColumn();

        $meta = $this->construirMetaPaginacion($pag['page'], $pag['per_page'], $total);
        $offset = ($meta['page'] - 1) * $meta['per_page'];

        $sql = "SELECT
                    sl.id,
                    sl.almacen_id,
                    sl.item_id,
                    sl.lote_codigo,
                    sl.fecha_vencimiento,
                    sl.stock_actual,
                    sl.ultimo_movimiento_at,
                    CASE
                        WHEN sl.fecha_vencimiento IS NULL THEN NULL
                        ELSE DATEDIFF(sl.fecha_vencimiento, :sel_hoy)
                    END AS dias_restantes,
                    i.sku,
                    i.nombre AS item_nombre,
                    i.tipo_item,
                    u.abreviatura AS unidad_abrev,
                    a.codigo AS almacen_codigo,
                    a.nombre AS almacen_nombre,
                    a.tipo_industrial AS almacen_tipo_industrial,
                    s.nombre AS sucursal_nombre
                FROM stock_lotes sl
                INNER JOIN items i ON i.id = sl.item_id
                INNER JOIN unidades_medida u ON u.id = i.unidad_base_id
                INNER JOIN almacenes a ON a.id = sl.almacen_id
                INNER JOIN sucursales s ON s.id = a.sucursal_id
                WHERE {$whereSql}
                ORDER BY
                    CASE
                        WHEN a.tipo_industrial = 'MERMA_CUARENTENA' THEN 3
                        WHEN sl.fecha_vencimiento IS NOT NULL AND sl.fecha_vencimiento < :ord_hoy THEN 0
                        WHEN sl.fecha_vencimiento IS NOT NULL AND sl.fecha_vencimiento <= :ord_lim THEN 1
                        ELSE 2
                    END ASC,
                    sl.fecha_vencimiento IS NULL ASC,
                    sl.fecha_vencimiento ASC,
                    a.codigo ASC,
                    i.sku ASC
                LIMIT :limit OFFSET :offset";

        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue(':' . $k, $v);
        }
        $stmt->bindValue(':sel_hoy', $hoy);
        $stmt->bindValue(':ord_hoy', $hoy);
        $stmt->bindValue(':ord_lim', $fechaLimite);
        $stmt->bindValue(':limit', $meta['per_page'], PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Resumen independiente de caducidad (solo lotes con stock > 0)
        [$rInSql, $rInParams] = $this->construirIn($almacenesPermitidosIds, 'res_l_');
        $resWhere = "sl.empresa_id = :r_emp AND sl.stock_actual > 0 AND i.controla_lote = 1 AND i.deleted_at IS NULL AND a.deleted_at IS NULL AND sl.almacen_id IN ({$rInSql})";
        $resParams = array_merge(['r_emp' => $empresaId, 'r_hoy1' => $hoy, 'r_hoy2' => $hoy, 'r_lim1' => $fechaLimite, 'r_lim2' => $fechaLimite], $rInParams);
        if ($almId > 0 && in_array($almId, $almacenesPermitidosIds, true)) {
            $resWhere .= ' AND sl.almacen_id = :r_alm_f';
            $resParams['r_alm_f'] = $almId;
        }

        $stmtRes = $this->pdo->prepare(
            "SELECT
                COUNT(*) AS total_activos,
                SUM(CASE WHEN a.tipo_industrial = 'MERMA_CUARENTENA' THEN 1 ELSE 0 END) AS en_cuarentena,
                SUM(CASE WHEN a.tipo_industrial <> 'MERMA_CUARENTENA' AND sl.fecha_vencimiento IS NOT NULL AND sl.fecha_vencimiento < :r_hoy1 THEN 1 ELSE 0 END) AS vencidos,
                SUM(CASE WHEN a.tipo_industrial <> 'MERMA_CUARENTENA' AND sl.fecha_vencimiento IS NOT NULL AND sl.fecha_vencimiento >= :r_hoy2 AND sl.fecha_vencimiento <= :r_lim1 THEN 1 ELSE 0 END) AS por_vencer,
                SUM(CASE WHEN a.tipo_industrial <> 'MERMA_CUARENTENA' AND (sl.fecha_vencimiento IS NULL OR sl.fecha_vencimiento > :r_lim2) THEN 1 ELSE 0 END) AS vigentes
             FROM stock_lotes sl
             INNER JOIN items i ON i.id = sl.item_id
             INNER JOIN almacenes a ON a.id = sl.almacen_id
             WHERE {$resWhere}"
        );
        $stmtRes->execute($resParams);
        $r = $stmtRes->fetch(PDO::FETCH_ASSOC) ?: [];

        return [
            'items'   => $items,
            'meta'    => $meta,
            'resumen' => [
                'total_activos' => (int) ($r['total_activos'] ?? 0),
                'vencidos'      => (int) ($r['vencidos'] ?? 0),
                'por_vencer'    => (int) ($r['por_vencer'] ?? 0),
                'vigentes'      => (int) ($r['vigentes'] ?? 0),
                'en_cuarentena' => (int) ($r['en_cuarentena'] ?? 0),
            ],
        ];
    }

    /**
     * @param array<int, int> $ids
     * @return array{0: string, 1: array<string, int>}
     */
    private function construirIn(array $ids, string $prefix): array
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
