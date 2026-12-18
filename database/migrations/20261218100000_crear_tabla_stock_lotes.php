<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CrearTablaStockLotes extends AbstractMigration
{
    public function up(): void
    {
        if (!$this->hasTable('stock_lotes')) {
            $table = $this->table('stock_lotes', [
                'engine'    => 'InnoDB',
                'collation' => 'utf8mb4_unicode_ci',
            ]);

            $table
                ->addColumn('empresa_id', 'integer', ['signed' => false, 'null' => false])
                ->addColumn('sucursal_id', 'integer', ['signed' => false, 'null' => false])
                ->addColumn('almacen_id', 'integer', ['signed' => false, 'null' => false])
                ->addColumn('item_id', 'integer', ['signed' => false, 'null' => false])
                ->addColumn('lote_codigo', 'string', ['limit' => 50, 'null' => false])
                ->addColumn('fecha_vencimiento', 'date', ['null' => true])
                ->addColumn('stock_actual', 'decimal', ['precision' => 12, 'scale' => 4, 'default' => 0, 'null' => false])
                ->addColumn('ultimo_movimiento_at', 'datetime', ['null' => true])
                ->addColumn('updated_by', 'integer', ['signed' => false, 'null' => true])
                ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP', 'null' => false])
                ->addColumn('updated_at', 'timestamp', ['null' => true, 'update' => 'CURRENT_TIMESTAMP'])
                ->addIndex(['empresa_id', 'almacen_id', 'item_id', 'lote_codigo'], [
                    'unique' => true,
                    'name'   => 'uq_stock_lotes_alm_item_lote',
                ])
                ->addIndex(['empresa_id', 'fecha_vencimiento', 'stock_actual'], [
                    'name' => 'idx_stock_lotes_emp_venc_stock',
                ])
                ->addIndex(['empresa_id', 'almacen_id', 'item_id'], [
                    'name' => 'idx_stock_lotes_emp_alm_item',
                ])
                ->addIndex(['item_id'], ['name' => 'idx_stock_lotes_item_id'])
                ->addIndex(['sucursal_id'], ['name' => 'idx_stock_lotes_sucursal_id'])
                ->addForeignKey('empresa_id', 'empresas', 'id', [
                    'delete'     => 'RESTRICT',
                    'update'     => 'CASCADE',
                    'constraint' => 'fk_stock_lotes_empresa_id',
                ])
                ->addForeignKey('sucursal_id', 'sucursales', 'id', [
                    'delete'     => 'RESTRICT',
                    'update'     => 'CASCADE',
                    'constraint' => 'fk_stock_lotes_sucursal_id',
                ])
                ->addForeignKey('almacen_id', 'almacenes', 'id', [
                    'delete'     => 'RESTRICT',
                    'update'     => 'CASCADE',
                    'constraint' => 'fk_stock_lotes_almacen_id',
                ])
                ->addForeignKey('item_id', 'items', 'id', [
                    'delete'     => 'RESTRICT',
                    'update'     => 'CASCADE',
                    'constraint' => 'fk_stock_lotes_item_id',
                ])
                ->create();

            // Backfill seguro de movimientos históricos con lote para ítems con controla_lote = 1
            if ($this->hasTable('kardex_movimientos') && $this->hasTable('items')) {
                $this->execute(
                    "INSERT IGNORE INTO stock_lotes (
                        empresa_id, sucursal_id, almacen_id, item_id, lote_codigo,
                        fecha_vencimiento, stock_actual, ultimo_movimiento_at, updated_by
                     )
                     SELECT
                        m.empresa_id,
                        m.sucursal_id,
                        m.almacen_id,
                        m.item_id,
                        UPPER(TRIM(m.lote_codigo)) AS lote_codigo,
                        MAX(m.fecha_vencimiento) AS fecha_vencimiento,
                        GREATEST(
                            0.0000,
                            ROUND(SUM(CASE WHEN m.sentido = 'ENTRADA' THEN m.cantidad_base ELSE -m.cantidad_base END), 4)
                        ) AS stock_actual,
                        MAX(m.fecha_movimiento) AS ultimo_movimiento_at,
                        MAX(m.created_by) AS updated_by
                     FROM kardex_movimientos m
                     INNER JOIN items i ON i.id = m.item_id
                     WHERE i.controla_lote = 1
                       AND m.lote_codigo IS NOT NULL
                       AND TRIM(m.lote_codigo) <> ''
                     GROUP BY m.empresa_id, m.sucursal_id, m.almacen_id, m.item_id, UPPER(TRIM(m.lote_codigo))"
                );
            }
        }
    }

    public function down(): void
    {
        if ($this->hasTable('stock_lotes')) {
            $this->table('stock_lotes')->drop()->save();
        }
    }
}
