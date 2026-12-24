<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class EscalasDefaultEHistorialPrecios extends AbstractMigration
{
    public function up(): void
    {
        // 1. listas_precios.es_default
        if ($this->hasTable('listas_precios')) {
            $listas = $this->table('listas_precios');
            if (!$listas->hasColumn('es_default')) {
                $listas
                    ->addColumn('es_default', 'boolean', [
                        'default' => false,
                        'null'    => false,
                        'after'   => 'descripcion',
                    ])
                    ->addIndex(['empresa_id', 'es_default', 'estado'], ['name' => 'idx_lp_emp_default'])
                    ->save();
            }
        }

        // 2. lista_precio_items.cantidad_minima + nuevo índice único con volumen
        if ($this->hasTable('lista_precio_items')) {
            $det = $this->table('lista_precio_items');
            if (!$det->hasColumn('cantidad_minima')) {
                $det
                    ->addColumn('cantidad_minima', 'decimal', [
                        'precision' => 12,
                        'scale'     => 4,
                        'default'   => 1.0000,
                        'null'      => false,
                        'after'     => 'item_id',
                    ])
                    ->save();
            }

            $det = $this->table('lista_precio_items');
            if (!$det->hasIndex('uq_lpi_emp_lista_item_cant')) {
                $det
                    ->addIndex(['empresa_id', 'lista_precio_id', 'item_id', 'cantidad_minima'], [
                        'unique' => true,
                        'name'   => 'uq_lpi_emp_lista_item_cant',
                    ])
                    ->save();
            }

            $det = $this->table('lista_precio_items');
            if ($det->hasIndex('uq_lpi_emp_lista_item')) {
                $det->removeIndexByName('uq_lpi_emp_lista_item')->save();
            }
        }

        // 3. precios_historial
        if (!$this->hasTable('precios_historial')) {
            $hist = $this->table('precios_historial', [
                'engine'    => 'InnoDB',
                'collation' => 'utf8mb4_unicode_ci',
            ]);

            $hist
                ->addColumn('empresa_id', 'integer', ['signed' => false, 'null' => false])
                ->addColumn('origen', 'enum', [
                    'values' => ['LISTA', 'CLIENTE'],
                    'null'   => false,
                ])
                ->addColumn('lista_precio_id', 'integer', ['signed' => false, 'null' => true])
                ->addColumn('tercero_id', 'integer', ['signed' => false, 'null' => true])
                ->addColumn('item_id', 'integer', ['signed' => false, 'null' => false])
                ->addColumn('cantidad_minima', 'decimal', [
                    'precision' => 12,
                    'scale'     => 4,
                    'default'   => 1.0000,
                    'null'      => false,
                ])
                ->addColumn('precio_anterior', 'decimal', [
                    'precision' => 12,
                    'scale'     => 4,
                    'null'      => true,
                ])
                ->addColumn('precio_nuevo', 'decimal', [
                    'precision' => 12,
                    'scale'     => 4,
                    'null'      => false,
                ])
                ->addColumn('created_by', 'integer', ['signed' => false, 'null' => true])
                ->addColumn('created_at', 'datetime', [
                    'default' => 'CURRENT_TIMESTAMP',
                    'null'    => false,
                ])
                ->addIndex(['empresa_id', 'origen', 'item_id', 'created_at'], ['name' => 'idx_ph_emp_ori_item_fecha'])
                ->addIndex(['empresa_id', 'tercero_id', 'item_id'], ['name' => 'idx_ph_emp_ter_item'])
                ->addForeignKey('empresa_id', 'empresas', 'id', [
                    'delete'     => 'RESTRICT',
                    'update'     => 'CASCADE',
                    'constraint' => 'fk_ph_empresa_id',
                ])
                ->addForeignKey('lista_precio_id', 'listas_precios', 'id', [
                    'delete'     => 'SET_NULL',
                    'update'     => 'CASCADE',
                    'constraint' => 'fk_ph_lista_id',
                ])
                ->addForeignKey('tercero_id', 'terceros', 'id', [
                    'delete'     => 'SET_NULL',
                    'update'     => 'CASCADE',
                    'constraint' => 'fk_ph_tercero_id',
                ])
                ->addForeignKey('item_id', 'items', 'id', [
                    'delete'     => 'RESTRICT',
                    'update'     => 'CASCADE',
                    'constraint' => 'fk_ph_item_id',
                ])
                ->create();
        }
    }

    public function down(): void
    {
        if ($this->hasTable('precios_historial')) {
            $this->table('precios_historial')->drop()->save();
        }

        if ($this->hasTable('lista_precio_items')) {
            $det = $this->table('lista_precio_items');
            if (!$det->hasIndex('uq_lpi_emp_lista_item')) {
                $det
                    ->addIndex(['empresa_id', 'lista_precio_id', 'item_id'], [
                        'unique' => true,
                        'name'   => 'uq_lpi_emp_lista_item',
                    ])
                    ->save();
            }
            $det = $this->table('lista_precio_items');
            if ($det->hasIndex('uq_lpi_emp_lista_item_cant')) {
                $det->removeIndexByName('uq_lpi_emp_lista_item_cant')->save();
            }
            $det = $this->table('lista_precio_items');
            if ($det->hasColumn('cantidad_minima')) {
                $det->removeColumn('cantidad_minima')->save();
            }
        }

        if ($this->hasTable('listas_precios')) {
            $listas = $this->table('listas_precios');
            if ($listas->hasIndex('idx_lp_emp_default')) {
                $listas->removeIndexByName('idx_lp_emp_default')->save();
            }
            $listas = $this->table('listas_precios');
            if ($listas->hasColumn('es_default')) {
                $listas->removeColumn('es_default')->save();
            }
        }
    }
}
