<?php

declare(strict_types=1);

namespace App\Repositories\Compras;

use App\Repositories\BaseRepository;
use PDO;

class CompraRepository extends BaseRepository
{
    /**
     * Pagina compras respetando alcance físico de almacenes cuando la compra tiene almacén destino.
     *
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
             FROM compras c
             INNER JOIN terceros t ON t.id = c.tercero_id
             LEFT JOIN almacenes a ON a.id = c.almacen_destino_id
             WHERE {$whereSql}"
        );
        $stmtTotal->execute($params);
        $total = (int) $stmtTotal->fetchColumn();

        $meta = $this->construirMetaPaginacion($pag['page'], $pag['per_page'], $total);
        $offset = ($meta['page'] - 1) * $meta['per_page'];

        $sql = "SELECT
                    c.*,
                    con.codigo AS concepto_codigo,
                    con.nombre AS concepto_nombre,
                    t.nombre_completo AS proveedor_nombre,
                    t.tipo_documento AS proveedor_tipo_doc,
                    t.numero_documento AS proveedor_documento,
                    a.codigo AS almacen_codigo,
                    a.nombre AS almacen_nombre,
                    kd.codigo_documento AS kardex_codigo,
                    COALESCE(kx_agg.almacenes_count, IF(c.almacen_destino_id IS NOT NULL, 1, 0)) AS almacenes_count,
                    COALESCE(kx_agg.kardex_count, IF(c.kardex_documento_id IS NOT NULL, 1, 0)) AS kardex_count,
                    COALESCE(kx_agg.kardex_codigos, kd.codigo_documento) AS kardex_codigos,
                    COALESCE(det.lineas_count, 0) AS total_items,
                    COALESCE(adj.adjuntos_count, 0) AS adjuntos_count,
                    u.usuario AS actor_usuario,
                    CONCAT(COALESCE(ut.nombres, u.nombres), ' ', COALESCE(ut.apellido_paterno, u.apellidos)) AS actor_nombre
                FROM compras c
                INNER JOIN terceros t ON t.id = c.tercero_id
                LEFT JOIN tesoreria_conceptos con ON con.id = c.concepto_id
                LEFT JOIN almacenes a ON a.id = c.almacen_destino_id
                LEFT JOIN kardex_documentos kd ON kd.id = c.kardex_documento_id
                LEFT JOIN (
                    SELECT
                        referencia_id,
                        COUNT(DISTINCT almacen_destino_id) AS almacenes_count,
                        COUNT(*) AS kardex_count,
                        GROUP_CONCAT(codigo_documento ORDER BY id ASC SEPARATOR ', ') AS kardex_codigos
                    FROM kardex_documentos
                    WHERE empresa_id = :kx_emp
                      AND referencia_tipo = 'COMPRA'
                      AND tipo_operacion <> 'ANULACION'
                    GROUP BY referencia_id
                ) kx_agg ON kx_agg.referencia_id = c.id
                LEFT JOIN (
                    SELECT compra_id, COUNT(*) AS lineas_count
                    FROM compra_detalles
                    GROUP BY compra_id
                ) det ON det.compra_id = c.id
                LEFT JOIN (
                    SELECT entidad_id, COUNT(*) AS adjuntos_count
                    FROM documento_adjuntos
                    WHERE empresa_id = :adj_emp
                      AND entidad_tipo = 'COMPRA'
                      AND deleted_at IS NULL
                    GROUP BY entidad_id
                ) adj ON adj.entidad_id = c.id
                LEFT JOIN usuarios u ON u.id = c.created_by
                LEFT JOIN terceros ut ON ut.id = u.tercero_id AND ut.deleted_at IS NULL
                WHERE {$whereSql}
                ORDER BY
                    CASE c.estado WHEN 'BORRADOR' THEN 0 WHEN 'CONFIRMADO' THEN 1 ELSE 2 END ASC,
                    c.fecha_emision DESC,
                    c.id DESC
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

        // KPIs sobre el alcance del usuario
        [$almCond, $almParams] = $this->construirCondicionAlmacenes($almacenesPermitidosIds, 'res_a_');
        $stmtRes = $this->pdo->prepare(
            "SELECT
                COUNT(*) AS total_docs,
                SUM(CASE WHEN c.estado = 'BORRADOR' THEN 1 ELSE 0 END) AS borradores,
                SUM(CASE WHEN c.estado = 'CONFIRMADO' AND c.fecha_emision >= :inicio_mes1 THEN 1 ELSE 0 END) AS confirmadas_mes,
                COALESCE(SUM(CASE WHEN c.estado = 'CONFIRMADO' AND c.fecha_emision >= :inicio_mes2 THEN c.total_pen ELSE 0 END), 0) AS monto_mes
             FROM compras c
             WHERE c.empresa_id = :emp
               AND c.deleted_at IS NULL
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
                'confirmadas_mes' => (int) ($r['confirmadas_mes'] ?? 0),
                'monto_mes'       => (float) ($r['monto_mes'] ?? 0),
            ],
        ];
    }

    /**
     * Lista filas planas para exportación Excel sanitizada.
     *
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
                    c.*,
                    t.nombre_completo AS proveedor_nombre,
                    t.tipo_documento AS proveedor_tipo_doc,
                    t.numero_documento AS proveedor_documento,
                    a.codigo AS almacen_codigo,
                    a.nombre AS almacen_nombre,
                    kd.codigo_documento AS kardex_codigo
                FROM compras c
                INNER JOIN terceros t ON t.id = c.tercero_id
                LEFT JOIN almacenes a ON a.id = c.almacen_destino_id
                LEFT JOIN kardex_documentos kd ON kd.id = c.kardex_documento_id
                WHERE {$whereSql}
                ORDER BY c.fecha_emision DESC, c.id DESC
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
                    c.*,
                    con.codigo AS concepto_codigo,
                    con.nombre AS concepto_nombre,
                    t.nombre_completo AS proveedor_nombre,
                    t.tipo_documento AS proveedor_tipo_doc,
                    t.numero_documento AS proveedor_documento,
                    t.direccion AS proveedor_direccion,
                    a.codigo AS almacen_codigo,
                    a.nombre AS almacen_nombre,
                    s.nombre AS sucursal_nombre,
                    kd.codigo_documento AS kardex_codigo,
                    u.usuario AS actor_usuario,
                    CONCAT(COALESCE(ut.nombres, u.nombres), ' ', COALESCE(ut.apellido_paterno, u.apellidos)) AS actor_nombre,
                    uc.usuario AS confirmado_usuario,
                    ua.usuario AS anulado_usuario
                FROM compras c
                INNER JOIN terceros t ON t.id = c.tercero_id
                INNER JOIN sucursales s ON s.id = c.sucursal_id
                LEFT JOIN tesoreria_conceptos con ON con.id = c.concepto_id
                LEFT JOIN almacenes a ON a.id = c.almacen_destino_id
                LEFT JOIN kardex_documentos kd ON kd.id = c.kardex_documento_id
                LEFT JOIN usuarios u ON u.id = c.created_by
                LEFT JOIN terceros ut ON ut.id = u.tercero_id AND ut.deleted_at IS NULL
                LEFT JOIN usuarios uc ON uc.id = c.confirmado_by
                LEFT JOIN usuarios ua ON ua.id = c.anulado_by
                WHERE c.id = :id
                  AND c.empresa_id = :empresa_id
                  AND c.deleted_at IS NULL
                LIMIT 1{$lock}";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['id' => $id, 'empresa_id' => $empresaId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : null;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listarDetalles(int $compraId, int $empresaId): array
    {
        $sql = "SELECT
                    d.*,
                    i.sku,
                    i.nombre AS item_nombre,
                    i.controla_lote,
                    i.unidad_base_id,
                    a.codigo AS almacen_codigo,
                    a.nombre AS almacen_nombre,
                    u.codigo AS unidad_codigo,
                    u.nombre AS unidad_nombre,
                    u.abreviatura AS unidad_abrev,
                    ub.codigo AS unidad_base_codigo,
                    ub.nombre AS unidad_base_nombre,
                    ub.abreviatura AS unidad_base_abrev,
                    iu.etiqueta AS presentacion_etiqueta
                FROM compra_detalles d
                INNER JOIN items i ON i.id = d.item_id
                INNER JOIN unidades_medida u ON u.id = d.unidad_id
                INNER JOIN unidades_medida ub ON ub.id = i.unidad_base_id
                LEFT JOIN almacenes a ON a.id = d.almacen_id
                LEFT JOIN item_unidades iu ON iu.id = d.item_unidad_id
                WHERE d.compra_id = :compra_id
                  AND d.empresa_id = :empresa_id
                ORDER BY d.id ASC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['compra_id' => $compraId, 'empresa_id' => $empresaId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Obtiene en una sola consulta la última compra confirmada (no bonificación) de cada ítem
     * comprado a un proveedor específico.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listarUltimasComprasPorProveedor(int $empresaId, int $terceroId): array
    {
        $sql = "SELECT
                    cd.item_id,
                    cd.unidad_id,
                    cd.item_unidad_id,
                    cd.factor_conversion,
                    cd.cantidad,
                    cd.cantidad_base,
                    cd.precio_unitario_ingresado,
                    cd.costo_unitario_base,
                    cd.total_linea,
                    c.moneda,
                    c.modo_igv,
                    c.igv_porcentaje,
                    c.fecha_emision,
                    c.codigo_compra
                FROM compra_detalles cd
                INNER JOIN compras c ON c.id = cd.compra_id
                WHERE cd.empresa_id = :empresa_id
                  AND c.tercero_id = :tercero_id
                  AND c.estado = 'CONFIRMADO'
                  AND c.deleted_at IS NULL
                  AND c.es_bonificacion = 0
                  AND cd.precio_unitario_ingresado > 0
                ORDER BY c.fecha_emision DESC, c.id DESC, cd.id DESC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'empresa_id' => $empresaId,
            'tercero_id' => $terceroId,
        ]);

        $ultimasPorItem = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $itemId = (int) $row['item_id'];
            if (!isset($ultimasPorItem[$itemId])) {
                $ultimasPorItem[$itemId] = $row;
            }
        }

        return array_values($ultimasPorItem);
    }

    public function generarSiguienteCodigo(int $empresaId, string $anio): string
    {
        $like = sprintf('CMP-%s-%%', $anio);
        $stmt = $this->pdo->prepare(
            "SELECT COALESCE(
                MAX(CAST(SUBSTRING_INDEX(SUBSTRING_INDEX(codigo_compra, '__D', 1), '-', -1) AS UNSIGNED)),
                0
             )
             FROM compras
             WHERE empresa_id = :empresa_id
               AND codigo_compra LIKE :prefijo
             FOR UPDATE"
        );
        $stmt->execute(['empresa_id' => $empresaId, 'prefijo' => $like]);
        $maxSeq = (int) $stmt->fetchColumn();

        return sprintf('CMP-%s-%06d', $anio, $maxSeq + 1);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function crear(array $data): int
    {
        $sql = "INSERT INTO compras (
                    empresa_id, sucursal_id, almacen_destino_id, tercero_id, codigo_compra,
                    tipo_compra, concepto_id, descripcion_gasto,
                    tipo_comprobante, serie_comprobante, numero_comprobante, nro_guia_referencia, estado_documental,
                    fecha_emision, fecha_vencimiento, condicion_pago, estado_pago, es_bonificacion, motivo_bonificacion, monto_pagado, moneda, tipo_cambio_snapshot,
                    modo_igv, igv_porcentaje, subtotal_neto, igv_monto, total, total_pen,
                    observaciones, origen, estado, created_by, updated_by
                ) VALUES (
                    :empresa_id, :sucursal_id, :almacen_destino_id, :tercero_id, :codigo_compra,
                    :tipo_compra, :concepto_id, :descripcion_gasto,
                    :tipo_comprobante, :serie_comprobante, :numero_comprobante, :nro_guia_referencia, :estado_documental,
                    :fecha_emision, :fecha_vencimiento, :condicion_pago, :estado_pago, :es_bonificacion, :motivo_bonificacion, :monto_pagado, :moneda, :tipo_cambio_snapshot,
                    :modo_igv, :igv_porcentaje, :subtotal_neto, :igv_monto, :total, :total_pen,
                    :observaciones, :origen, 'BORRADOR', :created_by, :updated_by
                )";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'empresa_id'           => $data['empresa_id'],
            'sucursal_id'          => $data['sucursal_id'],
            'almacen_destino_id'   => $data['almacen_destino_id'],
            'tercero_id'           => $data['tercero_id'],
            'codigo_compra'        => $data['codigo_compra'],
            'tipo_compra'          => $data['tipo_compra'] ?? 'MERCADERIA',
            'concepto_id'          => $data['concepto_id'] ?? null,
            'descripcion_gasto'    => $data['descripcion_gasto'] ?? null,
            'tipo_comprobante'     => $data['tipo_comprobante'],
            'serie_comprobante'    => $data['serie_comprobante'],
            'numero_comprobante'   => $data['numero_comprobante'],
            'nro_guia_referencia'  => $data['nro_guia_referencia'],
            'estado_documental'    => $data['estado_documental'],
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
            'total_pen'            => $data['total_pen'] ?? $data['total'],
            'observaciones'        => $data['observaciones'],
            'origen'               => $data['origen'] ?? 'MANUAL',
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
        $sql = "UPDATE compras SET
                    sucursal_id = :sucursal_id,
                    almacen_destino_id = :almacen_destino_id,
                    tercero_id = :tercero_id,
                    tipo_compra = :tipo_compra,
                    concepto_id = :concepto_id,
                    descripcion_gasto = :descripcion_gasto,
                    tipo_comprobante = :tipo_comprobante,
                    serie_comprobante = :serie_comprobante,
                    numero_comprobante = :numero_comprobante,
                    nro_guia_referencia = :nro_guia_referencia,
                    estado_documental = :estado_documental,
                    fecha_emision = :fecha_emision,
                    fecha_vencimiento = :fecha_vencimiento,
                    condicion_pago = :condicion_pago,
                    es_bonificacion = :es_bonificacion,
                    motivo_bonificacion = :motivo_bonificacion,
                    moneda = :moneda,
                    tipo_cambio_snapshot = :tipo_cambio_snapshot,
                    modo_igv = :modo_igv,
                    igv_porcentaje = :igv_porcentaje,
                    subtotal_neto = :subtotal_neto,
                    igv_monto = :igv_monto,
                    total = :total,
                    total_pen = :total_pen,
                    observaciones = :observaciones,
                    updated_by = :updated_by
                WHERE id = :id AND empresa_id = :empresa_id AND estado = 'BORRADOR' AND deleted_at IS NULL";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'sucursal_id'          => $data['sucursal_id'],
            'almacen_destino_id'   => $data['almacen_destino_id'],
            'tercero_id'           => $data['tercero_id'],
            'tipo_compra'          => $data['tipo_compra'] ?? 'MERCADERIA',
            'concepto_id'          => $data['concepto_id'] ?? null,
            'descripcion_gasto'    => $data['descripcion_gasto'] ?? null,
            'tipo_comprobante'     => $data['tipo_comprobante'],
            'serie_comprobante'    => $data['serie_comprobante'],
            'numero_comprobante'   => $data['numero_comprobante'],
            'nro_guia_referencia'  => $data['nro_guia_referencia'],
            'estado_documental'    => $data['estado_documental'],
            'fecha_emision'        => $data['fecha_emision'],
            'fecha_vencimiento'    => $data['fecha_vencimiento'],
            'condicion_pago'       => $data['condicion_pago'],
            'es_bonificacion'      => !empty($data['es_bonificacion']) ? 1 : 0,
            'motivo_bonificacion'  => $data['motivo_bonificacion'] ?? null,
            'moneda'               => $data['moneda'] ?? 'PEN',
            'tipo_cambio_snapshot' => $data['tipo_cambio_snapshot'] ?? '1.0000',
            'modo_igv'             => $data['modo_igv'],
            'igv_porcentaje'       => $data['igv_porcentaje'],
            'subtotal_neto'        => $data['subtotal_neto'],
            'igv_monto'            => $data['igv_monto'],
            'total'                => $data['total'],
            'total_pen'            => $data['total_pen'] ?? $data['total'],
            'observaciones'        => $data['observaciones'],
            'updated_by'           => $data['updated_by'],
            'id'                   => $id,
            'empresa_id'           => $empresaId,
        ]);
    }

    /**
     * Actualiza únicamente metadatos documentales sin alterar montos, líneas ni Kardex.
     *
     * @param array<string, mixed> $data
     */
    public function actualizarComprobante(int $id, int $empresaId, array $data): void
    {
        $sql = "UPDATE compras SET
                    tipo_comprobante = :tipo_comprobante,
                    serie_comprobante = :serie_comprobante,
                    numero_comprobante = :numero_comprobante,
                    nro_guia_referencia = :nro_guia_referencia,
                    estado_documental = :estado_documental,
                    updated_by = :updated_by
                WHERE id = :id AND empresa_id = :empresa_id AND estado <> 'ANULADO' AND deleted_at IS NULL";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'tipo_comprobante'    => $data['tipo_comprobante'],
            'serie_comprobante'   => $data['serie_comprobante'],
            'numero_comprobante'  => $data['numero_comprobante'],
            'nro_guia_referencia' => $data['nro_guia_referencia'],
            'estado_documental'   => $data['estado_documental'],
            'updated_by'          => $data['updated_by'],
            'id'                  => $id,
            'empresa_id'          => $empresaId,
        ]);
    }

    /**
     * Reemplaza atómicamente las líneas de detalle de una compra en BORRADOR.
     *
     * @param array<int, array<string, mixed>> $lineas
     */
    public function reemplazarDetalles(int $compraId, int $empresaId, array $lineas): void
    {
        $stmtDel = $this->pdo->prepare('DELETE FROM compra_detalles WHERE compra_id = :compra_id AND empresa_id = :empresa_id');
        $stmtDel->execute(['compra_id' => $compraId, 'empresa_id' => $empresaId]);

        $stmtIns = $this->pdo->prepare(
            'INSERT INTO compra_detalles (
                empresa_id, compra_id, item_id, unidad_id, item_unidad_id,
                factor_conversion, cantidad, cantidad_base,
                precio_unitario_ingresado, costo_unitario_base,
                subtotal_neto, igv_monto, total_linea,
                lote_codigo, fecha_vencimiento, controla_stock
            ) VALUES (
                :empresa_id, :compra_id, :item_id, :unidad_id, :item_unidad_id,
                :factor_conversion, :cantidad, :cantidad_base,
                :precio_unitario_ingresado, :costo_unitario_base,
                :subtotal_neto, :igv_monto, :total_linea,
                :lote_codigo, :fecha_vencimiento, :controla_stock
            )'
        );

        foreach ($lineas as $ln) {
            $stmtIns->execute([
                'empresa_id'                => $empresaId,
                'compra_id'                 => $compraId,
                'item_id'                   => $ln['item_id'],
                'unidad_id'                 => $ln['unidad_id'],
                'item_unidad_id'            => $ln['item_unidad_id'],
                'factor_conversion'         => $ln['factor_conversion'],
                'cantidad'                  => $ln['cantidad'],
                'cantidad_base'             => $ln['cantidad_base'],
                'precio_unitario_ingresado' => $ln['precio_unitario_ingresado'],
                'costo_unitario_base'       => $ln['costo_unitario_base'],
                'subtotal_neto'             => $ln['subtotal_neto'],
                'igv_monto'                 => $ln['igv_monto'],
                'total_linea'               => $ln['total_linea'],
                'lote_codigo'               => $ln['lote_codigo'],
                'fecha_vencimiento'         => $ln['fecha_vencimiento'],
                'controla_stock'            => $ln['controla_stock'] ? 1 : 0,
            ]);
        }
    }

    public function actualizarAlmacenDetalle(int $detalleId, int $compraId, int $empresaId, ?int $almacenId): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE compra_detalles SET almacen_id = :almacen_id
             WHERE id = :id AND compra_id = :compra_id AND empresa_id = :empresa_id'
        );
        $stmt->execute([
            'almacen_id' => $almacenId,
            'id'         => $detalleId,
            'compra_id'  => $compraId,
            'empresa_id' => $empresaId,
        ]);
    }

    public function marcarConfirmada(int $id, int $empresaId, ?int $kardexDocId, int $actorId, ?string $fechaRecepcion = null, string $estadoPago = 'PENDIENTE'): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE compras SET
                estado = 'CONFIRMADO',
                estado_pago = :estado_pago,
                kardex_documento_id = :kardex_doc_id,
                fecha_recepcion = :fecha_recepcion,
                confirmado_by = :actor_id,
                confirmado_at = NOW(),
                updated_by = :updated_by
             WHERE id = :id AND empresa_id = :empresa_id"
        );
        $stmt->execute([
            'estado_pago'     => $estadoPago,
            'kardex_doc_id'   => $kardexDocId,
            'fecha_recepcion' => $fechaRecepcion,
            'actor_id'        => $actorId,
            'updated_by'      => $actorId,
            'id'              => $id,
            'empresa_id'      => $empresaId,
        ]);
    }

    public function marcarAnulada(int $id, int $empresaId, int $actorId, string $motivo): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE compras SET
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
            "UPDATE compras SET
                codigo_compra = :codigo_arch,
                deleted_at = NOW(),
                updated_by = :actor_id
             WHERE id = :id AND empresa_id = :empresa_id AND estado = 'BORRADOR' AND deleted_at IS NULL"
        );
        $stmt->execute([
            'codigo_arch' => $codigoArchivado,
            'actor_id'    => $actorId,
            'id'          => $id,
            'empresa_id'  => $empresaId,
        ]);
    }

    /**
     * @param array<int, int> $almacenesPermitidosIds
     * @param array<string, mixed> $filtros
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function construirWhere(int $empresaId, array $almacenesPermitidosIds, array $filtros): array
    {
        [$almCond, $almParams] = $this->construirCondicionAlmacenes($almacenesPermitidosIds, 'cmp_a_');
        $where = [
            'c.empresa_id = :empresa_id',
            'c.deleted_at IS NULL',
            $almCond,
        ];
        $params = array_merge(['empresa_id' => $empresaId], $almParams);

        $q = trim((string) ($filtros['q'] ?? ''));
        if ($q !== '') {
            $where[] = "(c.codigo_compra LIKE :q_cod
                OR CONCAT(COALESCE(c.serie_comprobante, ''), '-', COALESCE(c.numero_comprobante, '')) LIKE :q_comp
                OR COALESCE(c.nro_guia_referencia, '') LIKE :q_guia
                OR t.nombre_completo LIKE :q_prov
                OR t.numero_documento LIKE :q_doc)";
            $like = '%' . $q . '%';
            $params['q_cod'] = $like;
            $params['q_comp'] = $like;
            $params['q_guia'] = $like;
            $params['q_prov'] = $like;
            $params['q_doc'] = $like;
        }

        $estado = strtoupper(trim((string) ($filtros['estado'] ?? '')));
        if (in_array($estado, ['BORRADOR', 'CONFIRMADO', 'ANULADO'], true)) {
            $where[] = 'c.estado = :estado';
            $params['estado'] = $estado;
        }

        $tipoCompra = strtoupper(trim((string) ($filtros['tipo_compra'] ?? '')));
        if (in_array($tipoCompra, ['MERCADERIA', 'GASTO_SERVICIO'], true)) {
            $where[] = 'c.tipo_compra = :tipo_compra';
            $params['tipo_compra'] = $tipoCompra;
        }

        $terceroId = (int) ($filtros['tercero_id'] ?? 0);
        if ($terceroId > 0) {
            $where[] = 'c.tercero_id = :tercero_id';
            $params['tercero_id'] = $terceroId;
        }

        $desde = trim((string) ($filtros['fecha_desde'] ?? ''));
        if ($desde !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $desde)) {
            $where[] = 'c.fecha_emision >= :fecha_desde';
            $params['fecha_desde'] = $desde;
        }

        $hasta = trim((string) ($filtros['fecha_hasta'] ?? ''));
        if ($hasta !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $hasta)) {
            $where[] = 'c.fecha_emision <= :fecha_hasta';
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
            return ['c.almacen_destino_id IS NULL', []];
        }

        $phs = [];
        $params = [];
        foreach (array_values($ids) as $idx => $id) {
            $k = $prefix . $idx;
            $phs[] = ':' . $k;
            $params[$k] = (int) $id;
        }

        return [sprintf('(c.almacen_destino_id IS NULL OR c.almacen_destino_id IN (%s))', implode(', ', $phs)), $params];
    }
}
