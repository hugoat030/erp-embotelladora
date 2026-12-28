<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class SoporteMultiAlmacenFechaRecepcionYMonedaCompras extends AbstractMigration
{
    public function up(): void
    {
        if ($this->hasTable('compras')) {
            $compras = $this->table('compras');
            $changed = false;

            if (!$compras->hasColumn('fecha_recepcion')) {
                $compras->addColumn('fecha_recepcion', 'date', [
                    'null'  => true,
                    'after' => 'fecha_emision',
                ]);
                $changed = true;
            }

            if (!$compras->hasColumn('tipo_cambio_snapshot')) {
                $compras->addColumn('tipo_cambio_snapshot', 'decimal', [
                    'precision' => 12,
                    'scale'     => 4,
                    'default'   => 1.0000,
                    'null'      => false,
                    'after'     => 'moneda',
                ]);
                $changed = true;
            }

            if (!$compras->hasColumn('total_pen')) {
                $compras->addColumn('total_pen', 'decimal', [
                    'precision' => 12,
                    'scale'     => 2,
                    'default'   => 0.00,
                    'null'      => false,
                    'after'     => 'total',
                ]);
                $changed = true;
            }

            if ($changed) {
                $compras->update();
            }

            $this->execute("UPDATE compras SET total_pen = total WHERE moneda = 'PEN' AND total_pen = 0 AND total > 0");
            $this->execute("UPDATE compras SET fecha_recepcion = fecha_emision WHERE estado = 'CONFIRMADO' AND fecha_recepcion IS NULL");
        }

        if ($this->hasTable('compra_detalles')) {
            $detalles = $this->table('compra_detalles');
            if (!$detalles->hasColumn('almacen_id')) {
                $detalles
                    ->addColumn('almacen_id', 'integer', [
                        'signed' => false,
                        'null'   => true,
                        'after'  => 'compra_id',
                    ])
                    ->addIndex(['almacen_id'], ['name' => 'idx_compra_det_almacen_id'])
                    ->addForeignKey('almacen_id', 'almacenes', 'id', [
                        'delete'     => 'RESTRICT',
                        'update'     => 'CASCADE',
                        'constraint' => 'fk_compra_det_almacen_id',
                    ])
                    ->update();
            }
        }
    }

    public function down(): void
    {
        if ($this->hasTable('compra_detalles')) {
            $detalles = $this->table('compra_detalles');
            if ($detalles->hasColumn('almacen_id')) {
                if ($detalles->hasForeignKey('almacen_id')) {
                    $detalles->dropForeignKey('almacen_id');
                }
                if ($detalles->hasIndexByName('idx_compra_det_almacen_id')) {
                    $detalles->removeIndexByName('idx_compra_det_almacen_id');
                }
                $detalles->removeColumn('almacen_id')->update();
            }
        }

        if ($this->hasTable('compras')) {
            $compras = $this->table('compras');
            foreach (['total_pen', 'tipo_cambio_snapshot', 'fecha_recepcion'] as $col) {
                if ($compras->hasColumn($col)) {
                    $compras->removeColumn($col);
                }
            }
            $compras->update();
        }
    }
}
