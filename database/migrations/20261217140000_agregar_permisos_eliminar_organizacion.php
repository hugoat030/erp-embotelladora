<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AgregarPermisosEliminarOrganizacion extends AbstractMigration
{
    public function up(): void
    {
        $this->execute(
            "INSERT INTO permisos (
                modulo, modulo_nombre, recurso, recurso_nombre, accion, accion_nombre, codigo, descripcion, orden
            ) VALUES
                ('CONFIGURACION', 'Configuración', 'empresas', 'Empresas', 'eliminar', 'Eliminar', 'configuracion.empresas.eliminar', 'Eliminar lógicamente empresas sin registros vinculados', 204),
                ('CONFIGURACION', 'Configuración', 'sucursales', 'Sucursales', 'eliminar', 'Eliminar', 'configuracion.sucursales.eliminar', 'Eliminar lógicamente sucursales sin almacenes vinculados', 214),
                ('CONFIGURACION', 'Configuración', 'almacenes', 'Almacenes', 'eliminar', 'Eliminar', 'configuracion.almacenes.eliminar', 'Eliminar lógicamente almacenes sin usuarios ni movimientos vinculados', 224)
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

        // Asignar los permisos al cargo principal de sistema (ADMIN)
        $this->execute(
            "INSERT IGNORE INTO cargo_permisos (cargo_id, permiso_id, created_by)
             SELECT c.id, p.id, 1
             FROM cargos c
             INNER JOIN permisos p ON p.codigo IN (
                 'configuracion.empresas.eliminar',
                 'configuracion.sucursales.eliminar',
                 'configuracion.almacenes.eliminar'
             )
             WHERE c.es_sistema = 1
               AND c.deleted_at IS NULL"
        );

        // Propagar en vivo a sesiones activas de administradores
        if ($this->hasTable('usuarios') && $this->table('usuarios')->hasColumn('permisos_version')) {
            $this->execute(
                'UPDATE usuarios u
                 INNER JOIN usuario_cargos uc ON uc.usuario_id = u.id
                 INNER JOIN cargos c ON c.id = uc.cargo_id
                 SET u.permisos_version = u.permisos_version + 1
                 WHERE c.es_sistema = 1
                   AND u.deleted_at IS NULL'
            );
        }
    }

    public function down(): void
    {
        $this->execute(
            "DELETE cp FROM cargo_permisos cp
             INNER JOIN permisos p ON p.id = cp.permiso_id
             WHERE p.codigo IN (
                 'configuracion.empresas.eliminar',
                 'configuracion.sucursales.eliminar',
                 'configuracion.almacenes.eliminar'
             )"
        );

        $this->execute(
            "DELETE FROM permisos
             WHERE codigo IN (
                 'configuracion.empresas.eliminar',
                 'configuracion.sucursales.eliminar',
                 'configuracion.almacenes.eliminar'
             )"
        );
    }
}
