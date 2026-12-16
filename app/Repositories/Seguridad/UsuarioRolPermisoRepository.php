<?php

declare(strict_types=1);

namespace App\Repositories\Seguridad;

use App\Repositories\BaseRepository;
use PDO;

class UsuarioRolPermisoRepository extends BaseRepository
{
    /**
     * Obtiene los cargos/roles asignados a un usuario.
     *
     * @return array<int, array<string, mixed>>
     */
    public function obtenerCargosDeUsuario(int $usuarioId, bool $soloActivos = true): array
    {
        $sql = 'SELECT
                    c.id,
                    c.codigo,
                    c.nombre,
                    c.estado,
                    c.es_sistema,
                    c.permisos_version,
                    uc.es_principal
                FROM usuario_cargos uc
                INNER JOIN cargos c ON c.id = uc.cargo_id
                WHERE uc.usuario_id = :usuario_id
                  AND c.deleted_at IS NULL';

        if ($soloActivos) {
            $sql .= " AND c.estado = 'ACTIVO'";
        }

        $sql .= ' ORDER BY uc.es_principal DESC, c.es_sistema DESC, c.nombre ASC';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['usuario_id' => $usuarioId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Carga en bloque (sin N+1) los cargos asignados a una lista de usuarios.
     *
     * @param array<int, int> $usuarioIds
     * @return array<int, array<int, array<string, mixed>>>
     */
    public function obtenerCargosPorUsuarios(array $usuarioIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $usuarioIds), static fn (int $id): bool => $id > 0)));
        if (empty($ids)) {
            return [];
        }

        $placeholders = implode(', ', array_fill(0, count($ids), '?'));
        $sql = "SELECT
                    uc.usuario_id,
                    uc.es_principal,
                    c.id AS cargo_id,
                    c.codigo,
                    c.nombre,
                    c.estado,
                    c.es_sistema
                FROM usuario_cargos uc
                INNER JOIN cargos c ON c.id = uc.cargo_id
                WHERE uc.usuario_id IN ({$placeholders})
                  AND c.deleted_at IS NULL
                ORDER BY uc.es_principal DESC, c.es_sistema DESC, c.nombre ASC";

        $stmt = $this->pdo->prepare($sql);
        foreach ($ids as $index => $uid) {
            $stmt->bindValue($index + 1, $uid, PDO::PARAM_INT);
        }
        $stmt->execute();

        $agrupado = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $uid = (int) $row['usuario_id'];
            $agrupado[$uid][] = [
                'id'           => (int) $row['cargo_id'],
                'codigo'       => (string) $row['codigo'],
                'nombre'       => (string) $row['nombre'],
                'estado'       => (string) $row['estado'],
                'es_sistema'   => (bool) $row['es_sistema'],
                'es_principal' => (bool) $row['es_principal'],
            ];
        }

        return $agrupado;
    }

    /**
     * Carga en bloque (sin N+1) el resumen de excepciones individuales vigentes por usuario.
     *
     * @param array<int, int> $usuarioIds
     * @return array<int, array{permitir: int, denegar: int, temporales: int, total: int}>
     */
    public function obtenerResumenExcepcionesPorUsuarios(array $usuarioIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $usuarioIds), static fn (int $id): bool => $id > 0)));
        if (empty($ids)) {
            return [];
        }

        $ahora = date('Y-m-d H:i:s');
        $placeholders = implode(', ', array_fill(0, count($ids), '?'));
        $sql = "SELECT
                    usuario_id,
                    SUM(CASE WHEN tipo = 'PERMITIR' THEN 1 ELSE 0 END) AS permitir,
                    SUM(CASE WHEN tipo = 'DENEGAR' THEN 1 ELSE 0 END) AS denegar,
                    SUM(CASE WHEN expira_at IS NOT NULL THEN 1 ELSE 0 END) AS temporales,
                    COUNT(*) AS total
                FROM usuario_permisos
                WHERE usuario_id IN ({$placeholders})
                  AND (expira_at IS NULL OR expira_at > ?)
                GROUP BY usuario_id";

        $stmt = $this->pdo->prepare($sql);
        foreach ($ids as $index => $uid) {
            $stmt->bindValue($index + 1, $uid, PDO::PARAM_INT);
        }
        $stmt->bindValue(count($ids) + 1, $ahora);
        $stmt->execute();

        $resumen = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $resumen[(int) $row['usuario_id']] = [
                'permitir'   => (int) ($row['permitir'] ?? 0),
                'denegar'    => (int) ($row['denegar'] ?? 0),
                'temporales' => (int) ($row['temporales'] ?? 0),
                'total'      => (int) ($row['total'] ?? 0),
            ];
        }

        return $resumen;
    }

    /**
     * Reemplaza atómicamente los cargos asignados a un usuario dentro de una transacción activa.
     *
     * @param array<int, int> $cargoIds
     */
    public function sincronizarCargosUsuario(
        int $usuarioId,
        array $cargoIds,
        int $cargoPrincipalId,
        ?int $actorId
    ): void {
        $stmtDelete = $this->pdo->prepare('DELETE FROM usuario_cargos WHERE usuario_id = :usuario_id');
        $stmtDelete->execute(['usuario_id' => $usuarioId]);

        $idsLimpios = array_values(array_unique(array_filter(array_map('intval', $cargoIds), static fn (int $id): bool => $id > 0)));
        if (empty($idsLimpios)) {
            return;
        }

        if (!in_array($cargoPrincipalId, $idsLimpios, true)) {
            $cargoPrincipalId = $idsLimpios[0];
        }

        $stmtInsert = $this->pdo->prepare(
            'INSERT INTO usuario_cargos (usuario_id, cargo_id, es_principal, created_by)
             VALUES (:usuario_id, :cargo_id, :es_principal, :created_by)'
        );

        foreach ($idsLimpios as $cargoId) {
            $stmtInsert->execute([
                'usuario_id'   => $usuarioId,
                'cargo_id'     => $cargoId,
                'es_principal' => $cargoId === $cargoPrincipalId ? 1 : 0,
                'created_by'   => $actorId,
            ]);
        }
    }

    /**
     * Devuelve los permisos heredados desde todos los cargos ACTIVOS de un usuario, indicando el cargo origen.
     *
     * @return array<int, array<string, mixed>>
     */
    public function obtenerPermisosHeredadosDetallado(int $usuarioId): array
    {
        $sql = "SELECT
                    p.id AS permiso_id,
                    p.codigo AS permiso_codigo,
                    c.id AS cargo_id,
                    c.codigo AS cargo_codigo,
                    c.nombre AS cargo_nombre
                FROM usuario_cargos uc
                INNER JOIN cargos c ON c.id = uc.cargo_id
                INNER JOIN cargo_permisos cp ON cp.cargo_id = c.id
                INNER JOIN permisos p ON p.id = cp.permiso_id
                WHERE uc.usuario_id = :usuario_id
                  AND c.estado = 'ACTIVO'
                  AND c.deleted_at IS NULL
                ORDER BY p.orden ASC, p.id ASC, uc.es_principal DESC, c.nombre ASC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['usuario_id' => $usuarioId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Obtiene las excepciones individuales (`PERMITIR` / `DENEGAR`) de un usuario.
     * Por defecto solo devuelve excepciones vigentes (`expira_at IS NULL` o futura).
     *
     * @return array<int, array<string, mixed>>
     */
    public function obtenerExcepcionesUsuario(int $usuarioId, bool $soloVigentes = true): array
    {
        $sql = 'SELECT
                    up.permiso_id,
                    p.codigo,
                    up.tipo,
                    up.motivo,
                    up.expira_at,
                    up.created_at,
                    up.updated_at
                FROM usuario_permisos up
                INNER JOIN permisos p ON p.id = up.permiso_id
                WHERE up.usuario_id = :usuario_id';

        $params = ['usuario_id' => $usuarioId];
        if ($soloVigentes) {
            $sql .= ' AND (up.expira_at IS NULL OR up.expira_at > :ahora)';
            $params['ahora'] = date('Y-m-d H:i:s');
        }

        $sql .= ' ORDER BY p.orden ASC, p.id ASC';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Reemplaza atómicamente las excepciones individuales de un usuario dentro de una transacción activa.
     *
     * @param array<int, array{permiso_id: int, tipo: string, motivo: ?string, expira_at?: ?string}> $excepciones
     */
    public function sincronizarExcepcionesUsuario(int $usuarioId, array $excepciones, ?int $actorId): void
    {
        $stmtDelete = $this->pdo->prepare('DELETE FROM usuario_permisos WHERE usuario_id = :usuario_id');
        $stmtDelete->execute(['usuario_id' => $usuarioId]);

        if (empty($excepciones)) {
            return;
        }

        $stmtInsert = $this->pdo->prepare(
            'INSERT INTO usuario_permisos (usuario_id, permiso_id, tipo, motivo, expira_at, created_by, updated_by)
             VALUES (:usuario_id, :permiso_id, :tipo, :motivo, :expira_at, :created_by, :updated_by)'
        );

        foreach ($excepciones as $exc) {
            $stmtInsert->execute([
                'usuario_id' => $usuarioId,
                'permiso_id' => $exc['permiso_id'],
                'tipo'       => $exc['tipo'],
                'motivo'     => $exc['motivo'],
                'expira_at'  => $exc['expira_at'] ?? null,
                'created_by' => $actorId,
                'updated_by' => $actorId,
            ]);
        }
    }

    /**
     * Incrementa la versión de permisos de un usuario específico para propagación O(1) en vivo.
     */
    public function incrementarVersionPermisosUsuario(int $usuarioId, ?int $actorId = null): int
    {
        $sql = 'UPDATE usuarios
                SET permisos_version = permisos_version + 1,
                    updated_by = COALESCE(:updated_by, updated_by)
                WHERE id = :id
                  AND deleted_at IS NULL';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'updated_by' => $actorId,
            'id'         => $usuarioId,
        ]);

        $stmtVer = $this->pdo->prepare('SELECT permisos_version FROM usuarios WHERE id = :id LIMIT 1');
        $stmtVer->execute(['id' => $usuarioId]);

        return max(1, (int) $stmtVer->fetchColumn());
    }

    /**
     * Incrementa `usuarios.permisos_version` a todos los usuarios que posean el cargo indicado.
     */
    public function incrementarVersionPermisosPorCargo(int $cargoId, int $empresaId): int
    {
        $sql = 'UPDATE usuarios u
                INNER JOIN usuario_cargos uc ON uc.usuario_id = u.id
                SET u.permisos_version = u.permisos_version + 1
                WHERE uc.cargo_id = :cargo_id
                  AND u.empresa_id = :empresa_id
                  AND u.deleted_at IS NULL';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'cargo_id'   => $cargoId,
            'empresa_id' => $empresaId,
        ]);

        return $stmt->rowCount();
    }

    /**
     * Verifica si el usuario posee al menos un cargo de sistema (ADMIN) activo.
     */
    public function usuarioTieneCargoSistemaActivo(int $usuarioId): bool
    {
        $sql = "SELECT COUNT(*)
                FROM usuario_cargos uc
                INNER JOIN cargos c ON c.id = uc.cargo_id
                WHERE uc.usuario_id = :usuario_id
                  AND c.es_sistema = 1
                  AND c.estado = 'ACTIVO'
                  AND c.deleted_at IS NULL";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['usuario_id' => $usuarioId]);

        return (int) $stmt->fetchColumn() > 0;
    }
}
