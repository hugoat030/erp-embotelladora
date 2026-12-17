<?php

declare(strict_types=1);

namespace App\Repositories\Seguridad;

use App\Repositories\BaseRepository;
use PDO;

class CargoRepository extends BaseRepository
{
    /**
     * Lista cargos paginados con conteo real de usuarios activos y permisos asignados (sin consultas N+1).
     *
     * @param array{q?: string, estado?: string} $filtros
     * @return array{
     *     items: array<int, array<string, mixed>>,
     *     meta: array{page: int, per_page: int, total: int, last_page: int},
     *     resumen: array{total: int, activos: int, inactivos: int}
     * }
     */
    public function paginar(int $empresaId, array $filtros, int $page, int $perPage): array
    {
        $pag = $this->normalizarPaginacion($page, $perPage);
        $where = ['c.empresa_id = :empresa_id', 'c.deleted_at IS NULL'];
        $params = ['empresa_id' => $empresaId];

        $q = trim((string) ($filtros['q'] ?? ''));
        if ($q !== '') {
            $where[] = '(c.codigo LIKE :q_codigo OR c.nombre LIKE :q_nombre OR COALESCE(c.descripcion, \'\') LIKE :q_desc)';
            $like = '%' . $q . '%';
            $params['q_codigo'] = $like;
            $params['q_nombre'] = $like;
            $params['q_desc'] = $like;
        }

        $estado = strtoupper(trim((string) ($filtros['estado'] ?? '')));
        if (in_array($estado, ['ACTIVO', 'INACTIVO'], true)) {
            $where[] = 'c.estado = :estado';
            $params['estado'] = $estado;
        }

        $whereSql = implode(' AND ', $where);

        $stmtTotal = $this->pdo->prepare("SELECT COUNT(*) FROM cargos c WHERE {$whereSql}");
        $stmtTotal->execute($params);
        $total = (int) $stmtTotal->fetchColumn();

        $meta = $this->construirMetaPaginacion($pag['page'], $pag['per_page'], $total);
        $offset = ($meta['page'] - 1) * $meta['per_page'];

        $sql = "SELECT
                    c.id,
                    c.empresa_id,
                    c.codigo,
                    c.nombre,
                    c.descripcion,
                    c.es_sistema,
                    c.permisos_version,
                    c.estado,
                    c.created_at,
                    c.updated_at,
                    COALESCE(u_cnt.total_usuarios, 0) AS usuarios_total,
                    COALESCE(u_cnt.usuarios_activos, 0) AS usuarios_activos,
                    COALESCE(p_cnt.total_permisos, 0) AS permisos_total
                FROM cargos c
                LEFT JOIN (
                    SELECT
                        uc.cargo_id,
                        COUNT(DISTINCT u.id) AS total_usuarios,
                        COUNT(DISTINCT CASE WHEN u.estado = 'ACTIVO' THEN u.id ELSE NULL END) AS usuarios_activos
                    FROM usuario_cargos uc
                    INNER JOIN usuarios u ON u.id = uc.usuario_id
                    WHERE u.deleted_at IS NULL
                    GROUP BY uc.cargo_id
                ) u_cnt ON u_cnt.cargo_id = c.id
                LEFT JOIN (
                    SELECT cargo_id, COUNT(*) AS total_permisos
                    FROM cargo_permisos
                    GROUP BY cargo_id
                ) p_cnt ON p_cnt.cargo_id = c.id
                WHERE {$whereSql}
                ORDER BY c.es_sistema DESC, c.estado ASC, c.nombre ASC
                LIMIT :limit OFFSET :offset";

        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue(':' . $key, $value);
        }
        $stmt->bindValue(':limit', $meta['per_page'], PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Resumen global de cargos de la empresa
        $stmtResumen = $this->pdo->prepare(
            "SELECT
                COUNT(*) AS total,
                SUM(CASE WHEN estado = 'ACTIVO' THEN 1 ELSE 0 END) AS activos,
                SUM(CASE WHEN estado = 'INACTIVO' THEN 1 ELSE 0 END) AS inactivos
             FROM cargos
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
     * Lista cargos activos para selectores (ej. asignación de cargo a usuario).
     *
     * @return array<int, array<string, mixed>>
     */
    public function listarActivos(int $empresaId): array
    {
        $sql = "SELECT id, codigo, nombre, es_sistema
                FROM cargos
                WHERE empresa_id = :empresa_id
                  AND estado = 'ACTIVO'
                  AND deleted_at IS NULL
                ORDER BY es_sistema DESC, nombre ASC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['empresa_id' => $empresaId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Lista todos los cargos no eliminados para filtros.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listarTodosEmpresa(int $empresaId): array
    {
        $sql = 'SELECT id, codigo, nombre, estado, es_sistema
                FROM cargos
                WHERE empresa_id = :empresa_id
                  AND deleted_at IS NULL
                ORDER BY es_sistema DESC, nombre ASC';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['empresa_id' => $empresaId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Busca un cargo no eliminado por ID y empresa.
     *
     * @return array<string, mixed>|null
     */
    public function buscarPorId(int $id, int $empresaId): ?array
    {
        $sql = 'SELECT
                    id,
                    empresa_id,
                    codigo,
                    nombre,
                    descripcion,
                    es_sistema,
                    permisos_version,
                    estado,
                    created_at,
                    updated_at
                FROM cargos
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
                FROM cargos
                WHERE empresa_id = :empresa_id
                  AND codigo = :codigo
                  AND deleted_at IS NULL';
        $params = [
            'empresa_id' => $empresaId,
            'codigo'     => $codigo,
        ];

        if ($excluirId !== null && $excluirId > 0) {
            $sql .= ' AND id <> :excluir_id';
            $params['excluir_id'] = $excluirId;
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return (int) $stmt->fetchColumn() > 0;
    }

    public function contarUsuariosActivos(int $cargoId): int
    {
        $sql = "SELECT COUNT(DISTINCT u.id)
                FROM usuario_cargos uc
                INNER JOIN usuarios u ON u.id = uc.usuario_id
                WHERE uc.cargo_id = :cargo_id
                  AND u.estado = 'ACTIVO'
                  AND u.deleted_at IS NULL";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['cargo_id' => $cargoId]);

        return (int) $stmt->fetchColumn();
    }

    /**
     * Cuenta todos los usuarios (activos e inactivos, no eliminados) que tienen asignado este cargo
     * en `usuario_cargos` o como `usuarios.cargo_id`.
     */
    public function contarUsuariosTotales(int $cargoId): int
    {
        $sql = 'SELECT COUNT(DISTINCT u.id)
                FROM usuarios u
                LEFT JOIN usuario_cargos uc ON uc.usuario_id = u.id AND uc.cargo_id = :cargo_id_uc
                WHERE u.deleted_at IS NULL
                  AND (u.cargo_id = :cargo_id_u OR uc.cargo_id IS NOT NULL)';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'cargo_id_uc' => $cargoId,
            'cargo_id_u'  => $cargoId,
        ]);

        return (int) $stmt->fetchColumn();
    }

    /**
     * Devuelve los cargos ACTIVOS de una empresa que coinciden con los IDs solicitados.
     *
     * @param array<int, int> $cargoIds
     * @return array<int, array<string, mixed>>
     */
    public function buscarActivosPorIds(int $empresaId, array $cargoIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $cargoIds), static fn (int $id): bool => $id > 0)));
        if (empty($ids)) {
            return [];
        }

        $placeholders = implode(', ', array_fill(0, count($ids), '?'));
        $sql = "SELECT id, codigo, nombre, es_sistema, estado
                FROM cargos
                WHERE empresa_id = ?
                  AND estado = 'ACTIVO'
                  AND deleted_at IS NULL
                  AND id IN ({$placeholders})
                ORDER BY es_sistema DESC, nombre ASC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(1, $empresaId, PDO::PARAM_INT);
        foreach ($ids as $index => $cid) {
            $stmt->bindValue($index + 2, $cid, PDO::PARAM_INT);
        }
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @param array{empresa_id: int, codigo: string, nombre: string, descripcion: ?string, created_by: int} $data
     */
    public function crear(array $data): int
    {
        $sql = "INSERT INTO cargos (
                    empresa_id, codigo, nombre, descripcion, es_sistema, permisos_version, estado, created_by, updated_by
                ) VALUES (
                    :empresa_id, :codigo, :nombre, :descripcion, 0, 1, 'ACTIVO', :created_by, :updated_by
                )";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'empresa_id'  => $data['empresa_id'],
            'codigo'      => $data['codigo'],
            'nombre'      => $data['nombre'],
            'descripcion' => $data['descripcion'],
            'created_by'  => $data['created_by'],
            'updated_by'  => $data['created_by'],
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @param array{codigo: string, nombre: string, descripcion: ?string, updated_by: int} $data
     */
    public function actualizar(int $id, int $empresaId, array $data): void
    {
        $sql = 'UPDATE cargos
                SET codigo = :codigo,
                    nombre = :nombre,
                    descripcion = :descripcion,
                    updated_by = :updated_by
                WHERE id = :id
                  AND empresa_id = :empresa_id
                  AND deleted_at IS NULL';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'codigo'      => $data['codigo'],
            'nombre'      => $data['nombre'],
            'descripcion' => $data['descripcion'],
            'updated_by'  => $data['updated_by'],
            'id'          => $id,
            'empresa_id'  => $empresaId,
        ]);
    }

    public function cambiarEstado(int $id, int $empresaId, string $estado, int $updatedBy): void
    {
        $sql = 'UPDATE cargos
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
        $sql = "UPDATE cargos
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

    public function incrementarVersionPermisos(int $id, int $empresaId, int $updatedBy): int
    {
        $sql = 'UPDATE cargos
                SET permisos_version = permisos_version + 1,
                    updated_by = :updated_by
                WHERE id = :id
                  AND empresa_id = :empresa_id
                  AND deleted_at IS NULL';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'updated_by' => $updatedBy,
            'id'         => $id,
            'empresa_id' => $empresaId,
        ]);

        $stmtVer = $this->pdo->prepare('SELECT permisos_version FROM cargos WHERE id = :id LIMIT 1');
        $stmtVer->execute(['id' => $id]);

        return (int) $stmtVer->fetchColumn();
    }
}
