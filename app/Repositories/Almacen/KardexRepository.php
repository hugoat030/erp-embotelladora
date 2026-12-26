<?php

declare(strict_types=1);

namespace App\Repositories\Almacen;

use App\Repositories\BaseRepository;
use PDO;

class KardexRepository extends BaseRepository
{
    /**
     * Pagina documentos de Kardex filtrando estrictamente por los almacenes permitidos del usuario.
     *
     * @param array<int, int> $almacenesPermitidosIds
     * @param array{q?: string, tipo_operacion?: string, almacen_id?: int, item_id?: int, estado?: string, fecha_desde?: string, fecha_hasta?: string} $filtros
     * @return array{
     *     items: array<int, array<string, mixed>>,
     *     meta: array{page: int, per_page: int, total: int, last_page: int},
     *     resumen: array{total_docs: int, hoy: int, entradas_mes: int, salidas_mes: int, anulados: int}
     * }
     */
    public function paginarDocumentos(
        int $empresaId,
        array $almacenesPermitidosIds,
        array $filtros,
        int $page,
        int $perPage,
        string $inicioHoy,
        string $inicioMes
    ): array {
        $pag = $this->normalizarPaginacion($page, $perPage);

        if (empty($almacenesPermitidosIds)) {
            return [
                'items'   => [],
                'meta'    => $this->construirMetaPaginacion(1, $pag['per_page'], 0),
                'resumen' => ['total_docs' => 0, 'hoy' => 0, 'entradas_mes' => 0, 'salidas_mes' => 0, 'anulados' => 0],
            ];
        }

        [$whereSql, $params] = $this->construirWhereDocumentos($empresaId, $almacenesPermitidosIds, $filtros);

        $stmtTotal = $this->pdo->prepare(
            "SELECT COUNT(*)
             FROM kardex_documentos d
             LEFT JOIN almacenes ao ON ao.id = d.almacen_origen_id
             LEFT JOIN almacenes ad ON ad.id = d.almacen_destino_id
             LEFT JOIN terceros t ON t.id = d.tercero_id
             WHERE {$whereSql}"
        );
        $stmtTotal->execute($params);
        $total = (int) $stmtTotal->fetchColumn();

        $meta = $this->construirMetaPaginacion($pag['page'], $pag['per_page'], $total);
        $offset = ($meta['page'] - 1) * $meta['per_page'];

        $sql = "SELECT
                    d.*,
                    ao.codigo AS almacen_origen_codigo,
                    ao.nombre AS almacen_origen_nombre,
                    ad.codigo AS almacen_destino_codigo,
                    ad.nombre AS almacen_destino_nombre,
                    t.nombre_completo AS tercero_nombre,
                    t.numero_documento AS tercero_documento,
                    u.usuario AS actor_usuario,
                    CONCAT(u.nombres, ' ', u.apellidos) AS actor_nombre,
                    da.codigo_documento AS documento_anulado_codigo
                FROM kardex_documentos d
                LEFT JOIN almacenes ao ON ao.id = d.almacen_origen_id
                LEFT JOIN almacenes ad ON ad.id = d.almacen_destino_id
                LEFT JOIN terceros t ON t.id = d.tercero_id
                LEFT JOIN usuarios u ON u.id = d.created_by
                LEFT JOIN kardex_documentos da ON da.id = d.documento_anulado_id
                WHERE {$whereSql}
                ORDER BY d.fecha_movimiento DESC, d.id DESC
                LIMIT :limit OFFSET :offset";

        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue(':' . $k, $v);
        }
        $stmt->bindValue(':limit', $meta['per_page'], PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

        [$in1, $p1] = $this->construirIn($almacenesPermitidosIds, 'kr_o_');
        [$in2, $p2] = $this->construirIn($almacenesPermitidosIds, 'kr_d_');

        $stmtRes = $this->pdo->prepare(
            "SELECT
                COUNT(*) AS total_docs,
                SUM(CASE WHEN d.fecha_movimiento >= :hoy AND d.estado = 'CONFIRMADO' THEN 1 ELSE 0 END) AS hoy,
                SUM(CASE WHEN d.fecha_movimiento >= :mes1 AND d.estado = 'CONFIRMADO' AND d.tipo_operacion IN ('ENTRADA','AJUSTE_POSITIVO') THEN 1 ELSE 0 END) AS entradas_mes,
                SUM(CASE WHEN d.fecha_movimiento >= :mes2 AND d.estado = 'CONFIRMADO' AND d.tipo_operacion IN ('SALIDA','AJUSTE_NEGATIVO') THEN 1 ELSE 0 END) AS salidas_mes,
                SUM(CASE WHEN d.estado = 'ANULADO' THEN 1 ELSE 0 END) AS anulados
             FROM kardex_documentos d
             WHERE d.empresa_id = :emp
               AND (
                   (d.almacen_origen_id IS NOT NULL AND d.almacen_origen_id IN ({$in1}))
                   OR (d.almacen_destino_id IS NOT NULL AND d.almacen_destino_id IN ({$in2}))
               )"
        );
        $stmtRes->execute(array_merge([
            'emp'  => $empresaId,
            'hoy'  => $inicioHoy,
            'mes1' => $inicioMes,
            'mes2' => $inicioMes,
        ], $p1, $p2));
        $r = $stmtRes->fetch(PDO::FETCH_ASSOC) ?: [];

        return [
            'items'   => $items,
            'meta'    => $meta,
            'resumen' => [
                'total_docs'   => (int) ($r['total_docs'] ?? 0),
                'hoy'          => (int) ($r['hoy'] ?? 0),
                'entradas_mes' => (int) ($r['entradas_mes'] ?? 0),
                'salidas_mes'  => (int) ($r['salidas_mes'] ?? 0),
                'anulados'     => (int) ($r['anulados'] ?? 0),
            ],
        ];
    }

