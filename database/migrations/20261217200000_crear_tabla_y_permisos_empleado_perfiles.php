<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CrearTablaYPermisosEmpleadoPerfiles extends AbstractMigration
{
    public function up(): void
    {
        if (!$this->hasTable('empleado_perfiles')) {
            $tabla = $this->table('empleado_perfiles', [
                'engine'    => 'InnoDB',
                'collation' => 'utf8mb4_unicode_ci',
            ]);

            $tabla
                ->addColumn('empresa_id', 'integer', ['signed' => false, 'null' => false])
                ->addColumn('tercero_id', 'integer', ['signed' => false, 'null' => false])
                ->addColumn('fecha_nacimiento', 'date', ['null' => true])
                ->addColumn('mostrar_cumpleanos', 'boolean', ['default' => true, 'null' => false])
                ->addColumn('emergencia_contacto_nombre', 'string', ['limit' => 120, 'null' => true])
                ->addColumn('emergencia_parentesco', 'string', ['limit' => 50, 'null' => true])
                ->addColumn('emergencia_telefono', 'string', ['limit' => 25, 'null' => true])
                ->addColumn('emergencia_telefono_alt', 'string', ['limit' => 25, 'null' => true])
                ->addColumn('grupo_sanguineo', 'enum', [
                    'values' => ['O+', 'O-', 'A+', 'A-', 'B+', 'B-', 'AB+', 'AB-'],
                    'null'   => true,
                ])
                ->addColumn('alergias_o_condiciones', 'string', ['limit' => 255, 'null' => true])
                ->addColumn('area_trabajo', 'string', ['limit' => 80, 'null' => true])
                ->addColumn('puesto_interno', 'string', ['limit' => 80, 'null' => true])
                ->addColumn('fecha_ingreso', 'date', ['null' => true])
                ->addColumn('created_by', 'integer', ['signed' => false, 'null' => true])
                ->addColumn('updated_by', 'integer', ['signed' => false, 'null' => true])
                ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP', 'null' => false])
                ->addColumn('updated_at', 'timestamp', ['null' => true, 'update' => 'CURRENT_TIMESTAMP'])
                ->addColumn('deleted_at', 'timestamp', ['null' => true])
                ->addIndex(['tercero_id'], ['unique' => true, 'name' => 'uq_empleado_perfiles_tercero'])
                ->addIndex(['empresa_id', 'deleted_at', 'mostrar_cumpleanos'], ['name' => 'idx_empleado_perfiles_empresa_cumple'])
                ->addIndex(['deleted_at'], ['name' => 'idx_empleado_perfiles_deleted_at'])
                ->addForeignKey('empresa_id', 'empresas', 'id', [
                    'delete'     => 'RESTRICT',
                    'update'     => 'CASCADE',
                    'constraint' => 'fk_empleado_perfiles_empresa_id',
                ])
                ->addForeignKey('tercero_id', 'terceros', 'id', [
                    'delete'     => 'RESTRICT',
                    'update'     => 'CASCADE',
                    'constraint' => 'fk_empleado_perfiles_tercero_id',
                ])
                ->create();
        }

        // Permisos RBAC dedicados para Ficha de Empleado y Cumpleaños del Personal
        if ($this->hasTable('permisos')) {
            $this->execute(
                "INSERT INTO permisos (
                    modulo, modulo_nombre, recurso, recurso_nombre, accion, accion_nombre, codigo, descripcion, orden
                ) VALUES
                    ('DIRECTORIO', 'Directorio', 'ficha_empleado', 'Ficha de Empleado', 'ver', 'Ver ficha sensible', 'directorio.ficha_empleado.ver', 'Visualizar fecha de nacimiento completa, contacto de emergencia, grupo sanguíneo y datos internos del personal', 185),
                    ('DIRECTORIO', 'Directorio', 'ficha_empleado', 'Ficha de Empleado', 'editar', 'Editar ficha', 'directorio.ficha_empleado.editar', 'Registrar o actualizar la ficha de identificación, contacto de emergencia y datos internos de empleados', 186),
                    ('DIRECTORIO', 'Directorio', 'cumpleanos', 'Cumpleaños del Personal', 'ver', 'Ver cumpleaños del mes', 'directorio.cumpleanos.ver', 'Visualizar el bloque de cumpleaños del mes (solo día y mes) en el Dashboard', 187)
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
        }

        // Asignar por defecto exclusivamente a cargos de sistema (ADMIN)
        if ($this->hasTable('cargo_permisos') && $this->hasTable('cargos')) {
            $this->execute(
                "INSERT IGNORE INTO cargo_permisos (cargo_id, permiso_id, created_by)
                 SELECT c.id, p.id, 1
                 FROM cargos c
                 INNER JOIN permisos p ON p.codigo IN (
                     'directorio.ficha_empleado.ver',
                     'directorio.ficha_empleado.editar',
                     'directorio.cumpleanos.ver'
                 )
                 WHERE c.es_sistema = 1
                   AND c.deleted_at IS NULL"
            );
        }

        // Propagar permisos en vivo a sesiones activas de administradores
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
        if ($this->hasTable('cargo_permisos') && $this->hasTable('permisos')) {
            $this->execute(
                "DELETE cp FROM cargo_permisos cp
                 INNER JOIN permisos p ON p.id = cp.permiso_id
                 WHERE p.codigo IN (
                     'directorio.ficha_empleado.ver',
                     'directorio.ficha_empleado.editar',
                     'directorio.cumpleanos.ver'
                 )"
            );

            $this->execute(
                "DELETE FROM permisos
                 WHERE codigo IN (
                     'directorio.ficha_empleado.ver',
                     'directorio.ficha_empleado.editar',
                     'directorio.cumpleanos.ver'
                 )"
            );
        }

        if ($this->hasTable('empleado_perfiles')) {
            $this->table('empleado_perfiles')->drop()->save();
        }
    }
}
