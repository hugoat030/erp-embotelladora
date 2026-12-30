<?php

declare(strict_types=1);

namespace App\Repositories\Almacen;

use App\Repositories\BaseRepository;
use PDO;

class UnidadMedidaRepository extends BaseRepository
{
    /**
     * Lista unidades de medida paginadas con conteo de uso en ítems, conversiones y Kardex (sin N+1).
     *
     * @param array{q?: string, estado?: string} $filtros
     * @return array{
     *     items: array<int, array<string, mixed>>,
     *     meta: array{page: int, per_page: int, total: int, last_page: int},
     *     resumen: array{total: int, activos: int, inactivos: int, sistema: int}
     * }
     */
    public function paginar(int $empresaId, array $filtros, int $page, int $perPage): array
    {
        $pag = $this->normalizarPaginacion($page, $perPage);
        $where = ['u.empresa_id = :empresa_id', 'u.deleted_at IS NULL'];
        $params = ['empresa_id' => $empresaId];

        $q = trim((string) ($filtros['q'] ?? ''));
        if ($q !== '') {
            $where[] = '(u.codigo LIKE :q_cod OR u.codigo_sunat LIKE :q_sunat OR u.nombre LIKE :q_nom OR u.abreviatura LIKE :q_abrev)';
            $like = '%' . $q . '%';
            $params['q_cod'] = $like;
            $params['q_sunat'] = $like;
            $params['q_nom'] = $like;
            $params['q_abrev'] = $like;
        }

        $estado = strtoupper(trim((string) ($filtros['estado'] ?? '')));
        if (in_array($estado, ['ACTIVO', 'INACTIVO'], true)) {
            $where[] = 'u.estado = :estado';
            $params['estado'] = $estado;
        }

        $whereSql = implode(' AND ', $where);

        $stmtTotal = $this->pdo->prepare("SELECT COUNT(*) FROM unidades_medida u WHERE {$whereSql}");
        $stmtTotal->execute($params);
        $total = (int) $stmtTotal->fetchColumn();

        $meta = $this->construirMetaPaginacion($pag['page'], $pag['per_page'], $total);
        $offset = ($meta['page'] - 1) * $meta['per_page'];

        $sql = "SELECT
                    u.id,
                    u.empresa_id,
                    u.codigo,
                    u.codigo_sunat,
                    u.nombre,
                    u.abreviatura,
                    u.permite_decimales,
                    u.es_sistema,
                    u.estado,
                    COALESCE(it_cnt.total_items, 0) AS items_base_count,
                    (COALESCE(conv_cnt.total_conv, 0) + COALESCE(conv_p_cnt.total_conv_p, 0)) AS conversiones_count,
                    COALESCE(km_cnt.total_movs, 0) AS movimientos_count
                FROM unidades_medida u
                LEFT JOIN (
                    SELECT unidad_base_id, COUNT(*) AS total_items
                    FROM items
                    WHERE empresa_id = :emp_it AND deleted_at IS NULL
                    GROUP BY unidad_base_id
                ) it_cnt ON it_cnt.unidad_base_id = u.id
                LEFT JOIN (
                    SELECT iu.unidad_id, COUNT(*) AS total_conv
                    FROM item_unidades iu
                    INNER JOIN items i ON i.id = iu.item_id
                    WHERE iu.empresa_id = :emp_conv AND i.deleted_at IS NULL
                    GROUP BY iu.unidad_id
                ) conv_cnt ON conv_cnt.unidad_id = u.id
                LEFT JOIN (
                    SELECT ipu.unidad_id, COUNT(*) AS total_conv_p
                    FROM item_proveedor_unidades ipu
                    INNER JOIN items i ON i.id = ipu.item_id
                    WHERE ipu.empresa_id = :emp_conv_p AND i.deleted_at IS NULL
                    GROUP BY ipu.unidad_id
                ) conv_p_cnt ON conv_p_cnt.unidad_id = u.id
                LEFT JOIN (
                    SELECT unidad_id, COUNT(*) AS total_movs
                    FROM kardex_movimientos
                    WHERE empresa_id = :emp_km
                    GROUP BY unidad_id
                ) km_cnt ON km_cnt.unidad_id = u.id
                WHERE {$whereSql}
                ORDER BY COALESCE(u.updated_at, u.created_at) DESC, u.id DESC
                LIMIT :limit OFFSET :offset";

        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue(':' . $k, $v);
        }
        $stmt->bindValue(':emp_it', $empresaId, PDO::PARAM_INT);
        $stmt->bindValue(':emp_conv', $empresaId, PDO::PARAM_INT);
        $stmt->bindValue(':emp_conv_p', $empresaId, PDO::PARAM_INT);
        $stmt->bindValue(':emp_km', $empresaId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', $meta['per_page'], PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $stmtRes = $this->pdo->prepare(
            "SELECT
                COUNT(*) AS total,
                SUM(CASE WHEN estado = 'ACTIVO' THEN 1 ELSE 0 END) AS activos,
                SUM(CASE WHEN estado = 'INACTIVO' THEN 1 ELSE 0 END) AS inactivos,
                SUM(CASE WHEN es_sistema = 1 THEN 1 ELSE 0 END) AS sistema
             FROM unidades_medida
             WHERE empresa_id = :empresa_id
               AND deleted_at IS NULL"
        );
        $stmtRes->execute(['empresa_id' => $empresaId]);
        $resRow = $stmtRes->fetch(PDO::FETCH_ASSOC) ?: [];

