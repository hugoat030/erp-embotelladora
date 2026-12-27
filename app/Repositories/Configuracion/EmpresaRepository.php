<?php

declare(strict_types=1);

namespace App\Repositories\Configuracion;

use App\Repositories\BaseRepository;
use PDO;

class EmpresaRepository extends BaseRepository
{
    /**
     * Lista empresas paginadas con conteo de sucursales y almacenes activos (sin N+1).
     *
     * @param array{q?: string, estado?: string} $filtros
     * @return array{
     *     items: array<int, array<string, mixed>>,
     *     meta: array{page: int, per_page: int, total: int, last_page: int},
     *     resumen: array{total: int, activos: int, inactivos: int}
     * }
     */
    public function paginar(array $filtros, int $page, int $perPage): array
    {
        $pag = $this->normalizarPaginacion($page, $perPage);
        $where = ['e.deleted_at IS NULL'];
        $params = [];

        $q = trim((string) ($filtros['q'] ?? ''));
        if ($q !== '') {
            $where[] = "(e.ruc LIKE :q_ruc
                OR e.razon_social LIKE :q_rs
                OR e.nombre_comercial LIKE :q_nc
                OR COALESCE(e.direccion_fiscal, '') LIKE :q_dir)";
            $like = '%' . $q . '%';
            $params['q_ruc'] = $like;
            $params['q_rs'] = $like;
            $params['q_nc'] = $like;
            $params['q_dir'] = $like;
        }

        $estado = strtoupper(trim((string) ($filtros['estado'] ?? '')));
        if (in_array($estado, ['ACTIVO', 'INACTIVO'], true)) {
            $where[] = 'e.estado = :estado';
            $params['estado'] = $estado;
        }

        $whereSql = implode(' AND ', $where);

        $stmtTotal = $this->pdo->prepare("SELECT COUNT(*) FROM empresas e WHERE {$whereSql}");
        $stmtTotal->execute($params);
        $total = (int) $stmtTotal->fetchColumn();

        $meta = $this->construirMetaPaginacion($pag['page'], $pag['per_page'], $total);
        $offset = ($meta['page'] - 1) * $meta['per_page'];

