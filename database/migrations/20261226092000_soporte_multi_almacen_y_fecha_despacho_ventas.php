<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class SoporteMultiAlmacenYFechaDespachoVentas extends AbstractMigration
{
    public function up(): void
    {
        if ($this->hasTable('ventas')) {
            $ventas = $this->table('ventas');
            if (!$ventas->hasColumn('fecha_despacho')) {
                $ventas
                    ->addColumn('fecha_despacho', 'date', [
                        'null'  => true,
                        'after' => 'fecha_emision',
                    ])
                    ->update();
            }
        }

        if ($this->hasTable('venta_detalles')) {
            $detalles = $this->table('venta_detalles');
            if (!$detalles->hasColumn('almacen_id')) {
                $detalles
                    ->addColumn('almacen_id', 'integer', [
                        'signed' => false,
                        'null'   => true,
                        'after'  => 'venta_id',
                    ])
                    ->addIndex(['almacen_id'], ['name' => 'idx_venta_det_almacen_id'])
                    ->addForeignKey('almacen_id', 'almacenes', 'id', [
                        'delete'     => 'RESTRICT',
                        'update'     => 'CASCADE',
                        'constraint' => 'fk_venta_det_almacen_id',
                    ])
                    ->update();
            }
        }
    }

    public function down(): void
    {
        if ($this->hasTable('venta_detalles')) {
            $detalles = $this->table('venta_detalles');
            if ($detalles->hasColumn('almacen_id')) {
                if ($detalles->hasForeignKey('almacen_id')) {
                    $detalles->dropForeignKey('almacen_id');
                }
                if ($detalles->hasIndexByName('idx_venta_det_almacen_id')) {
                    $detalles->removeIndexByName('idx_venta_det_almacen_id');
                }
                $detalles->removeColumn('almacen_id')->update();
            }
        }

        if ($this->hasTable('ventas')) {
            $ventas = $this->table('ventas');
            if ($ventas->hasColumn('fecha_despacho')) {
                $ventas->removeColumn('fecha_despacho')->update();
            }
        }
    }
}