        return [
            'items'   => $items,
            'meta'    => $meta,
            'resumen' => [
                'total'     => (int) ($resRow['total'] ?? 0),
                'activos'   => (int) ($resRow['activos'] ?? 0),
                'inactivos' => (int) ($resRow['inactivos'] ?? 0),
                'sistema'   => (int) ($resRow['sistema'] ?? 0),
            ],
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listarActivas(int $empresaId): array
    {
        $sql = "SELECT id, codigo, codigo_sunat, nombre, abreviatura, permite_decimales
                FROM unidades_medida
                WHERE empresa_id = :empresa_id
                  AND estado = 'ACTIVO'
                  AND deleted_at IS NULL
                ORDER BY es_sistema DESC, nombre ASC";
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
                FROM unidades_medida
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
                FROM unidades_medida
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
     * Cuenta referencias activas en ítems, conversiones y Kardex.
     *
     * @return array{items: int, conversiones: int, movimientos: int, total: int}
     */
    public function contarReferenciasTotales(int $unidadId, int $empresaId): array
    {
        $stmtIt = $this->pdo->prepare(
            'SELECT COUNT(*) FROM items WHERE empresa_id = :empresa_id AND unidad_base_id = :id AND deleted_at IS NULL'
        );
        $stmtIt->execute(['empresa_id' => $empresaId, 'id' => $unidadId]);
        $items = (int) $stmtIt->fetchColumn();

        $stmtConv = $this->pdo->prepare(
            'SELECT (
                (SELECT COUNT(*) FROM item_unidades iu INNER JOIN items i ON i.id = iu.item_id
                 WHERE iu.empresa_id = :emp_iu AND iu.unidad_id = :id_iu AND i.deleted_at IS NULL)
                + (SELECT COUNT(*) FROM item_proveedor_unidades ipu INNER JOIN items i2 ON i2.id = ipu.item_id
                   WHERE ipu.empresa_id = :emp_ipu AND ipu.unidad_id = :id_ipu AND i2.deleted_at IS NULL)
            )'
        );
        $stmtConv->execute([
            'emp_iu'  => $empresaId,
            'id_iu'   => $unidadId,
            'emp_ipu' => $empresaId,
            'id_ipu'  => $unidadId,
        ]);
        $conv = (int) $stmtConv->fetchColumn();

        $stmtMov = $this->pdo->prepare(
            'SELECT COUNT(*) FROM kardex_movimientos WHERE empresa_id = :empresa_id AND unidad_id = :id'
        );
        $stmtMov->execute(['empresa_id' => $empresaId, 'id' => $unidadId]);
        $movs = (int) $stmtMov->fetchColumn();

        $stmtRec = $this->pdo->prepare(
            'SELECT (
                (SELECT COUNT(*) FROM recetas WHERE empresa_id = :e1 AND rendimiento_unidad_id = :id1 AND deleted_at IS NULL)
                + (SELECT COUNT(*) FROM receta_items ri INNER JOIN recetas r ON r.id = ri.receta_id
                   WHERE ri.empresa_id = :e2 AND ri.unidad_id = :id2 AND r.deleted_at IS NULL)
            )'
        );
        $stmtRec->execute([
            'e1'  => $empresaId,
            'id1' => $unidadId,
            'e2'  => $empresaId,
            'id2' => $unidadId,
        ]);
        $recetas = (int) $stmtRec->fetchColumn();

        return [
            'items'        => $items,
            'conversiones' => $conv,
            'movimientos'  => $movs,
            'recetas'      => $recetas,
            'total'        => $items + $conv + $movs + $recetas,
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    public function crear(array $data): int
    {
        $sql = "INSERT INTO unidades_medida (
                    empresa_id, codigo, codigo_sunat, nombre, abreviatura, permite_decimales,
                    es_sistema, estado, created_by, updated_by
                ) VALUES (
                    :empresa_id, :codigo, :codigo_sunat, :nombre, :abreviatura, :permite_decimales,
                    0, 'ACTIVO', :created_by, :updated_by
                )";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'empresa_id'        => $data['empresa_id'],
            'codigo'            => $data['codigo'],
            'codigo_sunat'      => $data['codigo_sunat'],
            'nombre'            => $data['nombre'],
            'abreviatura'       => $data['abreviatura'],
            'permite_decimales' => $data['permite_decimales'] ? 1 : 0,
            'created_by'        => $data['created_by'],
            'updated_by'        => $data['created_by'],
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @param array<string, mixed> $data
     */
    public function actualizar(int $id, int $empresaId, array $data): void
    {
        $sql = 'UPDATE unidades_medida
                SET codigo = :codigo,
                    codigo_sunat = :codigo_sunat,
                    nombre = :nombre,
                    abreviatura = :abreviatura,
                    permite_decimales = :permite_decimales,
                    updated_by = :updated_by
                WHERE id = :id
                  AND empresa_id = :empresa_id
                  AND deleted_at IS NULL';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'codigo'            => $data['codigo'],
            'codigo_sunat'      => $data['codigo_sunat'],
            'nombre'            => $data['nombre'],
            'abreviatura'       => $data['abreviatura'],
            'permite_decimales' => $data['permite_decimales'] ? 1 : 0,
            'updated_by'        => $data['updated_by'],
            'id'                => $id,
            'empresa_id'        => $empresaId,
        ]);
    }

    public function cambiarEstado(int $id, int $empresaId, string $estado, int $updatedBy): void
    {
        $sql = 'UPDATE unidades_medida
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

    public function eliminarLogico(int $id, int $empresaId, string $codigoArchivado, int $updatedBy): void
    {
        $sql = "UPDATE unidades_medida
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
