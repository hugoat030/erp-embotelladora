<?php

declare(strict_types=1);

namespace App\Repositories\Tesoreria;

use App\Repositories\BaseRepository;
use App\Services\Tesoreria\CuentaService;
use PDO;

class CuentaRepository extends BaseRepository
{
    /**
     * Lista paginada de cajas y cuentas bancarias con conteo de movimientos asociados.
     *
     * @param array<string, mixed> $filtros
     * @return array{rows: array<int, array<string, mixed>>, meta: array<string, int>, kpis: array<string, mixed>}
     */
    public function listarPaginado(int $empresaId, array $filtros, int $page, int $perPage): array
    {
        $pag = $this->normalizarPaginacion($page, $perPage);
        $where = ['c.empresa_id = :empresa_id', 'c.deleted_at IS NULL'];
        $params = [':empresa_id' => $empresaId];

        $q = trim((string) ($filtros['q'] ?? ''));
        if ($q !== '') {
            $where[] = '(c.codigo LIKE :q OR c.nombre LIKE :q OR c.banco_nombre LIKE :q OR c.numero_cuenta LIKE :q)';
            $params[':q'] = '%' . $q . '%';
        }

        $tipo = trim((string) ($filtros['tipo'] ?? ''));
        if ($tipo !== '') {
            $where[] = 'c.tipo = :tipo';
            $params[':tipo'] = $tipo;
        }

        $moneda = trim((string) ($filtros['moneda'] ?? ''));
        if ($moneda !== '') {
            $where[] = 'c.moneda = :moneda';
            $params[':moneda'] = $moneda;
        }

        $estado = trim((string) ($filtros['estado'] ?? ''));
        if ($estado !== '') {
            $where[] = 'c.estado = :estado';
            $params[':estado'] = $estado;
        }

        $whereSql = implode(' AND ', $where);

        $stmtCount = $this->pdo->prepare("SELECT COUNT(*) FROM tesoreria_cuentas c WHERE {$whereSql}");
        $stmtCount->execute($params);
        $total = (int) $stmtCount->fetchColumn();
        $meta = $this->construirMetaPaginacion($pag['page'], $pag['per_page'], $total);
        $offset = ($meta['page'] - 1) * $meta['per_page'];

        $sql = "SELECT
                    c.*,
                    s.nombre AS sucursal_nombre,
                    (SELECT COUNT(*) FROM tesoreria_movimientos m
                     WHERE (m.cuenta_id = c.id OR m.cuenta_destino_id = c.id)
                       AND m.deleted_at IS NULL) AS total_movimientos
                FROM tesoreria_cuentas c
                LEFT JOIN sucursales s ON s.id = c.sucursal_id AND s.deleted_at IS NULL
                WHERE {$whereSql}
                ORDER BY c.es_principal DESC, c.estado ASC, c.nombre ASC
                LIMIT :limit OFFSET :offset";

        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $key => $val) {
            $stmt->bindValue($key, $val);
        }
        $stmt->bindValue(':limit', $meta['per_page'], PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        $rows = array_map([$this, 'hidratarCuenta'], $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []);

        $stmtKpi = $this->pdo->prepare(
            "SELECT
                COALESCE(SUM(CASE WHEN moneda = 'PEN' AND estado = 'ACTIVO' THEN saldo_actual ELSE 0 END), 0) AS saldo_pen,
                COALESCE(SUM(CASE WHEN moneda = 'USD' AND estado = 'ACTIVO' THEN saldo_actual ELSE 0 END), 0) AS saldo_usd,
                SUM(CASE WHEN estado = 'ACTIVO' THEN 1 ELSE 0 END) AS activas
             FROM tesoreria_cuentas
             WHERE empresa_id = :empresa_id AND deleted_at IS NULL"
        );
        $stmtKpi->execute([':empresa_id' => $empresaId]);
        $kpis = $stmtKpi->fetch(PDO::FETCH_ASSOC) ?: ['saldo_pen' => 0, 'saldo_usd' => 0, 'activas' => 0];

        return [
            'rows' => $rows,
            'meta' => $meta,
            'kpis' => [
                'saldo_pen' => (float) ($kpis['saldo_pen'] ?? 0),
                'saldo_usd' => (float) ($kpis['saldo_usd'] ?? 0),
                'activas'   => (int) ($kpis['activas'] ?? 0),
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
                    c.*,
                    s.nombre AS sucursal_nombre,
                    (SELECT COUNT(*) FROM tesoreria_movimientos m
                     WHERE (m.cuenta_id = c.id OR m.cuenta_destino_id = c.id)
                       AND m.deleted_at IS NULL) AS total_movimientos
                FROM tesoreria_cuentas c
                LEFT JOIN sucursales s ON s.id = c.sucursal_id AND s.deleted_at IS NULL
                WHERE c.id = :id AND c.empresa_id = :empresa_id AND c.deleted_at IS NULL{$lock}";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':id' => $id, ':empresa_id' => $empresaId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? $this->hidratarCuenta($row) : null;
    }

    public function existeCodigo(int $empresaId, string $codigo, ?int $excluirId = null): bool
    {
        $sql = 'SELECT COUNT(*) FROM tesoreria_cuentas WHERE empresa_id = :empresa_id AND codigo = :codigo AND deleted_at IS NULL';
        $params = [':empresa_id' => $empresaId, ':codigo' => $codigo];
        if ($excluirId !== null && $excluirId > 0) {
            $sql .= ' AND id <> :id';
            $params[':id'] = $excluirId;
        }
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return (int) $stmt->fetchColumn() > 0;
    }

    public function contarReferencias(int $cuentaId): int
    {
        $stmt = $this->pdo->prepare(
            'SELECT COUNT(*) FROM tesoreria_movimientos
             WHERE (cuenta_id = :id1 OR cuenta_destino_id = :id2) AND deleted_at IS NULL'
        );
        $stmt->execute([':id1' => $cuentaId, ':id2' => $cuentaId]);

        return (int) $stmt->fetchColumn();
    }

    /**
     * @param array<string, mixed> $data
     */
    public function crear(array $data): int
    {
        $metodos = CuentaService::resolverMetodosPermitidos(
            (string) ($data['tipo'] ?? 'CAJA_EFECTIVO'),
            $data['metodos_pago_permitidos'] ?? null
        );
        $metodosJson = json_encode($metodos, JSON_UNESCAPED_UNICODE);

        $stmt = $this->pdo->prepare(
            'INSERT INTO tesoreria_cuentas (
                empresa_id, sucursal_id, codigo, nombre, tipo, banco_nombre, numero_cuenta, cci,
                metodos_pago_permitidos, moneda, saldo_actual, es_principal, estado, created_by
            ) VALUES (
                :empresa_id, :sucursal_id, :codigo, :nombre, :tipo, :banco_nombre, :numero_cuenta, :cci,
                :metodos_pago_permitidos, :moneda, :saldo_actual, :es_principal, :estado, :created_by
            )'
        );
        $stmt->execute([
            ':empresa_id'              => $data['empresa_id'],
            ':sucursal_id'             => $data['sucursal_id'],
            ':codigo'                  => $data['codigo'],
            ':nombre'                  => $data['nombre'],
            ':tipo'                    => $data['tipo'],
            ':banco_nombre'            => $data['banco_nombre'],
            ':numero_cuenta'           => $data['numero_cuenta'],
            ':cci'                     => $data['cci'],
            ':metodos_pago_permitidos' => is_string($metodosJson) ? $metodosJson : '["EFECTIVO"]',
            ':moneda'                  => $data['moneda'],
            ':saldo_actual'            => $data['saldo_actual'] ?? '0.00',
            ':es_principal'            => !empty($data['es_principal']) ? 1 : 0,
            ':estado'                  => $data['estado'] ?? 'ACTIVO',
            ':created_by'              => $data['created_by'],
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @param array<string, mixed> $data
     */
    public function actualizar(int $id, int $empresaId, array $data): void
    {
        $metodos = CuentaService::resolverMetodosPermitidos(
            (string) ($data['tipo'] ?? 'CAJA_EFECTIVO'),
            $data['metodos_pago_permitidos'] ?? null
        );
        $metodosJson = json_encode($metodos, JSON_UNESCAPED_UNICODE);

        $stmt = $this->pdo->prepare(
            'UPDATE tesoreria_cuentas
             SET sucursal_id = :sucursal_id,
                 codigo = :codigo,
                 nombre = :nombre,
                 tipo = :tipo,
                 banco_nombre = :banco_nombre,
                 numero_cuenta = :numero_cuenta,
                 cci = :cci,
                 metodos_pago_permitidos = :metodos_pago_permitidos,
                 es_principal = :es_principal,
                 updated_by = :updated_by
             WHERE id = :id AND empresa_id = :empresa_id AND deleted_at IS NULL'
        );
        $stmt->execute([
            ':sucursal_id'             => $data['sucursal_id'],
            ':codigo'                  => $data['codigo'],
            ':nombre'                  => $data['nombre'],
            ':tipo'                    => $data['tipo'],
            ':banco_nombre'            => $data['banco_nombre'],
            ':numero_cuenta'           => $data['numero_cuenta'],
            ':cci'                     => $data['cci'],
            ':metodos_pago_permitidos' => is_string($metodosJson) ? $metodosJson : '["EFECTIVO"]',
            ':es_principal'            => !empty($data['es_principal']) ? 1 : 0,
            ':updated_by'              => $data['updated_by'],
            ':id'                      => $id,
            ':empresa_id'              => $empresaId,
        ]);
    }

    public function desmarcarPrincipales(int $empresaId, string $moneda, int $exceptoId = 0): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE tesoreria_cuentas
             SET es_principal = 0
             WHERE empresa_id = :empresa_id AND moneda = :moneda AND id <> :id AND deleted_at IS NULL'
        );
        $stmt->execute([
            ':empresa_id' => $empresaId,
            ':moneda'     => $moneda,
            ':id'         => $exceptoId,
        ]);
    }

    public function cambiarEstado(int $id, int $empresaId, string $estado, int $usuarioId): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE tesoreria_cuentas
             SET estado = :estado, updated_by = :updated_by
             WHERE id = :id AND empresa_id = :empresa_id AND deleted_at IS NULL'
        );
        $stmt->execute([
            ':estado'     => $estado,
            ':updated_by' => $usuarioId,
            ':id'         => $id,
            ':empresa_id' => $empresaId,
        ]);
    }

