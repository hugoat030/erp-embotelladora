<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AgregarTipoLineaBonificacionVentaDetalles extends AbstractMigration
{
    public function up(): void
    {
        if (!$this->hasTable('venta_detalles')) {
            return;
        }
        $t = $this->table('venta_detalles');
        $changed = false;

        if (!$t->hasColumn('tipo_linea')) {
            $t->addColumn('tipo_linea', 'enum', [
                'values'  => ['REGULAR', 'PROMO_BONIFICACION'],
                'default' => 'REGULAR',
                'null'    => false,
                'after'   => 'cantidad_bonificada',
            ]);
            $changed = true;
        }

        if (!$t->hasColumn('motivo_bonificacion')) {
            $t->addColumn('motivo_bonificacion', 'string', [
                'limit' => 255,
                'null'  => true,
                'after' => 'tipo_linea',
            ]);
            $changed = true;
        }

        if ($changed) {
            $t->update();
        }
    }

    public function down(): void
    {
        if (!$this->hasTable('venta_detalles')) {
            return;
        }
        $t = $this->table('venta_detalles');
        if ($t->hasColumn('motivo_bonificacion')) {
            $t->removeColumn('motivo_bonificacion');
        }
        if ($t->hasColumn('tipo_linea')) {
            $t->removeColumn('tipo_linea');
        }
        $t->update();
    }
}
