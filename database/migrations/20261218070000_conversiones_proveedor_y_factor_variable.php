<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class ConversionesProveedorYFactorVariable extends AbstractMigration
{
    public function up(): void
    {
        // 1. Permitir marcar conversiones generales de ítem como factor variable (ej. kg de bolsas -> unidades)
        if ($this->hasTable('item_unidades')) {
            $itemUnidades = $this->table('item_unidades');
            if (!$itemUnidades->hasColumn('es_factor_variable')) {
                $itemUnidades
                    ->addColumn('es_factor_variable', 'boolean', [
                        'default' => false,
                        'null'    => false,
                        'after'   => 'factor_conversion',
                    ])
                    ->update();
            }
        }

        // 2. Conversiones / presentaciones específicas por proveedor (ej. Proveedor A: 1 KG = 120 UND; Proveedor B: 1 KG = 135 UND)
        if (!$this->hasTable('item_proveedor_unidades')) {
            $provConv = $this->table('item_proveedor_unidades', [
                'engine'    => 'InnoDB',
                'collation' => 'utf8mb4_unicode_ci',
            ]);

            $provConv
                ->addColumn('empresa_id', 'integer', ['signed' => false, 'null' => false])
                ->addColumn('item_id', 'integer', ['signed' => false, 'null' => false])
                ->addColumn('tercero_id', 'integer', ['signed' => false, 'null' => false])
                ->addColumn('unidad_id', 'integer', ['signed' => false, 'null' => false])
                ->addColumn('factor_conversion', 'decimal', ['precision' => 12, 'scale' => 4, 'null' => false])
                ->addColumn('es_factor_variable', 'boolean', ['default' => false, 'null' => false])
                ->addColumn('costo_referencial', 'decimal', ['precision' => 12, 'scale' => 4, 'null' => true])
                ->addColumn('codigo_proveedor', 'string', ['limit' => 60, 'null' => true])
                ->addColumn('observaciones', 'string', ['limit' => 160, 'null' => true])
                ->addColumn('estado', 'enum', ['values' => ['ACTIVO', 'INACTIVO'], 'default' => 'ACTIVO', 'null' => false])
                ->addColumn('created_by', 'integer', ['signed' => false, 'null' => true])
                ->addColumn('updated_by', 'integer', ['signed' => false, 'null' => true])
                ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP', 'null' => false])
                ->addColumn('updated_at', 'timestamp', ['null' => true, 'update' => 'CURRENT_TIMESTAMP'])
                ->addIndex(['item_id', 'tercero_id', 'unidad_id'], ['unique' => true, 'name' => 'uq_item_prov_und_triple'])
                ->addIndex(['empresa_id', 'item_id'], ['name' => 'idx_item_prov_und_emp_item'])
                ->addIndex(['empresa_id', 'tercero_id'], ['name' => 'idx_item_prov_und_emp_tercero'])
                ->addIndex(['unidad_id'], ['name' => 'idx_item_prov_und_unidad'])
                ->addForeignKey('empresa_id', 'empresas', 'id', [
                    'delete'     => 'RESTRICT',
                    'update'     => 'CASCADE',
                    'constraint' => 'fk_item_prov_und_empresa_id',
                ])
                ->addForeignKey('item_id', 'items', 'id', [
                    'delete'     => 'CASCADE',
                    'update'     => 'CASCADE',
                    'constraint' => 'fk_item_prov_und_item_id',
                ])
                ->addForeignKey('tercero_id', 'terceros', 'id', [
                    'delete'     => 'RESTRICT',
                    'update'     => 'CASCADE',
                    'constraint' => 'fk_item_prov_und_tercero_id',
                ])
                ->addForeignKey('unidad_id', 'unidades_medida', 'id', [
                    'delete'     => 'RESTRICT',
                    'update'     => 'CASCADE',
                    'constraint' => 'fk_item_prov_und_unidad_id',
                ])
                ->create();
        }

        // 3. Trazabilidad de factor teórico y origen de conversión en movimientos inmutables de Kardex
        if ($this->hasTable('kardex_movimientos')) {
            $kardexMov = $this->table('kardex_movimientos');
            $changed = false;

            if (!$kardexMov->hasColumn('factor_teorico')) {
                $kardexMov->addColumn('factor_teorico', 'decimal', [
                    'precision' => 12,
                    'scale'     => 4,
                    'null'      => true,
                    'after'     => 'factor_conversion',
                ]);
                $changed = true;
            }

            if (!$kardexMov->hasColumn('conversion_origen')) {
                $kardexMov->addColumn('conversion_origen', 'enum', [
                    'values'  => ['BASE', 'ITEM', 'PROVEEDOR', 'MANUAL_VARIABLE'],
                    'default' => 'BASE',
                    'null'    => false,
                    'after'   => 'factor_teorico',
                ]);
                $changed = true;
            }

            if ($changed) {
                $kardexMov->update();
            }
        }
    }

    public function down(): void
    {
        if ($this->hasTable('kardex_movimientos')) {
            $kardexMov = $this->table('kardex_movimientos');
            $changed = false;
            if ($kardexMov->hasColumn('conversion_origen')) {
                $kardexMov->removeColumn('conversion_origen');
                $changed = true;
            }
            if ($kardexMov->hasColumn('factor_teorico')) {
                $kardexMov->removeColumn('factor_teorico');
                $changed = true;
            }
            if ($changed) {
                $kardexMov->update();
            }
        }

        if ($this->hasTable('item_proveedor_unidades')) {
            $this->table('item_proveedor_unidades')->drop()->save();
        }

        if ($this->hasTable('item_unidades')) {
            $itemUnidades = $this->table('item_unidades');
            if ($itemUnidades->hasColumn('es_factor_variable')) {
                $itemUnidades->removeColumn('es_factor_variable')->update();
            }
        }
    }
}
