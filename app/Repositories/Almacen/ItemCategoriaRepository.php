<?php

declare(strict_types=1);

namespace App\Repositories\Almacen;

use App\Repositories\BaseRepository;
use PDO;

class ItemCategoriaRepository extends BaseRepository
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public function listarTodas(int $empresaId): array
    {
        $sql = "SELECT
                    c.id,
                    c.codigo,
                    c.nombre,
                    c.descripcion,
                    c.estado,
                    COALESCE(it_cnt.total_items, 0) AS items_count
                FROM item_categorias c
                LEFT JOIN (
                    SELECT categoria_id, COUNT(*) AS total_items
                    FROM items
                    WHERE empresa_id = :emp_it AND deleted_at IS NULL AND categoria_id IS NOT NULL
                    GROUP BY categoria_id
                ) it_cnt ON it_cnt.categoria_id = c.id
                WHERE c.empresa_id = :empresa_id
                  AND c.deleted_at IS NULL
                ORDER BY COALESCE(c.updated_at, c.created_at) DESC, c.id DESC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['empresa_id' => $empresaId, 'emp_it' => $empresaId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listarActivas(int $empresaId): array
    {
        $sql = "SELECT id, codigo, nombre
                FROM item_categorias
                WHERE empresa_id = :empresa_id
                  AND estado = 'ACTIVO'
                  AND deleted_at IS NULL
                ORDER BY nombre ASC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['empresa_id' => $empresaId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function buscarPorId(int $id, int $empresaId): ?array
    {
        $sql = 'SELECT * FROM item_categorias WHERE id = :id AND empresa_id = :empresa_id AND deleted_at IS NULL LIMIT 1';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['id' => $id, 'empresa_id' => $empresaId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : null;
    }

    public function existeCodigo(int $empresaId, string $codigo, ?int $excluirId = null): bool
    {
        $sql = 'SELECT COUNT(*) FROM item_categorias WHERE empresa_id = :empresa_id AND codigo = :codigo AND deleted_at IS NULL';
        $params = ['empresa_id' => $empresaId, 'codigo' => $codigo];
        if ($excluirId !== null && $excluirId > 0) {
            $sql .= ' AND id <> :excluir_id';
            $params['excluir_id'] = $excluirId;
        }
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return (int) $stmt->fetchColumn() > 0;
    }

    public function contarItemsVinculados(int $categoriaId, int $empresaId): int
    {
        $stmt = $this->pdo->prepare(
            'SELECT COUNT(*) FROM items WHERE empresa_id = :empresa_id AND categoria_id = :categoria_id AND deleted_at IS NULL'
        );
        $stmt->execute(['empresa_id' => $empresaId, 'categoria_id' => $categoriaId]);

        return (int) $stmt->fetchColumn();
    }

    /**
     * @param array<string, mixed> $data
     */
    public function crear(array $data): int
    {
        $sql = "INSERT INTO item_categorias (empresa_id, codigo, nombre, descripcion, estado, created_by, updated_by)
                VALUES (:empresa_id, :codigo, :nombre, :descripcion, 'ACTIVO', :created_by, :updated_by)";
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
     * @param array<string, mixed> $data
     */
    public function actualizar(int $id, int $empresaId, array $data): void
    {
        $sql = 'UPDATE item_categorias
                SET codigo = :codigo,
                    nombre = :nombre,
                    descripcion = :descripcion,
                    updated_by = :updated_by
                WHERE id = :id AND empresa_id = :empresa_id AND deleted_at IS NULL';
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
        $stmt = $this->pdo->prepare(
            'UPDATE item_categorias SET estado = :estado, updated_by = :updated_by
             WHERE id = :id AND empresa_id = :empresa_id AND deleted_at IS NULL'
        );
        $stmt->execute([
            'estado'     => $estado,
            'updated_by' => $updatedBy,
            'id'         => $id,
            'empresa_id' => $empresaId,
        ]);
    }

    public function eliminarLogico(int $id, int $empresaId, string $codigoArchivado, int $updatedBy): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE item_categorias
             SET codigo = :codigo_archivado, estado = 'INACTIVO', deleted_at = NOW(), updated_by = :updated_by
             WHERE id = :id AND empresa_id = :empresa_id AND deleted_at IS NULL"
        );
        $stmt->execute([
            'codigo_archivado' => $codigoArchivado,
            'updated_by'       => $updatedBy,
            'id'               => $id,
            'empresa_id'       => $empresaId,
        ]);
    }
}
