<?php

declare(strict_types=1);

namespace App\Repositories\Ventas;

use App\Repositories\BaseRepository;
use PDO;

class VentaRepository extends BaseRepository
{
    /**
     * @param array<int, int> $almacenesPermitidosIds
     * @param array{q?: string, estado?: string, tercero_id?: int, fecha_desde?: string, fecha_hasta?: string} $filtros
     * @return array{
     *     items: array<int, array<string, mixed>>,
     *     meta: array{page: int, per_page: int, total: int, last_page: int},
     *     resumen: array{total_docs: int, borradores: int, confirmadas_mes: int, monto_mes: float}
     * }
     */
    public function paginar(
        int $empresaId,
        array $almacenesPermitidosIds,
        array $filtros,
        int $page,
        int $perPage,
        string $inicioMes
    ): array {
        $pag = $this->normalizarPaginacion($page, $perPage);
        [$whereSql, $params] = $this->construirWhere($empresaId, $almacenesPermitidosIds, $filtros);

        $stmtTotal = $this->pdo->prepare(
            "SELECT COUNT(*)
             FROM ventas v
             LEFT JOIN terceros t ON t.id = v.tercero_id AND t.deleted_at IS NULL
             LEFT JOIN almacenes a ON a.id = v.almacen_origen_id
             WHERE {$whereSql}"
        );
        $stmtTotal->execute($params);
        $total = (int) $stmtTotal->fetchColumn();

        $meta = $this->construirMetaPaginacion($pag['page'], $pag['per_page'], $total);
        $offset = ($meta['page'] - 1) * $meta['per_page'];

        $sql = "SELECT
                    v.*,
                    COALESCE(t.nombre_completo, v.prospecto_nombre) AS cliente_nombre,
                    COALESCE(t.tipo_documento, v.prospecto_tipo_doc) AS cliente_tipo_doc,
                    COALESCE(t.numero_documento, t.codigo_interno, v.prospecto_documento) AS cliente_documento,
                    COALESCE(t.codigo_interno, '') AS cliente_codigo_interno,
                    COALESCE(t.telefono, '') AS cliente_telefono,
                    COALESCE(t.direccion, '') AS cliente_direccion,
                    COALESCE(t.requiere_regularizacion_fiscal, 0) AS cliente_sin_doc,
                    a.codigo AS almacen_codigo,
                    a.nombre AS almacen_nombre,
                    kd.codigo_documento AS kardex_codigo,
                    COALESCE(kx_agg.almacenes_count, IF(v.almacen_origen_id IS NOT NULL, 1, 0)) AS almacenes_count,
                    COALESCE(kx_agg.kardex_count, IF(v.kardex_documento_id IS NOT NULL, 1, 0)) AS kardex_count,
                    COALESCE(kx_agg.kardex_codigos, kd.codigo_documento) AS kardex_codigos,
                    COALESCE(det.lineas_count, 0) AS total_items,
                    COALESCE(adj.adjuntos_count, 0) AS adjuntos_count,
                    u.usuario AS actor_usuario,
                    CONCAT(COALESCE(ut.nombres, u.nombres), ' ', COALESCE(ut.apellido_paterno, u.apellidos)) AS actor_nombre
                FROM ventas v
                LEFT JOIN terceros t ON t.id = v.tercero_id AND t.deleted_at IS NULL
                LEFT JOIN almacenes a ON a.id = v.almacen_origen_id
                LEFT JOIN kardex_documentos kd ON kd.id = v.kardex_documento_id
                LEFT JOIN (
                    SELECT
                        referencia_id,
                        COUNT(DISTINCT almacen_origen_id) AS almacenes_count,
                        COUNT(*) AS kardex_count,
                        GROUP_CONCAT(codigo_documento ORDER BY id ASC SEPARATOR ', ') AS kardex_codigos
                    FROM kardex_documentos
                    WHERE empresa_id = :kx_emp
                      AND referencia_tipo = 'VENTA'
                      AND tipo_operacion <> 'ANULACION'
                    GROUP BY referencia_id
                ) kx_agg ON kx_agg.referencia_id = v.id
                LEFT JOIN (
                    SELECT venta_id, COUNT(*) AS lineas_count
                    FROM venta_detalles
                    GROUP BY venta_id
                ) det ON det.venta_id = v.id
                LEFT JOIN (
                    SELECT entidad_id, COUNT(*) AS adjuntos_count
                    FROM documento_adjuntos
                    WHERE empresa_id = :adj_emp
                      AND entidad_tipo = 'VENTA'
                      AND deleted_at IS NULL
                    GROUP BY entidad_id
                ) adj ON adj.entidad_id = v.id
                LEFT JOIN usuarios u ON u.id = v.created_by
                LEFT JOIN terceros ut ON ut.id = u.tercero_id AND ut.deleted_at IS NULL
                WHERE {$whereSql}
                ORDER BY
                    CASE v.estado WHEN 'BORRADOR' THEN 0 WHEN 'PROFORMA' THEN 0 WHEN 'CONFIRMADO' THEN 1 ELSE 2 END ASC,
                    v.fecha_emision DESC,
                    v.id DESC
                LIMIT :limit OFFSET :offset";

        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':kx_emp', $empresaId, PDO::PARAM_INT);
        $stmt->bindValue(':adj_emp', $empresaId, PDO::PARAM_INT);
        foreach ($params as $k => $v) {
            $stmt->bindValue(':' . $k, $v);
        }
        $stmt->bindValue(':limit', $meta['per_page'], PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

        [$almCond, $almParams] = $this->construirCondicionAlmacenes($almacenesPermitidosIds, 'res_a_');
        $stmtRes = $this->pdo->prepare(
            "SELECT
                COUNT(*) AS total_docs,
                SUM(CASE WHEN v.estado = 'BORRADOR' THEN 1 ELSE 0 END) AS borradores,
                SUM(CASE WHEN v.estado = 'PROFORMA' THEN 1 ELSE 0 END) AS proformas,
                SUM(CASE WHEN v.estado = 'CONFIRMADO' AND v.fecha_emision >= :inicio_mes1 THEN 1 ELSE 0 END) AS confirmadas_mes,
                COALESCE(SUM(CASE WHEN v.estado = 'CONFIRMADO' AND v.fecha_emision >= :inicio_mes2 THEN v.total_pen ELSE 0 END), 0) AS monto_mes
             FROM ventas v
             WHERE v.empresa_id = :emp
               AND v.deleted_at IS NULL
               AND {$almCond}"
        );
        $stmtRes->execute(array_merge([
            'emp'         => $empresaId,
            'inicio_mes1' => $inicioMes,
            'inicio_mes2' => $inicioMes,
        ], $almParams));
        $r = $stmtRes->fetch(PDO::FETCH_ASSOC) ?: [];

        return [
            'items'   => $items,
            'meta'    => $meta,
            'resumen' => [
                'total_docs'      => (int) ($r['total_docs'] ?? 0),
                'borradores'      => (int) ($r['borradores'] ?? 0),
                'proformas'       => (int) ($r['proformas'] ?? 0),
                'confirmadas_mes' => (int) ($r['confirmadas_mes'] ?? 0),
                'monto_mes'       => (float) ($r['monto_mes'] ?? 0),
            ],
        ];
    }

