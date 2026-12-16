<?php

declare(strict_types=1);

namespace App\Repositories\Seguridad;

use App\Repositories\BaseRepository;
use PDO;

class PermisoRepository extends BaseRepository
{
    /**
     * Devuelve el catálogo completo de permisos ordenados para la matriz RBAC.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listarTodos(): array
    {
        $sql = 'SELECT
                    id,
                    modulo,
                    modulo_nombre,
                    recurso,
                    recurso_nombre,
                    accion,
                    accion_nombre,
                    codigo,
                    descripcion,
                    orden
                FROM permisos
                ORDER BY orden ASC, id ASC';

        $stmt = $this->pdo->query($sql);

        return $stmt !== false ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
    }

    /**
     * Obtiene la lista de códigos de permiso (`modulo.recurso.accion`) asignados a un cargo.
     *
     * @return array<int, string>
     */
    public function obtenerCodigosPorCargo(int $cargoId): array
    {
        $sql = 'SELECT p.codigo
                FROM cargo_permisos cp
                INNER JOIN permisos p ON p.id = cp.permiso_id
                WHERE cp.cargo_id = :cargo_id
                ORDER BY p.orden ASC, p.id ASC';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['cargo_id' => $cargoId]);

        $codigos = [];
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $codigo) {
            $codigos[] = (string) $codigo;
        }

        return $codigos;
    }

    /**
     * Obtiene los IDs de permiso asignados actualmente a un cargo.
     *
     * @return array<int, int>
     */
    public function obtenerIdsPorCargo(int $cargoId): array
    {
        $sql = 'SELECT permiso_id
                FROM cargo_permisos
                WHERE cargo_id = :cargo_id
                ORDER BY permiso_id ASC';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['cargo_id' => $cargoId]);

        return array_map(static fn ($id): int => (int) $id, $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * Reemplaza de forma atómica los permisos asignados a un cargo.
     * Debe invocarse dentro de una transacción ACID iniciada por el Service.
     *
     * @param array<int, int> $permisoIds
     */
    public function sincronizarPermisosCargo(int $cargoId, array $permisoIds, ?int $usuarioId): void
    {
        $stmtDelete = $this->pdo->prepare('DELETE FROM cargo_permisos WHERE cargo_id = :cargo_id');
        $stmtDelete->execute(['cargo_id' => $cargoId]);

        if (empty($permisoIds)) {
            return;
        }

        $stmtInsert = $this->pdo->prepare(
            'INSERT INTO cargo_permisos (cargo_id, permiso_id, created_by)
             VALUES (:cargo_id, :permiso_id, :created_by)'
        );

        foreach ($permisoIds as $permisoId) {
            $stmtInsert->execute([
                'cargo_id'   => $cargoId,
                'permiso_id' => $permisoId,
                'created_by' => $usuarioId,
            ]);
        }
    }
}
