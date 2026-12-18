<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CrearTablasMaestrosAlmacen extends AbstractMigration
{
    public function up(): void
    {
        // 1. Catálogo de Unidades de Medida (con código SUNAT)
        $unidades = $this->table('unidades_medida', [
            'engine'    => 'InnoDB',
            'collation' => 'utf8mb4_unicode_ci',
        ]);

        $unidades
            ->addColumn('empresa_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('codigo', 'string', ['limit' => 20, 'null' => false])
            ->addColumn('codigo_sunat', 'string', ['limit' => 10, 'default' => 'NIU', 'null' => false])
            ->addColumn('nombre', 'string', ['limit' => 80, 'null' => false])
            ->addColumn('abreviatura', 'string', ['limit' => 15, 'null' => false])
            ->addColumn('permite_decimales', 'boolean', ['default' => false, 'null' => false])
            ->addColumn('es_sistema', 'boolean', ['default' => false, 'null' => false])
            ->addColumn('estado', 'enum', ['values' => ['ACTIVO', 'INACTIVO'], 'default' => 'ACTIVO', 'null' => false])
            ->addColumn('created_by', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('updated_by', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP', 'null' => false])
            ->addColumn('updated_at', 'timestamp', ['null' => true, 'update' => 'CURRENT_TIMESTAMP'])
            ->addColumn('deleted_at', 'timestamp', ['null' => true])
            ->addIndex(['empresa_id', 'codigo'], ['unique' => true, 'name' => 'uq_unidades_empresa_codigo'])
            ->addIndex(['empresa_id', 'estado', 'deleted_at'], ['name' => 'idx_unidades_empresa_estado_del'])
            ->addIndex(['codigo_sunat'], ['name' => 'idx_unidades_codigo_sunat'])
            ->addIndex(['deleted_at'], ['name' => 'idx_unidades_deleted_at'])
            ->addForeignKey('empresa_id', 'empresas', 'id', [
                'delete'     => 'RESTRICT',
                'update'     => 'CASCADE',
                'constraint' => 'fk_unidades_empresa_id',
            ])
            ->create();

        // 2. Categorías / Familias de Ítems
        $categorias = $this->table('item_categorias', [
            'engine'    => 'InnoDB',
            'collation' => 'utf8mb4_unicode_ci',
        ]);

        $categorias
            ->addColumn('empresa_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('codigo', 'string', ['limit' => 30, 'null' => false])
            ->addColumn('nombre', 'string', ['limit' => 100, 'null' => false])
            ->addColumn('descripcion', 'string', ['limit' => 255, 'null' => true])
            ->addColumn('estado', 'enum', ['values' => ['ACTIVO', 'INACTIVO'], 'default' => 'ACTIVO', 'null' => false])
            ->addColumn('created_by', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('updated_by', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP', 'null' => false])
            ->addColumn('updated_at', 'timestamp', ['null' => true, 'update' => 'CURRENT_TIMESTAMP'])
            ->addColumn('deleted_at', 'timestamp', ['null' => true])
            ->addIndex(['empresa_id', 'codigo'], ['unique' => true, 'name' => 'uq_item_categorias_empresa_codigo'])
            ->addIndex(['empresa_id', 'estado', 'deleted_at'], ['name' => 'idx_item_categorias_empresa_estado_del'])
            ->addIndex(['deleted_at'], ['name' => 'idx_item_categorias_deleted_at'])
            ->addForeignKey('empresa_id', 'empresas', 'id', [
                'delete'     => 'RESTRICT',
                'update'     => 'CASCADE',
                'constraint' => 'fk_item_categorias_empresa_id',
            ])
            ->create();

        // 3. Catálogo Maestro de Ítems Industriales
        $items = $this->table('items', [
            'engine'    => 'InnoDB',
            'collation' => 'utf8mb4_unicode_ci',
        ]);

        $items
            ->addColumn('empresa_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('categoria_id', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('sku', 'string', ['limit' => 40, 'null' => false])
            ->addColumn('codigo_barras', 'string', ['limit' => 60, 'null' => true])
            ->addColumn('nombre', 'string', ['limit' => 160, 'null' => false])
            ->addColumn('descripcion', 'text', ['null' => true])
            ->addColumn('tipo_item', 'enum', [
                'values'  => [
                    'MATERIA_PRIMA',
                    'SEMIELABORADO',
                    'PRODUCTO_TERMINADO',
                    'ENVASE_RETORNABLE',
                    'MERCADERIA',
                    'SERVICIO',
                ],
                'default' => 'PRODUCTO_TERMINADO',
                'null'    => false,
            ])
            ->addColumn('unidad_base_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('controla_stock', 'boolean', ['default' => true, 'null' => false])
            ->addColumn('controla_lote', 'boolean', ['default' => false, 'null' => false])
            ->addColumn('es_envase_retornable', 'boolean', ['default' => false, 'null' => false])
            ->addColumn('es_producido', 'boolean', ['default' => false, 'null' => false])
            ->addColumn('es_comprable', 'boolean', ['default' => true, 'null' => false])
            ->addColumn('es_vendible', 'boolean', ['default' => false, 'null' => false])
            ->addColumn('stock_minimo', 'decimal', ['precision' => 12, 'scale' => 4, 'default' => 0, 'null' => false])
            ->addColumn('stock_maximo', 'decimal', ['precision' => 12, 'scale' => 4, 'null' => true])
            ->addColumn('costo_referencial', 'decimal', ['precision' => 12, 'scale' => 4, 'default' => 0, 'null' => false])
            ->addColumn('precio_referencial', 'decimal', ['precision' => 12, 'scale' => 2, 'default' => 0, 'null' => false])
            ->addColumn('estado', 'enum', ['values' => ['ACTIVO', 'INACTIVO'], 'default' => 'ACTIVO', 'null' => false])
            ->addColumn('created_by', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('updated_by', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP', 'null' => false])
            ->addColumn('updated_at', 'timestamp', ['null' => true, 'update' => 'CURRENT_TIMESTAMP'])
            ->addColumn('deleted_at', 'timestamp', ['null' => true])
            ->addIndex(['empresa_id', 'sku'], ['unique' => true, 'name' => 'uq_items_empresa_sku'])
            ->addIndex(['empresa_id', 'estado', 'deleted_at'], ['name' => 'idx_items_empresa_estado_del'])
            ->addIndex(['empresa_id', 'tipo_item'], ['name' => 'idx_items_empresa_tipo'])
            ->addIndex(['empresa_id', 'es_envase_retornable'], ['name' => 'idx_items_empresa_envase'])
            ->addIndex(['categoria_id'], ['name' => 'idx_items_categoria_id'])
            ->addIndex(['unidad_base_id'], ['name' => 'idx_items_unidad_base_id'])
            ->addIndex(['deleted_at'], ['name' => 'idx_items_deleted_at'])
            ->addForeignKey('empresa_id', 'empresas', 'id', [
                'delete'     => 'RESTRICT',
                'update'     => 'CASCADE',
                'constraint' => 'fk_items_empresa_id',
            ])
            ->addForeignKey('categoria_id', 'item_categorias', 'id', [
                'delete'     => 'SET_NULL',
                'update'     => 'CASCADE',
                'constraint' => 'fk_items_categoria_id',
            ])
            ->addForeignKey('unidad_base_id', 'unidades_medida', 'id', [
                'delete'     => 'RESTRICT',
                'update'     => 'CASCADE',
                'constraint' => 'fk_items_unidad_base_id',
            ])
            ->create();

        // 4. Conversiones de Unidades por Ítem (ej. 1 PAQUETE = 12.0000 UND)
        $itemUnidades = $this->table('item_unidades', [
            'engine'    => 'InnoDB',
            'collation' => 'utf8mb4_unicode_ci',
        ]);

        $itemUnidades
            ->addColumn('empresa_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('item_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('unidad_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('factor_conversion', 'decimal', ['precision' => 12, 'scale' => 4, 'null' => false])
            ->addColumn('codigo_barras', 'string', ['limit' => 60, 'null' => true])
            ->addColumn('es_compra', 'boolean', ['default' => true, 'null' => false])
            ->addColumn('es_venta', 'boolean', ['default' => true, 'null' => false])
            ->addColumn('estado', 'enum', ['values' => ['ACTIVO', 'INACTIVO'], 'default' => 'ACTIVO', 'null' => false])
            ->addColumn('created_by', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('updated_by', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP', 'null' => false])
            ->addColumn('updated_at', 'timestamp', ['null' => true, 'update' => 'CURRENT_TIMESTAMP'])
            ->addIndex(['item_id', 'unidad_id'], ['unique' => true, 'name' => 'uq_item_unidades_pair'])
            ->addIndex(['empresa_id', 'item_id'], ['name' => 'idx_item_unidades_empresa_item'])
            ->addIndex(['unidad_id'], ['name' => 'idx_item_unidades_unidad_id'])
            ->addForeignKey('empresa_id', 'empresas', 'id', [
                'delete'     => 'RESTRICT',
                'update'     => 'CASCADE',
                'constraint' => 'fk_item_unidades_empresa_id',
            ])
            ->addForeignKey('item_id', 'items', 'id', [
                'delete'     => 'CASCADE',
                'update'     => 'CASCADE',
                'constraint' => 'fk_item_unidades_item_id',
            ])
            ->addForeignKey('unidad_id', 'unidades_medida', 'id', [
                'delete'     => 'RESTRICT',
                'update'     => 'CASCADE',
                'constraint' => 'fk_item_unidades_unidad_id',
            ])
            ->create();

        // 5. Agregar permisos RBAC faltantes (.eliminar para Ítems y Unidades — Regla 3.2)
        if ($this->hasTable('permisos')) {
            $this->execute(
                "INSERT INTO permisos (
                    modulo, modulo_nombre, recurso, recurso_nombre, accion, accion_nombre, codigo, descripcion, orden
                ) VALUES
                    ('ALMACEN', 'Almacén', 'items', 'Ítems', 'eliminar', 'Eliminar', 'almacen.items.eliminar', 'Eliminar lógicamente ítems sin movimientos ni saldos de inventario', 104),
                    ('ALMACEN', 'Almacén', 'unidades', 'Unidades de Medida', 'eliminar', 'Eliminar', 'almacen.unidades.eliminar', 'Eliminar lógicamente unidades de medida sin ítems ni conversiones asociadas', 114)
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

        if ($this->hasTable('cargo_permisos') && $this->hasTable('cargos')) {
            $this->execute(
                "INSERT IGNORE INTO cargo_permisos (cargo_id, permiso_id, created_by)
                 SELECT c.id, p.id, 1
                 FROM cargos c
                 INNER JOIN permisos p ON p.codigo IN (
                     'almacen.items.eliminar',
                     'almacen.unidades.eliminar'
                 )
                 WHERE c.es_sistema = 1
                   AND c.deleted_at IS NULL"
            );
        }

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
                 WHERE p.codigo IN ('almacen.items.eliminar', 'almacen.unidades.eliminar')"
            );
            $this->execute(
                "DELETE FROM permisos WHERE codigo IN ('almacen.items.eliminar', 'almacen.unidades.eliminar')"
            );
        }

        if ($this->hasTable('item_unidades')) {
            $this->table('item_unidades')->drop()->save();
        }
        if ($this->hasTable('items')) {
            $this->table('items')->drop()->save();
        }
        if ($this->hasTable('item_categorias')) {
            $this->table('item_categorias')->drop()->save();
        }
        if ($this->hasTable('unidades_medida')) {
            $this->table('unidades_medida')->drop()->save();
        }
    }
}