    /**
     * @param array<int, int> $almacenesPermitidosIds
     * @param array{q?: string, estado?: string, tercero_id?: int, fecha_desde?: string, fecha_hasta?: string} $filtros
     * @return array<int, array<string, mixed>>
     */
    public function listarParaExportar(
        int $empresaId,
        array $almacenesPermitidosIds,
        array $filtros,
        int $limit = 3000
    ): array {
        [$whereSql, $params] = $this->construirWhere($empresaId, $almacenesPermitidosIds, $filtros);

        $sql = "SELECT
                    v.*,
                    COALESCE(t.nombre_completo, v.prospecto_nombre) AS cliente_nombre,
                    COALESCE(t.tipo_documento, v.prospecto_tipo_doc) AS cliente_tipo_doc,
                    COALESCE(t.numero_documento, v.prospecto_documento) AS cliente_documento,
                    a.codigo AS almacen_codigo,
                    a.nombre AS almacen_nombre,
                    kd.codigo_documento AS kardex_codigo
                FROM ventas v
                LEFT JOIN terceros t ON t.id = v.tercero_id AND t.deleted_at IS NULL
                LEFT JOIN almacenes a ON a.id = v.almacen_origen_id
                LEFT JOIN kardex_documentos kd ON kd.id = v.kardex_documento_id
                WHERE {$whereSql}
                ORDER BY v.fecha_emision DESC, v.id DESC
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
    public function buscarPorId(int $id, int $empresaId, bool $forUpdate = false): ?array
    {
        $lock = $forUpdate ? ' FOR UPDATE' : '';
        $sql = "SELECT
                    v.*,
                    COALESCE(t.nombre_completo, v.prospecto_nombre) AS cliente_nombre,
                    COALESCE(t.tipo_documento, v.prospecto_tipo_doc) AS cliente_tipo_doc,
                    COALESCE(t.numero_documento, t.codigo_interno, v.prospecto_documento) AS cliente_documento,
                    COALESCE(t.codigo_interno, '') AS cliente_codigo_interno,
                    COALESCE(t.telefono, '') AS cliente_telefono,
                    COALESCE(t.direccion, '') AS cliente_direccion,
                    COALESCE(t.requiere_regularizacion_fiscal, 0) AS cliente_sin_doc,
                    a.codigo AS almacen_codigo,
                    a.nombre AS almacen_nombre,
                    s.nombre AS sucursal_nombre,
                    kd.codigo_documento AS kardex_codigo,
                    u.usuario AS actor_usuario,
                    CONCAT(COALESCE(ut.nombres, u.nombres), ' ', COALESCE(ut.apellido_paterno, u.apellidos)) AS actor_nombre,
                    uc.usuario AS confirmado_usuario,
                    ua.usuario AS anulado_usuario
                FROM ventas v
                LEFT JOIN terceros t ON t.id = v.tercero_id AND t.deleted_at IS NULL
                INNER JOIN sucursales s ON s.id = v.sucursal_id
                LEFT JOIN almacenes a ON a.id = v.almacen_origen_id
                LEFT JOIN kardex_documentos kd ON kd.id = v.kardex_documento_id
                LEFT JOIN usuarios u ON u.id = v.created_by
                LEFT JOIN terceros ut ON ut.id = u.tercero_id AND ut.deleted_at IS NULL
                LEFT JOIN usuarios uc ON uc.id = v.confirmado_by
                LEFT JOIN usuarios ua ON ua.id = v.anulado_by
                WHERE v.id = :id
                  AND v.empresa_id = :empresa_id
                  AND v.deleted_at IS NULL
                LIMIT 1{$lock}";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['id' => $id, 'empresa_id' => $empresaId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : null;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listarDetalles(int $ventaId, int $empresaId): array
    {
        $sql = "SELECT
                    d.*,
                    i.sku,
                    i.nombre AS item_nombre,
                    i.controla_lote,
                    i.es_envase_retornable,
                    COALESCE(i.peso_unitario_kg, 0) AS peso_unitario_kg,
                    COALESCE(i.precio_referencial, 0) AS precio_referencial,
                    u.codigo AS unidad_codigo,
                    u.nombre AS unidad_nombre,
                    u.abreviatura AS unidad_abrev,
                    ub.abreviatura AS unidad_base_abrev,
                    iu.etiqueta AS presentacion_etiqueta,
                    COALESCE(ic.nombre, '') AS categoria_nombre,
                    da.codigo AS almacen_codigo,
                    da.nombre AS almacen_nombre
                FROM venta_detalles d
                INNER JOIN items i ON i.id = d.item_id
                LEFT JOIN item_categorias ic ON ic.id = i.categoria_id
                INNER JOIN unidades_medida u ON u.id = d.unidad_id
                INNER JOIN unidades_medida ub ON ub.id = i.unidad_base_id
                LEFT JOIN item_unidades iu ON iu.id = d.item_unidad_id
                LEFT JOIN almacenes da ON da.id = d.almacen_id
                WHERE d.venta_id = :venta_id
                  AND d.empresa_id = :empresa_id
                ORDER BY d.id ASC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['venta_id' => $ventaId, 'empresa_id' => $empresaId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function generarSiguienteCodigo(int $empresaId, string $anio): string
    {
        $like = sprintf('VNT-%s-%%', $anio);
        $stmt = $this->pdo->prepare(
            "SELECT COALESCE(
                MAX(CAST(SUBSTRING_INDEX(SUBSTRING_INDEX(codigo_venta, '__D', 1), '-', -1) AS UNSIGNED)),
                0
             )
             FROM ventas
             WHERE empresa_id = :empresa_id
               AND codigo_venta LIKE :prefijo
             FOR UPDATE"
        );
        $stmt->execute(['empresa_id' => $empresaId, 'prefijo' => $like]);
        $maxSeq = (int) $stmt->fetchColumn();

        return sprintf('VNT-%s-%06d', $anio, $maxSeq + 1);
    }

    /**
     * Autogenera serie y número correlativo (`NV-XXXXXX` o `PRO-XXXXXX`).
     *
     * @return array{serie: string, numero: string}
     */
    public function generarSiguienteComprobante(int $empresaId, string $serie = 'NV'): array
    {
        $serieNorm = strtoupper(trim($serie)) === 'PRO' ? 'PRO' : 'NV';
        $stmt = $this->pdo->prepare(
            "SELECT COALESCE(MAX(CAST(numero_comprobante AS UNSIGNED)), 0)
             FROM ventas
             WHERE empresa_id = :empresa_id
               AND serie_comprobante = :serie
               AND numero_comprobante REGEXP '^[0-9]+$'
             FOR UPDATE"
        );
        $stmt->execute([
            'empresa_id' => $empresaId,
            'serie'      => $serieNorm,
        ]);
        $maxNum = (int) $stmt->fetchColumn();

        return [
            'serie'  => $serieNorm,
            'numero' => sprintf('%06d', $maxNum + 1),
        ];
    }

    public function actualizarComprobante(int $id, int $empresaId, string $serie, string $numero, int $actorId): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE ventas
             SET serie_comprobante = :serie,
                 numero_comprobante = :numero,
                 updated_by = :updated_by
             WHERE id = :id AND empresa_id = :empresa_id AND deleted_at IS NULL"
        );
        $stmt->execute([
            'serie'      => $serie,
            'numero'     => $numero,
            'updated_by' => $actorId,
            'id'         => $id,
            'empresa_id' => $empresaId,
        ]);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function crear(array $data): int
    {
        $sql = "INSERT INTO ventas (
                    empresa_id, sucursal_id, almacen_origen_id, tercero_id,
                    prospecto_tipo_doc, prospecto_documento, prospecto_nombre, prospecto_datos_json,
                    codigo_venta,
                    tipo_comprobante, serie_comprobante, numero_comprobante,
                    fecha_emision, fecha_vencimiento, condicion_pago, estado_pago, es_bonificacion, motivo_bonificacion, monto_pagado,
                    moneda, tipo_cambio_snapshot,
                    modo_igv, igv_porcentaje, subtotal_neto, igv_monto, total, total_pen, peso_total_kg,
                    observaciones, origen, estado, created_by, updated_by
                ) VALUES (
                    :empresa_id, :sucursal_id, :almacen_origen_id, :tercero_id,
                    :prospecto_tipo_doc, :prospecto_documento, :prospecto_nombre, :prospecto_datos_json,
                    :codigo_venta,
                    :tipo_comprobante, :serie_comprobante, :numero_comprobante,
                    :fecha_emision, :fecha_vencimiento, :condicion_pago, :estado_pago, :es_bonificacion, :motivo_bonificacion, :monto_pagado,
                    :moneda, :tipo_cambio_snapshot,
                    :modo_igv, :igv_porcentaje, :subtotal_neto, :igv_monto, :total, :total_pen, :peso_total_kg,
                    :observaciones, :origen, :estado, :created_by, :updated_by
                )";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'empresa_id'           => $data['empresa_id'],
            'sucursal_id'          => $data['sucursal_id'],
            'almacen_origen_id'    => $data['almacen_origen_id'],
            'tercero_id'           => $data['tercero_id'],
            'prospecto_tipo_doc'   => $data['prospecto_tipo_doc'] ?? null,
            'prospecto_documento'  => $data['prospecto_documento'] ?? null,
            'prospecto_nombre'     => $data['prospecto_nombre'] ?? null,
            'prospecto_datos_json' => $data['prospecto_datos_json'] ?? null,
            'codigo_venta'         => $data['codigo_venta'],
            'tipo_comprobante'     => $data['tipo_comprobante'],
            'serie_comprobante'    => $data['serie_comprobante'],
            'numero_comprobante'   => $data['numero_comprobante'],
            'fecha_emision'        => $data['fecha_emision'],
            'fecha_vencimiento'    => $data['fecha_vencimiento'],
            'condicion_pago'       => $data['condicion_pago'],
            'estado_pago'          => $data['estado_pago'] ?? 'PENDIENTE',
            'es_bonificacion'      => !empty($data['es_bonificacion']) ? 1 : 0,
            'motivo_bonificacion'  => $data['motivo_bonificacion'] ?? null,
            'monto_pagado'         => $data['monto_pagado'] ?? '0.00',
            'moneda'               => $data['moneda'] ?? 'PEN',
            'tipo_cambio_snapshot' => $data['tipo_cambio_snapshot'] ?? '1.0000',
            'modo_igv'             => $data['modo_igv'],
            'igv_porcentaje'       => $data['igv_porcentaje'],
            'subtotal_neto'        => $data['subtotal_neto'],
            'igv_monto'            => $data['igv_monto'],
            'total'                => $data['total'],
            'total_pen'            => $data['total_pen'],
            'peso_total_kg'        => $data['peso_total_kg'] ?? '0.0000',
            'observaciones'        => $data['observaciones'],
            'origen'               => $data['origen'] ?? 'MANUAL',
            'estado'               => $data['estado'] ?? 'BORRADOR',
            'created_by'           => $data['created_by'],
            'updated_by'           => $data['created_by'],
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @param array<string, mixed> $data
     */
    public function actualizarBorrador(int $id, int $empresaId, array $data): void
    {
        $sql = "UPDATE ventas SET
                    sucursal_id = :sucursal_id,
                    almacen_origen_id = :almacen_origen_id,
                    tercero_id = :tercero_id,
                    prospecto_tipo_doc = :prospecto_tipo_doc,
                    prospecto_documento = :prospecto_documento,
                    prospecto_nombre = :prospecto_nombre,
                    prospecto_datos_json = :prospecto_datos_json,
                    tipo_comprobante = :tipo_comprobante,
                    serie_comprobante = :serie_comprobante,
                    numero_comprobante = :numero_comprobante,
                    fecha_emision = :fecha_emision,
                    fecha_vencimiento = :fecha_vencimiento,
                    condicion_pago = :condicion_pago,
                    es_bonificacion = :es_bonificacion,
                    motivo_bonificacion = :motivo_bonificacion,
                    estado_pago = :estado_pago,
                    monto_pagado = :monto_pagado,
                    moneda = :moneda,
                    tipo_cambio_snapshot = :tipo_cambio_snapshot,
                    modo_igv = :modo_igv,
                    igv_porcentaje = :igv_porcentaje,
                    subtotal_neto = :subtotal_neto,
                    igv_monto = :igv_monto,
                    total = :total,
                    total_pen = :total_pen,
                    peso_total_kg = :peso_total_kg,
                    observaciones = :observaciones,
                    estado = :estado,
                    updated_by = :updated_by
                WHERE id = :id AND empresa_id = :empresa_id AND estado IN ('BORRADOR', 'PROFORMA') AND deleted_at IS NULL";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'sucursal_id'          => $data['sucursal_id'],
            'almacen_origen_id'    => $data['almacen_origen_id'],
            'tercero_id'           => $data['tercero_id'],
            'prospecto_tipo_doc'   => $data['prospecto_tipo_doc'] ?? null,
            'prospecto_documento'  => $data['prospecto_documento'] ?? null,
            'prospecto_nombre'     => $data['prospecto_nombre'] ?? null,
            'prospecto_datos_json' => $data['prospecto_datos_json'] ?? null,
            'tipo_comprobante'     => $data['tipo_comprobante'],
            'serie_comprobante'    => $data['serie_comprobante'],
            'numero_comprobante'   => $data['numero_comprobante'],
            'fecha_emision'        => $data['fecha_emision'],
            'fecha_vencimiento'    => $data['fecha_vencimiento'],
            'condicion_pago'       => $data['condicion_pago'],
            'estado_pago'          => $data['estado_pago'] ?? 'PENDIENTE',
            'es_bonificacion'      => !empty($data['es_bonificacion']) ? 1 : 0,
            'motivo_bonificacion'  => $data['motivo_bonificacion'] ?? null,
            'monto_pagado'         => $data['monto_pagado'] ?? '0.00',
            'moneda'               => $data['moneda'] ?? 'PEN',
            'tipo_cambio_snapshot' => $data['tipo_cambio_snapshot'] ?? '1.0000',
            'modo_igv'             => $data['modo_igv'],
            'igv_porcentaje'       => $data['igv_porcentaje'],
            'subtotal_neto'        => $data['subtotal_neto'],
            'igv_monto'            => $data['igv_monto'],
            'total'                => $data['total'],
            'total_pen'            => $data['total_pen'],
            'peso_total_kg'        => $data['peso_total_kg'] ?? '0.0000',
            'observaciones'        => $data['observaciones'],
            'estado'               => $data['estado'] ?? 'BORRADOR',
            'updated_by'           => $data['updated_by'],
            'id'                   => $id,
            'empresa_id'           => $empresaId,
        ]);
    }

