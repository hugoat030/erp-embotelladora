<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AgregarPermisoRegularizarDocTerceros extends AbstractMigration
{
    public function up(): void
    {
        if (!$this->hasTable('permisos')) {
            return;
        }

        $this->execute(
            "INSERT INTO permisos (
                modulo, modulo_nombre, recurso, recurso_nombre, accion, accion_nombre, codigo, descripcion, orden
            ) VALUES (
                'DIRECTORIO', 'Directorio', 'terceros', 'Terceros', 'regularizar_doc',
                'Regularizar documento fiscal', 'directorio.terceros.regularizar_doc',
                'Asignar DNI, RUC, CE o Pasaporte a un tercero registrado inicialmente sin documento (SIN_DOC), conservando su historial',
                185
            )
            ON DUPLICATE KEY UPDATE
                modulo = VALUES(modulo),
                modulo_nombre = VALUES(modulo_nombre),
                recurso = VALUES(recurso),
                recurso_nombre = VALUES(recurso_nombre),
                accion = VALUES(accion),
                accion_nombre = VALUES(accion_nombre),
                descripcion = VALUES(descripcion),
                orden = VALUES(orden)"
        );

        if ($this->hasTable('cargo_permisos') && $this->hasTable('cargos')) {
            // Asignar a ADMIN (es_sistema = 1) y a los cargos que ya cuentan con directorio.terceros.editar
            $this->execute(
                "INSERT IGNORE INTO cargo_permisos (cargo_id, permiso_id, created_by)
                 SELECT DISTINCT c.id, p.id, 1
                 FROM cargos c
                 INNER JOIN permisos p ON p.codigo = 'directorio.terceros.regularizar_doc'
                 WHERE c.deleted_at IS NULL
                   AND (
                       c.es_sistema = 1
                       OR EXISTS (
                           SELECT 1
                           FROM cargo_permisos cp_ed
                           INNER JOIN permisos p_ed ON p_ed.id = cp_ed.permiso_id
                           WHERE cp_ed.cargo_id = c.id
                             AND p_ed.codigo = 'directorio.terceros.editar'
                       )
                   )"
            );
        }

        if ($this->hasTable('usuarios') && $this->table('usuarios')->hasColumn('permisos_version')) {
            $this->execute(
                "UPDATE usuarios u
                 INNER JOIN usuario_cargos uc ON uc.usuario_id = u.id
                 INNER JOIN cargo_permisos cp ON cp.cargo_id = uc.cargo_id
                 INNER JOIN permisos p ON p.id = cp.permiso_id
                 SET u.permisos_version = u.permisos_version + 1
                 WHERE p.codigo = 'directorio.terceros.regularizar_doc'
                   AND u.deleted_at IS NULL"
            );
        }
    }

    public function down(): void
    {
        if (!$this->hasTable('permisos')) {
            return;
        }

        if ($this->hasTable('cargo_permisos')) {
            $this->execute(
                "DELETE cp FROM cargo_permisos cp
                 INNER JOIN permisos p ON p.id = cp.permiso_id
                 WHERE p.codigo = 'directorio.terceros.regularizar_doc'"
            );
        }

        $this->execute(
            "DELETE FROM permisos WHERE codigo = 'directorio.terceros.regularizar_doc'"
        );
    }
}