    /**
     * Lista líneas detalladas de Kardex (movimiento por ítem) para reportes PDF/Excel.
     *
     * @param array<int, int> $almacenesPermitidosIds
     * @param array{almacen_id?: int, item_id?: int, tipo_operacion?: string, fecha_desde?: string, fecha_hasta?: string} $filtros
     * @return array<int, array<string, mixed>>
     */
    public function listarMovimientosParaReporte(
        int $empresaId,
        array $almacenesPermitidosIds,
        array $filtros = [],
        int $limit = 5000
    ): array {
        if (empty($almacenesPermitidosIds)) {
            return [];
        }

        [$inSql, $inParams] = $this->construirIn($almacenesPermitidosIds, 'rep_alm_');
        $where = [
            'm.empresa_id = :empresa_id',
            "m.almacen_id IN ({$inSql})",
        ];
        $params = array_merge(['empresa_id' => $empresaId], $inParams);

        $almId = (int) ($filtros['almacen_id'] ?? 0);
        if ($almId > 0) {
            $where[] = 'm.almacen_id = :almacen_id';
            $params['almacen_id'] = $almId;
        }
        $itemId = (int) ($filtros['item_id'] ?? 0);
        if ($itemId > 0) {
            $where[] = 'm.item_id = :item_id';
            $params['item_id'] = $itemId;
        }
        $tipo = strtoupper(trim((string) ($filtros['tipo_operacion'] ?? '')));
        if ($tipo !== '') {
            $where[] = 'd.tipo_operacion = :tipo_op';
            $params['tipo_op'] = $tipo;
        }
        $desde = trim((string) ($filtros['fecha_desde'] ?? ''));
        if ($desde !== '') {
            $where[] = 'm.fecha_movimiento >= :fecha_desde';
            $params['fecha_desde'] = $desde . ' 00:00:00';
        }
        $hasta = trim((string) ($filtros['fecha_hasta'] ?? ''));
        if ($hasta !== '') {
            $where[] = 'm.fecha_movimiento <= :fecha_hasta';
            $params['fecha_hasta'] = $hasta . ' 23:59:59';
        }

        $whereSql = implode(' AND ', $where);
        $sql = "SELECT
                    m.id,
                    m.fecha_movimiento,
                    d.codigo_documento,
                    d.tipo_operacion,
                    d.subtipo,
                    d.estado AS documento_estado,
                    d.documento_referencia,
                    d.motivo,
                    a.codigo AS almacen_codigo,
                    a.nombre AS almacen_nombre,
                    i.sku,
                    i.nombre AS item_nombre,
                    ub.abreviatura AS unidad_base_abrev,
                    ui.abreviatura AS unidad_ingresada_abrev,
                    m.cantidad_ingresada,
                    m.factor_conversion,
                    m.factor_teorico,
                    m.conversion_origen,
                    m.cantidad_base,
                    m.sentido,
                    m.stock_anterior,
                    m.stock_posterior,
                    m.costo_unitario,
                    m.costo_total,
                    m.lote_codigo,
                    m.fecha_vencimiento,
                    t.nombre_completo AS tercero_nombre
                FROM kardex_movimientos m
                INNER JOIN kardex_documentos d ON d.id = m.documento_id
                INNER JOIN almacenes a ON a.id = m.almacen_id
                INNER JOIN items i ON i.id = m.item_id
                INNER JOIN unidades_medida ub ON ub.id = i.unidad_base_id
                INNER JOIN unidades_medida ui ON ui.id = m.unidad_id
                LEFT JOIN terceros t ON t.id = m.tercero_id
                WHERE {$whereSql}
                ORDER BY m.fecha_movimiento DESC, m.id DESC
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
     * @return array<string, mixed>|null
     */
    public function buscarDocumentoPorId(int $id, int $empresaId, bool $forUpdate = false): ?array
    {
        $lock = $forUpdate ? ' FOR UPDATE' : '';
        $sql = "SELECT
                    d.*,
                    ao.codigo AS almacen_origen_codigo,
                    ao.nombre AS almacen_origen_nombre,
                    ad.codigo AS almacen_destino_codigo,
                    ad.nombre AS almacen_destino_nombre,
                    t.nombre_completo AS tercero_nombre,
                    t.numero_documento AS tercero_documento,
                    u.usuario AS actor_usuario,
                    CONCAT(u.nombres, ' ', u.apellidos) AS actor_nombre,
                    ua.usuario AS anulado_usuario,
                    da.codigo_documento AS documento_anulado_codigo
                FROM kardex_documentos d
                LEFT JOIN almacenes ao ON ao.id = d.almacen_origen_id
                LEFT JOIN almacenes ad ON ad.id = d.almacen_destino_id
                LEFT JOIN terceros t ON t.id = d.tercero_id
                LEFT JOIN usuarios u ON u.id = d.created_by
                LEFT JOIN usuarios ua ON ua.id = d.anulado_by
                LEFT JOIN kardex_documentos da ON da.id = d.documento_anulado_id
                WHERE d.id = :id
                  AND d.empresa_id = :empresa_id
                LIMIT 1{$lock}";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['id' => $id, 'empresa_id' => $empresaId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : null;
    }

    /**
     * Lista todos los documentos de Kardex asociados a una referencia (ej. VENTA).
     * Excluye contra-movimientos de anulación salvo que se soliciten explícitamente.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listarDocumentosPorReferencia(
        int $empresaId,
        string $referenciaTipo,
        int $referenciaId,
        ?string $estado = 'CONFIRMADO',
        bool $forUpdate = false
    ): array {
        $lock = $forUpdate ? ' FOR UPDATE' : '';
        $params = [
            'empresa_id' => $empresaId,
            'ref_tipo'   => strtoupper(trim($referenciaTipo)),
            'ref_id'     => $referenciaId,
        ];
        $whereEstado = '';
        if ($estado !== null && $estado !== '') {
            $whereEstado = ' AND d.estado = :estado';
            $params['estado'] = strtoupper(trim($estado));
        }

        $sql = "SELECT
                    d.*,
                    ao.codigo AS almacen_origen_codigo,
                    ao.nombre AS almacen_origen_nombre,
                    ad.codigo AS almacen_destino_codigo,
                    ad.nombre AS almacen_destino_nombre
                FROM kardex_documentos d
                LEFT JOIN almacenes ao ON ao.id = d.almacen_origen_id
                LEFT JOIN almacenes ad ON ad.id = d.almacen_destino_id
                WHERE d.empresa_id = :empresa_id
                  AND d.referencia_tipo = :ref_tipo
                  AND d.referencia_id = :ref_id
                  AND d.tipo_operacion <> 'ANULACION'{$whereEstado}
                ORDER BY d.id ASC{$lock}";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listarLineasDocumento(int $documentoId, int $empresaId): array
    {
        $sql = 'SELECT
                    m.*,
                    a.codigo AS almacen_codigo,
                    a.nombre AS almacen_nombre,
                    a.sucursal_id AS almacen_sucursal_id,
                    i.sku,
                    i.nombre AS item_nombre,
                    ub.abreviatura AS unidad_base_abrev,
                    ui.codigo AS unidad_codigo,
                    ui.abreviatura AS unidad_abrev,
                    ui.nombre AS unidad_nombre
                FROM kardex_movimientos m
                INNER JOIN almacenes a ON a.id = m.almacen_id
                INNER JOIN items i ON i.id = m.item_id
                INNER JOIN unidades_medida ub ON ub.id = i.unidad_base_id
                INNER JOIN unidades_medida ui ON ui.id = m.unidad_id
                WHERE m.documento_id = :doc_id
                  AND m.empresa_id = :empresa_id
                ORDER BY m.id ASC';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['doc_id' => $documentoId, 'empresa_id' => $empresaId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Genera el siguiente correlativo único por prefijo y año dentro de una transacción ACID.
     */
    public function generarSiguienteCodigo(int $empresaId, string $prefijo, string $anio): string
    {
        $patron = sprintf('%s-%s-%%', $prefijo, $anio);
        $stmt = $this->pdo->prepare(
            'SELECT codigo_documento
             FROM kardex_documentos
             WHERE empresa_id = :empresa_id
               AND codigo_documento LIKE :patron
             ORDER BY id DESC
             LIMIT 1
             FOR UPDATE'
        );
        $stmt->execute(['empresa_id' => $empresaId, 'patron' => $patron]);
        $ultimo = $stmt->fetchColumn();

        $siguiente = 1;
        if (is_string($ultimo) && preg_match('/-(\d+)$/', $ultimo, $m)) {
            $siguiente = ((int) $m[1]) + 1;
        }

        return sprintf('%s-%s-%05d', $prefijo, $anio, $siguiente);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function crearDocumento(array $data): int
    {
        $sql = 'INSERT INTO kardex_documentos (
                    empresa_id, sucursal_id, codigo_documento, tipo_operacion, subtipo,
                    fecha_movimiento, almacen_origen_id, almacen_destino_id, tercero_id,
                    documento_referencia, referencia_tipo, referencia_id, motivo, observaciones,
                    origen, estado, total_items, costo_total, documento_anulado_id,
                    confirmado_by, confirmado_at, created_by, updated_by
                ) VALUES (
                    :empresa_id, :sucursal_id, :codigo_documento, :tipo_operacion, :subtipo,
                    :fecha_movimiento, :almacen_origen_id, :almacen_destino_id, :tercero_id,
                    :documento_referencia, :referencia_tipo, :referencia_id, :motivo, :observaciones,
                    :origen, :estado, :total_items, :costo_total, :documento_anulado_id,
                    :confirmado_by, :confirmado_at, :created_by, :updated_by
                )';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'empresa_id'           => $data['empresa_id'],
            'sucursal_id'          => $data['sucursal_id'],
            'codigo_documento'     => $data['codigo_documento'],
            'tipo_operacion'       => $data['tipo_operacion'],
            'subtipo'              => $data['subtipo'],
            'fecha_movimiento'     => $data['fecha_movimiento'],
            'almacen_origen_id'    => $data['almacen_origen_id'],
            'almacen_destino_id'   => $data['almacen_destino_id'],
            'tercero_id'           => $data['tercero_id'],
            'documento_referencia' => $data['documento_referencia'],
            'referencia_tipo'      => $data['referencia_tipo'] ?? null,
            'referencia_id'        => $data['referencia_id'] ?? null,
            'motivo'               => $data['motivo'],
            'observaciones'        => $data['observaciones'] ?? null,
            'origen'               => $data['origen'] ?? 'MANUAL',
            'estado'               => $data['estado'] ?? 'CONFIRMADO',
            'total_items'          => $data['total_items'] ?? 0,
            'costo_total'          => $data['costo_total'] ?? '0.00',
            'documento_anulado_id' => $data['documento_anulado_id'] ?? null,
            'confirmado_by'        => $data['confirmado_by'] ?? null,
            'confirmado_at'        => $data['confirmado_at'] ?? null,
            'created_by'           => $data['created_by'],
            'updated_by'           => $data['created_by'],
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function actualizarTotalesDocumento(int $docId, int $totalItems, float $costoTotal): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE kardex_documentos SET total_items = :ti, costo_total = :ct WHERE id = :id'
        );
        $stmt->execute([
            'ti' => $totalItems,
            'ct' => number_format($costoTotal, 2, '.', ''),
            'id' => $docId,
        ]);
    }