    /**
     * @param array<int, array<string, mixed>> $lineas
     */
    public function reemplazarDetalles(int $ventaId, int $empresaId, array $lineas): void
    {
        $stmtDel = $this->pdo->prepare('DELETE FROM venta_detalles WHERE venta_id = :venta_id AND empresa_id = :empresa_id');
        $stmtDel->execute(['venta_id' => $ventaId, 'empresa_id' => $empresaId]);

        $stmtIns = $this->pdo->prepare(
            'INSERT INTO venta_detalles (
                empresa_id, venta_id, item_id, unidad_id, item_unidad_id,
                factor_conversion, cantidad, cantidad_bonificada, tipo_linea, motivo_bonificacion, cantidad_base,
                precio_unitario_ingresado, precio_unitario_base,
                subtotal_neto, igv_monto, total_linea, peso_subtotal_kg,
                lote_codigo, controla_stock
            ) VALUES (
                :empresa_id, :venta_id, :item_id, :unidad_id, :item_unidad_id,
                :factor_conversion, :cantidad, :cantidad_bonificada, :tipo_linea, :motivo_bonificacion, :cantidad_base,
                :precio_unitario_ingresado, :precio_unitario_base,
                :subtotal_neto, :igv_monto, :total_linea, :peso_subtotal_kg,
                :lote_codigo, :controla_stock
            )'
        );

