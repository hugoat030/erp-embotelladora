<?php

declare(strict_types=1);

namespace App\Repositories\Seguridad;

use App\Core\Database;
use PDO;

class AuditLogRepository
{
    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::getConnection();
    }

    /**
     * Inserta un registro inmutable en `audit_logs`.
     *
     * @param array{
     *     empresa_id: int,
     *     usuario_id: ?int,
     *     ip_address: ?string,
     *     user_agent: ?string,
     *     accion: string,
     *     entidad: string,
     *     entidad_id: ?int,
     *     datos_anteriores: ?string,
     *     datos_nuevos: ?string
     * } $registro
     */
    public function registrar(array $registro): void
    {
        $sql = 'INSERT INTO audit_logs (
                    empresa_id,
                    usuario_id,
                    ip_address,
                    user_agent,
                    accion,
                    entidad,
                    entidad_id,
                    datos_anteriores,
                    datos_nuevos
                ) VALUES (
                    :empresa_id,
                    :usuario_id,
                    :ip_address,
                    :user_agent,
                    :accion,
                    :entidad,
                    :entidad_id,
                    :datos_anteriores,
                    :datos_nuevos
                )';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'empresa_id'       => $registro['empresa_id'],
            'usuario_id'       => $registro['usuario_id'],
            'ip_address'       => $registro['ip_address'],
            'user_agent'       => $registro['user_agent'],
            'accion'           => $registro['accion'],
            'entidad'          => $registro['entidad'],
            'entidad_id'       => $registro['entidad_id'],
            'datos_anteriores' => $registro['datos_anteriores'],
            'datos_nuevos'     => $registro['datos_nuevos'],
        ]);
    }
}