    /**
     * @param array<string, mixed> $linea
     */
    public function insertarMovimiento(array $linea): int
    {
        $sql = 'INSERT INTO kardex_movimientos (
                    empresa_id, sucursal_id, documento_id, almacen_id, item_id, unidad_id,
                    factor_conversion, factor_teorico, conversion_origen, cantidad_ingresada, cantidad_base, sentido,
                    stock_anterior, stock_posterior, costo_unitario, costo_total,
                    costo_promedio_resultante, lote_codigo, fecha_vencimiento, tercero_id,
                    fecha_movimiento, es_contra_movimiento, created_by
                ) VALUES (
                    :empresa_id, :sucursal_id, :documento_id, :almacen_id, :item_id, :unidad_id,
                    :factor_conversion, :factor_teorico, :conversion_origen, :cantidad_ingresada, :cantidad_base, :sentido,
                    :stock_anterior, :stock_posterior, :costo_unitario, :costo_total,
                    :costo_promedio_resultante, :lote_codigo, :fecha_vencimiento, :tercero_id,
                    :fecha_movimiento, :es_contra_movimiento, :created_by
                )';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'empresa_id'                => $linea['empresa_id'],
            'sucursal_id'               => $linea['sucursal_id'],
            'documento_id'              => $linea['documento_id'],
            'almacen_id'                => $linea['almacen_id'],
            'item_id'                   => $linea['item_id'],
            'unidad_id'                 => $linea['unidad_id'],
            'factor_conversion'         => number_format((float) $linea['factor_conversion'], 4, '.', ''),
            'factor_teorico'            => isset($linea['factor_teorico']) && $linea['factor_teorico'] !== null
                ? number_format((float) $linea['factor_teorico'], 4, '.', '')
                : null,
            'conversion_origen'         => (string) ($linea['conversion_origen'] ?? 'BASE'),
            'cantidad_ingresada'        => number_format((float) $linea['cantidad_ingresada'], 4, '.', ''),
            'cantidad_base'             => number_format((float) $linea['cantidad_base'], 4, '.', ''),
            'sentido'                   => $linea['sentido'],
            'stock_anterior'            => number_format((float) $linea['stock_anterior'], 4, '.', ''),
            'stock_posterior'           => number_format((float) $linea['stock_posterior'], 4, '.', ''),
            'costo_unitario'            => number_format((float) $linea['costo_unitario'], 4, '.', ''),
            'costo_total'               => number_format((float) $linea['costo_total'], 2, '.', ''),
            'costo_promedio_resultante' => number_format((float) $linea['costo_promedio_resultante'], 4, '.', ''),
            'lote_codigo'               => $linea['lote_codigo'] ?? null,
            'fecha_vencimiento'         => $linea['fecha_vencimiento'] ?? null,
            'tercero_id'                => $linea['tercero_id'] ?? null,
            'fecha_movimiento'          => $linea['fecha_movimiento'],
            'es_contra_movimiento'      => !empty($linea['es_contra_movimiento']) ? 1 : 0,
            'created_by'                => $linea['created_by'],
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function marcarDocumentoAnulado(int $docId, int $actorId, string $motivo): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE kardex_documentos
             SET estado = 'ANULADO',
                 anulado_at = NOW(),
                 anulado_by = :actor_id,
                 motivo_anulacion = :motivo,
                 updated_by = :updated_by
             WHERE id = :id"
        );
        $stmt->execute([
            'actor_id'   => $actorId,
            'motivo'     => $motivo,
            'updated_by' => $actorId,
            'id'         => $docId,
        ]);
    }

    /**
     * @param array<int, int> $almacenesPermitidosIds
     * @param array<string, mixed> $filtros
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function construirWhereDocumentos(int $empresaId, array $almacenesPermitidosIds, array $filtros): array
    {
        [$in1, $p1] = $this->construirIn($almacenesPermitidosIds, 'kd_o_');
        [$in2, $p2] = $this->construirIn($almacenesPermitidosIds, 'kd_d_');

        $where = [
            'd.empresa_id = :empresa_id',
            "((d.almacen_origen_id IS NOT NULL AND d.almacen_origen_id IN ({$in1}))
              OR (d.almacen_destino_id IS NOT NULL AND d.almacen_destino_id IN ({$in2})))",
        ];
        $params = array_merge(['empresa_id' => $empresaId], $p1, $p2);

        $q = trim((string) ($filtros['q'] ?? ''));
        if ($q !== '') {
            $where[] = "(d.codigo_documento LIKE :q_cod
                OR COALESCE(d.documento_referencia, '') LIKE :q_ref
                OR d.motivo LIKE :q_mot
                OR COALESCE(t.nombre_completo, '') LIKE :q_ter)";
            $like = '%' . $q . '%';
            $params['q_cod'] = $like;
            $params['q_ref'] = $like;
            $params['q_mot'] = $like;
            $params['q_ter'] = $like;
        }

        $tipo = strtoupper(trim((string) ($filtros['tipo_operacion'] ?? '')));
        if ($tipo !== '') {
            $where[] = 'd.tipo_operacion = :tipo_operacion';
            $params['tipo_operacion'] = $tipo;
        }

        $estado = strtoupper(trim((string) ($filtros['estado'] ?? '')));
        if (in_array($estado, ['BORRADOR', 'CONFIRMADO', 'ANULADO'], true)) {
            $where[] = 'd.estado = :estado';
            $params['estado'] = $estado;
        }

        $almId = (int) ($filtros['almacen_id'] ?? 0);
        if ($almId > 0) {
            $where[] = '(d.almacen_origen_id = :alm_f1 OR d.almacen_destino_id = :alm_f2)';
            $params['alm_f1'] = $almId;
            $params['alm_f2'] = $almId;
        }

        $itemId = (int) ($filtros['item_id'] ?? 0);
        if ($itemId > 0) {
            $where[] = 'EXISTS (SELECT 1 FROM kardex_movimientos km WHERE km.documento_id = d.id AND km.item_id = :item_id)';
            $params['item_id'] = $itemId;
        }

        $desde = trim((string) ($filtros['fecha_desde'] ?? ''));
        if ($desde !== '') {
            $where[] = 'd.fecha_movimiento >= :fecha_desde';
            $params['fecha_desde'] = $desde . ' 00:00:00';
        }

        $hasta = trim((string) ($filtros['fecha_hasta'] ?? ''));
        if ($hasta !== '') {
            $where[] = 'd.fecha_movimiento <= :fecha_hasta';
            $params['fecha_hasta'] = $hasta . ' 23:59:59';
        }

        return [implode(' AND ', $where), $params];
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
