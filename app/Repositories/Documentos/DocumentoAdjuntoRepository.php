<?php

declare(strict_types=1);

namespace App\Repositories\Documentos;

use App\Repositories\BaseRepository;
use PDO;

class DocumentoAdjuntoRepository extends BaseRepository
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public function listarPorEntidad(int $empresaId, string $entidadTipo, int $entidadId): array
    {
        $sql = "SELECT
                    da.id,
                    da.entidad_tipo,
                    da.entidad_id,
                    da.tipo_documento,
                    da.nombre_original,
                    da.nombre_archivo,
                    da.ruta_relativa,
                    da.mime_type,
                    da.tamano_bytes,
                    da.created_at,
                    u.usuario AS actor_usuario,
                    CONCAT(COALESCE(ut.nombres, u.nombres), ' ', COALESCE(ut.apellido_paterno, u.apellidos)) AS actor_nombre
                FROM documento_adjuntos da
                LEFT JOIN usuarios u ON u.id = da.usuario_id
                LEFT JOIN terceros ut ON ut.id = u.tercero_id AND ut.deleted_at IS NULL
                WHERE da.empresa_id = :empresa_id
                  AND da.entidad_tipo = :entidad_tipo
                  AND da.entidad_id = :entidad_id
                  AND da.deleted_at IS NULL
                ORDER BY da.created_at DESC, da.id DESC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'empresa_id'   => $empresaId,
            'entidad_tipo' => $entidadTipo,
            'entidad_id'   => $entidadId,
        ]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function buscarPorId(int $id, int $empresaId): ?array
    {
        $sql = 'SELECT *
                FROM documento_adjuntos
                WHERE id = :id
                  AND empresa_id = :empresa_id
                  AND deleted_at IS NULL
                LIMIT 1';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['id' => $id, 'empresa_id' => $empresaId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : null;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function crear(array $data): int
    {
        $sql = 'INSERT INTO documento_adjuntos (
                    empresa_id, entidad_tipo, entidad_id, tipo_documento,
                    nombre_original, nombre_archivo, ruta_relativa,
                    mime_type, tamano_bytes, usuario_id
                ) VALUES (
                    :empresa_id, :entidad_tipo, :entidad_id, :tipo_documento,
                    :nombre_original, :nombre_archivo, :ruta_relativa,
                    :mime_type, :tamano_bytes, :usuario_id
                )';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'empresa_id'      => $data['empresa_id'],
            'entidad_tipo'    => $data['entidad_tipo'],
            'entidad_id'      => $data['entidad_id'],
            'tipo_documento'  => $data['tipo_documento'],
            'nombre_original' => $data['nombre_original'],
            'nombre_archivo'  => $data['nombre_archivo'],
            'ruta_relativa'   => $data['ruta_relativa'],
            'mime_type'       => $data['mime_type'],
            'tamano_bytes'    => $data['tamano_bytes'],
            'usuario_id'      => $data['usuario_id'],
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function eliminarLogico(int $id, int $empresaId): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE documento_adjuntos
             SET deleted_at = NOW()
             WHERE id = :id AND empresa_id = :empresa_id AND deleted_at IS NULL'
        );
        $stmt->execute(['id' => $id, 'empresa_id' => $empresaId]);
    }

    public function existeEntidad(int $empresaId, string $entidadTipo, int $entidadId): bool
    {
        $tabla = $entidadTipo === 'COMPRA' ? 'compras' : 'ventas';
        $stmt = $this->pdo->prepare(
            "SELECT 1 FROM {$tabla} WHERE id = :id AND empresa_id = :empresa_id AND deleted_at IS NULL LIMIT 1"
        );
        $stmt->execute(['id' => $entidadId, 'empresa_id' => $empresaId]);
        return $stmt->fetchColumn() !== false;
    }
}
