<?php

declare(strict_types=1);

namespace App\Repositories\Configuracion;

use App\Core\Database;
use PDO;

class BrandingRepository
{
    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::getConnection();
    }

    /**
     * Obtiene la configuración de branding activa de una empresa.
     *
     * @return array<string, mixed>|null
     */
    public function obtenerPorEmpresa(int $empresaId = 1): ?array
    {
        $sql = 'SELECT
                    id,
                    empresa_id,
                    nombre_comercial,
                    razon_social,
                    ruc,
                    direccion_fiscal,
                    subtitulo_login,
                    pie_login,
                    soporte_nombre,
                    soporte_telefono,
                    soporte_correo,
                    soporte_horario,
                    logo_path,
                    login_bg_path,
                    favicon_path,
                    session_timeout_minutes,
                    updated_at
                FROM branding_config
                WHERE empresa_id = :empresa_id
                  AND deleted_at IS NULL
                LIMIT 1';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['empresa_id' => $empresaId]);
        $row = $stmt->fetch();

        return $row !== false ? $row : null;
    }

    /**
     * Crea o actualiza la configuración de branding de una empresa.
     *
     * @param array<string, mixed> $datos
     */
    public function guardarPorEmpresa(int $empresaId, array $datos, int $usuarioId): int
    {
        $existente = $this->obtenerPorEmpresa($empresaId);

        if ($existente !== null) {
            $sql = 'UPDATE branding_config
                    SET nombre_comercial = :nombre_comercial,
                        razon_social = :razon_social,
                        ruc = :ruc,
                        direccion_fiscal = :direccion_fiscal,
                        subtitulo_login = :subtitulo_login,
                        pie_login = :pie_login,
                        soporte_nombre = :soporte_nombre,
                        soporte_telefono = :soporte_telefono,
                        soporte_correo = :soporte_correo,
                        soporte_horario = :soporte_horario,
                        logo_path = :logo_path,
                        login_bg_path = :login_bg_path,
                        favicon_path = :favicon_path,
                        session_timeout_minutes = :session_timeout_minutes,
                        updated_by = :updated_by
                    WHERE id = :id';

            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([
                'nombre_comercial'        => $datos['nombre_comercial'],
                'razon_social'            => $datos['razon_social'],
                'ruc'                     => $datos['ruc'],
                'direccion_fiscal'        => $datos['direccion_fiscal'],
                'subtitulo_login'         => $datos['subtitulo_login'],
                'pie_login'               => $datos['pie_login'],
                'soporte_nombre'          => $datos['soporte_nombre'],
                'soporte_telefono'        => $datos['soporte_telefono'],
                'soporte_correo'          => $datos['soporte_correo'],
                'soporte_horario'         => $datos['soporte_horario'],
                'logo_path'               => $datos['logo_path'],
                'login_bg_path'           => $datos['login_bg_path'],
                'favicon_path'            => $datos['favicon_path'],
                'session_timeout_minutes' => $datos['session_timeout_minutes'],
                'updated_by'              => $usuarioId,
                'id'                      => (int) $existente['id'],
            ]);

            return (int) $existente['id'];
        }

        $sql = 'INSERT INTO branding_config (
                    empresa_id,
                    nombre_comercial,
                    razon_social,
                    ruc,
                    direccion_fiscal,
                    subtitulo_login,
                    pie_login,
                    soporte_nombre,
                    soporte_telefono,
                    soporte_correo,
                    soporte_horario,
                    logo_path,
                    login_bg_path,
                    favicon_path,
                    session_timeout_minutes,
                    created_by,
                    updated_by
                ) VALUES (
                    :empresa_id,
                    :nombre_comercial,
                    :razon_social,
                    :ruc,
                    :direccion_fiscal,
                    :subtitulo_login,
                    :pie_login,
                    :soporte_nombre,
                    :soporte_telefono,
                    :soporte_correo,
                    :soporte_horario,
                    :logo_path,
                    :login_bg_path,
                    :favicon_path,
                    :session_timeout_minutes,
                    :created_by,
                    :updated_by
                )';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'empresa_id'              => $empresaId,
            'nombre_comercial'        => $datos['nombre_comercial'],
            'razon_social'            => $datos['razon_social'],
            'ruc'                     => $datos['ruc'],
            'direccion_fiscal'        => $datos['direccion_fiscal'],
            'subtitulo_login'         => $datos['subtitulo_login'],
            'pie_login'               => $datos['pie_login'],
            'soporte_nombre'          => $datos['soporte_nombre'],
            'soporte_telefono'        => $datos['soporte_telefono'],
            'soporte_correo'          => $datos['soporte_correo'],
            'soporte_horario'         => $datos['soporte_horario'],
            'logo_path'               => $datos['logo_path'],
            'login_bg_path'           => $datos['login_bg_path'],
            'favicon_path'            => $datos['favicon_path'],
            'session_timeout_minutes' => $datos['session_timeout_minutes'],
            'created_by'              => $usuarioId,
            'updated_by'              => $usuarioId,
        ]);

        return (int) $this->pdo->lastInsertId();
    }
}
