<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AgregarBonificacionYNoAplicaComprasVentas extends AbstractMigration
{
    public function up(): void
    {
        foreach (['compras', 'ventas'] as $tabla) {
            if (!$this->hasTable($tabla)) {
                continue;
            }
            $t = $this->table($tabla);
            $changed = false;

            if (!$t->hasColumn('es_bonificacion')) {
                $t->addColumn('es_bonificacion', 'boolean', [
                    'default' => false,
                    'null'    => false,
                    'after'   => 'estado_pago',
                ]);
                $changed = true;
            }

            if (!$t->hasColumn('motivo_bonificacion')) {
                $t->addColumn('motivo_bonificacion', 'string', [
                    'limit' => 255,
                    'null'  => true,
                    'after' => 'es_bonificacion',
                ]);
                $changed = true;
            }

            if ($t->hasColumn('estado_pago')) {
                $t->changeColumn('estado_pago', 'enum', [
                    'values'  => ['PENDIENTE', 'PARCIAL', 'PAGADO', 'NO_APLICA'],
                    'default' => 'PENDIENTE',
                    'null'    => false,
                ]);
                $changed = true;
            }

            if ($changed) {
                $t->update();
            }
        }
    }

    public function down(): void
    {
        foreach (['compras', 'ventas'] as $tabla) {
            if (!$this->hasTable($tabla)) {
                continue;
            }
            $t = $this->table($tabla);
            if ($t->hasColumn('motivo_bonificacion')) {
                $t->removeColumn('motivo_bonificacion');
            }
            if ($t->hasColumn('es_bonificacion')) {
                $t->removeColumn('es_bonificacion');
            }
            if ($t->hasColumn('estado_pago')) {
                $this->execute("UPDATE {$tabla} SET estado_pago = 'PENDIENTE' WHERE estado_pago = 'NO_APLICA'");
                $t->changeColumn('estado_pago', 'enum', [
                    'values'  => ['PENDIENTE', 'PARCIAL', 'PAGADO'],
                    'default' => 'PENDIENTE',
                    'null'    => false,
                ]);
            }
            $t->update();
        }
    }
}