        foreach ($lineas as $ln) {
            $stmtIns->execute([
                'empresa_id'                  => $empresaId,
                'venta_id'                    => $ventaId,
                'item_id'                     => $ln['item_id'],
                'unidad_id'                   => $ln['unidad_id'],
                'item_unidad_id'              => $ln['item_unidad_id'],
                'factor_conversion'           => $ln['factor_conversion'],
                'cantidad'                    => $ln['cantidad'],
                'cantidad_bonificada'         => $ln['cantidad_bonificada'] ?? '0.0000',
                'tipo_linea'                  => $ln['tipo_linea'] ?? 'REGULAR',
                'motivo_bonificacion'         => $ln['motivo_bonificacion'] ?? null,
                'cantidad_base'               => $ln['cantidad_base'],
                'precio_unitario_ingresado' => $ln['precio_unitario_ingresado'],
                'precio_unitario_base'        => $ln['precio_unitario_base'],
                'subtotal_neto'               => $ln['subtotal_neto'],
                'igv_monto'                   => $ln['igv_monto'],
                'total_linea'                 => $ln['total_linea'],
                'peso_subtotal_kg'            => $ln['peso_subtotal_kg'] ?? '0.0000',
                'lote_codigo'                 => $ln['lote_codigo'],
                'controla_stock'              => $ln['controla_stock'] ? 1 : 0,
            ]);
        }
    }

    public function actualizarAlmacenDetalle(int $detalleId, int $ventaId, int $empresaId, ?int $almacenId): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE venta_detalles
             SET almacen_id = :almacen_id
             WHERE id = :id AND venta_id = :venta_id AND empresa_id = :empresa_id'
        );
        $stmt->execute([
            'almacen_id' => $almacenId,
            'id'         => $detalleId,
            'venta_id'   => $ventaId,
            'empresa_id' => $empresaId,
        ]);
    }

    public function marcarConfirmada(int $id, int $empresaId, ?int $kardexDocId, int $actorId, ?string $fechaDespacho = null, string $estadoPago = 'PENDIENTE'): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE ventas SET
                estado = 'CONFIRMADO',
                estado_pago = :estado_pago,
                kardex_documento_id = :kardex_doc_id,
                fecha_despacho = :fecha_despacho,
                confirmado_by = :actor_id,
                confirmado_at = NOW(),
                updated_by = :updated_by
             WHERE id = :id AND empresa_id = :empresa_id"
        );
        $stmt->execute([
            'estado_pago'    => $estadoPago,
            'kardex_doc_id'  => $kardexDocId,
            'fecha_despacho' => $fechaDespacho,
            'actor_id'       => $actorId,
            'updated_by'     => $actorId,
            'id'             => $id,
            'empresa_id'     => $empresaId,
        ]);
    }

    public function marcarAnulada(int $id, int $empresaId, int $actorId, string $motivo): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE ventas SET
                estado = 'ANULADO',
                anulado_by = :actor_id,
                anulado_at = NOW(),
                motivo_anulacion = :motivo,
                updated_by = :updated_by
             WHERE id = :id AND empresa_id = :empresa_id"
        );
        $stmt->execute([
            'actor_id'   => $actorId,
            'motivo'     => $motivo,
            'updated_by' => $actorId,
            'id'         => $id,
            'empresa_id' => $empresaId,
        ]);
    }

    public function eliminarBorradorLogico(int $id, int $empresaId, string $codigoArchivado, int $actorId): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE ventas SET
                codigo_venta = :codigo_arch,
                deleted_at = NOW(),
                updated_by = :actor_id
             WHERE id = :id AND empresa_id = :empresa_id AND estado IN ('BORRADOR', 'PROFORMA') AND deleted_at IS NULL"
        );
        $stmt->execute([
            'codigo_arch' => $codigoArchivado,
            'actor_id'    => $actorId,
            'id'          => $id,
            'empresa_id'  => $empresaId,
        ]);
    }

    public function marcarRechazada(int $id, int $empresaId, int $actorId, string $motivo): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE ventas SET
                estado = 'RECHAZADA',
                anulado_by = :actor_id,
                anulado_at = NOW(),
                motivo_anulacion = :motivo,
                updated_by = :updated_by
             WHERE id = :id AND empresa_id = :empresa_id AND estado = 'PROFORMA' AND deleted_at IS NULL"
        );
        $stmt->execute([
            'actor_id'   => $actorId,
            'motivo'     => $motivo !== '' ? $motivo : 'Proforma rechazada / abandonada',
            'updated_by' => $actorId,
            'id'         => $id,
            'empresa_id' => $empresaId,
        ]);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function vincularTercero(int $id, int $empresaId, int $terceroId, int $actorId): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE ventas SET
                tercero_id = :tercero_id,
                prospecto_tipo_doc = NULL,
                prospecto_documento = NULL,
                prospecto_nombre = NULL,
                prospecto_datos_json = NULL,
                updated_by = :updated_by
             WHERE id = :id AND empresa_id = :empresa_id AND estado IN ('BORRADOR', 'PROFORMA') AND deleted_at IS NULL"
        );
        $stmt->execute([
            'tercero_id' => $terceroId,
            'updated_by' => $actorId,
            'id'         => $id,
            'empresa_id' => $empresaId,
        ]);
    }

    public function actualizarRevalidacionProforma(int $id, int $empresaId, array $data): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE ventas SET
                fecha_emision = :fecha_emision,
                fecha_vencimiento = :fecha_vencimiento,
                subtotal_neto = :subtotal_neto,
                igv_monto = :igv_monto,
                total = :total,
                total_pen = :total_pen,
                peso_total_kg = :peso_total_kg,
                updated_by = :updated_by
             WHERE id = :id AND empresa_id = :empresa_id AND estado IN ('BORRADOR', 'PROFORMA') AND deleted_at IS NULL"
        );
        $stmt->execute([
            'fecha_emision'     => $data['fecha_emision'],
            'fecha_vencimiento' => $data['fecha_vencimiento'],
            'subtotal_neto'     => $data['subtotal_neto'],
            'igv_monto'         => $data['igv_monto'],
            'total'             => $data['total'],
            'total_pen'         => $data['total_pen'],
            'peso_total_kg'     => $data['peso_total_kg'],
            'updated_by'        => $data['updated_by'],
            'id'                => $id,
            'empresa_id'        => $empresaId,
        ]);
    }

    /**
     * @param array<int, int> $almacenesPermitidosIds
     * @param array<string, mixed> $filtros
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function construirWhere(int $empresaId, array $almacenesPermitidosIds, array $filtros): array
    {
        [$almCond, $almParams] = $this->construirCondicionAlmacenes($almacenesPermitidosIds, 'vnt_a_');
        $where = [
            'v.empresa_id = :empresa_id',
            'v.deleted_at IS NULL',
            $almCond,
        ];
        $params = array_merge(['empresa_id' => $empresaId], $almParams);

        $q = trim((string) ($filtros['q'] ?? ''));
        if ($q !== '') {
            $where[] = "(v.codigo_venta LIKE :q_cod
                OR CONCAT(COALESCE(v.serie_comprobante, ''), '-', COALESCE(v.numero_comprobante, '')) LIKE :q_comp
                OR COALESCE(t.nombre_completo, v.prospecto_nombre, '') LIKE :q_cli
                OR COALESCE(t.numero_documento, v.prospecto_documento, '') LIKE :q_doc
                OR COALESCE(v.observaciones, '') LIKE :q_obs)";
            $like = '%' . $q . '%';
            $params['q_cod'] = $like;
            $params['q_comp'] = $like;
            $params['q_cli'] = $like;
            $params['q_doc'] = $like;
            $params['q_obs'] = $like;
        }

        $estado = strtoupper(trim((string) ($filtros['estado'] ?? '')));
        if (in_array($estado, ['BORRADOR', 'PROFORMA', 'CONFIRMADO', 'ANULADO', 'RECHAZADA'], true)) {
            $where[] = 'v.estado = :estado';
            $params['estado'] = $estado;
        }

        $tipoDoc = strtoupper(trim((string) ($filtros['tipo_doc'] ?? '')));
        if ($tipoDoc === 'VENTAS') {
            $where[] = "v.estado IN ('BORRADOR', 'CONFIRMADO', 'ANULADO')";
        } elseif ($tipoDoc === 'PROFORMAS') {
            $where[] = "v.estado IN ('PROFORMA', 'RECHAZADA')";
        }

        $terceroId = (int) ($filtros['tercero_id'] ?? 0);
        if ($terceroId > 0) {
            $where[] = 'v.tercero_id = :tercero_id';
            $params['tercero_id'] = $terceroId;
        }

        $desde = trim((string) ($filtros['fecha_desde'] ?? ''));
        if ($desde !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $desde)) {
            $where[] = 'v.fecha_emision >= :fecha_desde';
            $params['fecha_desde'] = $desde;
        }

        $hasta = trim((string) ($filtros['fecha_hasta'] ?? ''));
        if ($hasta !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $hasta)) {
            $where[] = 'v.fecha_emision <= :fecha_hasta';
            $params['fecha_hasta'] = $hasta;
        }

        return [implode(' AND ', $where), $params];
    }

    /**
     * @param array<int, int> $ids
     * @return array{0: string, 1: array<string, int>}
     */
    private function construirCondicionAlmacenes(array $ids, string $prefix): array
    {
        if (empty($ids)) {
            return ['v.almacen_origen_id IS NULL', []];
        }

        $phs = [];
        $params = [];
        foreach (array_values($ids) as $idx => $id) {
            $k = $prefix . $idx;
            $phs[] = ':' . $k;
            $params[$k] = (int) $id;
        }

        return [sprintf('(v.almacen_origen_id IS NULL OR v.almacen_origen_id IN (%s))', implode(', ', $phs)), $params];
    }

    /**
     * Suma el saldo pendiente por cobrar (en PEN) de ventas confirmadas de un tercero.
     */
    public function sumarSaldoPendientePorTercero(int $empresaId, int $terceroId, ?int $excluirVentaId = null): float
    {
        $sql = "SELECT COALESCE(SUM(
                    CASE
                        WHEN v.moneda = 'USD' THEN (v.total - v.monto_pagado) * COALESCE(v.tipo_cambio_snapshot, 1)
                        ELSE (v.total - v.monto_pagado)
                    END
                ), 0)
                FROM ventas v
                WHERE v.empresa_id = :empresa_id
                  AND v.tercero_id = :tercero_id
                  AND v.deleted_at IS NULL
                  AND v.estado = 'CONFIRMADO'
                  AND v.estado_pago IN ('PENDIENTE', 'PARCIAL')";
        $params = [
            'empresa_id' => $empresaId,
            'tercero_id' => $terceroId,
        ];
        if ($excluirVentaId !== null && $excluirVentaId > 0) {
            $sql .= ' AND v.id <> :excluir_id';
            $params['excluir_id'] = $excluirVentaId;
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return round((float) $stmt->fetchColumn(), 2);
    }
}