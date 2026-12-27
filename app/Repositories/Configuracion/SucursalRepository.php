<?php

declare(strict_types=1);

namespace App\Repositories\Configuracion;

use App\Repositories\BaseRepository;
use PDO;

class SucursalRepository extends BaseRepository
{
    /**
     * Lista sucursales paginadas con conteo de almacenes activos (sin N+1).
     *
     * @param array{q?: string, tipo?: string, estado?: string} $filtros
     * @return array{
     *     items: array<int, array<string, mixed>>,
     *     meta: array{page: int, per_page: int, total: int, last_page: int},
     *     resumen: array{total: int, activos: int, inactivos: int}
     * }
     */
    public function paginar(int $empresaId, array $filtros, int $page, int $perPage): array
    {
        $pag = $this->normalizarPaginacion($page, $perPage);
        $where = ['s.empresa_id = :empresa_id', 's.deleted_at IS NULL'];
        $params = ['empresa_id' => $empresaId];

        $q = trim((string) ($filtros['q'] ?? ''));
        if ($q !== '') {
            $where[] = "(s.codigo LIKE :q_cod OR s.nombre LIKE :q_nom OR COALESCE(s.direccion, '') LIKE :q_dir)";
            $like = '%' . $q . '%';
            $params['q_cod'] = $like;
            $params['q_nom'] = $like;
            $params['q_dir'] = $like;
        }

        $tipo = strtoupper(trim((string) ($filtros['tipo'] ?? '')));
        if (in_array($tipo, ['PLANTA', 'CENTRO_DISTRIBUCION', 'PUNTO_VENTA', 'SEDE_ADMINISTRATIVA'], true)) {
            $where[] = 's.tipo = :tipo';
            $params['tipo'] = $tipo;
        }

        $estado = strtoupper(trim((string) ($filtros['estado'] ?? '')));
        if (in_array($estado, ['ACTIVO', 'INACTIVO'], true)) {
            $where[] = 's.estado = :estado';
            $params['estado'] = $estado;
        }

        $whereSql = implode(' AND ', $where);

        $stmtTotal = $this->pdo->prepare("SELECT COUNT(*) FROM sucursales s WHERE {$whereSql}");
        $stmtTotal->execute($params);
        $total = (int) $stmtTotal->fetchColumn();

        $meta = $this->construirMetaPaginacion($pag['page'], $pag['per_page'], $total);
        $offset = ($meta['page'] - 1) * $meta['per_page'];

        $sql = "SELECT
                    s.id,
                    s.empresa_id,
                    s.codigo,
                    s.nombre,
                    s.tipo,
                    s.direccion,
                    s.telefono,
                    s.es_principal,
                    s.estado,
                    COALESCE(a_cnt.total_almacenes, 0) AS almacenes_total,
                    COALESCE(a_cnt.almacenes_activos, 0) AS almacenes_activos
                FROM sucursales s
                LEFT JOIN (
                    SELECT
                        sucursal_id,
                        COUNT(*) AS total_almacenes,
                        SUM(CASE WHEN estado = 'ACTIVO' THEN 1 ELSE 0 END) AS almacenes_activos
                    FROM almacenes
                    WHERE deleted_at IS NULL
                    GROUP BY sucursal_id
                ) a_cnt ON a_cnt.sucursal_id = s.id
                WHERE {$whereSql}
                ORDER BY COALESCE(s.updated_at, s.created_at) DESC, s.id DESC
                LIMIT :limit OFFSET :offset";

        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue(':' . $key, $value);
        }
        $stmt->bindValue(':limit', $meta['per_page'], PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $stmtResumen = $this->pdo->prepare(
            "SELECT
                COUNT(*) AS total,
                SUM(CASE WHEN estado = 'ACTIVO' THEN 1 ELSE 0 END) AS activos,
                SUM(CASE WHEN estado = 'INACTIVO' THEN 1 ELSE 0 END) AS inactivos
             FROM sucursales
             WHERE empresa_id = :empresa_id
               AND deleted_at IS NULL"
        );
        $stmtResumen->execute(['empresa_id' => $empresaId]);
        $resRow = $stmtResumen->fetch(PDO::FETCH_ASSOC) ?: [];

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
    public function listarActivas(int $empresaId): array
    {
        $sql = "SELECT id, codigo, nombre, tipo, es_principal
                FROM sucursales
                WHERE empresa_id = :empresa_id
                  AND estado = 'ACTIVO'
                  AND deleted_at IS NULL
                ORDER BY es_principal DESC, nombre ASC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['empresa_id' => $empresaId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listarTodasEmpresa(int $empresaId): array
    {
        $sql = 'SELECT id, codigo, nombre, tipo, estado
                FROM sucursales
                WHERE empresa_id = :empresa_id
                  AND deleted_at IS NULL
                ORDER BY es_principal DESC, nombre ASC';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['empresa_id' => $empresaId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function buscarPorId(int $id, int $empresaId): ?array
    {
        $sql = 'SELECT *
                FROM sucursales
                WHERE id = :id
                  AND empresa_id = :empresa_id
                  AND deleted_at IS NULL
                LIMIT 1';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'id'         => $id,
            'empresa_id' => $empresaId,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : null;
    }

    public function existeCodigo(int $empresaId, string $codigo, ?int $excluirId = null): bool
    {
        $sql = 'SELECT COUNT(*)
                FROM sucursales
                WHERE empresa_id = :empresa_id
                  AND codigo = :codigo
                  AND deleted_at IS NULL';
        $params = ['empresa_id' => $empresaId, 'codigo' => $codigo];

        if ($excluirId !== null && $excluirId > 0) {
            $sql .= ' AND id <> :excluir_id';
            $params['excluir_id'] = $excluirId;
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return (int) $stmt->fetchColumn() > 0;
    }

    public function contarAlmacenesActivos(int $sucursalId): int
    {
        $sql = "SELECT COUNT(*)
                FROM almacenes
                WHERE sucursal_id = :sucursal_id
                  AND estado = 'ACTIVO'
                  AND deleted_at IS NULL";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['sucursal_id' => $sucursalId]);

        return (int) $stmt->fetchColumn();
    }

    /**
     * Cuenta todos los almacenes (activos e inactivos, no eliminados) vinculados a la sucursal.
     */
    public function contarAlmacenesTotales(int $sucursalId): int
    {
        $sql = 'SELECT COUNT(*)
                FROM almacenes
                WHERE sucursal_id = :sucursal_id
                  AND deleted_at IS NULL';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['sucursal_id' => $sucursalId]);

        return (int) $stmt->fetchColumn();
    }

    /**
     * @param array<string, mixed> $data
     */
    public function crear(array $data): int
    {
        $sql = "INSERT INTO sucursales (
                    empresa_id, codigo, nombre, tipo, direccion, telefono, es_principal, estado, created_by, updated_by
                ) VALUES (
                    :empresa_id, :codigo, :nombre, :tipo, :direccion, :telefono, 0, 'ACTIVO', :created_by, :updated_by
                )";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'empresa_id' => $data['empresa_id'],
            'codigo'     => $data['codigo'],
            'nombre'     => $data['nombre'],
            'tipo'       => $data['tipo'],
            'direccion'  => $data['direccion'],
            'telefono'   => $data['telefono'],
            'created_by' => $data['created_by'],
            'updated_by' => $data['created_by'],
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @param array<string, mixed> $data
     */
    public function actualizar(int $id, int $empresaId, array $data): void
    {
        $sql = 'UPDATE sucursales
                SET codigo = :codigo,
                    nombre = :nombre,
                    tipo = :tipo,
                    direccion = :direccion,
                    telefono = :telefono,
                    updated_by = :updated_by
                WHERE id = :id
                  AND empresa_id = :empresa_id
                  AND deleted_at IS NULL';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'codigo'     => $data['codigo'],
            'nombre'     => $data['nombre'],
            'tipo'       => $data['tipo'],
            'direccion'  => $data['direccion'],
            'telefono'   => $data['telefono'],
            'updated_by' => $data['updated_by'],
            'id'         => $id,
            'empresa_id' => $empresaId,
        ]);
    }

    public function cambiarEstado(int $id, int $empresaId, string $estado, int $updatedBy): void
    {
        $sql = 'UPDATE sucursales
                SET estado = :estado,
                    updated_by = :updated_by
                WHERE id = :id
                  AND empresa_id = :empresa_id
                  AND deleted_at IS NULL';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'estado'     => $estado,
            'updated_by' => $updatedBy,
            'id'         => $id,
            'empresa_id' => $empresaId,
        ]);
    }

    /**
     * Ejecuta borrado lógico (Soft Delete) archivando el código para liberar el índice UNIQUE `(empresa_id, codigo)`.
     */
    public function eliminarLogico(int $id, int $empresaId, string $codigoArchivado, int $updatedBy): void
    {
        $sql = "UPDATE sucursales
                SET codigo = :codigo_archivado,
                    estado = 'INACTIVO',
                    deleted_at = NOW(),
                    updated_by = :updated_by
                WHERE id = :id
                  AND empresa_id = :empresa_id
                  AND deleted_at IS NULL";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'codigo_archivado' => $codigoArchivado,
            'updated_by'       => $updatedBy,
            'id'               => $id,
            'empresa_id'       => $empresaId,
        ]);
    }
}