        $sql = "SELECT
                    e.id,
                    e.ruc,
                    e.razon_social,
                    e.nombre_comercial,
                    e.direccion_fiscal,
                    e.telefono,
                    e.correo,
                    e.logo_path,
                    e.moneda_base,
                    e.es_principal,
                    e.estado,
                    e.created_at,
                    COALESCE(s_cnt.total_sucursales, 0) AS sucursales_total,
                    COALESCE(a_cnt.total_almacenes, 0) AS almacenes_total,
                    COALESCE(u_cnt.total_usuarios, 0) AS usuarios_total,
                    COALESCE(c_cnt.total_cargos, 0) AS cargos_total,
                    (COALESCE(v_cnt.total_ventas, 0) + COALESCE(co_cnt.total_compras, 0) + COALESCE(km_cnt.total_kardex, 0)) AS movimientos_total
                FROM empresas e
                LEFT JOIN (
                    SELECT empresa_id, COUNT(*) AS total_sucursales
                    FROM sucursales
                    WHERE deleted_at IS NULL
                    GROUP BY empresa_id
                ) s_cnt ON s_cnt.empresa_id = e.id
                LEFT JOIN (
                    SELECT empresa_id, COUNT(*) AS total_almacenes
                    FROM almacenes
                    WHERE deleted_at IS NULL
                    GROUP BY empresa_id
                ) a_cnt ON a_cnt.empresa_id = e.id
                LEFT JOIN (
                    SELECT empresa_id, COUNT(*) AS total_usuarios
                    FROM usuarios
                    WHERE deleted_at IS NULL
                    GROUP BY empresa_id
                ) u_cnt ON u_cnt.empresa_id = e.id
                LEFT JOIN (
                    SELECT empresa_id, COUNT(*) AS total_cargos
                    FROM cargos
                    WHERE deleted_at IS NULL
                    GROUP BY empresa_id
                ) c_cnt ON c_cnt.empresa_id = e.id
                LEFT JOIN (
                    SELECT empresa_id, COUNT(*) AS total_ventas
                    FROM ventas
                    WHERE deleted_at IS NULL
                    GROUP BY empresa_id
                ) v_cnt ON v_cnt.empresa_id = e.id
                LEFT JOIN (
                    SELECT empresa_id, COUNT(*) AS total_compras
                    FROM compras
                    WHERE deleted_at IS NULL
                    GROUP BY empresa_id
                ) co_cnt ON co_cnt.empresa_id = e.id
                LEFT JOIN (
                    SELECT empresa_id, COUNT(*) AS total_kardex
                    FROM kardex_movimientos
                    GROUP BY empresa_id
                ) km_cnt ON km_cnt.empresa_id = e.id
                WHERE {$whereSql}
                ORDER BY COALESCE(e.updated_at, e.created_at) DESC, e.id DESC
                LIMIT :limit OFFSET :offset";

        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue(':' . $key, $value);
        }
        $stmt->bindValue(':limit', $meta['per_page'], PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $stmtResumen = $this->pdo->query(
            "SELECT
                COUNT(*) AS total,
                SUM(CASE WHEN estado = 'ACTIVO' THEN 1 ELSE 0 END) AS activos,
                SUM(CASE WHEN estado = 'INACTIVO' THEN 1 ELSE 0 END) AS inactivos
             FROM empresas
             WHERE deleted_at IS NULL"
        );
        $resRow = ($stmtResumen ? $stmtResumen->fetch(PDO::FETCH_ASSOC) : []) ?: [];

        return [
            'items'   => $items,
            'meta'    => $meta,
            'resumen' => [
                'total'     => (int) ($resRow['total'] ?? 0),
                'activos'   => (int) ($resRow['activos'] ?? 0),
                'inactivos' => (int) ($resRow['inactivos'] ?? 0),
            ],
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listarActivas(): array
    {
        $sql = "SELECT id, ruc, razon_social, nombre_comercial, es_principal
                FROM empresas
                WHERE estado = 'ACTIVO'
                  AND deleted_at IS NULL
                ORDER BY es_principal DESC, razon_social ASC";

        $stmt = $this->pdo->query($sql);

        return $stmt !== false ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function buscarPorId(int $id): ?array
    {
        $sql = 'SELECT *
                FROM empresas
                WHERE id = :id
                  AND deleted_at IS NULL
                LIMIT 1';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : null;
    }

    /**
     * Obtiene la empresa principal (o la primera activa no eliminada como respaldo).
     *
     * @return array<string, mixed>|null
     */
    public function buscarPrincipal(): ?array
    {
        $sql = "SELECT *
                FROM empresas
                WHERE deleted_at IS NULL
                ORDER BY es_principal DESC, CASE WHEN estado = 'ACTIVO' THEN 0 ELSE 1 END, id ASC
                LIMIT 1";

        $stmt = $this->pdo->query($sql);
        $row = $stmt !== false ? $stmt->fetch(PDO::FETCH_ASSOC) : false;

        return $row !== false ? $row : null;
    }

    public function existeRuc(string $ruc, ?int $excluirId = null): bool
    {
        $sql = 'SELECT COUNT(*) FROM empresas WHERE ruc = :ruc AND deleted_at IS NULL';
        $params = ['ruc' => $ruc];
        if ($excluirId !== null && $excluirId > 0) {
            $sql .= ' AND id <> :excluir_id';
            $params['excluir_id'] = $excluirId;
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return (int) $stmt->fetchColumn() > 0;
    }

    public function contarSucursalesActivas(int $empresaId): int
    {
        $sql = "SELECT COUNT(*)
                FROM sucursales
                WHERE empresa_id = :empresa_id
                  AND estado = 'ACTIVO'
                  AND deleted_at IS NULL";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['empresa_id' => $empresaId]);

        return (int) $stmt->fetchColumn();
    }

    /**
     * Cuenta todas las referencias operativas vigentes vinculadas a la empresa
     * (sucursales, almacenes, usuarios y cargos) para inmutabilidad condicional de RUC y borrado lógico.
     *
     * @return array{sucursales: int, almacenes: int, usuarios: int, cargos: int, total: int}
     */
    public function contarReferenciasTotales(int $empresaId): array
    {
        $sql = 'SELECT
                    (SELECT COUNT(*) FROM sucursales WHERE empresa_id = :e1 AND deleted_at IS NULL) AS sucursales,
                    (SELECT COUNT(*) FROM almacenes WHERE empresa_id = :e2 AND deleted_at IS NULL) AS almacenes,
                    (SELECT COUNT(*) FROM usuarios WHERE empresa_id = :e3 AND deleted_at IS NULL) AS usuarios,
                    (SELECT COUNT(*) FROM cargos WHERE empresa_id = :e4 AND deleted_at IS NULL) AS cargos';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'e1' => $empresaId,
            'e2' => $empresaId,
            'e3' => $empresaId,
            'e4' => $empresaId,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $suc = (int) ($row['sucursales'] ?? 0);
        $alm = (int) ($row['almacenes'] ?? 0);
        $usr = (int) ($row['usuarios'] ?? 0);
        $car = (int) ($row['cargos'] ?? 0);

        return [
            'sucursales' => $suc,
            'almacenes'  => $alm,
            'usuarios'   => $usr,
            'cargos'     => $car,
            'total'      => $suc + $alm + $usr + $car,
        ];
    }

    /**
     * Cuenta transacciones registradas de la empresa (ventas, compras y movimientos de Kardex)
     * para determinar si el RUC debe permanecer protegido contra edición.
     *
     * @return array{ventas: int, compras: int, kardex: int, total: int}
     */
    public function contarMovimientosTransaccionales(int $empresaId): array
    {
        $sql = 'SELECT
                    (SELECT COUNT(*) FROM ventas WHERE empresa_id = :e1 AND deleted_at IS NULL) AS ventas,
                    (SELECT COUNT(*) FROM compras WHERE empresa_id = :e2 AND deleted_at IS NULL) AS compras,
                    (SELECT COUNT(*) FROM kardex_movimientos WHERE empresa_id = :e3) AS kardex';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'e1' => $empresaId,
            'e2' => $empresaId,
            'e3' => $empresaId,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $ventas = (int) ($row['ventas'] ?? 0);
        $compras = (int) ($row['compras'] ?? 0);
        $kardex = (int) ($row['kardex'] ?? 0);

        return [
            'ventas'  => $ventas,
            'compras' => $compras,
            'kardex'  => $kardex,
            'total'   => $ventas + $compras + $kardex,
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    public function crear(array $data): int
    {
        $sql = "INSERT INTO empresas (
                    ruc, razon_social, nombre_comercial, direccion_fiscal, telefono, correo,
                    logo_path, moneda_base, es_principal, estado, created_by, updated_by
                ) VALUES (
                    :ruc, :razon_social, :nombre_comercial, :direccion_fiscal, :telefono, :correo,
                    :logo_path, :moneda_base, 0, 'ACTIVO', :created_by, :updated_by
                )";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'ruc'              => $data['ruc'],
            'razon_social'     => $data['razon_social'],
            'nombre_comercial' => $data['nombre_comercial'],
            'direccion_fiscal' => $data['direccion_fiscal'],
            'telefono'         => $data['telefono'],
            'correo'           => $data['correo'],
            'logo_path'        => $data['logo_path'] ?? null,
            'moneda_base'      => $data['moneda_base'],
            'created_by'       => $data['created_by'],
            'updated_by'       => $data['created_by'],
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @param array<string, mixed> $data
     */
    public function actualizar(int $id, array $data): void
    {
        $sql = 'UPDATE empresas
                SET ruc = :ruc,
                    razon_social = :razon_social,
                    nombre_comercial = :nombre_comercial,
                    direccion_fiscal = :direccion_fiscal,
                    telefono = :telefono,
                    correo = :correo,
                    logo_path = :logo_path,
                    moneda_base = :moneda_base,
                    updated_by = :updated_by
                WHERE id = :id
                  AND deleted_at IS NULL';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'ruc'              => $data['ruc'],
            'razon_social'     => $data['razon_social'],
            'nombre_comercial' => $data['nombre_comercial'],
            'direccion_fiscal' => $data['direccion_fiscal'],
            'telefono'         => $data['telefono'],
            'correo'           => $data['correo'],
            'logo_path'        => $data['logo_path'] ?? null,
            'moneda_base'      => $data['moneda_base'],
            'updated_by'       => $data['updated_by'],
            'id'               => $id,
        ]);
    }

    public function cambiarEstado(int $id, string $estado, int $updatedBy): void
    {
        $sql = 'UPDATE empresas
                SET estado = :estado,
                    updated_by = :updated_by
                WHERE id = :id
                  AND deleted_at IS NULL';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'estado'     => $estado,
            'updated_by' => $updatedBy,
            'id'         => $id,
        ]);
    }

    /**
     * Ejecuta borrado lógico (Soft Delete) archivando el RUC para liberar el índice UNIQUE `uq_empresas_ruc`.
     */
    public function eliminarLogico(int $id, string $rucArchivado, int $updatedBy): void
    {
        $sql = "UPDATE empresas
                SET ruc = :ruc_archivado,
                    estado = 'INACTIVO',
                    deleted_at = NOW(),
                    updated_by = :updated_by
                WHERE id = :id
                  AND deleted_at IS NULL";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'ruc_archivado' => $rucArchivado,
            'updated_by'    => $updatedBy,
            'id'            => $id,
        ]);
    }
}
