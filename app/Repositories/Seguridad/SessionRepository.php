<?php

declare(strict_types=1);

namespace App\Repositories\Seguridad;

use App\Core\Database;
use PDO;

class SessionRepository
{
    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::getConnection();
    }

    public function crear(
        int $empresaId,
        int $usuarioId,
        string $tokenHash,
        string $ipAddress,
        string $userAgent,
        string $fechaActual
    ): int {
        $sql = 'INSERT INTO user_sessions (
                    empresa_id,
                    usuario_id,
                    session_token,
                    ip_address,
                    user_agent,
                    ultima_actividad
                ) VALUES (
                    :empresa_id,
                    :usuario_id,
                    :session_token,
                    :ip_address,
                    :user_agent,
                    :ultima_actividad
                )';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'empresa_id'       => $empresaId,
            'usuario_id'       => $usuarioId,
            'session_token'    => $tokenHash,
            'ip_address'       => mb_substr($ipAddress, 0, 45, 'UTF-8'),
            'user_agent'       => mb_substr($userAgent, 0, 255, 'UTF-8'),
            'ultima_actividad' => $fechaActual,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Obtiene una sesión activa con el estado actual del usuario, su versión de permisos
     * y el conteo de cargos activos en `usuario_cargos` (Kill Switch + recarga O(1)).
     *
     * @return array<string, mixed>|null
     */
    public function buscarActivaPorToken(string $tokenHash): ?array
    {
        $sql = "SELECT
                    s.id,
                    s.empresa_id,
                    s.usuario_id,
                    s.session_token,
                    s.ip_address,
                    s.user_agent,
                    s.ultima_actividad,
                    s.revocada_at,
                    s.created_at,
                    u.usuario,
                    u.nombres,
                    u.apellidos,
                    u.documento_tipo,
                    u.documento_numero,
                    u.estado AS usuario_estado,
                    u.deleted_at AS usuario_deleted_at,
                    u.debe_cambiar_clave,
                    u.acceso_todos_almacenes,
                    u.cargo_id,
                    u.permisos_version AS usuario_permisos_version,
                    c.codigo AS cargo_codigo,
                    c.nombre AS cargo_nombre,
                    c.estado AS cargo_estado,
                    c.es_sistema AS cargo_es_sistema,
                    c.permisos_version AS cargo_permisos_version,
                    c.deleted_at AS cargo_deleted_at,
                    (
                        SELECT COUNT(*)
                        FROM usuario_cargos uc
                        INNER JOIN cargos c2 ON c2.id = uc.cargo_id
                        WHERE uc.usuario_id = u.id
                          AND c2.estado = 'ACTIVO'
                          AND c2.deleted_at IS NULL
                    ) AS cargos_activos_count
                FROM user_sessions s
                INNER JOIN usuarios u ON u.id = s.usuario_id
                LEFT JOIN cargos c ON c.id = u.cargo_id
                WHERE s.session_token = :session_token
                  AND s.revocada_at IS NULL
                LIMIT 1";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['session_token' => $tokenHash]);
        $row = $stmt->fetch();

        return $row !== false ? $row : null;
    }

    public function actualizarActividad(int $sessionId, string $fechaActual): void
    {
        $sql = 'UPDATE user_sessions
                SET ultima_actividad = :ultima_actividad
                WHERE id = :id
                  AND revocada_at IS NULL';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'ultima_actividad' => $fechaActual,
            'id'               => $sessionId,
        ]);
    }

    public function revocarPorToken(string $tokenHash, string $fechaActual): void
    {
        $sql = 'UPDATE user_sessions
                SET revocada_at = :revocada_at
                WHERE session_token = :session_token
                  AND revocada_at IS NULL';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'revocada_at'   => $fechaActual,
            'session_token' => $tokenHash,
        ]);
    }

    public function revocarTodasDeUsuario(int $usuarioId, string $fechaActual, ?string $exceptoTokenHash = null): int
    {
        if ($exceptoTokenHash !== null && $exceptoTokenHash !== '') {
            $sql = 'UPDATE user_sessions
                    SET revocada_at = :revocada_at
                    WHERE usuario_id = :usuario_id
                      AND revocada_at IS NULL
                      AND session_token <> :excepto_token';

            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([
                'revocada_at'   => $fechaActual,
                'usuario_id'    => $usuarioId,
                'excepto_token' => $exceptoTokenHash,
            ]);

            return $stmt->rowCount();
        }

        $sql = 'UPDATE user_sessions
                SET revocada_at = :revocada_at
                WHERE usuario_id = :usuario_id
                  AND revocada_at IS NULL';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'revocada_at' => $fechaActual,
            'usuario_id'  => $usuarioId,
        ]);

        return $stmt->rowCount();
    }

    /**
     * Lista las sesiones no revocadas de un usuario (más recientes primero).
     *
     * @return array<int, array<string, mixed>>
     */
    public function listarActivasDeUsuario(int $usuarioId, string $fechaLimiteActividad): array
    {
        $sql = 'SELECT
                    id,
                    session_token,
                    ip_address,
                    user_agent,
                    ultima_actividad,
                    created_at
                FROM user_sessions
                WHERE usuario_id = :usuario_id
                  AND revocada_at IS NULL
                  AND ultima_actividad >= :fecha_limite
                ORDER BY ultima_actividad DESC';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'usuario_id'   => $usuarioId,
            'fecha_limite' => $fechaLimiteActividad,
        ]);

        return $stmt->fetchAll();
    }
}
