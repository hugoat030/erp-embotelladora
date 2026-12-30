<?php

declare(strict_types=1);

namespace App\Repositories\Produccion;

use App\Repositories\BaseRepository;
use PDO;

class OrdenProduccionRepository extends BaseRepository
{
    /**
     * @param array<int, int> $almacenesPermitidosIds
     * @param array{q?: string, estado?: string, fecha_desde?: string, fecha_hasta?: string} $filtros
     * @return array{
     *     items: array<int, array<string, mixed>>,
     *     meta: array{page: int, per_page: int, total: int, last_page: int},
     *     resumen: array{total: int, borradores: int, confirmadas: int, anuladas: int}
     * }
     */
    public function paginar(int $empresaId, array $almacenesPermitidosIds, array $filtros, int $page, int $perPage): array
    {
        $pag = $this->normalizarPaginacion($page, $perPage);
        if (empty($almacenesPermitidosIds)) {
            return [
                'items'   => [],
                'meta'    => $this->construirMetaPaginacion(1, $pag['per_page'], 0),
                'resumen' => ['total' => 0, 'borradores' => 0, 'confirmadas' => 0, 'anuladas' => 0],
            ];
        }

        $almOrigPhs = [];
        $almDestPhs = [];
        $params = ['empresa_id' => $empresaId];
        foreach (array_values($almacenesPermitidosIds) as $i => $aid) {
            $ko = 'alm_o_' . $i;
            $kd = 'alm_d_' . $i;
            $almOrigPhs[] = ':' . $ko;
            $almDestPhs[] = ':' . $kd;
            $params[$ko] = (int) $aid;
            $params[$kd] = (int) $aid;
        }
        $almOrigIn = implode(', ', $almOrigPhs);
        $almDestIn = implode(', ', $almDestPhs);

        $where = [
            'op.empresa_id = :empresa_id',
            'op.deleted_at IS NULL',
            "(op.almacen_origen_id IN ({$almOrigIn}) OR op.almacen_destino_id IN ({$almDestIn}))",
        ];

        $q = trim((string) ($filtros['q'] ?? ''));
        if ($q !== '') {
            $where[] = '(op.codigo_orden LIKE :q1 OR i.nombre LIKE :q2 OR i.sku LIKE :q3 OR r.codigo LIKE :q4 OR op.lote_codigo_pt LIKE :q5)';
            $like = '%' . $q . '%';
            $params['q1'] = $like;
            $params['q2'] = $like;
            $params['q3'] = $like;
            $params['q4'] = $like;
            $params['q5'] = $like;
        }

        $estado = strtoupper(trim((string) ($filtros['estado'] ?? '')));
        if (in_array($estado, ['BORRADOR', 'CONFIRMADA', 'ANULADA'], true)) {
            $where[] = 'op.estado = :estado';
            $params['estado'] = $estado;
        }

        $fDesde = trim((string) ($filtros['fecha_desde'] ?? ''));
        if ($fDesde !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fDesde)) {
            $where[] = 'op.fecha_produccion >= :f_desde';
            $params['f_desde'] = $fDesde;
        }

