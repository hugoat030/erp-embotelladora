<?php

declare(strict_types=1);

namespace App\Repositories\Tesoreria;

use App\Repositories\BaseRepository;
use PDO;

class MovimientoRepository extends BaseRepository
{
    /**
     * @param array<string, mixed> $filtros
     * @return array{rows: array<int, array<string, mixed>>, meta: array<string, int>, resumen: array<string, float>}
     */
    public function listarPaginado(int $empresaId, array $filtros, int $page, int $perPage): array
    {
        $pag = $this->normalizarPaginacion($page, $perPage);
        $where = ['m.empresa_id = :empresa_id', 'm.deleted_at IS NULL'];
        $params = [':empresa_id' => $empresaId];

        $q = trim((string) ($filtros['q'] ?? ''));
        if ($q !== '') {
            $where[] = "(m.codigo_movimiento LIKE :q OR m.numero_operacion LIKE :q OR m.observaciones LIKE :q OR COALESCE(t.nombre_completo, t.razon_social, '') LIKE :q OR COALESCE(t.numero_documento, '') LIKE :q)";
            $params[':q'] = '%' . $q . '%';
        }

        $cuentaId = (int) ($filtros['cuenta_id'] ?? 0);
        if ($cuentaId > 0) {
            $where[] = '(m.cuenta_id = :cuenta_id OR m.cuenta_destino_id = :cuenta_id_dest)';
            $params[':cuenta_id'] = $cuentaId;
            $params[':cuenta_id_dest'] = $cuentaId;
        }

        $tipo = trim((string) ($filtros['tipo_movimiento'] ?? ''));
        if ($tipo !== '') {
            $where[] = 'm.tipo_movimiento = :tipo_movimiento';
            $params[':tipo_movimiento'] = $tipo;
        }

        $conceptoId = (int) ($filtros['concepto_id'] ?? 0);
        if ($conceptoId > 0) {
            $where[] = 'm.concepto_id = :concepto_id';
            $params[':concepto_id'] = $conceptoId;
        }

        $metodo = trim((string) ($filtros['metodo_pago'] ?? ''));
        if ($metodo !== '') {
            $where[] = 'm.metodo_pago = :metodo_pago';
            $params[':metodo_pago'] = $metodo;
        }

        $estado = trim((string) ($filtros['estado'] ?? ''));
        if ($estado !== '') {
            $where[] = 'm.estado = :estado';
            $params[':estado'] = $estado;
        }

        $fechaDesde = trim((string) ($filtros['fecha_desde'] ?? ''));
        if ($fechaDesde !== '') {
            $where[] = 'DATE(m.fecha_movimiento) >= :fecha_desde';
            $params[':fecha_desde'] = $fechaDesde;
        }

        $fechaHasta = trim((string) ($filtros['fecha_hasta'] ?? ''));
        if ($fechaHasta !== '') {
            $where[] = 'DATE(m.fecha_movimiento) <= :fecha_hasta';
            $params[':fecha_hasta'] = $fechaHasta;
        }

        $whereSql = implode(' AND ', $where);
        $joins = 'LEFT JOIN tesoreria_cuentas co ON co.id = m.cuenta_id
                  LEFT JOIN tesoreria_cuentas cd ON cd.id = m.cuenta_destino_id
                  LEFT JOIN tesoreria_conceptos con ON con.id = m.concepto_id
                  LEFT JOIN terceros t ON t.id = m.tercero_id';

        $stmtCount = $this->pdo->prepare("SELECT COUNT(*) FROM tesoreria_movimientos m {$joins} WHERE {$whereSql}");
        $stmtCount->execute($params);
        $total = (int) $stmtCount->fetchColumn();
        $meta = $this->construirMetaPaginacion($pag['page'], $pag['per_page'], $total);
        $offset = ($meta['page'] - 1) * $meta['per_page'];

        $sql = "SELECT
                    m.*,
                    co.codigo AS cuenta_codigo,
                    co.nombre AS cuenta_nombre,
                    cd.codigo AS cuenta_destino_codigo,
                    cd.nombre AS cuenta_destino_nombre,
                    con.codigo AS concepto_codigo,
                    con.nombre AS concepto_nombre,
                    COALESCE(NULLIF(t.nombre_completo, ''), t.razon_social) AS tercero_nombre,
                    t.numero_documento AS tercero_documento,
                    u.usuario AS creado_por_usuario,
                    (SELECT COUNT(*) FROM tesoreria_movimiento_aplicaciones a
                     WHERE a.movimiento_id = m.id AND a.estado = 'ACTIVO') AS total_aplicaciones
                FROM tesoreria_movimientos m
                {$joins}
                LEFT JOIN usuarios u ON u.id = m.created_by
                WHERE {$whereSql}
                ORDER BY m.fecha_movimiento DESC, m.id DESC
                LIMIT :limit OFFSET :offset";

        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $key => $val) {
            $stmt->bindValue($key, $val);
        }
        $stmt->bindValue(':limit', $meta['per_page'], PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $stmtSum = $this->pdo->prepare(
            "SELECT
                COALESCE(SUM(CASE WHEN m.estado = 'CONFIRMADO' AND m.tipo_movimiento = 'INGRESO' AND m.moneda = 'PEN' THEN m.monto ELSE 0 END), 0) AS ingresos_pen,
                COALESCE(SUM(CASE WHEN m.estado = 'CONFIRMADO' AND m.tipo_movimiento = 'EGRESO' AND m.moneda = 'PEN' THEN m.monto ELSE 0 END), 0) AS egresos_pen
             FROM tesoreria_movimientos m
             {$joins}
             WHERE {$whereSql}"
        );
        $stmtSum->execute($params);
        $resumen = $stmtSum->fetch(PDO::FETCH_ASSOC) ?: ['ingresos_pen' => 0, 'egresos_pen' => 0];

        return [
            'rows'    => $rows,
            'meta'    => $meta,
            'resumen' => [
                'ingresos_pen' => (float) ($resumen['ingresos_pen'] ?? 0),
                'egresos_pen'  => (float) ($resumen['egresos_pen'] ?? 0),
            ],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function buscarPorId(int $id, int $empresaId, bool $forUpdate = false): ?array
    {
        $lock = $forUpdate ? ' FOR UPDATE' : '';
        $sql = "SELECT
                    m.*,
                    co.codigo AS cuenta_codigo,
                    co.nombre AS cuenta_nombre,
                    cd.codigo AS cuenta_destino_codigo,
                    cd.nombre AS cuenta_destino_nombre,
                    con.codigo AS concepto_codigo,
                    con.nombre AS concepto_nombre,
                    COALESCE(NULLIF(t.nombre_completo, ''), t.razon_social) AS tercero_nombre,
                    t.numero_documento AS tercero_documento,
                    uc.usuario AS creado_por_usuario,
                    ua.usuario AS anulado_por_usuario
                FROM tesoreria_movimientos m
                LEFT JOIN tesoreria_cuentas co ON co.id = m.cuenta_id
                LEFT JOIN tesoreria_cuentas cd ON cd.id = m.cuenta_destino_id
                LEFT JOIN tesoreria_conceptos con ON con.id = m.concepto_id
                LEFT JOIN terceros t ON t.id = m.tercero_id
                LEFT JOIN usuarios uc ON uc.id = m.created_by
                LEFT JOIN usuarios ua ON ua.id = m.anulado_by
                WHERE m.id = :id AND m.empresa_id = :empresa_id AND m.deleted_at IS NULL{$lock}";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':id' => $id, ':empresa_id' => $empresaId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listarAplicacionesPorMovimiento(int $movimientoId, int $empresaId): array
    {
        $sql = "SELECT
                    a.*,
                    CASE
                        WHEN a.documento_tipo = 'VENTA' THEN v.codigo_venta
                        WHEN a.documento_tipo = 'COMPRA' THEN c.codigo_compra
                        ELSE ''
                    END AS documento_codigo,
                    CASE
                        WHEN a.documento_tipo = 'VENTA' THEN CONCAT_WS('-', v.serie_comprobante, v.numero_comprobante)
                        WHEN a.documento_tipo = 'COMPRA' THEN CONCAT_WS('-', c.serie_comprobante, c.numero_comprobante)
                        ELSE ''
                    END AS comprobante,
                    CASE
                        WHEN a.documento_tipo = 'VENTA' THEN v.total
                        WHEN a.documento_tipo = 'COMPRA' THEN c.total
                        ELSE 0
                    END AS documento_total,
                    CASE
                        WHEN a.documento_tipo = 'VENTA' THEN v.moneda
                        WHEN a.documento_tipo = 'COMPRA' THEN c.moneda
                        ELSE 'PEN'
                    END AS documento_moneda
                FROM tesoreria_movimiento_aplicaciones a
                LEFT JOIN ventas v ON a.documento_tipo = 'VENTA' AND v.id = a.documento_id AND v.empresa_id = a.empresa_id
                LEFT JOIN compras c ON a.documento_tipo = 'COMPRA' AND c.id = a.documento_id AND c.empresa_id = a.empresa_id
                WHERE a.movimiento_id = :movimiento_id AND a.empresa_id = :empresa_id
                ORDER BY a.id ASC";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':movimiento_id' => $movimientoId, ':empresa_id' => $empresaId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function generarSiguienteCodigo(int $empresaId, string $anio): string
    {
        $prefijo = 'MOV-' . $anio . '-';
        $stmt = $this->pdo->prepare(
            'SELECT codigo_movimiento FROM tesoreria_movimientos
             WHERE empresa_id = :empresa_id AND codigo_movimiento LIKE :prefijo
             ORDER BY id DESC LIMIT 1 FOR UPDATE'
        );
        $stmt->execute([
            ':empresa_id' => $empresaId,
            ':prefijo'    => $prefijo . '%',
        ]);
        $ultimo = $stmt->fetchColumn();
        $correlativo = 1;
        if (is_string($ultimo) && preg_match('/(\d+)$/', $ultimo, $m)) {
            $correlativo = ((int) $m[1]) + 1;
        }

        return $prefijo . str_pad((string) $correlativo, 6, '0', STR_PAD_LEFT);
    }

    public function existeNumeroOperacion(int $empresaId, int $cuentaId, string $numeroOperacion): bool
    {
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM tesoreria_movimientos
             WHERE empresa_id = :empresa_id
               AND cuenta_id = :cuenta_id
               AND numero_operacion = :num
               AND estado = 'CONFIRMADO'
               AND deleted_at IS NULL"
        );
        $stmt->execute([
            ':empresa_id' => $empresaId,
            ':cuenta_id'  => $cuentaId,
            ':num'        => $numeroOperacion,
        ]);

        return (int) $stmt->fetchColumn() > 0;
    }

    /**
     * Busca un movimiento existente por clave de idempotencia (prevención de doble envío).
     *
     * @return array<string, mixed>|null
     */
    public function buscarPorIdempotencyKey(int $empresaId, string $idempotencyKey): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, codigo_movimiento, tipo_movimiento, moneda, monto, estado
             FROM tesoreria_movimientos
             WHERE empresa_id = :empresa_id
               AND idempotency_key = :idempotency_key
               AND deleted_at IS NULL
             LIMIT 1'
        );
        $stmt->execute([
            ':empresa_id'      => $empresaId,
            ':idempotency_key' => $idempotencyKey,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function crearMovimiento(array $data): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO tesoreria_movimientos (
                empresa_id, sucursal_id, codigo_movimiento, idempotency_key, cuenta_id, cuenta_destino_id,
                concepto_id, tercero_id, tipo_movimiento, metodo_pago, moneda, monto,
                fecha_movimiento, numero_operacion, voucher_path, observaciones, origen, estado, created_by
            ) VALUES (
                :empresa_id, :sucursal_id, :codigo_movimiento, :idempotency_key, :cuenta_id, :cuenta_destino_id,
                :concepto_id, :tercero_id, :tipo_movimiento, :metodo_pago, :moneda, :monto,
                :fecha_movimiento, :numero_operacion, :voucher_path, :observaciones, :origen, :estado, :created_by
            )'
        );
        $stmt->execute([
            ':empresa_id'        => $data['empresa_id'],
            ':sucursal_id'       => $data['sucursal_id'],
            ':codigo_movimiento' => $data['codigo_movimiento'],
            ':idempotency_key'   => $data['idempotency_key'] ?? null,
            ':cuenta_id'         => $data['cuenta_id'],
            ':cuenta_destino_id' => $data['cuenta_destino_id'] ?? null,
            ':concepto_id'       => $data['concepto_id'],
            ':tercero_id'        => $data['tercero_id'] ?? null,
            ':tipo_movimiento'   => $data['tipo_movimiento'],
            ':metodo_pago'       => $data['metodo_pago'],
            ':moneda'            => $data['moneda'],
            ':monto'             => $data['monto'],
            ':fecha_movimiento'  => $data['fecha_movimiento'],
            ':numero_operacion'  => $data['numero_operacion'] ?? null,
            ':voucher_path'      => $data['voucher_path'] ?? null,
            ':observaciones'     => $data['observaciones'] ?? null,
            ':origen'            => $data['origen'] ?? 'MANUAL',
            ':estado'            => $data['estado'] ?? 'CONFIRMADO',
            ':created_by'        => $data['created_by'],
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function crearAplicacion(
        int $empresaId,
        int $movimientoId,
        string $tipoDoc,
        int $docId,
        string $montoAplicado,
        ?string $fechaAplicacion = null,
        ?int $createdBy = null
    ): void {
        $stmt = $this->pdo->prepare(
            "INSERT INTO tesoreria_movimiento_aplicaciones (
                empresa_id, movimiento_id, documento_tipo, documento_id, monto_aplicado, fecha_aplicacion, estado, created_by
             ) VALUES (
                :empresa_id, :movimiento_id, :documento_tipo, :documento_id, :monto_aplicado, :fecha_aplicacion, 'ACTIVO', :created_by
             )"
        );
        $stmt->execute([
            ':empresa_id'       => $empresaId,
            ':movimiento_id'    => $movimientoId,
            ':documento_tipo'   => $tipoDoc,
            ':documento_id'     => $docId,
            ':monto_aplicado'   => $montoAplicado,
            ':fecha_aplicacion' => $fechaAplicacion ?? date('Y-m-d H:i:s'),
            ':created_by'       => $createdBy,
        ]);
    }

    public function marcarMovimientoAnulado(int $id, int $empresaId, int $usuarioId, string $motivo): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE tesoreria_movimientos
             SET estado = 'ANULADO',
                 anulado_by = :anulado_by,
                 anulado_at = NOW(),
                 motivo_anulacion = :motivo,
                 updated_by = :updated_by
             WHERE id = :id AND empresa_id = :empresa_id AND deleted_at IS NULL"
        );
        $stmt->execute([
            ':anulado_by' => $usuarioId,
            ':motivo'     => $motivo,
            ':updated_by' => $usuarioId,
            ':id'         => $id,
            ':empresa_id' => $empresaId,
        ]);

        $stmtApl = $this->pdo->prepare(
            "UPDATE tesoreria_movimiento_aplicaciones
             SET estado = 'ANULADO',
                 anulado_by = :anulado_by,
                 anulado_at = NOW()
             WHERE movimiento_id = :movimiento_id AND empresa_id = :empresa_id AND estado = 'ACTIVO'"
        );
        $stmtApl->execute([
            ':anulado_by'    => $usuarioId,
            ':movimiento_id' => $id,
            ':empresa_id'    => $empresaId,
        ]);
    }

    /**
     * Lista Cuentas por Cobrar (Ventas confirmadas pendientes o parciales).
     *
     * @param array<string, mixed> $filtros
     * @return array{rows: array<int, array<string, mixed>>, meta: array<string, int>, kpis: array<string, float>}
     */
    public function listarCuentasPorCobrar(int $empresaId, array $filtros, int $page, int $perPage): array
    {
        $pag = $this->normalizarPaginacion($page, $perPage);
        $where = [
            'v.empresa_id = :empresa_id',
            'v.deleted_at IS NULL',
            "v.estado = 'CONFIRMADO'",
            'v.es_bonificacion = 0',
            'v.total > 0',
        ];
        $params = [':empresa_id' => $empresaId];

        $soloPendientes = ($filtros['estado_pago'] ?? 'PENDIENTES') !== 'TODOS';
        if (!empty($filtros['estado_pago']) && in_array($filtros['estado_pago'], ['PENDIENTE', 'PARCIAL', 'PAGADO'], true)) {
            $where[] = 'v.estado_pago = :estado_pago';
            $params[':estado_pago'] = $filtros['estado_pago'];
            if (in_array($filtros['estado_pago'], ['PENDIENTE', 'PARCIAL'], true)) {
                $where[] = '(v.total - v.monto_pagado) > 0';
            }
        } elseif ($soloPendientes) {
            $where[] = "v.estado_pago IN ('PENDIENTE', 'PARCIAL')";
            $where[] = '(v.total - v.monto_pagado) > 0';
        }

        $condicionPago = strtoupper(trim((string) ($filtros['condicion_pago'] ?? '')));
        if (in_array($condicionPago, ['CONTADO', 'CREDITO'], true)) {
            $where[] = 'v.condicion_pago = :condicion_pago';
            $params[':condicion_pago'] = $condicionPago;
        }

        $terceroId = (int) ($filtros['tercero_id'] ?? 0);
        if ($terceroId > 0) {
            $where[] = 'v.tercero_id = :tercero_id';
            $params[':tercero_id'] = $terceroId;
        }

        $moneda = strtoupper(trim((string) ($filtros['moneda'] ?? '')));
        if (in_array($moneda, ['PEN', 'USD'], true)) {
            $where[] = 'v.moneda = :moneda';
            $params[':moneda'] = $moneda;
        }

        $q = trim((string) ($filtros['q'] ?? ''));
        if ($q !== '') {
            $where[] = "(v.codigo_venta LIKE :q
                OR v.numero_comprobante LIKE :q
                OR COALESCE(t.nombre_completo, '') LIKE :q
                OR COALESCE(t.razon_social, '') LIKE :q
                OR COALESCE(t.numero_documento, '') LIKE :q
                OR COALESCE(t.codigo_interno, '') LIKE :q)";
            $params[':q'] = '%' . $q . '%';
        }

        $whereSql = implode(' AND ', $where);

        $stmtCount = $this->pdo->prepare(
            "SELECT COUNT(*) FROM ventas v LEFT JOIN terceros t ON t.id = v.tercero_id WHERE {$whereSql}"
        );
        $stmtCount->execute($params);
        $total = (int) $stmtCount->fetchColumn();
        $meta = $this->construirMetaPaginacion($pag['page'], $pag['per_page'], $total);
        $offset = ($meta['page'] - 1) * $meta['per_page'];

        $sql = "SELECT
                    v.id,
                    v.codigo_venta,
                    v.tipo_comprobante,
                    v.serie_comprobante,
                    v.numero_comprobante,
                    v.fecha_emision,
                    v.fecha_vencimiento,
                    v.condicion_pago,
                    v.moneda,
                    v.total,
                    v.monto_pagado,
                    (v.total - v.monto_pagado) AS saldo_pendiente,
                    v.estado_pago,
                    v.tercero_id,
                    COALESCE(t.nombre_completo, t.razon_social) AS tercero_nombre,
                    t.nombre_comercial AS tercero_nombre_comercial,
                    t.tipo_documento AS tercero_tipo_doc,
                    COALESCE(t.numero_documento, t.codigo_interno) AS tercero_documento,
                    COALESCE(t.codigo_interno, '') AS tercero_codigo_interno,
                    COALESCE(t.telefono, '') AS tercero_telefono,
                    COALESCE(t.direccion, '') AS tercero_direccion,
                    COALESCE(t.requiere_regularizacion_fiscal, 0) AS tercero_sin_doc,
                    CASE
                        WHEN v.estado_pago = 'PAGADO' THEN 0
                        WHEN v.fecha_vencimiento IS NULL THEN 0
                        ELSE DATEDIFF(CURDATE(), v.fecha_vencimiento)
                    END AS dias_vencido
                FROM ventas v
                LEFT JOIN terceros t ON t.id = v.tercero_id
                WHERE {$whereSql}
                ORDER BY
                    CASE WHEN v.estado_pago = 'PAGADO' THEN 1 ELSE 0 END ASC,
                    v.fecha_vencimiento ASC,
                    v.fecha_emision DESC
                LIMIT :limit OFFSET :offset";

        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $key => $val) {
            $stmt->bindValue($key, $val);
        }
        $stmt->bindValue(':limit', $meta['per_page'], PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $stmtKpi = $this->pdo->prepare(
            "SELECT
                COALESCE(SUM(CASE WHEN moneda = 'PEN' THEN (total - monto_pagado) ELSE 0 END), 0) AS por_cobrar_pen,
                COALESCE(SUM(CASE WHEN moneda = 'USD' THEN (total - monto_pagado) ELSE 0 END), 0) AS por_cobrar_usd,
                COALESCE(SUM(CASE WHEN moneda = 'PEN' AND condicion_pago = 'CONTADO' THEN (total - monto_pagado) ELSE 0 END), 0) AS cobranza_contado_pen,
                COALESCE(SUM(CASE WHEN moneda = 'PEN' AND condicion_pago = 'CREDITO' THEN (total - monto_pagado) ELSE 0 END), 0) AS cartera_credito_pen,
                COALESCE(SUM(CASE WHEN moneda = 'PEN' AND fecha_vencimiento IS NOT NULL AND fecha_vencimiento < CURDATE() THEN (total - monto_pagado) ELSE 0 END), 0) AS vencido_pen
             FROM ventas
             WHERE empresa_id = :empresa_id
               AND deleted_at IS NULL
               AND estado = 'CONFIRMADO'
               AND es_bonificacion = 0
               AND total > 0
               AND (total - monto_pagado) > 0
               AND estado_pago IN ('PENDIENTE', 'PARCIAL')"
        );
        $stmtKpi->execute([':empresa_id' => $empresaId]);
        $kpi = $stmtKpi->fetch(PDO::FETCH_ASSOC) ?: [];

        return [
            'rows' => $rows,
            'meta' => $meta,
            'kpis' => [
                'por_cobrar_pen'       => (float) ($kpi['por_cobrar_pen'] ?? 0),
                'por_cobrar_usd'       => (float) ($kpi['por_cobrar_usd'] ?? 0),
                'cobranza_contado_pen' => (float) ($kpi['cobranza_contado_pen'] ?? 0),
                'cartera_credito_pen'  => (float) ($kpi['cartera_credito_pen'] ?? 0),
                'vencido_pen'          => (float) ($kpi['vencido_pen'] ?? 0),
            ],
        ];
    }

    /**
     * Lista Cuentas por Pagar (Compras confirmadas pendientes o parciales).
     *
     * @param array<string, mixed> $filtros
     * @return array{rows: array<int, array<string, mixed>>, meta: array<string, int>, kpis: array<string, float>}
     */
    public function listarCuentasPorPagar(int $empresaId, array $filtros, int $page, int $perPage): array
    {
        $pag = $this->normalizarPaginacion($page, $perPage);
        $where = [
            'c.empresa_id = :empresa_id',
            'c.deleted_at IS NULL',
            "c.estado = 'CONFIRMADO'",
            'c.es_bonificacion = 0',
            'c.total > 0',
        ];
        $params = [':empresa_id' => $empresaId];

        $soloPendientes = ($filtros['estado_pago'] ?? 'PENDIENTES') !== 'TODOS';
        if (!empty($filtros['estado_pago']) && in_array($filtros['estado_pago'], ['PENDIENTE', 'PARCIAL', 'PAGADO'], true)) {
            $where[] = 'c.estado_pago = :estado_pago';
            $params[':estado_pago'] = $filtros['estado_pago'];
            if (in_array($filtros['estado_pago'], ['PENDIENTE', 'PARCIAL'], true)) {
                $where[] = '(c.total - c.monto_pagado) > 0';
            }
        } elseif ($soloPendientes) {
            $where[] = "c.estado_pago IN ('PENDIENTE', 'PARCIAL')";
            $where[] = '(c.total - c.monto_pagado) > 0';
        }

        $condicionPago = strtoupper(trim((string) ($filtros['condicion_pago'] ?? '')));
        if (in_array($condicionPago, ['CONTADO', 'CREDITO'], true)) {
            $where[] = 'c.condicion_pago = :condicion_pago';
            $params[':condicion_pago'] = $condicionPago;
        }

        $terceroId = (int) ($filtros['tercero_id'] ?? 0);
        if ($terceroId > 0) {
            $where[] = 'c.tercero_id = :tercero_id';
            $params[':tercero_id'] = $terceroId;
        }

        $moneda = strtoupper(trim((string) ($filtros['moneda'] ?? '')));
        if (in_array($moneda, ['PEN', 'USD'], true)) {
            $where[] = 'c.moneda = :moneda';
            $params[':moneda'] = $moneda;
        }

        $q = trim((string) ($filtros['q'] ?? ''));
        if ($q !== '') {
            $where[] = '(c.codigo_compra LIKE :q OR c.numero_comprobante LIKE :q OR t.razon_social LIKE :q OR t.numero_documento LIKE :q)';
            $params[':q'] = '%' . $q . '%';
        }

        $whereSql = implode(' AND ', $where);

        $stmtCount = $this->pdo->prepare(
            "SELECT COUNT(*) FROM compras c LEFT JOIN terceros t ON t.id = c.tercero_id WHERE {$whereSql}"
        );
        $stmtCount->execute($params);
        $total = (int) $stmtCount->fetchColumn();
        $meta = $this->construirMetaPaginacion($pag['page'], $pag['per_page'], $total);
        $offset = ($meta['page'] - 1) * $meta['per_page'];

        $sql = "SELECT
                    c.id,
                    c.codigo_compra,
                    c.tipo_compra,
                    c.concepto_id,
                    con.nombre AS concepto_nombre,
                    c.descripcion_gasto,
                    c.tipo_comprobante,
                    c.serie_comprobante,
                    c.numero_comprobante,
                    c.fecha_emision,
                    c.fecha_vencimiento,
                    c.condicion_pago,
                    c.moneda,
                    c.total,
                    c.monto_pagado,
                    (c.total - c.monto_pagado) AS saldo_pendiente,
                    c.estado_pago,
                    c.tercero_id,
                    t.razon_social AS tercero_nombre,
                    t.numero_documento AS tercero_documento,
                    CASE
                        WHEN c.estado_pago = 'PAGADO' THEN 0
                        WHEN c.fecha_vencimiento IS NULL THEN 0
                        ELSE DATEDIFF(CURDATE(), c.fecha_vencimiento)
                    END AS dias_vencido
                FROM compras c
                LEFT JOIN terceros t ON t.id = c.tercero_id
                LEFT JOIN tesoreria_conceptos con ON con.id = c.concepto_id
                WHERE {$whereSql}
                ORDER BY
                    CASE WHEN c.estado_pago = 'PAGADO' THEN 1 ELSE 0 END ASC,
                    c.fecha_vencimiento ASC,
                    c.fecha_emision DESC
                LIMIT :limit OFFSET :offset";

        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $key => $val) {
            $stmt->bindValue($key, $val);
        }
        $stmt->bindValue(':limit', $meta['per_page'], PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $stmtKpi = $this->pdo->prepare(
            "SELECT
                COALESCE(SUM(CASE WHEN moneda = 'PEN' THEN (total - monto_pagado) ELSE 0 END), 0) AS por_pagar_pen,
                COALESCE(SUM(CASE WHEN moneda = 'USD' THEN (total - monto_pagado) ELSE 0 END), 0) AS por_pagar_usd,
                COALESCE(SUM(CASE WHEN moneda = 'PEN' AND condicion_pago = 'CONTADO' THEN (total - monto_pagado) ELSE 0 END), 0) AS pago_contado_pen,
                COALESCE(SUM(CASE WHEN moneda = 'PEN' AND condicion_pago = 'CREDITO' THEN (total - monto_pagado) ELSE 0 END), 0) AS cartera_credito_pen,
                COALESCE(SUM(CASE WHEN moneda = 'PEN' AND fecha_vencimiento IS NOT NULL AND fecha_vencimiento < CURDATE() THEN (total - monto_pagado) ELSE 0 END), 0) AS vencido_pen
             FROM compras
             WHERE empresa_id = :empresa_id
               AND deleted_at IS NULL
               AND estado = 'CONFIRMADO'
               AND es_bonificacion = 0
               AND total > 0
               AND (total - monto_pagado) > 0
               AND estado_pago IN ('PENDIENTE', 'PARCIAL')"
        );
        $stmtKpi->execute([':empresa_id' => $empresaId]);
        $kpi = $stmtKpi->fetch(PDO::FETCH_ASSOC) ?: [];

        return [
            'rows' => $rows,
            'meta' => $meta,
            'kpis' => [
                'por_pagar_pen'       => (float) ($kpi['por_pagar_pen'] ?? 0),
                'por_pagar_usd'       => (float) ($kpi['por_pagar_usd'] ?? 0),
                'pago_contado_pen'    => (float) ($kpi['pago_contado_pen'] ?? 0),
                'cartera_credito_pen' => (float) ($kpi['cartera_credito_pen'] ?? 0),
                'vencido_pen'         => (float) ($kpi['vencido_pen'] ?? 0),
            ],
        ];
    }

    /**
     * Bloquea y devuelve una venta para aplicar cobro o recalcular saldo.
     *
     * @return array<string, mixed>|null
     */
    public function buscarVentaParaUpdate(int $ventaId, int $empresaId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, codigo_venta, sucursal_id, tercero_id, moneda, total, monto_pagado, estado_pago, estado
             FROM ventas
             WHERE id = :id AND empresa_id = :empresa_id AND deleted_at IS NULL
             FOR UPDATE'
        );
        $stmt->execute([':id' => $ventaId, ':empresa_id' => $empresaId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    /**
     * Bloquea y devuelve una compra para aplicar pago o recalcular saldo.
     *
     * @return array<string, mixed>|null
     */
    public function buscarCompraParaUpdate(int $compraId, int $empresaId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, codigo_compra, sucursal_id, tercero_id, moneda, total, monto_pagado, estado_pago, estado
             FROM compras
             WHERE id = :id AND empresa_id = :empresa_id AND deleted_at IS NULL
             FOR UPDATE'
        );
        $stmt->execute([':id' => $compraId, ':empresa_id' => $empresaId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    public function actualizarPagoVenta(int $ventaId, int $empresaId, string $montoPagado, string $estadoPago, int $usuarioId): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE ventas
             SET monto_pagado = :monto_pagado, estado_pago = :estado_pago, updated_by = :updated_by
             WHERE id = :id AND empresa_id = :empresa_id AND deleted_at IS NULL'
        );
        $stmt->execute([
            ':monto_pagado' => $montoPagado,
            ':estado_pago'  => $estadoPago,
            ':updated_by'   => $usuarioId,
            ':id'           => $ventaId,
            ':empresa_id'   => $empresaId,
        ]);
    }

    public function actualizarPagoCompra(int $compraId, int $empresaId, string $montoPagado, string $estadoPago, int $usuarioId): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE compras
             SET monto_pagado = :monto_pagado, estado_pago = :estado_pago, updated_by = :updated_by
             WHERE id = :id AND empresa_id = :empresa_id AND deleted_at IS NULL'
        );
        $stmt->execute([
            ':monto_pagado' => $montoPagado,
            ':estado_pago'  => $estadoPago,
            ':updated_by'   => $usuarioId,
            ':id'           => $compraId,
            ':empresa_id'   => $empresaId,
        ]);
    }

    public function sumarAplicacionesActivas(int $empresaId, string $documentoTipo, int $documentoId): float
    {
        $stmt = $this->pdo->prepare(
            "SELECT COALESCE(SUM(monto_aplicado), 0)
             FROM tesoreria_movimiento_aplicaciones
             WHERE empresa_id = :empresa_id
               AND documento_tipo = :documento_tipo
               AND documento_id = :documento_id
               AND estado = 'ACTIVO'"
        );
        $stmt->execute([
            ':empresa_id'     => $empresaId,
            ':documento_tipo' => $documentoTipo,
            ':documento_id'   => $documentoId,
        ]);

        return (float) $stmt->fetchColumn();
    }

    /**
     * Lista documentos abiertos (Ventas o Compras) de un tercero y moneda en estricto orden FIFO.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listarDocumentosAbiertosFifo(
        int $empresaId,
        string $documentoTipo,
        int $terceroId,
        string $moneda,
        bool $forUpdate = false
    ): array {
        $esVenta = strtoupper($documentoTipo) === 'VENTA';
        $tabla = $esVenta ? 'ventas' : 'compras';
        $colCodigo = $esVenta ? 'codigo_venta' : 'codigo_compra';
        $lock = $forUpdate ? ' FOR UPDATE' : '';

        $sql = "SELECT
                    id,
                    {$colCodigo} AS codigo_documento,
                    serie_comprobante,
                    numero_comprobante,
                    tipo_comprobante,
                    fecha_emision,
                    fecha_vencimiento,
                    condicion_pago,
                    moneda,
                    total,
                    monto_pagado,
                    (total - monto_pagado) AS saldo_pendiente,
                    estado_pago,
                    tercero_id
                FROM {$tabla}
                WHERE empresa_id = :empresa_id
                  AND tercero_id = :tercero_id
                  AND moneda = :moneda
                  AND deleted_at IS NULL
                  AND estado = 'CONFIRMADO'
                  AND es_bonificacion = 0
                  AND total > 0
                  AND (total - monto_pagado) > 0
                  AND estado_pago IN ('PENDIENTE', 'PARCIAL')
                ORDER BY
                    COALESCE(fecha_vencimiento, fecha_emision) ASC,
                    fecha_emision ASC,
                    id ASC{$lock}";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':empresa_id' => $empresaId,
            ':tercero_id' => $terceroId,
            ':moneda'     => strtoupper(trim($moneda)),
        ]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * @param array<string, mixed> $data
     */
    public function crearAnticipo(array $data): int
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO tesoreria_anticipos (
                empresa_id, sucursal_id, tercero_id, tipo, moneda,
                movimiento_origen_id, monto_original, monto_disponible, estado, created_by
             ) VALUES (
                :empresa_id, :sucursal_id, :tercero_id, :tipo, :moneda,
                :movimiento_origen_id, :monto_original, :monto_disponible, 'DISPONIBLE', :created_by
             )"
        );
        $stmt->execute([
            ':empresa_id'           => $data['empresa_id'],
            ':sucursal_id'          => $data['sucursal_id'],
            ':tercero_id'           => $data['tercero_id'],
            ':tipo'                 => $data['tipo'],
            ':moneda'               => $data['moneda'],
            ':movimiento_origen_id' => $data['movimiento_origen_id'],
            ':monto_original'       => $data['monto_original'],
            ':monto_disponible'     => $data['monto_disponible'],
            ':created_by'           => $data['created_by'],
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function buscarAnticipoPorMovimiento(int $empresaId, int $movimientoId, bool $forUpdate = false): ?array
    {
        $lock = $forUpdate ? ' FOR UPDATE' : '';
        $stmt = $this->pdo->prepare(
            "SELECT *
             FROM tesoreria_anticipos
             WHERE empresa_id = :empresa_id
               AND movimiento_origen_id = :movimiento_id
               AND deleted_at IS NULL{$lock}"
        );
        $stmt->execute([
            ':empresa_id'    => $empresaId,
            ':movimiento_id' => $movimientoId,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    public function anularAnticipoPorMovimiento(int $empresaId, int $movimientoId, int $usuarioId, string $motivo): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE tesoreria_anticipos
             SET estado = 'ANULADO',
                 monto_disponible = 0.00,
                 anulado_by = :anulado_by,
                 anulado_at = NOW(),
                 motivo_anulacion = :motivo,
                 updated_by = :updated_by
             WHERE empresa_id = :empresa_id
               AND movimiento_origen_id = :movimiento_id
               AND deleted_at IS NULL
               AND estado <> 'ANULADO'"
        );
        $stmt->execute([
            ':anulado_by'    => $usuarioId,
            ':motivo'        => $motivo,
            ':updated_by'    => $usuarioId,
            ':empresa_id'    => $empresaId,
            ':movimiento_id' => $movimientoId,
        ]);
    }

    /**
     * @return array{pen: float, usd: float}
     */
    public function sumarAnticiposDisponibles(int $empresaId, string $tipo, ?int $terceroId = null): array
    {
        $where = [
            'empresa_id = :empresa_id',
            'tipo = :tipo',
            "estado = 'DISPONIBLE'",
            'deleted_at IS NULL',
            'monto_disponible > 0',
        ];
        $params = [
            ':empresa_id' => $empresaId,
            ':tipo'       => strtoupper($tipo) === 'CXC' ? 'CXC' : 'CXP',
        ];
        if ($terceroId !== null && $terceroId > 0) {
            $where[] = 'tercero_id = :tercero_id';
            $params[':tercero_id'] = $terceroId;
        }

        $stmt = $this->pdo->prepare(
            "SELECT
                COALESCE(SUM(CASE WHEN moneda = 'PEN' THEN monto_disponible ELSE 0 END), 0) AS pen,
                COALESCE(SUM(CASE WHEN moneda = 'USD' THEN monto_disponible ELSE 0 END), 0) AS usd
             FROM tesoreria_anticipos
             WHERE " . implode(' AND ', $where)
        );
        $stmt->execute($params);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        return [
            'pen' => (float) ($row['pen'] ?? 0),
            'usd' => (float) ($row['usd'] ?? 0),
        ];
    }

    /**
     * Lista el historial de vouchers (1 fila por movimiento) para CxC o CxP, con desglose 1-a-N sin duplicar montos.
     *
     * @param array<string, mixed> $filtros
     * @return array{rows: array<int, array<string, mixed>>, meta: array<string, int>, resumen: array<string, float>}
     */
    public function listarHistorialVouchers(int $empresaId, string $documentoTipo, array $filtros, int $page, int $perPage): array
    {
        $esVenta = strtoupper($documentoTipo) === 'VENTA';
        $pag = $this->normalizarPaginacion($page, $perPage);
        $conceptos = $esVenta ? "'COBRO_VENTA', 'ANTICIPO_CLIENTE'" : "'PAGO_COMPRA', 'ANTICIPO_PROVEEDOR'";

        $where = [
            'm.empresa_id = :empresa_id',
            'm.deleted_at IS NULL',
            "(con.codigo IN ({$conceptos}) OR EXISTS (
                SELECT 1 FROM tesoreria_movimiento_aplicaciones ax
                WHERE ax.empresa_id = m.empresa_id AND ax.movimiento_id = m.id AND ax.documento_tipo = :doc_tipo
            ))",
        ];
        $params = [
            ':empresa_id' => $empresaId,
            ':doc_tipo'   => $esVenta ? 'VENTA' : 'COMPRA',
        ];

        $q = trim((string) ($filtros['q'] ?? ''));
        if ($q !== '') {
            $where[] = "(m.codigo_movimiento LIKE :q
                OR COALESCE(m.numero_operacion, '') LIKE :q
                OR COALESCE(m.observaciones, '') LIKE :q
                OR COALESCE(t.nombre_completo, '') LIKE :q
                OR COALESCE(t.razon_social, '') LIKE :q
                OR COALESCE(t.numero_documento, '') LIKE :q)";
            $params[':q'] = '%' . $q . '%';
        }

        $terceroId = (int) ($filtros['tercero_id'] ?? 0);
        if ($terceroId > 0) {
            $where[] = 'm.tercero_id = :tercero_id';
            $params[':tercero_id'] = $terceroId;
        }

        $moneda = strtoupper(trim((string) ($filtros['moneda'] ?? '')));
        if (in_array($moneda, ['PEN', 'USD'], true)) {
            $where[] = 'm.moneda = :moneda';
            $params[':moneda'] = $moneda;
        }

        $estado = strtoupper(trim((string) ($filtros['estado'] ?? '')));
        if (in_array($estado, ['CONFIRMADO', 'ANULADO'], true)) {
            $where[] = 'm.estado = :estado';
            $params[':estado'] = $estado;
        }

        $fechaDesde = trim((string) ($filtros['fecha_desde'] ?? ''));
        if ($fechaDesde !== '') {
            $where[] = 'DATE(m.fecha_movimiento) >= :fecha_desde';
            $params[':fecha_desde'] = $fechaDesde;
        }

        $fechaHasta = trim((string) ($filtros['fecha_hasta'] ?? ''));
        if ($fechaHasta !== '') {
            $where[] = 'DATE(m.fecha_movimiento) <= :fecha_hasta';
            $params[':fecha_hasta'] = $fechaHasta;
        }

        $whereSql = implode(' AND ', $where);
        $joins = 'LEFT JOIN tesoreria_cuentas co ON co.id = m.cuenta_id
                  LEFT JOIN tesoreria_conceptos con ON con.id = m.concepto_id
                  LEFT JOIN terceros t ON t.id = m.tercero_id
                  LEFT JOIN tesoreria_anticipos ant ON ant.movimiento_origen_id = m.id AND ant.deleted_at IS NULL
                  LEFT JOIN usuarios uc ON uc.id = m.created_by';

        $stmtCount = $this->pdo->prepare("SELECT COUNT(*) FROM tesoreria_movimientos m {$joins} WHERE {$whereSql}");
        $stmtCount->execute($params);
        $total = (int) $stmtCount->fetchColumn();
        $meta = $this->construirMetaPaginacion($pag['page'], $pag['per_page'], $total);
        $offset = ($meta['page'] - 1) * $meta['per_page'];

        $sql = "SELECT
                    m.id,
                    m.codigo_movimiento,
                    m.fecha_movimiento,
                    m.tipo_movimiento,
                    m.metodo_pago,
                    m.moneda,
                    m.monto,
                    m.numero_operacion,
                    m.voucher_path,
                    m.observaciones,
                    m.estado,
                    m.motivo_anulacion,
                    m.anulado_at,
                    m.tercero_id,
                    co.nombre AS cuenta_nombre,
                    con.codigo AS concepto_codigo,
                    con.nombre AS concepto_nombre,
                    COALESCE(NULLIF(t.nombre_completo, ''), t.razon_social) AS tercero_nombre,
                    COALESCE(t.numero_documento, t.codigo_interno) AS tercero_documento,
                    uc.usuario AS creado_por_usuario,
                    ant.id AS anticipo_id,
                    COALESCE(ant.monto_original, 0) AS anticipo_original,
                    COALESCE(ant.monto_disponible, 0) AS anticipo_disponible,
                    ant.estado AS anticipo_estado
                FROM tesoreria_movimientos m
                {$joins}
                WHERE {$whereSql}
                ORDER BY m.fecha_movimiento DESC, m.id DESC
                LIMIT :limit OFFSET :offset";

        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $key => $val) {
            $stmt->bindValue($key, $val);
        }
        $stmt->bindValue(':limit', $meta['per_page'], PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        // Cargar todas las aplicaciones de la página en una sola consulta (sin N+1)
        if (!empty($rows)) {
            $ids = array_map(static fn (array $r): int => (int) $r['id'], $rows);
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $stmtApl = $this->pdo->prepare(
                "SELECT
                    a.id,
                    a.movimiento_id,
                    a.documento_tipo,
                    a.documento_id,
                    a.monto_aplicado,
                    COALESCE(a.fecha_aplicacion, a.created_at) AS fecha_aplicacion,
                    a.estado,
                    CASE
                        WHEN a.documento_tipo = 'VENTA' THEN v.codigo_venta
                        WHEN a.documento_tipo = 'COMPRA' THEN c.codigo_compra
                        ELSE ''
                    END AS documento_codigo,
                    CASE
                        WHEN a.documento_tipo = 'VENTA' THEN CONCAT_WS('-', v.serie_comprobante, v.numero_comprobante)
                        WHEN a.documento_tipo = 'COMPRA' THEN CONCAT_WS('-', c.serie_comprobante, c.numero_comprobante)
                        ELSE ''
                    END AS comprobante
                 FROM tesoreria_movimiento_aplicaciones a
                 LEFT JOIN ventas v ON a.documento_tipo = 'VENTA' AND v.id = a.documento_id AND v.empresa_id = a.empresa_id
                 LEFT JOIN compras c ON a.documento_tipo = 'COMPRA' AND c.id = a.documento_id AND c.empresa_id = a.empresa_id
                 WHERE a.empresa_id = ?
                   AND a.movimiento_id IN ({$placeholders})
                 ORDER BY a.movimiento_id ASC, a.id ASC"
            );
            $stmtApl->execute(array_merge([$empresaId], $ids));
            $aplPorMov = [];
            foreach ($stmtApl->fetchAll(PDO::FETCH_ASSOC) ?: [] as $ap) {
                $mid = (int) $ap['movimiento_id'];
                $aplPorMov[$mid][] = $ap;
            }

            foreach ($rows as &$r) {
                $mid = (int) $r['id'];
                $lista = $aplPorMov[$mid] ?? [];
                $r['aplicaciones'] = $lista;
                $r['total_aplicado'] = array_reduce(
                    $lista,
                    static fn (float $acc, array $a): float => $acc + ((string) $a['estado'] === 'ACTIVO' ? (float) $a['monto_aplicado'] : 0.0),
                    0.0
                );
            }
            unset($r);
        }

        $stmtSum = $this->pdo->prepare(
            "SELECT
                COALESCE(SUM(CASE WHEN m.estado = 'CONFIRMADO' AND m.moneda = 'PEN' THEN m.monto ELSE 0 END), 0) AS total_pen,
                COALESCE(SUM(CASE WHEN m.estado = 'CONFIRMADO' AND m.moneda = 'USD' THEN m.monto ELSE 0 END), 0) AS total_usd
             FROM tesoreria_movimientos m
             {$joins}
             WHERE {$whereSql}"
        );
        $stmtSum->execute($params);
        $res = $stmtSum->fetch(PDO::FETCH_ASSOC) ?: [];

        return [
            'rows'    => $rows,
            'meta'    => $meta,
            'resumen' => [
                'total_pen' => (float) ($res['total_pen'] ?? 0),
                'total_usd' => (float) ($res['total_usd'] ?? 0),
            ],
        ];
    }

