<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AgregarIdempotencyKeyTesoreriaMovimientos extends AbstractMigration
{
    public function up(): void
    {
        if (!$this->hasTable('tesoreria_movimientos')) {
            return;
        }

        $table = $this->table('tesoreria_movimientos');
        if (!$table->hasColumn('idempotency_key')) {
            $table
                ->addColumn('idempotency_key', 'string', [
                    'limit' => 64,
                    'null'  => true,
                    'after' => 'codigo_movimiento',
                ])
                ->addIndex(['empresa_id', 'idempotency_key'], [
                    'unique' => true,
                    'name'   => 'uq_tes_mov_emp_idemp',
                ])
                ->update();
        }
    }

    public function down(): void
    {
        if (!$this->hasTable('tesoreria_movimientos')) {
            return;
        }

        $table = $this->table('tesoreria_movimientos');
        if ($table->hasIndexByName('uq_tes_mov_emp_idemp')) {
            $table->removeIndexByName('uq_tes_mov_emp_idemp')->update();
        }
        if ($table->hasColumn('idempotency_key')) {
            $table->removeColumn('idempotency_key')->update();
        }
    }
}
