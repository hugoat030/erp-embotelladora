<?php

declare(strict_types=1);

namespace App\Repositories\Configuracion;

use App\Repositories\BaseRepository;
use PDO;

class AlmacenRepository extends BaseRepository
{
    /**
     * Lista almacenes paginados con su sucursal y conteo de usuarios con acceso explícito (sin N+1).
     *
     * @param array{q?: string, sucursal_id?: int, tipo_industrial?: string, estado?: string} $filtros
     * @return array{
     *     items: array<int, array<string, mixed>>,
     *     meta: array{page: int, per_page: int, total: int, last_page: int},
     *     resumen: array{total: int, activos: int, inactivos: int, despacho: int}
     * }
     */
    public function paginar(int $empresaId, array $filtros, int $page, int $perPage): array
    {
        $pag = $this->normalizarPaginacion($page, $perPage);
        $where = ['a.empresa_id = :empresa_id', 'a.deleted_at IS NULL', 's.deleted_at IS NULL'];
        $params = ['empresa_id' => $empresaId];

        $q = trim((string) ($filtros['q'] ?? ''));
        if ($q !== '') {
            $where[] = "(a.codigo LIKE :q_cod
                OR a.nombre LIKE :q_nom
                OR COALESCE(a.responsable, '') LIKE :q_resp
                OR COALESCE(a.ubicacion, '') LIKE :q_ubi
                OR s.nombre LIKE :q_suc)";
            $like = '%' . $q . '%';
            $params['q_cod'] = $like;
            $params['q_nom'] = $like;
            $params['q_resp'] = $like;
            $params['q_ubi'] = $like;
            $params['q_suc'] = $like;
        }

        $sucursalId = (int) ($filtros['sucursal_id'] ?? 0);
        if ($sucursalId > 0) {
            $where[] = 'a.sucursal_id = :sucursal_id';
            $params['sucursal_id'] = $sucursalId;
        }

        $tipo = strtoupper(trim((string) ($filtros['tipo_industrial'] ?? '')));
        if ($tipo !== '') {
            $where[] = 'a.tipo_industrial = :tipo_industrial';
            $params['tipo_industrial'] = $tipo;
        }

        $estado = strtoupper(trim((string) ($filtros['estado'] ?? '')));
        if (in_array($estado, ['ACTIVO', 'INACTIVO'], true)) {
            $where[] = 'a.estado = :estado';
            $params['estado'] = $estado;
        }

        $whereSql = implode(' AND ', $where);

        $stmtTotal = $this->pdo->prepare(
            "SELECT COUNT(*)
             FROM almacenes a
             INNER JOIN sucursales s ON s.id = a.sucursal_id
             WHERE {$whereSql}"
        );
        $stmtTotal->execute($params);
        $total = (int) $stmtTotal->fetchColumn();

        $meta = $this->construirMetaPaginacion($pag['page'], $pag['per_page'], $total);
        $offset = ($meta['page'] - 1) * $meta['per_page'];

