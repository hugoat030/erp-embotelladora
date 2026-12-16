<?php

declare(strict_types=1);

namespace App\Repositories\Seguridad;

use App\Repositories\BaseRepository;
use PDO;

class ActivationTokenRepository extends BaseRepository
{
    /**
     * Registra un token de activación/recuperación almacenando únicamente su hash SHA-256.
     *
     * @param array{
     *     empresa_id: int,
     *     usuario_id: int,
     *     token_hash: string,
     *     tipo: string,
     *     vigencia_horas: int,
     *     expira_at: string,
     *     created_by: ?int
     * } $data
     */
    public function crear(array $data): int
    {
        $sql = 'INSERT INTO user_activation_tokens (
                    empresa_id,
                    usuario_id,
                    token_hash,
                    tipo,
                    vigencia_horas,
                    expira_at,
                    created_by
                ) VALUES (
                    :empresa_id,
                    :usuario_id,
                    :token_hash,
                    :tipo,
                    :vigencia_horas,
                    :expira_at,
                    :created_by
                )';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'empresa_id'     => $data['empresa_id'],
            'usuario_id'     => $data['usuario_id'],
            'token_hash'     => $data['token_hash'],
            'tipo'           => $data['tipo'],
            'vigencia_horas' => $data['vigencia_horas'],
            'expira_at'      => $data['expira_at'],
            'created_by'     => $data['created_by'],
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Revoca todos los enlaces pendientes anteriores de un usuario (al emitir uno nuevo o desactivar cuenta).
     */
    public function revocarPendientesDeUsuario(int $usuarioId, string $fechaActual): int
    {
        $sql = 'UPDATE user_activation_tokens
                SET revocado_at = :revocado_at
                WHERE usuario_id = :usuario_id
                  AND usado_at IS NULL
                  AND revocado_at IS NULL';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'revocado_at' => $fechaActual,
            'usuario_id'  => $usuarioId,
        ]);

        return $stmt->rowCount();
    }

    /**
     * Busca un token por su hash SHA-256 con datos del usuario asociado.
     * Si `$forUpdate` es true, bloquea la fila con `FOR UPDATE` dentro de una transacción ACID.
     *
     * @return array<string, mixed>|null
     */
    public function buscarPorTokenHash(string $tokenHash, bool $forUpdate = false): ?array
    {
        $sql = 'SELECT
                    t.id,
                    t.empresa_id,
                    t.usuario_id,
                    t.token_hash,
                    t.tipo,
                    t.vigencia_horas,
                    t.expira_at,
                    t.usado_at,
                    t.revocado_at,
                    t.created_at,
                    u.usuario,
                    u.nombres,
                    u.apellidos,
                    u.correo,
                    u.celular,
                    u.estado AS usuario_estado,
                    u.deleted_at AS usuario_deleted_at
                FROM user_activation_tokens t
                INNER JOIN usuarios u ON u.id = t.usuario_id
                WHERE t.token_hash = :token_hash
                LIMIT 1';

        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['token_hash' => $tokenHash]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : null;
    }

    /**
     * Marca el token como consumido (uso único definitivo).
     */
    public function marcarUsado(int $tokenId, string $fechaActual, string $ipAddress, string $userAgent): void
    {
        $sql = 'UPDATE user_activation_tokens
                SET usado_at = :usado_at,
                    usado_ip = :usado_ip,
                    usado_user_agent = :usado_user_agent
                WHERE id = :id
                  AND usado_at IS NULL';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'usado_at'         => $fechaActual,
            'usado_ip'         => mb_substr($ipAddress, 0, 45, 'UTF-8'),
            'usado_user_agent' => mb_substr($userAgent, 0, 255, 'UTF-8'),
            'id'               => $tokenId,
        ]);
    }

    /**
     * Carga en bloque (sin N+1) el último enlace pendiente (no usado ni revocado) por usuario.
     *
     * @param array<int, int> $usuarioIds
     * @return array<int, array<string, mixed>>
     */
    public function obtenerUltimoPendientePorUsuarios(array $usuarioIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $usuarioIds), static fn (int $id): bool => $id > 0)));
        if (empty($ids)) {
            return [];
        }

        $placeholders = implode(', ', array_fill(0, count($ids), '?'));
        $sql = "SELECT
                    t.id,
                    t.usuario_id,
                    t.tipo,
                    t.vigencia_horas,
                    t.expira_at,
                    t.created_at
                FROM user_activation_tokens t
                INNER JOIN (
                    SELECT usuario_id, MAX(id) AS max_id
                    FROM user_activation_tokens
                    WHERE usuario_id IN ({$placeholders})
                      AND usado_at IS NULL
                      AND revocado_at IS NULL
                    GROUP BY usuario_id
                ) ult ON ult.max_id = t.id";

        $stmt = $this->pdo->prepare($sql);
        foreach ($ids as $index => $uid) {
            $stmt->bindValue($index + 1, $uid, PDO::PARAM_INT);
        }
        $stmt->execute();

        $mapa = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $mapa[(int) $row['usuario_id']] = $row;
        }

        return $mapa;
    }
}
