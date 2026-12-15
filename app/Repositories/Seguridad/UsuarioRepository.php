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
}
