<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CrearTablasYPermisosTerceros extends AbstractMigration
{
    public function up(): void
    {
        // 1. Ficha base única de terceros (personas naturales y jurídicas)
        $terceros = $this->table('terceros', [
            'engine'    => 'InnoDB',
            'collation' => 'utf8mb4_unicode_ci',
        ]);

        $terceros
            ->addColumn('empresa_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('sucursal_id', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('tipo_persona', 'enum', [
                'values'  => ['NATURAL', 'JURIDICA'],
                'default' => 'NATURAL',
                'null'    => false,
            ])
            ->addColumn('tipo_documento', 'enum', [
                'values'  => ['DNI', 'RUC', 'CE', 'PASAPORTE'],
                'default' => 'DNI',
                'null'    => false,
            ])
            ->addColumn('codigo_doc_sunat', 'string', ['limit' => 2, 'default' => '1', 'null' => false])
            ->addColumn('numero_documento', 'string', ['limit' => 20, 'null' => false])
            ->addColumn('nombres', 'string', ['limit' => 100, 'null' => true])
            ->addColumn('apellido_paterno', 'string', ['limit' => 80, 'null' => true])
            ->addColumn('apellido_materno', 'string', ['limit' => 80, 'null' => true])
            ->addColumn('razon_social', 'string', ['limit' => 180, 'null' => true])
            ->addColumn('nombre_comercial', 'string', ['limit' => 150, 'null' => true])
            ->addColumn('nombre_completo', 'string', ['limit' => 220, 'null' => false])
            ->addColumn('direccion', 'string', ['limit' => 255, 'null' => true])
            ->addColumn('ubigeo', 'char', ['limit' => 6, 'null' => true])
            ->addColumn('departamento', 'string', ['limit' => 80, 'null' => true])
            ->addColumn('provincia', 'string', ['limit' => 80, 'null' => true])
            ->addColumn('distrito', 'string', ['limit' => 80, 'null' => true])
            ->addColumn('telefono', 'string', ['limit' => 25, 'null' => true])
            ->addColumn('correo', 'string', ['limit' => 120, 'null' => true])
            ->addColumn('observaciones', 'text', ['null' => true])
            ->addColumn('origen_datos', 'enum', [
                'values'  => ['MANUAL', 'API_DNI', 'API_RUC', 'API_EDITADO'],
                'default' => 'MANUAL',
                'null'    => false,
            ])
            ->addColumn('estado_sunat', 'string', ['limit' => 40, 'null' => true])
            ->addColumn('condicion_sunat', 'string', ['limit' => 40, 'null' => true])
            ->addColumn('ultima_consulta_doc_at', 'datetime', ['null' => true])
            ->addColumn('estado', 'enum', ['values' => ['ACTIVO', 'INACTIVO'], 'default' => 'ACTIVO', 'null' => false])
            ->addColumn('created_by', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('updated_by', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP', 'null' => false])
            ->addColumn('updated_at', 'timestamp', ['null' => true, 'update' => 'CURRENT_TIMESTAMP'])
            ->addColumn('deleted_at', 'timestamp', ['null' => true])
            ->addIndex(['empresa_id', 'tipo_documento', 'numero_documento'], [
                'unique' => true,
                'name'   => 'uq_terceros_empresa_doc',
            ])
            ->addIndex(['empresa_id', 'estado', 'deleted_at'], ['name' => 'idx_terceros_empresa_estado_del'])
            ->addIndex(['empresa_id', 'nombre_completo'], ['name' => 'idx_terceros_empresa_nombre'])
            ->addIndex(['empresa_id', 'tipo_persona'], ['name' => 'idx_terceros_empresa_tipo_persona'])
            ->addIndex(['sucursal_id'], ['name' => 'idx_terceros_sucursal_id'])
            ->addIndex(['deleted_at'], ['name' => 'idx_terceros_deleted_at'])
            ->addForeignKey('empresa_id', 'empresas', 'id', [
                'delete'     => 'RESTRICT',
                'update'     => 'CASCADE',
                'constraint' => 'fk_terceros_empresa_id',
            ])
            ->addForeignKey('sucursal_id', 'sucursales', 'id', [
                'delete'     => 'SET_NULL',
                'update'     => 'CASCADE',
                'constraint' => 'fk_terceros_sucursal_id',
            ])
            ->create();

        // 2. Roles múltiples no excluyentes por tercero (con estado e historial propio)
        $terceroRoles = $this->table('tercero_roles', [
            'engine'    => 'InnoDB',
            'collation' => 'utf8mb4_unicode_ci',
        ]);

        $terceroRoles
            ->addColumn('empresa_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('tercero_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('rol', 'enum', [
                'values' => ['CLIENTE', 'EMPLEADO', 'PROVEEDOR', 'DISTRIBUIDOR'],
                'null'   => false,
            ])
            ->addColumn('estado', 'enum', ['values' => ['ACTIVO', 'INACTIVO'], 'default' => 'ACTIVO', 'null' => false])
            ->addColumn('desactivado_at', 'timestamp', ['null' => true])
            ->addColumn('created_by', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('updated_by', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP', 'null' => false])
            ->addColumn('updated_at', 'timestamp', ['null' => true, 'update' => 'CURRENT_TIMESTAMP'])
            ->addIndex(['tercero_id', 'rol'], ['unique' => true, 'name' => 'uq_tercero_roles_pair'])
            ->addIndex(['empresa_id', 'rol', 'estado'], ['name' => 'idx_tercero_roles_empresa_rol_estado'])
            ->addIndex(['tercero_id', 'estado'], ['name' => 'idx_tercero_roles_tercero_estado'])
            ->addForeignKey('empresa_id', 'empresas', 'id', [
                'delete'     => 'RESTRICT',
                'update'     => 'CASCADE',
                'constraint' => 'fk_tercero_roles_empresa_id',
            ])
            ->addForeignKey('tercero_id', 'terceros', 'id', [
                'delete'     => 'RESTRICT',
                'update'     => 'CASCADE',
                'constraint' => 'fk_tercero_roles_tercero_id',
            ])
            ->create();

        // 3. Caché local de consultas externas DNI / RUC (optimiza cuota de API)
        $docCache = $this->table('documento_consultas_cache', [
            'engine'    => 'InnoDB',
            'collation' => 'utf8mb4_unicode_ci',
        ]);

        $docCache
            ->addColumn('tipo_documento', 'enum', ['values' => ['DNI', 'RUC'], 'null' => false])
            ->addColumn('numero_documento', 'string', ['limit' => 11, 'null' => false])
            ->addColumn('proveedor', 'string', ['limit' => 40, 'null' => false])
            ->addColumn('payload_json', 'text', ['null' => false])
            ->addColumn('consultado_at', 'datetime', ['null' => false])
            ->addColumn('expira_at', 'datetime', ['null' => false])
            ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP', 'null' => false])
            ->addColumn('updated_at', 'timestamp', ['null' => true, 'update' => 'CURRENT_TIMESTAMP'])
            ->addIndex(['tipo_documento', 'numero_documento'], ['unique' => true, 'name' => 'uq_doc_cache_tipo_numero'])
            ->addIndex(['expira_at'], ['name' => 'idx_doc_cache_expira_at'])
            ->create();

        // 4. Permisos RBAC del módulo Directorio -> Terceros
        if ($this->hasTable('permisos')) {
            $this->execute(
                "INSERT INTO permisos (
                    modulo, modulo_nombre, recurso, recurso_nombre, accion, accion_nombre, codigo, descripcion, orden
                ) VALUES
                    ('DIRECTORIO', 'Directorio', 'terceros', 'Terceros', 'ver', 'Ver módulo', 'directorio.terceros.ver', 'Visualizar directorio unificado de clientes, proveedores, distribuidores y empleados', 180),
                    ('DIRECTORIO', 'Directorio', 'terceros', 'Terceros', 'crear', 'Crear', 'directorio.terceros.crear', 'Registrar nuevos terceros con roles múltiples y consultar padrón DNI/RUC', 181),
                    ('DIRECTORIO', 'Directorio', 'terceros', 'Terceros', 'editar', 'Editar', 'directorio.terceros.editar', 'Editar ficha de terceros y activar o desactivar sus roles', 182),
                    ('DIRECTORIO', 'Directorio', 'terceros', 'Terceros', 'estado', 'Activar / Desactivar', 'directorio.terceros.estado', 'Habilitar o inhabilitar registros del directorio de terceros', 183),
                    ('DIRECTORIO', 'Directorio', 'terceros', 'Terceros', 'eliminar', 'Eliminar', 'directorio.terceros.eliminar', 'Eliminar lógicamente terceros sin historial ni referencias operativas', 184)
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

        // Asignar los permisos al cargo principal de sistema (ADMIN)
        if ($this->hasTable('cargo_permisos') && $this->hasTable('cargos')) {
            $this->execute(
                "INSERT IGNORE INTO cargo_permisos (cargo_id, permiso_id, created_by)
                 SELECT c.id, p.id, 1
                 FROM cargos c
                 INNER JOIN permisos p ON p.codigo IN (
                     'directorio.terceros.ver',
                     'directorio.terceros.crear',
                     'directorio.terceros.editar',
                     'directorio.terceros.estado',
                     'directorio.terceros.eliminar'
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
                     'directorio.terceros.ver',
                     'directorio.terceros.crear',
                     'directorio.terceros.editar',
                     'directorio.terceros.estado',
                     'directorio.terceros.eliminar'
                 )"
            );

            $this->execute(
                "DELETE FROM permisos
                 WHERE codigo IN (
                     'directorio.terceros.ver',
                     'directorio.terceros.crear',
                     'directorio.terceros.editar',
                     'directorio.terceros.estado',
                     'directorio.terceros.eliminar'
                 )"
            );
        }

        if ($this->hasTable('documento_consultas_cache')) {
            $this->table('documento_consultas_cache')->drop()->save();
        }

        if ($this->hasTable('tercero_roles')) {
            $this->table('tercero_roles')->drop()->save();
        }

        if ($this->hasTable('terceros')) {
            $this->table('terceros')->drop()->save();
        }
    }
}
