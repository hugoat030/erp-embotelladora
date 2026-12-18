<?php

declare(strict_types=1);

namespace App\Repositories\Terceros;

use App\Repositories\BaseRepository;
use PDO;

class EmpleadoPerfilRepository extends BaseRepository
{
    /**
     * Obtiene el perfil de empleado activo (no eliminado) para un tercero de la empresa.
     *
     * @return array<string, mixed>|null
     */
    public function buscarPorTerceroId(int $terceroId, int $empresaId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT
                id,
                empresa_id,
                tercero_id,
                fecha_nacimiento,
                mostrar_cumpleanos,
                emergencia_contacto_nombre,
                emergencia_parentesco,
                emergencia_telefono,
                emergencia_telefono_alt,
                grupo_sanguineo,
                alergias_o_condiciones,
                area_trabajo,
                puesto_interno,
                fecha_ingreso,
                created_at,
                updated_at
             FROM empleado_perfiles
             WHERE tercero_id = :tercero_id
               AND empresa_id = :empresa_id
               AND deleted_at IS NULL
             LIMIT 1'
        );
        $stmt->execute([
            'tercero_id' => $terceroId,
            'empresa_id' => $empresaId,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : null;
    }

    /**
     * Devuelve el resumen del usuario vinculado al tercero (si existe) para mostrar en la ficha.
     *
     * @return array{id: int, usuario: string, estado: string}|null
     */
    public function buscarUsuarioVinculado(int $terceroId, int $empresaId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, usuario, estado
             FROM usuarios
             WHERE tercero_id = :tercero_id
               AND empresa_id = :empresa_id
               AND deleted_at IS NULL
             LIMIT 1'
        );
        $stmt->execute([
            'tercero_id' => $terceroId,
            'empresa_id' => $empresaId,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row === false) {
            return null;
        }

        return [
            'id'      => (int) $row['id'],
            'usuario' => (string) $row['usuario'],
            'estado'  => (string) $row['estado'],
        ];
    }

    /**
     * Crea o actualiza (upsert) la ficha interna del empleado por `tercero_id`,
     * restaurando `deleted_at = NULL` si existía un registro archivado previo.
     *
     * @param array<string, mixed> $data
     */
    public function guardarUpsert(int $empresaId, int $terceroId, array $data, int $actorId): int
    {
        $stmtExiste = $this->pdo->prepare(
            'SELECT id FROM empleado_perfiles WHERE tercero_id = :tercero_id LIMIT 1'
        );
        $stmtExiste->execute(['tercero_id' => $terceroId]);
        $existenteId = $stmtExiste->fetchColumn();

        if ($existenteId !== false) {
            $id = (int) $existenteId;
            $sql = 'UPDATE empleado_perfiles
                    SET empresa_id = :empresa_id,
                        fecha_nacimiento = :fecha_nacimiento,
                        mostrar_cumpleanos = :mostrar_cumpleanos,
                        emergencia_contacto_nombre = :emergencia_contacto_nombre,
                        emergencia_parentesco = :emergencia_parentesco,
                        emergencia_telefono = :emergencia_telefono,
                        emergencia_telefono_alt = :emergencia_telefono_alt,
                        grupo_sanguineo = :grupo_sanguineo,
                        alergias_o_condiciones = :alergias_o_condiciones,
                        area_trabajo = :area_trabajo,
                        puesto_interno = :puesto_interno,
                        fecha_ingreso = :fecha_ingreso,
                        deleted_at = NULL,
                        updated_by = :updated_by
                    WHERE id = :id';
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([
                'empresa_id'                 => $empresaId,
                'fecha_nacimiento'           => $data['fecha_nacimiento'],
                'mostrar_cumpleanos'         => !empty($data['mostrar_cumpleanos']) ? 1 : 0,
                'emergencia_contacto_nombre' => $data['emergencia_contacto_nombre'],
                'emergencia_parentesco'      => $data['emergencia_parentesco'],
                'emergencia_telefono'        => $data['emergencia_telefono'],
                'emergencia_telefono_alt'    => $data['emergencia_telefono_alt'],
                'grupo_sanguineo'            => $data['grupo_sanguineo'],
                'alergias_o_condiciones'     => $data['alergias_o_condiciones'],
                'area_trabajo'               => $data['area_trabajo'],
                'puesto_interno'             => $data['puesto_interno'],
                'fecha_ingreso'              => $data['fecha_ingreso'],
                'updated_by'                 => $actorId,
                'id'                         => $id,
            ]);

            return $id;
        }

        $sql = 'INSERT INTO empleado_perfiles (
                    empresa_id, tercero_id, fecha_nacimiento, mostrar_cumpleanos,
                    emergencia_contacto_nombre, emergencia_parentesco, emergencia_telefono, emergencia_telefono_alt,
                    grupo_sanguineo, alergias_o_condiciones, area_trabajo, puesto_interno, fecha_ingreso,
                    created_by, updated_by
                ) VALUES (
                    :empresa_id, :tercero_id, :fecha_nacimiento, :mostrar_cumpleanos,
                    :emergencia_contacto_nombre, :emergencia_parentesco, :emergencia_telefono, :emergencia_telefono_alt,
                    :grupo_sanguineo, :alergias_o_condiciones, :area_trabajo, :puesto_interno, :fecha_ingreso,
                    :created_by, :updated_by
                )';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'empresa_id'                 => $empresaId,
            'tercero_id'                 => $terceroId,
            'fecha_nacimiento'           => $data['fecha_nacimiento'],
            'mostrar_cumpleanos'         => !empty($data['mostrar_cumpleanos']) ? 1 : 0,
            'emergencia_contacto_nombre' => $data['emergencia_contacto_nombre'],
            'emergencia_parentesco'      => $data['emergencia_parentesco'],
            'emergencia_telefono'        => $data['emergencia_telefono'],
            'emergencia_telefono_alt'    => $data['emergencia_telefono_alt'],
            'grupo_sanguineo'            => $data['grupo_sanguineo'],
            'alergias_o_condiciones'     => $data['alergias_o_condiciones'],
            'area_trabajo'               => $data['area_trabajo'],
            'puesto_interno'             => $data['puesto_interno'],
            'fecha_ingreso'              => $data['fecha_ingreso'],
            'created_by'                 => $actorId,
            'updated_by'                 => $actorId,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Archiva lógicamente el perfil del empleado cuando su tercero es eliminado lógicamente.
     */
    public function archivarPorTercero(int $terceroId, int $empresaId, int $actorId): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE empleado_perfiles
             SET deleted_at = NOW(),
                 updated_by = :updated_by
             WHERE tercero_id = :tercero_id
               AND empresa_id = :empresa_id
               AND deleted_at IS NULL'
        );
        $stmt->execute([
            'updated_by' => $actorId,
            'tercero_id' => $terceroId,
            'empresa_id' => $empresaId,
        ]);
    }

    /**
     * Consulta de cumpleaños del mes con privacidad por diseño:
     * proyecta EXCLUSIVAMENTE día y mes (nunca año de nacimiento ni datos médicos/emergencia).
     *
     * @return array<int, array<string, mixed>>
     */
    public function listarCumpleanosDelMes(int $empresaId, int $mes): array
    {
        $sql = "SELECT
                    t.id AS tercero_id,
                    t.nombre_completo,
                    ep.area_trabajo,
                    ep.puesto_interno,
                    MONTH(ep.fecha_nacimiento) AS mes,
                    DAY(ep.fecha_nacimiento) AS dia
                FROM empleado_perfiles ep
                INNER JOIN terceros t
                    ON t.id = ep.tercero_id
                   AND t.empresa_id = ep.empresa_id
                WHERE ep.empresa_id = :empresa_id
                  AND ep.deleted_at IS NULL
                  AND ep.mostrar_cumpleanos = 1
                  AND ep.fecha_nacimiento IS NOT NULL
                  AND MONTH(ep.fecha_nacimiento) = :mes
                  AND t.estado = 'ACTIVO'
                  AND t.tipo_persona = 'NATURAL'
                  AND t.deleted_at IS NULL
                  AND EXISTS (
                      SELECT 1
                      FROM tercero_roles tr
                      WHERE tr.tercero_id = t.id
                        AND tr.empresa_id = t.empresa_id
                        AND tr.rol = 'EMPLEADO'
                        AND tr.estado = 'ACTIVO'
                  )
                ORDER BY DAY(ep.fecha_nacimiento) ASC, t.nombre_completo ASC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':empresa_id', $empresaId, PDO::PARAM_INT);
        $stmt->bindValue(':mes', $mes, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Obtiene el resumen de emergencia propio del colaborador autenticado para «Mi Cuenta».
     *
     * @return array<string, mixed>|null
     */
    public function obtenerResumenEmergenciaPropio(int $terceroId, int $empresaId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT
                emergencia_contacto_nombre,
                emergencia_parentesco,
                emergencia_telefono,
                emergencia_telefono_alt,
                grupo_sanguineo,
                area_trabajo,
                puesto_interno,
                mostrar_cumpleanos
             FROM empleado_perfiles
             WHERE tercero_id = :tercero_id
               AND empresa_id = :empresa_id
               AND deleted_at IS NULL
             LIMIT 1'
        );
        $stmt->execute([
            'tercero_id' => $terceroId,
            'empresa_id' => $empresaId,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : null;
    }
}