        $sql = "SELECT
                    a.id,
                    a.empresa_id,
                    a.sucursal_id,
                    a.codigo,
                    a.nombre,
                    a.tipo_industrial,
                    a.responsable,
                    a.ubicacion,
                    a.permite_despacho,
                    a.estado,
                    s.codigo AS sucursal_codigo,
                    s.nombre AS sucursal_nombre,
                    COALESCE(ua_cnt.usuarios_asignados, 0) AS usuarios_asignados,
                    (
                        COALESCE(ua_cnt.usuarios_asignados, 0)
                        + COALESCE(st_cnt.total_stock, 0)
                        + COALESCE(km_cnt.total_kardex, 0)
                        + COALESCE(env_s_cnt.total_env_saldos, 0)
                        + COALESCE(env_m_cnt.total_env_movs, 0)
                        + COALESCE(cmp_cnt.total_compras, 0)
                    ) AS referencias_total
                FROM almacenes a
                INNER JOIN sucursales s ON s.id = a.sucursal_id
                LEFT JOIN (
                    SELECT ua.almacen_id, COUNT(DISTINCT u.id) AS usuarios_asignados
                    FROM usuario_almacenes ua
                    INNER JOIN usuarios u ON u.id = ua.usuario_id
                    WHERE u.deleted_at IS NULL
                    GROUP BY ua.almacen_id
                ) ua_cnt ON ua_cnt.almacen_id = a.id
                LEFT JOIN (
                    SELECT almacen_id, COUNT(*) AS total_stock
                    FROM stock_almacen
                    GROUP BY almacen_id
                ) st_cnt ON st_cnt.almacen_id = a.id
                LEFT JOIN (
                    SELECT almacen_id, COUNT(*) AS total_kardex
                    FROM kardex_movimientos
                    GROUP BY almacen_id
                ) km_cnt ON km_cnt.almacen_id = a.id
                LEFT JOIN (
                    SELECT almacen_id, COUNT(*) AS total_env_saldos
                    FROM envases_retornables_saldos
                    GROUP BY almacen_id
                ) env_s_cnt ON env_s_cnt.almacen_id = a.id
                LEFT JOIN (
                    SELECT almacen_id, COUNT(*) AS total_env_movs
                    FROM envases_retornables_movimientos
                    GROUP BY almacen_id
                ) env_m_cnt ON env_m_cnt.almacen_id = a.id
                LEFT JOIN (
                    SELECT almacen_destino_id AS almacen_id, COUNT(*) AS total_compras
                    FROM compras
                    WHERE almacen_destino_id IS NOT NULL AND deleted_at IS NULL
                    GROUP BY almacen_destino_id
                ) cmp_cnt ON cmp_cnt.almacen_id = a.id
                WHERE {$whereSql}
                ORDER BY a.estado ASC, s.es_principal DESC, s.nombre ASC, a.codigo ASC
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
                SUM(CASE WHEN estado = 'INACTIVO' THEN 1 ELSE 0 END) AS inactivos,
                SUM(CASE WHEN estado = 'ACTIVO' AND permite_despacho = 1 THEN 1 ELSE 0 END) AS despacho
             FROM almacenes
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
                'despacho'  => (int) ($resRow['despacho'] ?? 0),
            ],
        ];
    }

    /**
     * Lista todos los almacenes activos con su sucursal (para asignación en Usuarios y selectores operativos).
     *
     * @return array<int, array<string, mixed>>
     */
    public function listarActivosEmpresa(int $empresaId): array
    {
        $sql = "SELECT
                    a.id,
                    a.codigo,
                    a.nombre,
                    a.tipo_industrial,
                    a.sucursal_id,
                    s.codigo AS sucursal_codigo,
                    s.nombre AS sucursal_nombre
                FROM almacenes a
                INNER JOIN sucursales s ON s.id = a.sucursal_id
                WHERE a.empresa_id = :empresa_id
                  AND a.estado = 'ACTIVO'
                  AND a.deleted_at IS NULL
                  AND s.estado = 'ACTIVO'
                  AND s.deleted_at IS NULL
                ORDER BY s.es_principal DESC, s.nombre ASC, a.codigo ASC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['empresa_id' => $empresaId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Devuelve los almacenes físicos sobre los que un usuario está autorizado a operar.
     * Si el usuario tiene `acceso_todos_almacenes = 1`, devuelve todos los almacenes activos de la empresa.
     *
     * @return array<int, array<string, mixed>>
     */
    public function obtenerAlmacenesPermitidosUsuario(int $usuarioId, int $empresaId): array
    {
        $stmtUsr = $this->pdo->prepare(
            'SELECT acceso_todos_almacenes FROM usuarios WHERE id = :id AND empresa_id = :empresa_id AND deleted_at IS NULL LIMIT 1'
        );
        $stmtUsr->execute(['id' => $usuarioId, 'empresa_id' => $empresaId]);
        $accesoTodos = $stmtUsr->fetchColumn();

        if ($accesoTodos === false) {
            return [];
        }

        if ((int) $accesoTodos === 1) {
            return $this->listarActivosEmpresa($empresaId);
        }

        $sql = "SELECT
                    a.id,
                    a.codigo,
                    a.nombre,
                    a.tipo_industrial,
                    a.sucursal_id,
                    s.codigo AS sucursal_codigo,
                    s.nombre AS sucursal_nombre
                FROM usuario_almacenes ua
                INNER JOIN almacenes a ON a.id = ua.almacen_id
                INNER JOIN sucursales s ON s.id = a.sucursal_id
                WHERE ua.usuario_id = :usuario_id
                  AND a.empresa_id = :empresa_id
                  AND a.estado = 'ACTIVO'
                  AND a.deleted_at IS NULL
                  AND s.estado = 'ACTIVO'
                  AND s.deleted_at IS NULL
                ORDER BY s.es_principal DESC, s.nombre ASC, a.codigo ASC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['usuario_id' => $usuarioId, 'empresa_id' => $empresaId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Obtiene los IDs de almacén asignados explícitamente a un usuario.
     *
     * @return array<int, int>
     */
    public function obtenerIdsAsignadosUsuario(int $usuarioId): array
    {
        $sql = 'SELECT almacen_id FROM usuario_almacenes WHERE usuario_id = :usuario_id ORDER BY almacen_id ASC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['usuario_id' => $usuarioId]);

        return array_map(static fn ($id): int => (int) $id, $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * Filtra IDs de almacén verificando que pertenezcan a la empresa y no estén eliminados.
     *
     * @param array<int, int> $almacenIds
     * @return array<int, int>
     */
    public function filtrarIdsValidosEmpresa(int $empresaId, array $almacenIds): array
    {
        if (empty($almacenIds)) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($almacenIds), '?'));
        $sql = "SELECT id FROM almacenes WHERE empresa_id = ? AND deleted_at IS NULL AND id IN ({$placeholders})";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(array_merge([$empresaId], array_values($almacenIds)));

        return array_map(static fn ($id): int => (int) $id, $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * Reemplaza de forma atómica los almacenes asignados a un usuario (dentro de una transacción ACID).
     *
     * @param array<int, int> $almacenIds
     */
    public function sincronizarAlmacenesUsuario(int $usuarioId, array $almacenIds, ?int $actorId): void
    {
        $stmtDel = $this->pdo->prepare('DELETE FROM usuario_almacenes WHERE usuario_id = :usuario_id');
        $stmtDel->execute(['usuario_id' => $usuarioId]);

        if (empty($almacenIds)) {
            return;
        }

        $stmtIns = $this->pdo->prepare(
            'INSERT INTO usuario_almacenes (usuario_id, almacen_id, created_by)
             VALUES (:usuario_id, :almacen_id, :created_by)'
        );

        foreach ($almacenIds as $almacenId) {
            $stmtIns->execute([
                'usuario_id' => $usuarioId,
                'almacen_id' => $almacenId,
                'created_by' => $actorId,
            ]);
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    public function buscarPorId(int $id, int $empresaId): ?array
    {
        $sql = 'SELECT *
                FROM almacenes
                WHERE id = :id
                  AND empresa_id = :empresa_id
                  AND deleted_at IS NULL
                LIMIT 1';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['id' => $id, 'empresa_id' => $empresaId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : null;
    }

    public function existeCodigo(int $empresaId, string $codigo, ?int $excluirId = null): bool
    {
        $sql = 'SELECT COUNT(*)
                FROM almacenes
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

    /**
     * Cuenta referencias operativas vinculadas al almacén: usuarios asignados, saldos de stock,
     * movimientos de Kardex y movimientos/saldos de envases retornables.
     *
     * @return array{usuarios: int, stock: int, kardex: int, envases: int, total: int}
     */
    public function contarReferenciasTotales(int $almacenId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT COUNT(DISTINCT u.id)
             FROM usuario_almacenes ua
             INNER JOIN usuarios u ON u.id = ua.usuario_id
             WHERE ua.almacen_id = :almacen_id
               AND u.deleted_at IS NULL'
        );
        $stmt->execute(['almacen_id' => $almacenId]);
        $usuarios = (int) $stmt->fetchColumn();

        $stmtSt = $this->pdo->prepare('SELECT COUNT(*) FROM stock_almacen WHERE almacen_id = :id');
        $stmtSt->execute(['id' => $almacenId]);
        $stock = (int) $stmtSt->fetchColumn();

        $stmtKm = $this->pdo->prepare('SELECT COUNT(*) FROM kardex_movimientos WHERE almacen_id = :id');
        $stmtKm->execute(['id' => $almacenId]);
        $kardex = (int) $stmtKm->fetchColumn();

        $stmtEnv = $this->pdo->prepare(
            'SELECT (
                (SELECT COUNT(*) FROM envases_retornables_saldos WHERE almacen_id = :id1)
                + (SELECT COUNT(*) FROM envases_retornables_movimientos WHERE almacen_id = :id2)
            )'
        );
        $stmtEnv->execute(['id1' => $almacenId, 'id2' => $almacenId]);
        $envases = (int) $stmtEnv->fetchColumn();

        $stmtCmp = $this->pdo->prepare('SELECT COUNT(*) FROM compras WHERE almacen_destino_id = :id AND deleted_at IS NULL');
        $stmtCmp->execute(['id' => $almacenId]);
        $compras = (int) $stmtCmp->fetchColumn();

        return [
            'usuarios' => $usuarios,
            'stock'    => $stock,
            'kardex'   => $kardex,
            'envases'  => $envases,
            'compras'  => $compras,
            'total'    => $usuarios + $stock + $kardex + $envases + $compras,
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    public function crear(array $data): int
    {
        $sql = "INSERT INTO almacenes (
                    empresa_id, sucursal_id, codigo, nombre, tipo_industrial, responsable, ubicacion,
                    permite_despacho, estado, created_by, updated_by
                ) VALUES (
                    :empresa_id, :sucursal_id, :codigo, :nombre, :tipo_industrial, :responsable, :ubicacion,
                    :permite_despacho, 'ACTIVO', :created_by, :updated_by
                )";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'empresa_id'       => $data['empresa_id'],
            'sucursal_id'      => $data['sucursal_id'],
            'codigo'           => $data['codigo'],
            'nombre'           => $data['nombre'],
            'tipo_industrial'  => $data['tipo_industrial'],
            'responsable'      => $data['responsable'],
            'ubicacion'        => $data['ubicacion'],
            'permite_despacho' => $data['permite_despacho'] ? 1 : 0,
            'created_by'       => $data['created_by'],
            'updated_by'       => $data['created_by'],
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @param array<string, mixed> $data
     */
    public function actualizar(int $id, int $empresaId, array $data): void
    {
        $sql = 'UPDATE almacenes
                SET sucursal_id = :sucursal_id,
                    codigo = :codigo,
                    nombre = :nombre,
                    tipo_industrial = :tipo_industrial,
                    responsable = :responsable,
                    ubicacion = :ubicacion,
                    permite_despacho = :permite_despacho,
                    updated_by = :updated_by
                WHERE id = :id
                  AND empresa_id = :empresa_id
                  AND deleted_at IS NULL';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'sucursal_id'      => $data['sucursal_id'],
            'codigo'           => $data['codigo'],
            'nombre'           => $data['nombre'],
            'tipo_industrial'  => $data['tipo_industrial'],
            'responsable'      => $data['responsable'],
            'ubicacion'        => $data['ubicacion'],
            'permite_despacho' => $data['permite_despacho'] ? 1 : 0,
            'updated_by'       => $data['updated_by'],
            'id'               => $id,
            'empresa_id'       => $empresaId,
        ]);
    }

    public function cambiarEstado(int $id, int $empresaId, string $estado, int $updatedBy): void
    {
        $sql = 'UPDATE almacenes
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
        $sql = "UPDATE almacenes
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
