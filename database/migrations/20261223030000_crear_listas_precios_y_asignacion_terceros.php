<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CrearListasPreciosYAsignacionTerceros extends AbstractMigration
{
    public function up(): void
    {
        // 1. Maestro de Listas de Precios (Tarifas grupales estilo SAP/Odoo)
        if (!$this->hasTable('listas_precios')) {
            $listas = $this->table('listas_precios', [
                'engine'    => 'InnoDB',
                'collation' => 'utf8mb4_unicode_ci',
            ]);

            $listas
                ->addColumn('empresa_id', 'integer', ['signed' => false, 'null' => false])
                ->addColumn('codigo', 'string', ['limit' => 30, 'null' => false])
                ->addColumn('nombre', 'string', ['limit' => 120, 'null' => false])
                ->addColumn('descripcion', 'string', ['limit' => 255, 'null' => true])
                ->addColumn('estado', 'enum', [
                    'values'  => ['ACTIVO', 'INACTIVO'],
                    'default' => 'ACTIVO',
                    'null'    => false,
                ])
                ->addColumn('created_by', 'integer', ['signed' => false, 'null' => true])
                ->addColumn('updated_by', 'integer', ['signed' => false, 'null' => true])
                ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP', 'null' => false])
                ->addColumn('updated_at', 'timestamp', ['null' => true, 'update' => 'CURRENT_TIMESTAMP'])
                ->addColumn('deleted_at', 'timestamp', ['null' => true])
                ->addIndex(['empresa_id', 'codigo'], ['unique' => true, 'name' => 'uq_lp_empresa_codigo'])
                ->addIndex(['empresa_id', 'estado', 'deleted_at'], ['name' => 'idx_lp_emp_est_del'])
                ->addForeignKey('empresa_id', 'empresas', 'id', [
                    'delete'     => 'RESTRICT',
                    'update'     => 'CASCADE',
                    'constraint' => 'fk_lp_empresa_id',
                ])
                ->create();
        }

        // 2. Detalle de Ítems por Lista de Precios
        if (!$this->hasTable('lista_precio_items')) {
            $det = $this->table('lista_precio_items', [
                'engine'    => 'InnoDB',
                'collation' => 'utf8mb4_unicode_ci',
            ]);

            $det
                ->addColumn('empresa_id', 'integer', ['signed' => false, 'null' => false])
                ->addColumn('lista_precio_id', 'integer', ['signed' => false, 'null' => false])
                ->addColumn('item_id', 'integer', ['signed' => false, 'null' => false])
                ->addColumn('precio_unitario', 'decimal', ['precision' => 12, 'scale' => 4, 'null' => false])
                ->addColumn('created_by', 'integer', ['signed' => false, 'null' => true])
                ->addColumn('updated_by', 'integer', ['signed' => false, 'null' => true])
                ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP', 'null' => false])
                ->addColumn('updated_at', 'timestamp', ['null' => true, 'update' => 'CURRENT_TIMESTAMP'])
                ->addIndex(['empresa_id', 'lista_precio_id', 'item_id'], [
                    'unique' => true,
                    'name'   => 'uq_lpi_emp_lista_item',
                ])
                ->addIndex(['lista_precio_id'], ['name' => 'idx_lpi_lista_id'])
                ->addIndex(['item_id'], ['name' => 'idx_lpi_item_id'])
                ->addForeignKey('empresa_id', 'empresas', 'id', [
                    'delete'     => 'RESTRICT',
                    'update'     => 'CASCADE',
                    'constraint' => 'fk_lpi_empresa_id',
                ])
                ->addForeignKey('lista_precio_id', 'listas_precios', 'id', [
                    'delete'     => 'CASCADE',
                    'update'     => 'CASCADE',
                    'constraint' => 'fk_lpi_lista_id',
                ])
                ->addForeignKey('item_id', 'items', 'id', [
                    'delete'     => 'RESTRICT',
                    'update'     => 'CASCADE',
                    'constraint' => 'fk_lpi_item_id',
                ])
                ->create();
        }

        // 3. Asignación de Lista de Precios en Terceros
        if ($this->hasTable('terceros')) {
            $terceros = $this->table('terceros');
            if (!$terceros->hasColumn('lista_precio_id')) {
                $terceros
                    ->addColumn('lista_precio_id', 'integer', [
                        'signed' => false,
                        'null'   => true,
                        'after'  => 'sucursal_id',
                    ])
                    ->addIndex(['lista_precio_id'], ['name' => 'idx_terceros_lista_precio_id'])
                    ->addForeignKey('lista_precio_id', 'listas_precios', 'id', [
                        'delete'     => 'SET_NULL',
                        'update'     => 'CASCADE',
                        'constraint' => 'fk_terceros_lista_precio_id',
                    ])
                    ->update();
            }
        }

        // 4. Permisos RBAC para Listas de Precios en Ventas
        if ($this->hasTable('permisos')) {
            $this->execute(
                "INSERT IGNORE INTO permisos (
                    modulo, modulo_nombre, recurso, recurso_nombre, accion, accion_nombre, codigo, descripcion, orden
                ) VALUES
                    ('VENTAS', 'Ventas', 'listas_precios', 'Listas de Precios', 'ver', 'Ver listas de precios', 'ventas.listas_precios.ver', 'Visualizar tarifas y listas de precios de venta', 181),
                    ('VENTAS', 'Ventas', 'listas_precios', 'Listas de Precios', 'crear', 'Crear lista de precios', 'ventas.listas_precios.crear', 'Crear nuevas listas de precios para clientes y distribuidores', 182),
                    ('VENTAS', 'Ventas', 'listas_precios', 'Listas de Precios', 'editar', 'Editar lista de precios', 'ventas.listas_precios.editar', 'Modificar listas de precios y asignar tarifas a ítems', 183),
                    ('VENTAS', 'Ventas', 'listas_precios', 'Listas de Precios', 'eliminar', 'Eliminar lista de precios', 'ventas.listas_precios.eliminar', 'Eliminar lógicamente listas de precios sin clientes asignados', 184)"
            );

            if ($this->hasTable('cargo_permisos') && $this->hasTable('cargos')) {
                $this->execute(
                    "INSERT IGNORE INTO cargo_permisos (cargo_id, permiso_id, created_by)
                     SELECT c.id, p.id, 1
                     FROM cargos c
                     INNER JOIN permisos p ON p.codigo IN (
                         'ventas.listas_precios.ver',
                         'ventas.listas_precios.crear',
                         'ventas.listas_precios.editar',
                         'ventas.listas_precios.eliminar'
                     )
                     WHERE c.es_sistema = 1 AND c.deleted_at IS NULL"
                );
            }

            if ($this->hasTable('usuarios')) {
                $this->execute('UPDATE usuarios SET permisos_version = permisos_version + 1 WHERE deleted_at IS NULL');
            }
        }
    }

    public function down(): void
    {
        if ($this->hasTable('cargo_permisos') && $this->hasTable('permisos')) {
            $this->execute(
                "DELETE cp FROM cargo_permisos cp
                 INNER JOIN permisos p ON p.id = cp.permiso_id
                 WHERE p.codigo LIKE 'ventas.listas_precios.%'"
            );
            $this->execute("DELETE FROM permisos WHERE codigo LIKE 'ventas.listas_precios.%'");
        }

        if ($this->hasTable('terceros')) {
            $terceros = $this->table('terceros');
            if ($terceros->hasForeignKey('lista_precio_id')) {
                $terceros->dropForeignKey('lista_precio_id');
            }
            if ($terceros->hasIndex('idx_terceros_lista_precio_id')) {
                $terceros->removeIndexByName('idx_terceros_lista_precio_id');
            }
            if ($terceros->hasColumn('lista_precio_id')) {
                $terceros->removeColumn('lista_precio_id');
            }
            $terceros->update();
        }

        if ($this->hasTable('lista_precio_items')) {
            $this->table('lista_precio_items')->drop()->save();
        }
        if ($this->hasTable('listas_precios')) {
            $this->table('listas_precios')->drop()->save();
        }
    }
}