        $fHasta = trim((string) ($filtros['fecha_hasta'] ?? ''));
        if ($fHasta !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fHasta)) {
            $where[] = 'op.fecha_produccion <= :f_hasta';
            $params['f_hasta'] = $fHasta;
        }

        $whereSql = implode(' AND ', $where);

        $stmtTotal = $this->pdo->prepare(
            "SELECT COUNT(*)
             FROM ordenes_produccion op
             INNER JOIN items i ON i.id = op.item_id
             INNER JOIN recetas r ON r.id = op.receta_id
             WHERE {$whereSql}"
        );
        $stmtTotal->execute($params);
        $total = (int) $stmtTotal->fetchColumn();

        $meta = $this->construirMetaPaginacion($pag['page'], $pag['per_page'], $total);
        $offset = ($meta['page'] - 1) * $meta['per_page'];

        $sql = "SELECT
                    op.*,
                    i.sku AS item_sku,
                    i.nombre AS item_nombre,
                    i.controla_lote AS item_controla_lote,
                    u.abreviatura AS unidad_base_abrev,
                    r.codigo AS receta_codigo,
                    r.nombre AS receta_nombre,
                    r.version AS receta_version,
                    ao.codigo AS almacen_origen_codigo,
                    ao.nombre AS almacen_origen_nombre,
                    ad.codigo AS almacen_destino_codigo,
                    ad.nombre AS almacen_destino_nombre,
                    ks.codigo_documento AS kardex_salida_codigo,
                    ke.codigo_documento AS kardex_entrada_codigo,
                    (SELECT COUNT(*) FROM orden_produccion_consumos c WHERE c.orden_produccion_id = op.id) AS lineas_count,
                    (SELECT COUNT(*) FROM orden_produccion_consumos c WHERE c.orden_produccion_id = op.id AND c.es_envase_retornable = 1) AS envases_count
                FROM ordenes_produccion op
                INNER JOIN items i ON i.id = op.item_id
                INNER JOIN unidades_medida u ON u.id = i.unidad_base_id
                INNER JOIN recetas r ON r.id = op.receta_id
                INNER JOIN almacenes ao ON ao.id = op.almacen_origen_id
                INNER JOIN almacenes ad ON ad.id = op.almacen_destino_id
                LEFT JOIN kardex_documentos ks ON ks.id = op.kardex_salida_id
                LEFT JOIN kardex_documentos ke ON ke.id = op.kardex_entrada_id
                WHERE {$whereSql}
                ORDER BY COALESCE(op.updated_at, op.created_at) DESC, op.id DESC
                LIMIT :limit OFFSET :offset";

        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue(':' . $k, $v);
        }
        $stmt->bindValue(':limit', $meta['per_page'], PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $stmtRes = $this->pdo->prepare(
            "SELECT
                COUNT(*) AS total,
                SUM(CASE WHEN op.estado = 'BORRADOR' THEN 1 ELSE 0 END) AS borradores,
                SUM(CASE WHEN op.estado = 'CONFIRMADA' THEN 1 ELSE 0 END) AS confirmadas,
                SUM(CASE WHEN op.estado = 'ANULADA' THEN 1 ELSE 0 END) AS anuladas
             FROM ordenes_produccion op
             WHERE op.empresa_id = :empresa_id
               AND op.deleted_at IS NULL"
        );
        $stmtRes->execute(['empresa_id' => $empresaId]);
        $res = $stmtRes->fetch(PDO::FETCH_ASSOC) ?: [];

        return [
            'items'   => $rows,
            'meta'    => $meta,
            'resumen' => [
                'total'       => (int) ($res['total'] ?? 0),
                'borradores'  => (int) ($res['borradores'] ?? 0),
                'confirmadas' => (int) ($res['confirmadas'] ?? 0),
                'anuladas'    => (int) ($res['anuladas'] ?? 0),
            ],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function buscarPorId(int $id, int $empresaId, bool $forUpdate = false): ?array
    {
        $sql = 'SELECT
                    op.*,
                    i.sku AS item_sku,
                    i.nombre AS item_nombre,
                    i.controla_lote AS item_controla_lote,
                    i.unidad_base_id AS item_unidad_base_id,
                    u.nombre AS unidad_base_nombre,
                    u.abreviatura AS unidad_base_abrev,
                    r.codigo AS receta_codigo,
                    r.nombre AS receta_nombre,
                    r.version AS receta_version,
                    r.rendimiento_cantidad_base AS receta_rendimiento_base,
                    ao.codigo AS almacen_origen_codigo,
                    ao.nombre AS almacen_origen_nombre,
                    ad.codigo AS almacen_destino_codigo,
                    ad.nombre AS almacen_destino_nombre,
                    ks.codigo_documento AS kardex_salida_codigo,
                    ke.codigo_documento AS kardex_entrada_codigo,
                    uc.usuario AS creado_usuario,
                    uconf.usuario AS confirmado_usuario,
                    uanu.usuario AS anulado_usuario
                FROM ordenes_produccion op
                INNER JOIN items i ON i.id = op.item_id
                INNER JOIN unidades_medida u ON u.id = i.unidad_base_id
                INNER JOIN recetas r ON r.id = op.receta_id
                INNER JOIN almacenes ao ON ao.id = op.almacen_origen_id
                INNER JOIN almacenes ad ON ad.id = op.almacen_destino_id
                LEFT JOIN kardex_documentos ks ON ks.id = op.kardex_salida_id
                LEFT JOIN kardex_documentos ke ON ke.id = op.kardex_entrada_id
                LEFT JOIN usuarios uc ON uc.id = op.created_by
                LEFT JOIN usuarios uconf ON uconf.id = op.confirmado_by
                LEFT JOIN usuarios uanu ON uanu.id = op.anulado_by
                WHERE op.id = :id
                  AND op.empresa_id = :empresa_id
                  AND op.deleted_at IS NULL
                LIMIT 1' . ($forUpdate ? ' FOR UPDATE' : '');

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['id' => $id, 'empresa_id' => $empresaId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : null;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listarConsumos(int $ordenId, int $empresaId): array
    {
        $sql = 'SELECT
                    c.*,
                    i.sku AS item_sku,
                    i.nombre AS item_nombre,
                    i.controla_stock AS item_controla_stock,
                    i.controla_lote AS item_controla_lote,
                    i.es_envase_retornable AS item_es_envase_retornable,
                    i.unidad_base_id AS item_unidad_base_id,
                    i.costo_referencial AS item_costo_referencial,
                    u.nombre AS unidad_nombre,
                    u.abreviatura AS unidad_abrev,
                    ub.abreviatura AS unidad_base_abrev,
                    a.codigo AS almacen_codigo,
                    a.nombre AS almacen_nombre
                FROM orden_produccion_consumos c
                INNER JOIN items i ON i.id = c.item_id
                INNER JOIN unidades_medida u ON u.id = c.unidad_id
                INNER JOIN unidades_medida ub ON ub.id = i.unidad_base_id
                INNER JOIN almacenes a ON a.id = c.almacen_id
                WHERE c.orden_produccion_id = :orden_id
                  AND c.empresa_id = :empresa_id
                ORDER BY c.es_envase_retornable ASC, c.orden ASC, c.id ASC';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['orden_id' => $ordenId, 'empresa_id' => $empresaId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function generarSiguienteCodigo(int $empresaId, string $anio): string
    {
        $prefijo = sprintf('OP-%s-', $anio);
        $stmt = $this->pdo->prepare(
            "SELECT codigo_orden
             FROM ordenes_produccion
             WHERE empresa_id = :empresa_id
               AND codigo_orden LIKE :prefijo
             ORDER BY id DESC
             LIMIT 1
             FOR UPDATE"
        );
        $stmt->execute([
            'empresa_id' => $empresaId,
            'prefijo'    => $prefijo . '%',
        ]);
        $ultimo = $stmt->fetchColumn();
        $num = 1;
        if (is_string($ultimo) && preg_match('/(\d+)$/', $ultimo, $m)) {
            $num = ((int) $m[1]) + 1;
        }

        return sprintf('%s%06d', $prefijo, $num);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function crear(array $data): int
    {
        $sql = 'INSERT INTO ordenes_produccion (
                    empresa_id, sucursal_id, codigo_orden, receta_id, item_id,
                    almacen_origen_id, almacen_destino_id, fecha_produccion,
                    hora_inicio, hora_fin, cantidad_lotes, cantidad_planificada_base,
                    lote_codigo_pt, fecha_vencimiento_pt, observaciones,
                    origen, estado, created_by, updated_by
                ) VALUES (
                    :empresa_id, :sucursal_id, :codigo_orden, :receta_id, :item_id,
                    :almacen_origen_id, :almacen_destino_id, :fecha_produccion,
                    :hora_inicio, :hora_fin, :cantidad_lotes, :cantidad_planificada_base,
                    :lote_codigo_pt, :fecha_vencimiento_pt, :observaciones,
                    :origen, :estado, :created_by, :updated_by
                )';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'empresa_id'                => $data['empresa_id'],
            'sucursal_id'               => $data['sucursal_id'],
            'codigo_orden'              => $data['codigo_orden'],
            'receta_id'                 => $data['receta_id'],
            'item_id'                   => $data['item_id'],
            'almacen_origen_id'         => $data['almacen_origen_id'],
            'almacen_destino_id'        => $data['almacen_destino_id'],
            'fecha_produccion'          => $data['fecha_produccion'],
            'hora_inicio'               => $data['hora_inicio'],
            'hora_fin'                  => $data['hora_fin'],
            'cantidad_lotes'            => $data['cantidad_lotes'],
            'cantidad_planificada_base' => $data['cantidad_planificada_base'],
            'lote_codigo_pt'            => $data['lote_codigo_pt'],
            'fecha_vencimiento_pt'      => $data['fecha_vencimiento_pt'],
            'observaciones'             => $data['observaciones'],
            'origen'                    => $data['origen'] ?? 'MANUAL',
            'estado'                    => 'BORRADOR',
            'created_by'                => $data['created_by'],
            'updated_by'                => $data['created_by'],
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @param array<string, mixed> $data
     */
    public function actualizarBorrador(int $id, int $empresaId, array $data): void
    {
        $sql = "UPDATE ordenes_produccion
                SET sucursal_id = :sucursal_id,
                    receta_id = :receta_id,
                    item_id = :item_id,
                    almacen_origen_id = :almacen_origen_id,
                    almacen_destino_id = :almacen_destino_id,
                    fecha_produccion = :fecha_produccion,
                    hora_inicio = :hora_inicio,
                    hora_fin = :hora_fin,
                    cantidad_lotes = :cantidad_lotes,
                    cantidad_planificada_base = :cantidad_planificada_base,
                    lote_codigo_pt = :lote_codigo_pt,
                    fecha_vencimiento_pt = :fecha_vencimiento_pt,
                    observaciones = :observaciones,
                    updated_by = :updated_by
                WHERE id = :id
                  AND empresa_id = :empresa_id
                  AND estado = 'BORRADOR'
                  AND deleted_at IS NULL";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'sucursal_id'               => $data['sucursal_id'],
            'receta_id'                 => $data['receta_id'],
            'item_id'                   => $data['item_id'],
            'almacen_origen_id'         => $data['almacen_origen_id'],
            'almacen_destino_id'        => $data['almacen_destino_id'],
            'fecha_produccion'          => $data['fecha_produccion'],
            'hora_inicio'               => $data['hora_inicio'],
            'hora_fin'                  => $data['hora_fin'],
            'cantidad_lotes'            => $data['cantidad_lotes'],
            'cantidad_planificada_base' => $data['cantidad_planificada_base'],
            'lote_codigo_pt'            => $data['lote_codigo_pt'],
            'fecha_vencimiento_pt'      => $data['fecha_vencimiento_pt'],
            'observaciones'             => $data['observaciones'],
            'updated_by'                => $data['updated_by'],
            'id'                        => $id,
            'empresa_id'                => $empresaId,
        ]);
    }

    /**
     * @param array<int, array<string, mixed>> $consumos
     */
    public function sincronizarConsumos(int $ordenId, int $empresaId, array $consumos): void
    {
        $stmtDel = $this->pdo->prepare('DELETE FROM orden_produccion_consumos WHERE orden_produccion_id = :orden_id AND empresa_id = :empresa_id');
        $stmtDel->execute(['orden_id' => $ordenId, 'empresa_id' => $empresaId]);

        $stmtIns = $this->pdo->prepare(
            'INSERT INTO orden_produccion_consumos (
                empresa_id, orden_produccion_id, receta_item_id, item_id, almacen_id,
                unidad_id, item_unidad_id, factor_conversion, es_envase_retornable,
                porcentaje_merma_ref, cantidad_teorica_base, cantidad_real_ingresada,
                cantidad_real_base, lote_codigo, fecha_vencimiento, costo_unitario_base,
                costo_total, orden, notas
             ) VALUES (
                :empresa_id, :orden_produccion_id, :receta_item_id, :item_id, :almacen_id,
                :unidad_id, :item_unidad_id, :factor_conversion, :es_envase_retornable,
                :porcentaje_merma_ref, :cantidad_teorica_base, :cantidad_real_ingresada,
                :cantidad_real_base, :lote_codigo, :fecha_vencimiento, :costo_unitario_base,
                :costo_total, :orden, :notas
             )'
        );

        foreach (array_values($consumos) as $idx => $c) {
            $stmtIns->execute([
                'empresa_id'              => $empresaId,
                'orden_produccion_id'     => $ordenId,
                'receta_item_id'          => $c['receta_item_id'] ?? null,
                'item_id'                 => $c['item_id'],
                'almacen_id'              => $c['almacen_id'],
                'unidad_id'               => $c['unidad_id'],
                'item_unidad_id'          => $c['item_unidad_id'] ?? null,
                'factor_conversion'       => number_format((float) $c['factor_conversion'], 4, '.', ''),
                'es_envase_retornable'    => !empty($c['es_envase_retornable']) ? 1 : 0,
                'porcentaje_merma_ref'    => number_format((float) ($c['porcentaje_merma_ref'] ?? 0), 2, '.', ''),
                'cantidad_teorica_base'   => number_format((float) ($c['cantidad_teorica_base'] ?? 0), 4, '.', ''),
                'cantidad_real_ingresada' => number_format((float) $c['cantidad_real_ingresada'], 4, '.', ''),
                'cantidad_real_base'      => number_format((float) $c['cantidad_real_base'], 4, '.', ''),
                'lote_codigo'             => $c['lote_codigo'] ?? null,
                'fecha_vencimiento'       => $c['fecha_vencimiento'] ?? null,
                'costo_unitario_base'     => number_format((float) ($c['costo_unitario_base'] ?? 0), 4, '.', ''),
                'costo_total'             => number_format((float) ($c['costo_total'] ?? 0), 2, '.', ''),
                'orden'                   => $idx + 1,
                'notas'                   => ($c['notas'] ?? '') !== '' ? $c['notas'] : null,
            ]);
        }
    }

    public function actualizarConsumoConfirmado(
        int $consumoId,
        float $costoUnitarioBase,
        float $costoTotal,
        ?int $envaseMovimientoId = null,
        ?int $almacenId = null,
        ?float $cantidadRealIngresada = null,
        ?float $cantidadRealBase = null,
        ?string $loteCodigo = null,
        ?string $fechaVencimiento = null
    ): void {
        if ($almacenId !== null && $cantidadRealIngresada !== null && $cantidadRealBase !== null) {
            $stmt = $this->pdo->prepare(
                'UPDATE orden_produccion_consumos
                 SET almacen_id = :almacen_id,
                     cantidad_real_ingresada = :cant_ing,
                     cantidad_real_base = :cant_base,
                     lote_codigo = :lote,
                     fecha_vencimiento = :fvenc,
                     costo_unitario_base = :cu,
                     costo_total = :ct,
                     envase_movimiento_id = :env_mov
                 WHERE id = :id'
            );
            $stmt->execute([
                'almacen_id' => $almacenId,
                'cant_ing'   => number_format($cantidadRealIngresada, 4, '.', ''),
                'cant_base'  => number_format($cantidadRealBase, 4, '.', ''),
                'lote'       => $loteCodigo,
                'fvenc'      => $fechaVencimiento,
                'cu'         => number_format($costoUnitarioBase, 4, '.', ''),
                'ct'         => number_format($costoTotal, 2, '.', ''),
                'env_mov'    => $envaseMovimientoId,
                'id'         => $consumoId,
            ]);
            return;
        }

        $stmt = $this->pdo->prepare(
            'UPDATE orden_produccion_consumos
             SET costo_unitario_base = :cu,
                 costo_total = :ct,
                 envase_movimiento_id = :env_mov
             WHERE id = :id'
        );
        $stmt->execute([
            'cu'      => number_format($costoUnitarioBase, 4, '.', ''),
            'ct'      => number_format($costoTotal, 2, '.', ''),
            'env_mov' => $envaseMovimientoId,
            'id'      => $consumoId,
        ]);
    }

    public function registrarReversionEnvaseConsumo(int $consumoId, int $reversionMovId): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE orden_produccion_consumos
             SET envase_reversion_movimiento_id = :rev_id
             WHERE id = :id'
        );
        $stmt->execute([
            'rev_id' => $reversionMovId,
            'id'     => $consumoId,
        ]);
    }

    public function marcarConfirmada(
        int $ordenId,
        int $empresaId,
        int $almacenDestinoId,
        float $cantidadProducidaBase,
        ?string $loteCodigoPt,
        ?string $fechaVencimientoPt,
        float $costoTotalInsumos,
        float $costoUnitarioPt,
        ?int $kardexSalidaId,
        int $kardexEntradaId,
        int $usuarioId,
        string $ahora
    ): void {
        $stmt = $this->pdo->prepare(
            "UPDATE ordenes_produccion
             SET estado = 'CONFIRMADA',
                 almacen_destino_id = :alm_dest,
                 cantidad_producida_base = :cant_prod,
                 lote_codigo_pt = :lote_pt,
                 fecha_vencimiento_pt = :fvenc_pt,
                 costo_total_insumos = :costo_total,
                 costo_unitario_pt = :costo_unit,
                 kardex_salida_id = :k_sal,
                 kardex_entrada_id = :k_ent,
                 confirmado_by = :actor,
                 confirmado_at = :ahora,
                 updated_by = :actor2
             WHERE id = :id AND empresa_id = :empresa_id AND estado = 'BORRADOR'"
        );
        $stmt->execute([
            'alm_dest'    => $almacenDestinoId,
            'cant_prod'   => number_format($cantidadProducidaBase, 4, '.', ''),
            'lote_pt'     => $loteCodigoPt,
            'fvenc_pt'    => $fechaVencimientoPt,
            'costo_total' => number_format($costoTotalInsumos, 2, '.', ''),
            'costo_unit'  => number_format($costoUnitarioPt, 4, '.', ''),
            'k_sal'       => $kardexSalidaId,
            'k_ent'       => $kardexEntradaId,
            'actor'       => $usuarioId,
            'ahora'       => $ahora,
            'actor2'      => $usuarioId,
            'id'          => $ordenId,
            'empresa_id'  => $empresaId,
        ]);
    }

    public function marcarAnulada(int $ordenId, int $empresaId, int $usuarioId, string $motivo, string $ahora): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE ordenes_produccion
             SET estado = 'ANULADA',
                 anulado_by = :actor,
                 anulado_at = :ahora,
                 motivo_anulacion = :motivo,
                 updated_by = :actor2
             WHERE id = :id AND empresa_id = :empresa_id AND estado = 'CONFIRMADA'"
        );
        $stmt->execute([
            'actor'      => $usuarioId,
            'ahora'      => $ahora,
            'motivo'     => $motivo,
            'actor2'     => $usuarioId,
            'id'         => $ordenId,
            'empresa_id' => $empresaId,
        ]);
    }

    public function eliminarLogico(int $ordenId, int $empresaId, string $codigoArchivado, int $usuarioId): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE ordenes_produccion
             SET codigo_orden = :codigo_arch, deleted_at = NOW(), updated_by = :actor
             WHERE id = :id AND empresa_id = :empresa_id AND estado = 'BORRADOR' AND deleted_at IS NULL"
        );
        $stmt->execute([
            'codigo_arch' => $codigoArchivado,
            'actor'       => $usuarioId,
            'id'          => $ordenId,
            'empresa_id'  => $empresaId,
        ]);
    }
}
