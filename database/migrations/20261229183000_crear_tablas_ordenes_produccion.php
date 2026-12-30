<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CrearTablasOrdenesProduccion extends AbstractMigration
{
    public function up(): void
    {
        // 1. Extender ENUM tipo_evento en envases_retornables_movimientos para reversión controlada LLENO -> VACIO_DISPONIBLE
        if ($this->hasTable('envases_retornables_movimientos')) {
            $this->execute(
                "ALTER TABLE envases_retornables_movimientos
                 MODIFY COLUMN tipo_evento ENUM(
                     'INGRESO_NUEVOS',
                     'LLENADO',
                     'REVERSION_LLENADO',
                     'ENTREGA_TERCERO',
                     'DEVOLUCION_TERCERO',
                     'LAVADO',
                     'MARCAR_DANADO',
                     'BAJA_DANADOS'
                 ) NOT NULL"
            );
        }

        // 2. Cabecera de Órdenes de Producción
        if (!$this->hasTable('ordenes_produccion')) {
            $ordenes = $this->table('ordenes_produccion', [
                'engine'    => 'InnoDB',
                'collation' => 'utf8mb4_unicode_ci',
            ]);

            $ordenes
                ->addColumn('empresa_id', 'integer', ['signed' => false, 'null' => false])
                ->addColumn('sucursal_id', 'integer', ['signed' => false, 'null' => false])
                ->addColumn('codigo_orden', 'string', ['limit' => 40, 'null' => false])
                ->addColumn('receta_id', 'integer', ['signed' => false, 'null' => false])
                ->addColumn('item_id', 'integer', ['signed' => false, 'null' => false])
                ->addColumn('almacen_origen_id', 'integer', ['signed' => false, 'null' => false])
                ->addColumn('almacen_destino_id', 'integer', ['signed' => false, 'null' => false])
                ->addColumn('fecha_produccion', 'date', ['null' => false])
                ->addColumn('hora_inicio', 'time', ['null' => true])
                ->addColumn('hora_fin', 'time', ['null' => true])
                ->addColumn('cantidad_lotes', 'decimal', ['precision' => 12, 'scale' => 4, 'default' => 1.0000, 'null' => false])
                ->addColumn('cantidad_planificada_base', 'decimal', ['precision' => 12, 'scale' => 4, 'default' => 0.0000, 'null' => false])
                ->addColumn('cantidad_producida_base', 'decimal', ['precision' => 12, 'scale' => 4, 'null' => true])
                ->addColumn('lote_codigo_pt', 'string', ['limit' => 60, 'null' => true])
                ->addColumn('fecha_vencimiento_pt', 'date', ['null' => true])
                ->addColumn('costo_total_insumos', 'decimal', ['precision' => 12, 'scale' => 2, 'default' => 0.00, 'null' => false])
                ->addColumn('costo_unitario_pt', 'decimal', ['precision' => 12, 'scale' => 4, 'default' => 0.0000, 'null' => false])
                ->addColumn('kardex_salida_id', 'integer', ['signed' => false, 'null' => true])
                ->addColumn('kardex_entrada_id', 'integer', ['signed' => false, 'null' => true])
                ->addColumn('observaciones', 'text', ['null' => true])
                ->addColumn('origen', 'enum', [
                    'values'  => ['MANUAL', 'IA_VOZ', 'IA_IMAGEN', 'IA_CHAT'],
                    'default' => 'MANUAL',
                    'null'    => false,
                ])
                ->addColumn('estado', 'enum', [
                    'values'  => ['BORRADOR', 'CONFIRMADA', 'ANULADA'],
                    'default' => 'BORRADOR',
                    'null'    => false,
                ])
                ->addColumn('confirmado_by', 'integer', ['signed' => false, 'null' => true])
                ->addColumn('confirmado_at', 'datetime', ['null' => true])
                ->addColumn('anulado_by', 'integer', ['signed' => false, 'null' => true])
                ->addColumn('anulado_at', 'datetime', ['null' => true])
                ->addColumn('motivo_anulacion', 'string', ['limit' => 255, 'null' => true])
                ->addColumn('created_by', 'integer', ['signed' => false, 'null' => true])
                ->addColumn('updated_by', 'integer', ['signed' => false, 'null' => true])
                ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP', 'null' => false])
                ->addColumn('updated_at', 'timestamp', ['null' => true, 'update' => 'CURRENT_TIMESTAMP'])
                ->addColumn('deleted_at', 'timestamp', ['null' => true])
                ->addIndex(['empresa_id', 'codigo_orden'], ['unique' => true, 'name' => 'uq_ordenes_prod_empresa_codigo'])
                ->addIndex(['empresa_id', 'estado', 'fecha_produccion'], ['name' => 'idx_ordenes_prod_estado_fecha'])
                ->addIndex(['empresa_id', 'receta_id'], ['name' => 'idx_ordenes_prod_receta'])
                ->addIndex(['empresa_id', 'item_id'], ['name' => 'idx_ordenes_prod_item'])
                ->addIndex(['deleted_at'], ['name' => 'idx_ordenes_prod_deleted'])
                ->addForeignKey('empresa_id', 'empresas', 'id', ['delete' => 'RESTRICT', 'update' => 'CASCADE', 'constraint' => 'fk_op_empresa_id'])
                ->addForeignKey('sucursal_id', 'sucursales', 'id', ['delete' => 'RESTRICT', 'update' => 'CASCADE', 'constraint' => 'fk_op_sucursal_id'])
                ->addForeignKey('receta_id', 'recetas', 'id', ['delete' => 'RESTRICT', 'update' => 'CASCADE', 'constraint' => 'fk_op_receta_id'])
                ->addForeignKey('item_id', 'items', 'id', ['delete' => 'RESTRICT', 'update' => 'CASCADE', 'constraint' => 'fk_op_item_id'])
                ->addForeignKey('almacen_origen_id', 'almacenes', 'id', ['delete' => 'RESTRICT', 'update' => 'CASCADE', 'constraint' => 'fk_op_alm_origen_id'])
                ->addForeignKey('almacen_destino_id', 'almacenes', 'id', ['delete' => 'RESTRICT', 'update' => 'CASCADE', 'constraint' => 'fk_op_alm_destino_id'])
                ->addForeignKey('kardex_salida_id', 'kardex_documentos', 'id', ['delete' => 'SET_NULL', 'update' => 'CASCADE', 'constraint' => 'fk_op_kardex_sal_id'])
                ->addForeignKey('kardex_entrada_id', 'kardex_documentos', 'id', ['delete' => 'SET_NULL', 'update' => 'CASCADE', 'constraint' => 'fk_op_kardex_ent_id'])
                ->create();
        }

        // 3. Consumos reales por línea (multi-almacén y separación de envases retornables)
        if (!$this->hasTable('orden_produccion_consumos')) {
            $consumos = $this->table('orden_produccion_consumos', [
                'engine'    => 'InnoDB',
                'collation' => 'utf8mb4_unicode_ci',
            ]);

            $consumos
                ->addColumn('empresa_id', 'integer', ['signed' => false, 'null' => false])
                ->addColumn('orden_produccion_id', 'integer', ['signed' => false, 'null' => false])
                ->addColumn('receta_item_id', 'integer', ['signed' => false, 'null' => true])
                ->addColumn('item_id', 'integer', ['signed' => false, 'null' => false])
                ->addColumn('almacen_id', 'integer', ['signed' => false, 'null' => false])
                ->addColumn('unidad_id', 'integer', ['signed' => false, 'null' => false])
                ->addColumn('item_unidad_id', 'integer', ['signed' => false, 'null' => true])
                ->addColumn('factor_conversion', 'decimal', ['precision' => 12, 'scale' => 4, 'default' => 1.0000, 'null' => false])
                ->addColumn('es_envase_retornable', 'boolean', ['default' => false, 'null' => false])
                ->addColumn('porcentaje_merma_ref', 'decimal', ['precision' => 6, 'scale' => 2, 'default' => 0.00, 'null' => false])
                ->addColumn('cantidad_teorica_base', 'decimal', ['precision' => 12, 'scale' => 4, 'default' => 0.0000, 'null' => false])
                ->addColumn('cantidad_real_ingresada', 'decimal', ['precision' => 12, 'scale' => 4, 'default' => 0.0000, 'null' => false])
                ->addColumn('cantidad_real_base', 'decimal', ['precision' => 12, 'scale' => 4, 'default' => 0.0000, 'null' => false])
                ->addColumn('lote_codigo', 'string', ['limit' => 60, 'null' => true])
                ->addColumn('fecha_vencimiento', 'date', ['null' => true])
                ->addColumn('costo_unitario_base', 'decimal', ['precision' => 12, 'scale' => 4, 'default' => 0.0000, 'null' => false])
                ->addColumn('costo_total', 'decimal', ['precision' => 12, 'scale' => 2, 'default' => 0.00, 'null' => false])
                ->addColumn('envase_movimiento_id', 'integer', ['signed' => false, 'null' => true])
                ->addColumn('envase_reversion_movimiento_id', 'integer', ['signed' => false, 'null' => true])
                ->addColumn('orden', 'integer', ['signed' => false, 'default' => 1, 'null' => false])
                ->addColumn('notas', 'string', ['limit' => 255, 'null' => true])
                ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP', 'null' => false])
                ->addColumn('updated_at', 'timestamp', ['null' => true, 'update' => 'CURRENT_TIMESTAMP'])
                ->addIndex(['orden_produccion_id'], ['name' => 'idx_op_consumos_orden'])
                ->addIndex(['empresa_id', 'item_id'], ['name' => 'idx_op_consumos_empresa_item'])
                ->addIndex(['almacen_id'], ['name' => 'idx_op_consumos_almacen'])
                ->addForeignKey('empresa_id', 'empresas', 'id', ['delete' => 'RESTRICT', 'update' => 'CASCADE', 'constraint' => 'fk_opc_empresa_id'])
                ->addForeignKey('orden_produccion_id', 'ordenes_produccion', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE', 'constraint' => 'fk_opc_orden_id'])
                ->addForeignKey('receta_item_id', 'receta_items', 'id', ['delete' => 'SET_NULL', 'update' => 'CASCADE', 'constraint' => 'fk_opc_receta_item_id'])
                ->addForeignKey('item_id', 'items', 'id', ['delete' => 'RESTRICT', 'update' => 'CASCADE', 'constraint' => 'fk_opc_item_id'])
                ->addForeignKey('almacen_id', 'almacenes', 'id', ['delete' => 'RESTRICT', 'update' => 'CASCADE', 'constraint' => 'fk_opc_almacen_id'])
                ->addForeignKey('unidad_id', 'unidades_medida', 'id', ['delete' => 'RESTRICT', 'update' => 'CASCADE', 'constraint' => 'fk_opc_unidad_id'])
                ->addForeignKey('item_unidad_id', 'item_unidades', 'id', ['delete' => 'SET_NULL', 'update' => 'CASCADE', 'constraint' => 'fk_opc_item_unidad_id'])
                ->addForeignKey('envase_movimiento_id', 'envases_retornables_movimientos', 'id', ['delete' => 'SET_NULL', 'update' => 'CASCADE', 'constraint' => 'fk_opc_env_mov_id'])
                ->addForeignKey('envase_reversion_movimiento_id', 'envases_retornables_movimientos', 'id', ['delete' => 'SET_NULL', 'update' => 'CASCADE', 'constraint' => 'fk_opc_env_rev_id'])
                ->create();
        }
    }

    public function down(): void
    {
        if ($this->hasTable('orden_produccion_consumos')) {
            $this->table('orden_produccion_consumos')->drop()->save();
        }
        if ($this->hasTable('ordenes_produccion')) {
            $this->table('ordenes_produccion')->drop()->save();
        }
    }
}
