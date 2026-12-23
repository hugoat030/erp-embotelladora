<?php

declare(strict_types=1);

namespace App\Repositories\Ventas;

use App\Repositories\BaseRepository;
use PDO;

class ListaPrecioRepository extends BaseRepository
{
    /**
     * @param array{q?: string, estado?: string} $filtros
     * @return array{items: array<int, array<string, mixed>>, meta: array{page: int, per_page: int, total: int, last_page: int}}
     */
    public function paginar(int $empresaId, array $filtros, int $page, int $perPage): array
    {
        $pag = $this->normalizarPaginacion($page, $perPage);
        $where = ['lp.empresa_id = :empresa_id', 'lp.deleted_at IS NULL'];
        $params = ['empresa_id' => $empresaId];

        $q = trim((string) ($filtros['q'] ?? ''));
        if ($q !== '') {
            $where[] = "(lp.codigo LIKE :q_cod OR lp.nombre LIKE :q_nom OR COALESCE(lp.descripcion, '') LIKE :q_desc)";
            $like = '%' . $q . '%';
            $params['q_cod'] = $like;
            $params['q_nom'] = $like;
            $params['q_desc'] = $like;
        }

        $estado = strtoupper(trim((string) ($filtros['estado'] ?? '')));
        if (in_array($estado, ['ACTIVO', 'INACTIVO'], true)) {
            $where[] = 'lp.estado = :estado';
            $params['estado'] = $estado;
        }

        $whereSql = implode(' AND ', $where);
        $stmtTotal = $this->pdo->prepare("SELECT COUNT(*) FROM listas_precios lp WHERE {$whereSql}");
        $stmtTotal->execute($params);
        $total = (int) $stmtTotal->fetchColumn();

        $meta = $this->construirMetaPaginacion($pag['page'], $pag['per_page'], $total);
        $offset = ($meta['page'] - 1) * $meta['per_page'];

        $sql = "SELECT
                    lp.*,
                    COALESCE(lpi.items_count, 0) AS items_count,
                    COALESCE(ter.terceros_count, 0) AS terceros_count
                FROM listas_precios lp
                LEFT JOIN (
                    SELECT lista_precio_id, COUNT(*) AS items_count
                    FROM lista_precio_items
                    WHERE empresa_id = :emp_lpi
                    GROUP BY lista_precio_id
                ) lpi ON lpi.lista_precio_id = lp.id
                LEFT JOIN (
                    SELECT lista_precio_id, COUNT(*) AS terceros_count
                    FROM terceros
                    WHERE empresa_id = :emp_ter AND deleted_at IS NULL AND lista_precio_id IS NOT NULL
                    GROUP BY lista_precio_id
                ) ter ON ter.lista_precio_id = lp.id
                WHERE {$whereSql}
                ORDER BY lp.estado ASC, lp.nombre ASC
                LIMIT :limit OFFSET :offset";

        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':emp_lpi', $empresaId, PDO::PARAM_INT);
        $stmt->bindValue(':emp_ter', $empresaId, PDO::PARAM_INT);
        foreach ($params as $k => $v) {
            $stmt->bindValue(':' . $k, $v);
        }
        $stmt->bindValue(':limit', $meta['per_page'], PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return [
            'items' => $stmt->fetchAll(PDO::FETCH_ASSOC),
            'meta'  => $meta,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listarActivas(int $empresaId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT id, codigo, nombre
             FROM listas_precios
             WHERE empresa_id = :empresa_id AND estado = 'ACTIVO' AND deleted_at IS NULL
             ORDER BY nombre ASC"
        );
        $stmt->execute(['empresa_id' => $empresaId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function buscarPorId(int $id, int $empresaId): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT lp.*,
                    (SELECT COUNT(*) FROM terceros t WHERE t.lista_precio_id = lp.id AND t.deleted_at IS NULL) AS terceros_count
             FROM listas_precios lp
             WHERE lp.id = :id AND lp.empresa_id = :empresa_id AND lp.deleted_at IS NULL
             LIMIT 1"
        );
        $stmt->execute(['id' => $id, 'empresa_id' => $empresaId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    public function existeCodigo(int $empresaId, string $codigo, ?int $excluirId = null): bool
    {
        $sql = "SELECT COUNT(*) FROM listas_precios WHERE empresa_id = :empresa_id AND codigo = :codigo AND deleted_at IS NULL";
        $params = ['empresa_id' => $empresaId, 'codigo' => $codigo];
        if ($excluirId !== null && $excluirId > 0) {
            $sql .= " AND id <> :excluir_id";
            $params['excluir_id'] = $excluirId;
        }
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return (int) $stmt->fetchColumn() > 0;
    }

    public function contarReferencias(int $listaId, int $empresaId): int
    {
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM terceros WHERE empresa_id = :empresa_id AND lista_precio_id = :lista_id AND deleted_at IS NULL"
        );
        $stmt->execute(['empresa_id' => $empresaId, 'lista_id' => $listaId]);

        return (int) $stmt->fetchColumn();
    }

    /**
     * @param array<string, mixed> $data
     */
    public function crear(array $data): int
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO listas_precios (empresa_id, codigo, nombre, descripcion, estado, created_by, updated_by)
             VALUES (:empresa_id, :codigo, :nombre, :descripcion, 'ACTIVO', :created_by, :updated_by)"
        );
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
     * @param array<string, mixed> $data
     */
    public function actualizar(int $id, int $empresaId, array $data): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE listas_precios
             SET codigo = :codigo,
                 nombre = :nombre,
                 descripcion = :descripcion,
                 updated_by = :updated_by
             WHERE id = :id AND empresa_id = :empresa_id AND deleted_at IS NULL"
        );
        $stmt->execute([
            'codigo'      => $data['codigo'],
            'nombre'      => $data['nombre'],
            'descripcion' => $data['descripcion'],
            'updated_by'  => $data['updated_by'],
            'id'          => $id,
            'empresa_id'  => $empresaId,
        ]);
    }

    public function cambiarEstado(int $id, int $empresaId, string $estado, int $actorId): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE listas_precios SET estado = :estado, updated_by = :updated_by WHERE id = :id AND empresa_id = :empresa_id AND deleted_at IS NULL"
        );
        $stmt->execute(['estado' => $estado, 'updated_by' => $actorId, 'id' => $id, 'empresa_id' => $empresaId]);
    }

    public function eliminarLogico(int $id, int $empresaId, string $codigoArchivado, int $actorId): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE listas_precios
             SET codigo = :codigo, estado = 'INACTIVO', deleted_at = NOW(), updated_by = :updated_by
             WHERE id = :id AND empresa_id = :empresa_id AND deleted_at IS NULL"
        );
        $stmt->execute([
            'codigo'     => $codigoArchivado,
            'updated_by' => $actorId,
            'id'         => $id,
            'empresa_id' => $empresaId,
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listarItems(int $listaId, int $empresaId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT
                lpi.id,
                lpi.lista_precio_id,
                lpi.item_id,
                lpi.precio_unitario,
                i.sku,
                i.nombre AS item_nombre,
                i.precio_referencial,
                i.costo_referencial,
                u.abreviatura AS unidad_abrev
             FROM lista_precio_items lpi
             INNER JOIN items i ON i.id = lpi.item_id AND i.deleted_at IS NULL
             INNER JOIN unidades_medida u ON u.id = i.unidad_base_id
             WHERE lpi.empresa_id = :empresa_id AND lpi.lista_precio_id = :lista_id
             ORDER BY i.nombre ASC"
        );
        $stmt->execute(['empresa_id' => $empresaId, 'lista_id' => $listaId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function guardarItemPrecio(int $empresaId, int $listaId, int $itemId, string $precio, int $actorId): void
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO lista_precio_items (empresa_id, lista_precio_id, item_id, precio_unitario, created_by, updated_by)
             VALUES (:empresa_id, :lista_id, :item_id, :precio, :created_by, :updated_by)
             ON DUPLICATE KEY UPDATE
                precio_unitario = VALUES(precio_unitario),
                updated_by = VALUES(updated_by)"
        );
        $stmt->execute([
            'empresa_id' => $empresaId,
            'lista_id'   => $listaId,
            'item_id'    => $itemId,
            'precio'     => $precio,
            'created_by' => $actorId,
            'updated_by' => $actorId,
        ]);
    }

    public function eliminarItemPrecio(int $empresaId, int $listaId, int $itemId): void
    {
        $stmt = $this->pdo->prepare(
            "DELETE FROM lista_precio_items
             WHERE empresa_id = :empresa_id AND lista_precio_id = :lista_id AND item_id = :item_id"
        );
        $stmt->execute(['empresa_id' => $empresaId, 'lista_id' => $listaId, 'item_id' => $itemId]);
    }

    /**
     * Obtiene el nombre de la lista asignada al tercero y su mapa de precios [item_id => float].
     *
     * @return array{lista_id: ?int, lista_nombre: ?string, precios: array<int, float>}
     */
    public function obtenerPreciosListaDeTercero(int $empresaId, int $terceroId): array
    {
        if ($terceroId <= 0) {
            return ['lista_id' => null, 'lista_nombre' => null, 'precios' => []];
        }

        $stmt = $this->pdo->prepare(
            "SELECT lp.id, lp.nombre
             FROM terceros t
             INNER JOIN listas_precios lp ON lp.id = t.lista_precio_id AND lp.estado = 'ACTIVO' AND lp.deleted_at IS NULL
             WHERE t.id = :tercero_id AND t.empresa_id = :empresa_id AND t.deleted_at IS NULL
             LIMIT 1"
        );
        $stmt->execute(['tercero_id' => $terceroId, 'empresa_id' => $empresaId]);
        $lista = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$lista) {
            return ['lista_id' => null, 'lista_nombre' => null, 'precios' => []];
        }

        $listaId = (int) $lista['id'];
        $stmtItems = $this->pdo->prepare(
            "SELECT item_id, precio_unitario
             FROM lista_precio_items
             WHERE empresa_id = :empresa_id AND lista_precio_id = :lista_id"
        );
        $stmtItems->execute(['empresa_id' => $empresaId, 'lista_id' => $listaId]);

        $precios = [];
        foreach ($stmtItems->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $precios[(int) $r['item_id']] = (float) $r['precio_unitario'];
        }

        return [
            'lista_id'     => $listaId,
            'lista_nombre' => (string) $lista['nombre'],
            'precios'      => $precios,
        ];
    }
}
