<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CrearTablasEstructuraOrganizacional extends AbstractMigration
{
    public function change(): void
    {
        // 1. Tabla maestra de empresas (soporte multi-empresa desde Etapa 1)
        $empresas = $this->table('empresas', [
            'engine'    => 'InnoDB',
            'collation' => 'utf8mb4_unicode_ci',
        ]);

        $empresas
            ->addColumn('ruc', 'string', ['limit' => 11, 'null' => false])
            ->addColumn('razon_social', 'string', ['limit' => 150, 'null' => false])
            ->addColumn('nombre_comercial', 'string', ['limit' => 120, 'null' => false])
            ->addColumn('direccion_fiscal', 'string', ['limit' => 255, 'null' => true])
            ->addColumn('telefono', 'string', ['limit' => 25, 'null' => true])
            ->addColumn('correo', 'string', ['limit' => 120, 'null' => true])
            ->addColumn('moneda_base', 'string', ['limit' => 3, 'default' => 'PEN', 'null' => false])
            ->addColumn('es_principal', 'boolean', ['default' => false, 'null' => false])
            ->addColumn('estado', 'enum', ['values' => ['ACTIVO', 'INACTIVO'], 'default' => 'ACTIVO', 'null' => false])
            ->addColumn('created_by', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('updated_by', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP', 'null' => false])
            ->addColumn('updated_at', 'timestamp', ['null' => true, 'update' => 'CURRENT_TIMESTAMP'])
            ->addColumn('deleted_at', 'timestamp', ['null' => true])
            ->addIndex(['ruc'], ['unique' => true, 'name' => 'uq_empresas_ruc'])
            ->addIndex(['estado'], ['name' => 'idx_empresas_estado'])
            ->addIndex(['deleted_at'], ['name' => 'idx_empresas_deleted_at'])
            ->create();

        // 2. Tabla de sucursales / plantas embotelladoras por empresa
        $sucursales = $this->table('sucursales', [
            'engine'    => 'InnoDB',
            'collation' => 'utf8mb4_unicode_ci',
        ]);

        $sucursales
            ->addColumn('empresa_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('codigo', 'string', ['limit' => 30, 'null' => false])
            ->addColumn('nombre', 'string', ['limit' => 120, 'null' => false])
            ->addColumn('tipo', 'enum', [
                'values'  => ['PLANTA', 'CENTRO_DISTRIBUCION', 'PUNTO_VENTA', 'SEDE_ADMINISTRATIVA'],
                'default' => 'PLANTA',
                'null'    => false,
            ])
            ->addColumn('direccion', 'string', ['limit' => 255, 'null' => true])
            ->addColumn('telefono', 'string', ['limit' => 25, 'null' => true])
            ->addColumn('es_principal', 'boolean', ['default' => false, 'null' => false])
            ->addColumn('estado', 'enum', ['values' => ['ACTIVO', 'INACTIVO'], 'default' => 'ACTIVO', 'null' => false])
            ->addColumn('created_by', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('updated_by', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP', 'null' => false])
            ->addColumn('updated_at', 'timestamp', ['null' => true, 'update' => 'CURRENT_TIMESTAMP'])
            ->addColumn('deleted_at', 'timestamp', ['null' => true])
            ->addIndex(['empresa_id', 'codigo'], ['unique' => true, 'name' => 'uq_sucursales_empresa_codigo'])
            ->addIndex(['empresa_id'], ['name' => 'idx_sucursales_empresa_id'])
            ->addIndex(['estado'], ['name' => 'idx_sucursales_estado'])
            ->addIndex(['deleted_at'], ['name' => 'idx_sucursales_deleted_at'])
            ->addForeignKey('empresa_id', 'empresas', 'id', [
                'delete'     => 'RESTRICT',
                'update'     => 'CASCADE',
                'constraint' => 'fk_sucursales_empresa_id',
            ])
            ->create();

        // 3. Tabla de almacenes físicos clasificados por tipo industrial
        $almacenes = $this->table('almacenes', [
            'engine'    => 'InnoDB',
            'collation' => 'utf8mb4_unicode_ci',
        ]);

        $almacenes
            ->addColumn('empresa_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('sucursal_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('codigo', 'string', ['limit' => 30, 'null' => false])
            ->addColumn('nombre', 'string', ['limit' => 120, 'null' => false])
            ->addColumn('tipo_industrial', 'enum', [
                'values'  => [
                    'MATERIA_PRIMA',
                    'SEMIELABORADO',
                    'PRODUCTO_TERMINADO',
                    'ENVASE_RETORNABLE',
                    'INSUMOS_GENERALES',
                    'MERMA_CUARENTENA',
                ],
                'default' => 'PRODUCTO_TERMINADO',
                'null'    => false,
            ])
            ->addColumn('responsable', 'string', ['limit' => 100, 'null' => true])
            ->addColumn('ubicacion', 'string', ['limit' => 180, 'null' => true])
            ->addColumn('permite_despacho', 'boolean', ['default' => false, 'null' => false])
            ->addColumn('estado', 'enum', ['values' => ['ACTIVO', 'INACTIVO'], 'default' => 'ACTIVO', 'null' => false])
            ->addColumn('created_by', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('updated_by', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP', 'null' => false])
            ->addColumn('updated_at', 'timestamp', ['null' => true, 'update' => 'CURRENT_TIMESTAMP'])
            ->addColumn('deleted_at', 'timestamp', ['null' => true])
            ->addIndex(['empresa_id', 'codigo'], ['unique' => true, 'name' => 'uq_almacenes_empresa_codigo'])
            ->addIndex(['empresa_id'], ['name' => 'idx_almacenes_empresa_id'])
            ->addIndex(['sucursal_id'], ['name' => 'idx_almacenes_sucursal_id'])
            ->addIndex(['tipo_industrial'], ['name' => 'idx_almacenes_tipo_industrial'])
            ->addIndex(['estado'], ['name' => 'idx_almacenes_estado'])
            ->addIndex(['deleted_at'], ['name' => 'idx_almacenes_deleted_at'])
            ->addForeignKey('empresa_id', 'empresas', 'id', [
                'delete'     => 'RESTRICT',
                'update'     => 'CASCADE',
                'constraint' => 'fk_almacenes_empresa_id',
            ])
            ->addForeignKey('sucursal_id', 'sucursales', 'id', [
                'delete'     => 'RESTRICT',
                'update'     => 'CASCADE',
                'constraint' => 'fk_almacenes_sucursal_id',
            ])
            ->create();

        // 4. Alcance operativo de almacenes por usuario (RBAC físico)
        $usuarios = $this->table('usuarios');
        $usuarios
            ->addColumn('acceso_todos_almacenes', 'boolean', [
                'default' => true,
                'null'    => false,
                'after'   => 'estado',
            ])
            ->update();

        $usuarioAlmacenes = $this->table('usuario_almacenes', [
            'engine'    => 'InnoDB',
            'collation' => 'utf8mb4_unicode_ci',
        ]);

        $usuarioAlmacenes
            ->addColumn('usuario_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('almacen_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('created_by', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP', 'null' => false])
            ->addIndex(['usuario_id', 'almacen_id'], ['unique' => true, 'name' => 'uq_usuario_almacenes_pair'])
            ->addIndex(['almacen_id'], ['name' => 'idx_usuario_almacenes_almacen_id'])
            ->addForeignKey('usuario_id', 'usuarios', 'id', [
                'delete'     => 'CASCADE',
                'update'     => 'CASCADE',
                'constraint' => 'fk_usuario_almacenes_usuario_id',
            ])
            ->addForeignKey('almacen_id', 'almacenes', 'id', [
                'delete'     => 'CASCADE',
                'update'     => 'CASCADE',
                'constraint' => 'fk_usuario_almacenes_almacen_id',
            ])
            ->create();
    }
}