    public function eliminarLogico(int $id, int $empresaId, string $codigoArchivado, int $usuarioId): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE tesoreria_cuentas
             SET codigo = :codigo, deleted_at = NOW(), updated_by = :updated_by
             WHERE id = :id AND empresa_id = :empresa_id AND deleted_at IS NULL'
        );
        $stmt->execute([
            ':codigo'     => $codigoArchivado,
            ':updated_by' => $usuarioId,
            ':id'         => $id,
            ':empresa_id' => $empresaId,
        ]);
    }

    public function actualizarSaldo(int $id, int $empresaId, string $nuevoSaldo, int $usuarioId): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE tesoreria_cuentas
             SET saldo_actual = :saldo, updated_by = :updated_by
             WHERE id = :id AND empresa_id = :empresa_id AND deleted_at IS NULL'
        );
        $stmt->execute([
            ':saldo'      => $nuevoSaldo,
            ':updated_by' => $usuarioId,
            ':id'         => $id,
            ':empresa_id' => $empresaId,
        ]);
    }

    /**
     * Lista cuentas activas para selects y formularios.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listarActivas(int $empresaId, ?string $moneda = null): array
    {
        $sql = "SELECT id, codigo, nombre, tipo, banco_nombre, metodos_pago_permitidos, moneda, saldo_actual, es_principal, sucursal_id
                FROM tesoreria_cuentas
                WHERE empresa_id = :empresa_id AND estado = 'ACTIVO' AND deleted_at IS NULL";
        $params = [':empresa_id' => $empresaId];

        if ($moneda !== null && $moneda !== '') {
            $sql .= ' AND moneda = :moneda';
            $params[':moneda'] = $moneda;
        }

        $sql .= ' ORDER BY es_principal DESC, nombre ASC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return array_map([$this, 'hidratarCuenta'], $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []);
    }

    /**
     * Obtiene la cuenta principal activa en la moneda solicitada (priorizando sucursal).
     *
     * @return array<string, mixed>|null
     */
    public function buscarCuentaPorDefecto(int $empresaId, string $moneda, ?int $sucursalId = null): ?array
    {
        $sql = "SELECT *
                FROM tesoreria_cuentas
                WHERE empresa_id = :empresa_id
                  AND moneda = :moneda
                  AND estado = 'ACTIVO'
                  AND deleted_at IS NULL
                ORDER BY
                    es_principal DESC,
                    (sucursal_id = :sucursal_id) DESC,
                    FIELD(tipo, 'CAJA_EFECTIVO', 'BILLETERA_DIGITAL', 'CUENTA_BANCARIA', 'POS_TARJETA') ASC,
                    id ASC
                LIMIT 1";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':empresa_id'  => $empresaId,
            ':moneda'      => $moneda,
            ':sucursal_id' => $sucursalId ?? 0,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? $this->hidratarCuenta($row) : null;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function hidratarCuenta(array $row): array
    {
        $row['metodos_pago_permitidos'] = CuentaService::resolverMetodosPermitidos(
            (string) ($row['tipo'] ?? 'CAJA_EFECTIVO'),
            $row['metodos_pago_permitidos'] ?? null
        );

        return $row;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listarSucursalesActivas(int $empresaId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT id, nombre, es_principal
             FROM sucursales
             WHERE empresa_id = :empresa_id AND estado = 'ACTIVO' AND deleted_at IS NULL
             ORDER BY es_principal DESC, nombre ASC"
        );
        $stmt->execute([':empresa_id' => $empresaId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
}
