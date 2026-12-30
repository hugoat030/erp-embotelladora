<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CrearTablasRecetasBom extends AbstractMigration
{
    public function up(): void
    {
        if (!$this->hasTable('recetas')) {
            $recetas = $this->table('recetas', [
                'engine'    => 'InnoDB',
                'collation' => 'utf8mb4_unicode_ci',
            ]);

            $recetas
                ->addColumn('empresa_id', 'integer', ['signed' => false, 'null' => false])
                ->addColumn('item_id', 'integer', ['signed' => false, 'null' => false])
                ->addColumn('codigo', 'string', ['limit' => 40, 'null' => false])
                ->addColumn('nombre', 'string', ['limit' => 150, 'null' => false])
                ->addColumn('version', 'integer', ['signed' => false, 'default' => 1, 'null' => false])
                ->addColumn('es_vigente', 'boolean', ['default' => true, 'null' => false])
                ->addColumn('rendimiento_cantidad', 'decimal', ['precision' => 12, 'scale' => 4, 'default' => 1.0000, 'null' => false])
                ->addColumn('rendimiento_unidad_id', 'integer', ['signed' => false, 'null' => false])
                ->addColumn('rendimiento_item_unidad_id', 'integer', ['signed' => false, 'null' => true])
                ->addColumn('rendimiento_cantidad_base', 'decimal', ['precision' => 12, 'scale' => 4, 'default' => 1.0000, 'null' => false])
                ->addColumn('receta_origen_id', 'integer', ['signed' => false, 'null' => true])
                ->addColumn('descripcion', 'text', ['null' => true])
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
                ->addIndex(['empresa_id', 'codigo'], ['unique' => true, 'name' => 'uq_recetas_empresa_codigo'])
                ->addIndex(['empresa_id', 'item_id', 'es_vigente', 'estado'], ['name' => 'idx_recetas_empresa_item_vig'])
                ->addIndex(['empresa_id', 'estado', 'deleted_at'], ['name' => 'idx_recetas_empresa_estado_del'])
                ->addIndex(['receta_origen_id'], ['name' => 'idx_recetas_origen_id'])
                ->addIndex(['deleted_at'], ['name' => 'idx_recetas_deleted_at'])
                ->addForeignKey('empresa_id', 'empresas', 'id', [
                    'delete'     => 'RESTRICT',
                    'update'     => 'CASCADE',
                    'constraint' => 'fk_recetas_empresa_id',
                ])
                ->addForeignKey('item_id', 'items', 'id', [
                    'delete'     => 'RESTRICT',
                    'update'     => 'CASCADE',
                    'constraint' => 'fk_recetas_item_id',
                ])
                ->addForeignKey('rendimiento_unidad_id', 'unidades_medida', 'id', [
                    'delete'     => 'RESTRICT',
                    'update'     => 'CASCADE',
                    'constraint' => 'fk_recetas_rend_unidad_id',
                ])
                ->addForeignKey('rendimiento_item_unidad_id', 'item_unidades', 'id', [
                    'delete'     => 'SET_NULL',
                    'update'     => 'CASCADE',
                    'constraint' => 'fk_recetas_rend_item_unidad_id',
                ])
                ->addForeignKey('receta_origen_id', 'recetas', 'id', [
                    'delete'     => 'SET_NULL',
                    'update'     => 'CASCADE',
                    'constraint' => 'fk_recetas_origen_id',
                ])
                ->create();
        }

        if (!$this->hasTable('receta_items')) {
            $recetaItems = $this->table('receta_items', [
                'engine'    => 'InnoDB',
                'collation' => 'utf8mb4_unicode_ci',
            ]);

            $recetaItems
                ->addColumn('empresa_id', 'integer', ['signed' => false, 'null' => false])
                ->addColumn('receta_id', 'integer', ['signed' => false, 'null' => false])
                ->addColumn('item_id', 'integer', ['signed' => false, 'null' => false])
                ->addColumn('unidad_id', 'integer', ['signed' => false, 'null' => false])
                ->addColumn('item_unidad_id', 'integer', ['signed' => false, 'null' => true])
                ->addColumn('factor_conversion', 'decimal', ['precision' => 12, 'scale' => 4, 'default' => 1.0000, 'null' => false])
                ->addColumn('cantidad_requerida', 'decimal', ['precision' => 12, 'scale' => 4, 'default' => 0.0000, 'null' => false])
                ->addColumn('cantidad_base', 'decimal', ['precision' => 12, 'scale' => 4, 'default' => 0.0000, 'null' => false])
                ->addColumn('porcentaje_merma', 'decimal', ['precision' => 6, 'scale' => 2, 'default' => 0.00, 'null' => false])
                ->addColumn('es_envase_retornable', 'boolean', ['default' => false, 'null' => false])
                ->addColumn('orden', 'integer', ['signed' => false, 'default' => 1, 'null' => false])
                ->addColumn('notas', 'string', ['limit' => 255, 'null' => true])
                ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP', 'null' => false])
                ->addColumn('updated_at', 'timestamp', ['null' => true, 'update' => 'CURRENT_TIMESTAMP'])
                ->addIndex(['receta_id', 'item_id'], ['unique' => true, 'name' => 'uq_receta_items_receta_item'])
                ->addIndex(['empresa_id', 'item_id'], ['name' => 'idx_receta_items_empresa_item'])
                ->addIndex(['unidad_id'], ['name' => 'idx_receta_items_unidad_id'])
                ->addForeignKey('empresa_id', 'empresas', 'id', [
                    'delete'     => 'RESTRICT',
                    'update'     => 'CASCADE',
                    'constraint' => 'fk_receta_items_empresa_id',
                ])
                ->addForeignKey('receta_id', 'recetas', 'id', [
                    'delete'     => 'CASCADE',
                    'update'     => 'CASCADE',
                    'constraint' => 'fk_receta_items_receta_id',
                ])
                ->addForeignKey('item_id', 'items', 'id', [
                    'delete'     => 'RESTRICT',
                    'update'     => 'CASCADE',
                    'constraint' => 'fk_receta_items_item_id',
                ])
                ->addForeignKey('unidad_id', 'unidades_medida', 'id', [
                    'delete'     => 'RESTRICT',
                    'update'     => 'CASCADE',
                    'constraint' => 'fk_receta_items_unidad_id',
                ])
                ->addForeignKey('item_unidad_id', 'item_unidades', 'id', [
                    'delete'     => 'SET_NULL',
                    'update'     => 'CASCADE',
                    'constraint' => 'fk_receta_items_item_unidad_id',
                ])
                ->create();
        }
    }

    public function down(): void
    {
        if ($this->hasTable('receta_items')) {
            $this->table('receta_items')->drop()->save();
        }
        if ($this->hasTable('recetas')) {
            $this->table('recetas')->drop()->save();
        }
    }
}
