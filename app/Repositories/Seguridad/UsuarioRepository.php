<?php

declare(strict_types=1);

namespace App\Repositories\Seguridad;

use App\Core\Database;
use PDO;

class UsuarioRepository
{
    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::getConnection();
    }

    /**
     * Busca un usuario activo o inactivo (no eliminado lógicamente) por su nombre de usuario.
     *
     * @return array<string, mixed>|null
     */
    public function buscarPorUsuario(string $usuario): ?array
    {
        $sql = 'SELECT
                    u.id,
                    u.empresa_id,
                    u.cargo_id,
                    u.usuario,
                    u.password_hash,
                    u.nombres,
                    u.apellidos,
                    u.correo,
                    u.celular,
                    u.estado,
                    u.debe_cambiar_clave,
                    u.intentos_fallidos,
                    u.bloqueado_hasta,
                    c.codigo AS cargo_codigo,
                    c.nombre AS cargo_nombre,
                    c.estado AS cargo_estado
                FROM usuarios u
                INNER JOIN cargos c ON c.id = u.cargo_id
                WHERE u.usuario = :usuario
                  AND u.deleted_at IS NULL
                  AND c.deleted_at IS NULL
                LIMIT 1';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['usuario' => $usuario]);
        $row = $stmt->fetch();

        return $row !== false ? $row : null;
    }

    public function registrarIntentoFallido(int $usuarioId, int $intentos, ?string $bloqueadoHasta): void
    {
        $sql = 'UPDATE usuarios
                SET intentos_fallidos = :intentos,
                    bloqueado_hasta = :bloqueado_hasta
                WHERE id = :id';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'intentos'        => $intentos,
            'bloqueado_hasta' => $bloqueadoHasta,
            'id'              => $usuarioId,
        ]);
    }

    public function registrarAccesoExitoso(int $usuarioId, string $fechaActual): void
    {
        $sql = 'UPDATE usuarios
                SET intentos_fallidos = 0,
                    bloqueado_hasta = NULL,
                    ultimo_acceso_at = :ultimo_acceso_at
                WHERE id = :id';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'ultimo_acceso_at' => $fechaActual,
            'id'               => $usuarioId,
        ]);
    }

    /**
     * Busca un usuario por su ID con los datos de su cargo.
     *
     * @return array<string, mixed>|null
     */
    public function buscarPorId(int $id): ?array
    {
        $sql = 'SELECT
                    u.id,
                    u.empresa_id,
                    u.cargo_id,
                    u.usuario,
                    u.password_hash,
                    u.nombres,
                    u.apellidos,
                    u.correo,
                    u.celular,
                    u.estado,
                    u.debe_cambiar_clave,
                    u.ultimo_acceso_at,
                    u.created_at,
                    c.codigo AS cargo_codigo,
                    c.nombre AS cargo_nombre,
                    c.estado AS cargo_estado
                FROM usuarios u
                INNER JOIN cargos c ON c.id = u.cargo_id
                WHERE u.id = :id
                  AND u.deleted_at IS NULL
                  AND c.deleted_at IS NULL
                LIMIT 1';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row !== false ? $row : null;
    }

    public function actualizarPassword(
        int $usuarioId,
        string $passwordHash,
        bool $debeCambiarClave,
        int $updatedBy
    ): void {
        $sql = 'UPDATE usuarios
                SET password_hash = :password_hash,
                    debe_cambiar_clave = :debe_cambiar_clave,
                    updated_by = :updated_by
                WHERE id = :id
                  AND deleted_at IS NULL';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'password_hash'      => $passwordHash,
            'debe_cambiar_clave' => $debeCambiarClave ? 1 : 0,
            'updated_by'         => $updatedBy,
            'id'                 => $usuarioId,
        ]);
    }
}