    /**
     * Lista los vouchers (sin duplicar) que han amortizado un documento específico (VENTA o COMPRA),
     * incluyendo el desglose completo de todos los comprobantes que ese mismo voucher amortizó.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listarVouchersPorDocumento(int $empresaId, string $documentoTipo, int $documentoId): array
    {
        $tipo = strtoupper($documentoTipo) === 'VENTA' ? 'VENTA' : 'COMPRA';
        $sql = "SELECT
                    m.id,
                    m.codigo_movimiento,
                    m.fecha_movimiento,
                    m.metodo_pago,
                    m.moneda,
                    m.monto,
                    m.numero_operacion,
                    m.voucher_path,
                    m.observaciones,
                    m.estado,
                    m.motivo_anulacion,
                    m.anulado_at,
                    co.nombre AS cuenta_nombre,
                    a.monto_aplicado AS monto_aplicado_doc,
                    COALESCE(a.fecha_aplicacion, a.created_at) AS fecha_aplicacion,
                    a.estado AS estado_aplicacion,
                    COALESCE(ant.monto_original, 0) AS anticipo_original,
                    COALESCE(ant.monto_disponible, 0) AS anticipo_disponible,
                    ant.estado AS anticipo_estado
                FROM tesoreria_movimiento_aplicaciones a
                INNER JOIN tesoreria_movimientos m ON m.id = a.movimiento_id AND m.empresa_id = a.empresa_id
                LEFT JOIN tesoreria_cuentas co ON co.id = m.cuenta_id
                LEFT JOIN tesoreria_anticipos ant ON ant.movimiento_origen_id = m.id AND ant.deleted_at IS NULL
                WHERE a.empresa_id = :empresa_id
                  AND a.documento_tipo = :documento_tipo
                  AND a.documento_id = :documento_id
                  AND m.deleted_at IS NULL
                ORDER BY m.fecha_movimiento DESC, m.id DESC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':empresa_id'     => $empresaId,
            ':documento_tipo' => $tipo,
            ':documento_id'   => $documentoId,
        ]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        if (!empty($rows)) {
            $movIds = array_values(array_unique(array_map(static fn (array $r): int => (int) $r['id'], $rows)));
            $placeholders = implode(',', array_fill(0, count($movIds), '?'));
            $stmtDes = $this->pdo->prepare(
                "SELECT
                    a.movimiento_id,
                    a.documento_tipo,
                    a.documento_id,
                    a.monto_aplicado,
                    COALESCE(a.fecha_aplicacion, a.created_at) AS fecha_aplicacion,
                    a.estado,
                    CASE
                        WHEN a.documento_tipo = 'VENTA' THEN v.codigo_venta
                        WHEN a.documento_tipo = 'COMPRA' THEN c.codigo_compra
                        ELSE ''
                    END AS documento_codigo,
                    CASE
                        WHEN a.documento_tipo = 'VENTA' THEN CONCAT_WS('-', v.serie_comprobante, v.numero_comprobante)
                        WHEN a.documento_tipo = 'COMPRA' THEN CONCAT_WS('-', c.serie_comprobante, c.numero_comprobante)
                        ELSE ''
                    END AS comprobante
                 FROM tesoreria_movimiento_aplicaciones a
                 LEFT JOIN ventas v ON a.documento_tipo = 'VENTA' AND v.id = a.documento_id AND v.empresa_id = a.empresa_id
                 LEFT JOIN compras c ON a.documento_tipo = 'COMPRA' AND c.id = a.documento_id AND c.empresa_id = a.empresa_id
                 WHERE a.empresa_id = ?
                   AND a.movimiento_id IN ({$placeholders})
                 ORDER BY a.movimiento_id ASC, a.id ASC"
            );
            $stmtDes->execute(array_merge([$empresaId], $movIds));
            $desPorMov = [];
            foreach ($stmtDes->fetchAll(PDO::FETCH_ASSOC) ?: [] as $d) {
                $desPorMov[(int) $d['movimiento_id']][] = $d;
            }

            foreach ($rows as &$r) {
                $r['desglose'] = $desPorMov[(int) $r['id']] ?? [];
            }
            unset($r);
        }

        return $rows;
    }
}
