<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CrearTablasTransaccionalesAlmacen extends AbstractMigration
{
    public function up(): void
    {
        // 1. Saldos de Stock por Almacén (solo lectura operativa; mantenido por KardexService con FOR UPDATE)
        $stock = $this->table('stock_almacen', [
            'engine'    => 'InnoDB',
            'collation' => 'utf8mb4_unicode_ci',
        ]);

        $stock
            ->addColumn('empresa_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('sucursal_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('almacen_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('item_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('stock_actual', 'decimal', ['precision' => 12, 'scale' => 4, 'default' => 0, 'null' => false])
            ->addColumn('stock_reservado', 'decimal', ['precision' => 12, 'scale' => 4, 'default' => 0, 'null' => false])
            ->addColumn('stock_minimo_almacen', 'decimal', ['precision' => 12, 'scale' => 4, 'null' => true])
            ->addColumn('costo_promedio', 'decimal', ['precision' => 12, 'scale' => 4, 'default' => 0, 'null' => false])
            ->addColumn('valor_total', 'decimal', ['precision' => 12, 'scale' => 2, 'default' => 0, 'null' => false])
            ->addColumn('ultimo_movimiento_at', 'datetime', ['null' => true])
            ->addColumn('updated_by', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP', 'null' => false])
            ->addColumn('updated_at', 'timestamp', ['null' => true, 'update' => 'CURRENT_TIMESTAMP'])
            ->addIndex(['empresa_id', 'almacen_id', 'item_id'], ['unique' => true, 'name' => 'uq_stock_almacen_item'])
            ->addIndex(['empresa_id', 'almacen_id'], ['name' => 'idx_stock_empresa_almacen'])
            ->addIndex(['empresa_id', 'item_id'], ['name' => 'idx_stock_empresa_item'])
            ->addIndex(['sucursal_id'], ['name' => 'idx_stock_sucursal_id'])
            ->addForeignKey('empresa_id', 'empresas', 'id', [
                'delete'     => 'RESTRICT',
                'update'     => 'CASCADE',
                'constraint' => 'fk_stock_empresa_id',
            ])
            ->addForeignKey('sucursal_id', 'sucursales', 'id', [
                'delete'     => 'RESTRICT',
                'update'     => 'CASCADE',
                'constraint' => 'fk_stock_sucursal_id',
            ])
            ->addForeignKey('almacen_id', 'almacenes', 'id', [
                'delete'     => 'RESTRICT',
                'update'     => 'CASCADE',
                'constraint' => 'fk_stock_almacen_id',
            ])
            ->addForeignKey('item_id', 'items', 'id', [
                'delete'     => 'RESTRICT',
                'update'     => 'CASCADE',
                'constraint' => 'fk_stock_item_id',
            ])
            ->create();

        // 2. Cabecera de Documentos de Kardex (multi-ítem, inmutable tras confirmar, preparado para IA y Contabilidad)
        $docs = $this->table('kardex_documentos', [
            'engine'    => 'InnoDB',
            'collation' => 'utf8mb4_unicode_ci',
        ]);

        $docs
            ->addColumn('empresa_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('sucursal_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('codigo_documento', 'string', ['limit' => 30, 'null' => false])
            ->addColumn('tipo_operacion', 'enum', [
                'values' => [
                    'ENTRADA',
                    'SALIDA',
                    'TRANSFERENCIA',
                    'AJUSTE_POSITIVO',
                    'AJUSTE_NEGATIVO',
                    'ANULACION',
                ],
                'null' => false,
            ])
            ->addColumn('subtipo', 'string', ['limit' => 50, 'null' => true])
            ->addColumn('fecha_movimiento', 'datetime', ['null' => false])
            ->addColumn('almacen_origen_id', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('almacen_destino_id', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('tercero_id', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('documento_referencia', 'string', ['limit' => 60, 'null' => true])
            ->addColumn('referencia_tipo', 'string', ['limit' => 40, 'null' => true])
            ->addColumn('referencia_id', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('motivo', 'string', ['limit' => 255, 'null' => false])
            ->addColumn('observaciones', 'text', ['null' => true])
            ->addColumn('origen', 'enum', [
                'values'  => ['MANUAL', 'IA_VOZ', 'IA_IMAGEN', 'IA_CHAT', 'SISTEMA'],
                'default' => 'MANUAL',
                'null'    => false,
            ])
            ->addColumn('estado', 'enum', [
                'values'  => ['BORRADOR', 'CONFIRMADO', 'ANULADO'],
                'default' => 'CONFIRMADO',
                'null'    => false,
            ])
            ->addColumn('total_items', 'integer', ['signed' => false, 'default' => 0, 'null' => false])
            ->addColumn('costo_total', 'decimal', ['precision' => 12, 'scale' => 2, 'default' => 0, 'null' => false])
            ->addColumn('documento_anulado_id', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('anulado_at', 'datetime', ['null' => true])
            ->addColumn('anulado_by', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('motivo_anulacion', 'string', ['limit' => 255, 'null' => true])
            ->addColumn('confirmado_by', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('confirmado_at', 'datetime', ['null' => true])
            ->addColumn('created_by', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('updated_by', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP', 'null' => false])
            ->addColumn('updated_at', 'timestamp', ['null' => true, 'update' => 'CURRENT_TIMESTAMP'])
            ->addIndex(['empresa_id', 'codigo_documento'], ['unique' => true, 'name' => 'uq_kardex_doc_empresa_codigo'])
            ->addIndex(['empresa_id', 'fecha_movimiento'], ['name' => 'idx_kardex_doc_empresa_fecha'])
            ->addIndex(['empresa_id', 'tipo_operacion', 'estado'], ['name' => 'idx_kardex_doc_empresa_tipo_estado'])
            ->addIndex(['almacen_origen_id'], ['name' => 'idx_kardex_doc_almacen_origen'])
            ->addIndex(['almacen_destino_id'], ['name' => 'idx_kardex_doc_almacen_destino'])
            ->addIndex(['tercero_id'], ['name' => 'idx_kardex_doc_tercero_id'])
            ->addIndex(['documento_anulado_id'], ['name' => 'idx_kardex_doc_anulado_id'])
            ->addForeignKey('empresa_id', 'empresas', 'id', [
                'delete'     => 'RESTRICT',
                'update'     => 'CASCADE',
                'constraint' => 'fk_kardex_doc_empresa_id',
            ])
            ->addForeignKey('sucursal_id', 'sucursales', 'id', [
                'delete'     => 'RESTRICT',
                'update'     => 'CASCADE',
                'constraint' => 'fk_kardex_doc_sucursal_id',
            ])
            ->addForeignKey('almacen_origen_id', 'almacenes', 'id', [
                'delete'     => 'RESTRICT',
                'update'     => 'CASCADE',
                'constraint' => 'fk_kardex_doc_alm_origen',
            ])
            ->addForeignKey('almacen_destino_id', 'almacenes', 'id', [
                'delete'     => 'RESTRICT',
                'update'     => 'CASCADE',
                'constraint' => 'fk_kardex_doc_alm_destino',
            ])
            ->addForeignKey('tercero_id', 'terceros', 'id', [
                'delete'     => 'RESTRICT',
                'update'     => 'CASCADE',
                'constraint' => 'fk_kardex_doc_tercero_id',
            ])
            ->addForeignKey('documento_anulado_id', 'kardex_documentos', 'id', [
                'delete'     => 'SET_NULL',
                'update'     => 'CASCADE',
                'constraint' => 'fk_kardex_doc_anulado_id',
            ])
            ->create();

        // 3. Movimientos de Kardex (líneas atómicas por almacén e ítem)
        $movs = $this->table('kardex_movimientos', [
            'engine'    => 'InnoDB',
            'collation' => 'utf8mb4_unicode_ci',
        ]);

        $movs
            ->addColumn('empresa_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('sucursal_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('documento_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('almacen_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('item_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('unidad_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('factor_conversion', 'decimal', ['precision' => 12, 'scale' => 4, 'default' => 1, 'null' => false])
            ->addColumn('cantidad_ingresada', 'decimal', ['precision' => 12, 'scale' => 4, 'null' => false])
            ->addColumn('cantidad_base', 'decimal', ['precision' => 12, 'scale' => 4, 'null' => false])
            ->addColumn('sentido', 'enum', ['values' => ['ENTRADA', 'SALIDA'], 'null' => false])
            ->addColumn('stock_anterior', 'decimal', ['precision' => 12, 'scale' => 4, 'null' => false])
            ->addColumn('stock_posterior', 'decimal', ['precision' => 12, 'scale' => 4, 'null' => false])
            ->addColumn('costo_unitario', 'decimal', ['precision' => 12, 'scale' => 4, 'default' => 0, 'null' => false])
            ->addColumn('costo_total', 'decimal', ['precision' => 12, 'scale' => 2, 'default' => 0, 'null' => false])
            ->addColumn('costo_promedio_resultante', 'decimal', ['precision' => 12, 'scale' => 4, 'default' => 0, 'null' => false])
            ->addColumn('lote_codigo', 'string', ['limit' => 50, 'null' => true])
            ->addColumn('fecha_vencimiento', 'date', ['null' => true])
            ->addColumn('tercero_id', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('fecha_movimiento', 'datetime', ['null' => false])
            ->addColumn('es_contra_movimiento', 'boolean', ['default' => false, 'null' => false])
            ->addColumn('created_by', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP', 'null' => false])
            ->addIndex(['empresa_id', 'fecha_movimiento'], ['name' => 'idx_kardex_mov_empresa_fecha'])
            ->addIndex(['empresa_id', 'almacen_id', 'item_id', 'fecha_movimiento'], ['name' => 'idx_kardex_mov_alm_item_fecha'])
            ->addIndex(['documento_id'], ['name' => 'idx_kardex_mov_documento_id'])
            ->addIndex(['item_id'], ['name' => 'idx_kardex_mov_item_id'])
            ->addIndex(['almacen_id'], ['name' => 'idx_kardex_mov_almacen_id'])
            ->addIndex(['tercero_id'], ['name' => 'idx_kardex_mov_tercero_id'])
            ->addForeignKey('empresa_id', 'empresas', 'id', [
                'delete'     => 'RESTRICT',
                'update'     => 'CASCADE',
                'constraint' => 'fk_kardex_mov_empresa_id',
            ])
            ->addForeignKey('sucursal_id', 'sucursales', 'id', [
                'delete'     => 'RESTRICT',
                'update'     => 'CASCADE',
                'constraint' => 'fk_kardex_mov_sucursal_id',
            ])
            ->addForeignKey('documento_id', 'kardex_documentos', 'id', [
                'delete'     => 'RESTRICT',
                'update'     => 'CASCADE',
                'constraint' => 'fk_kardex_mov_documento_id',
            ])
            ->addForeignKey('almacen_id', 'almacenes', 'id', [
                'delete'     => 'RESTRICT',
                'update'     => 'CASCADE',
                'constraint' => 'fk_kardex_mov_almacen_id',
            ])
            ->addForeignKey('item_id', 'items', 'id', [
                'delete'     => 'RESTRICT',
                'update'     => 'CASCADE',
                'constraint' => 'fk_kardex_mov_item_id',
            ])
            ->addForeignKey('unidad_id', 'unidades_medida', 'id', [
                'delete'     => 'RESTRICT',
                'update'     => 'CASCADE',
                'constraint' => 'fk_kardex_mov_unidad_id',
            ])
            ->addForeignKey('tercero_id', 'terceros', 'id', [
                'delete'     => 'RESTRICT',
                'update'     => 'CASCADE',
                'constraint' => 'fk_kardex_mov_tercero_id',
            ])
            ->create();

        // 4. Envases Retornables — Saldos internos por estado físico en cada almacén
        $envSaldos = $this->table('envases_retornables_saldos', [
            'engine'    => 'InnoDB',
            'collation' => 'utf8mb4_unicode_ci',
        ]);

        $envSaldos
            ->addColumn('empresa_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('almacen_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('item_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('cantidad_llenos', 'decimal', ['precision' => 12, 'scale' => 4, 'default' => 0, 'null' => false])
            ->addColumn('cantidad_vacios_disponibles', 'decimal', ['precision' => 12, 'scale' => 4, 'default' => 0, 'null' => false])
            ->addColumn('cantidad_vacios_por_lavar', 'decimal', ['precision' => 12, 'scale' => 4, 'default' => 0, 'null' => false])
            ->addColumn('cantidad_danados', 'decimal', ['precision' => 12, 'scale' => 4, 'default' => 0, 'null' => false])
            ->addColumn('updated_by', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP', 'null' => false])
            ->addColumn('updated_at', 'timestamp', ['null' => true, 'update' => 'CURRENT_TIMESTAMP'])
            ->addIndex(['empresa_id', 'almacen_id', 'item_id'], ['unique' => true, 'name' => 'uq_envases_saldo_alm_item'])
            ->addIndex(['empresa_id', 'almacen_id'], ['name' => 'idx_envases_saldo_almacen'])
            ->addIndex(['empresa_id', 'item_id'], ['name' => 'idx_envases_saldo_item'])
            ->addForeignKey('empresa_id', 'empresas', 'id', [
                'delete'     => 'RESTRICT',
                'update'     => 'CASCADE',
                'constraint' => 'fk_envases_saldo_empresa_id',
            ])
            ->addForeignKey('almacen_id', 'almacenes', 'id', [
                'delete'     => 'RESTRICT',
                'update'     => 'CASCADE',
                'constraint' => 'fk_envases_saldo_almacen_id',
            ])
            ->addForeignKey('item_id', 'items', 'id', [
                'delete'     => 'RESTRICT',
                'update'     => 'CASCADE',
                'constraint' => 'fk_envases_saldo_item_id',
            ])
            ->create();

        // 5. Envases Retornables — Cuenta corriente en poder de Clientes / Distribuidores
        $envTerceros = $this->table('envases_retornables_terceros', [
            'engine'    => 'InnoDB',
            'collation' => 'utf8mb4_unicode_ci',
        ]);

        $envTerceros
            ->addColumn('empresa_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('tercero_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('item_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('cantidad_en_poder', 'decimal', ['precision' => 12, 'scale' => 4, 'default' => 0, 'null' => false])
            ->addColumn('ultimo_movimiento_at', 'datetime', ['null' => true])
            ->addColumn('updated_by', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP', 'null' => false])
            ->addColumn('updated_at', 'timestamp', ['null' => true, 'update' => 'CURRENT_TIMESTAMP'])
            ->addIndex(['empresa_id', 'tercero_id', 'item_id'], ['unique' => true, 'name' => 'uq_envases_tercero_item'])
            ->addIndex(['empresa_id', 'tercero_id'], ['name' => 'idx_envases_tercero_tercero'])
            ->addIndex(['empresa_id', 'item_id'], ['name' => 'idx_envases_tercero_item'])
            ->addForeignKey('empresa_id', 'empresas', 'id', [
                'delete'     => 'RESTRICT',
                'update'     => 'CASCADE',
                'constraint' => 'fk_envases_tercero_empresa_id',
            ])
            ->addForeignKey('tercero_id', 'terceros', 'id', [
                'delete'     => 'RESTRICT',
                'update'     => 'CASCADE',
                'constraint' => 'fk_envases_tercero_tercero_id',
            ])
            ->addForeignKey('item_id', 'items', 'id', [
                'delete'     => 'RESTRICT',
                'update'     => 'CASCADE',
                'constraint' => 'fk_envases_tercero_item_id',
            ])
            ->create();

        // 6. Envases Retornables — Historial inmutable de movimientos y cambios de estado
        $envMovs = $this->table('envases_retornables_movimientos', [
            'engine'    => 'InnoDB',
            'collation' => 'utf8mb4_unicode_ci',
        ]);

        $envMovs
            ->addColumn('empresa_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('almacen_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('item_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('tercero_id', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('tipo_evento', 'enum', [
                'values' => [
                    'INGRESO_NUEVOS',
                    'LLENADO',
                    'ENTREGA_TERCERO',
                    'DEVOLUCION_TERCERO',
                    'LAVADO',
                    'MARCAR_DANADO',
                    'BAJA_DANADOS',
                    'AJUSTE_ESTADO',
                ],
                'null' => false,
            ])
            ->addColumn('estado_origen', 'enum', [
                'values' => ['EXTERNO', 'TERCERO', 'LLENO', 'VACIO_DISPONIBLE', 'VACIO_POR_LAVAR', 'DANADO'],
                'null'   => false,
            ])
            ->addColumn('estado_destino', 'enum', [
                'values' => ['EXTERNO', 'TERCERO', 'LLENO', 'VACIO_DISPONIBLE', 'VACIO_POR_LAVAR', 'DANADO'],
                'null'   => false,
            ])
            ->addColumn('cantidad', 'decimal', ['precision' => 12, 'scale' => 4, 'null' => false])
            ->addColumn('documento_referencia', 'string', ['limit' => 60, 'null' => true])
            ->addColumn('motivo', 'string', ['limit' => 255, 'null' => false])
            ->addColumn('kardex_documento_id', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('fecha_movimiento', 'datetime', ['null' => false])
            ->addColumn('created_by', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP', 'null' => false])
            ->addIndex(['empresa_id', 'fecha_movimiento'], ['name' => 'idx_envases_mov_empresa_fecha'])
            ->addIndex(['empresa_id', 'almacen_id', 'item_id'], ['name' => 'idx_envases_mov_alm_item'])
            ->addIndex(['empresa_id', 'tercero_id', 'item_id'], ['name' => 'idx_envases_mov_tercero_item'])
            ->addForeignKey('empresa_id', 'empresas', 'id', [
                'delete'     => 'RESTRICT',
                'update'     => 'CASCADE',
                'constraint' => 'fk_envases_mov_empresa_id',
            ])
            ->addForeignKey('almacen_id', 'almacenes', 'id', [
                'delete'     => 'RESTRICT',
                'update'     => 'CASCADE',
                'constraint' => 'fk_envases_mov_almacen_id',
            ])
            ->addForeignKey('item_id', 'items', 'id', [
                'delete'     => 'RESTRICT',
                'update'     => 'CASCADE',
                'constraint' => 'fk_envases_mov_item_id',
            ])
            ->addForeignKey('tercero_id', 'terceros', 'id', [
                'delete'     => 'RESTRICT',
                'update'     => 'CASCADE',
                'constraint' => 'fk_envases_mov_tercero_id',
            ])
            ->addForeignKey('kardex_documento_id', 'kardex_documentos', 'id', [
                'delete'     => 'SET_NULL',
                'update'     => 'CASCADE',
                'constraint' => 'fk_envases_mov_kardex_doc_id',
            ])
            ->create();
    }

    public function down(): void
    {
        foreach ([
            'envases_retornables_movimientos',
            'envases_retornables_terceros',
            'envases_retornables_saldos',
            'kardex_movimientos',
            'kardex_documentos',
            'stock_almacen',
        ] as $table) {
            if ($this->hasTable($table)) {
                $this->table($table)->drop()->save();
            }
        }
    }
}
