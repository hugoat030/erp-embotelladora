<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AgregarVoucherPathTesoreriaMovimientos extends AbstractMigration
{
    public function up(): void
    {
        if (!$this->hasTable('tesoreria_movimientos')) {
            return;
        }

        $table = $this->table('tesoreria_movimientos');
        if (!$table->hasColumn('voucher_path')) {
            $table
                ->addColumn('voucher_path', 'string', [
                    'limit' => 255,
                    'null'  => true,
                    'after' => 'numero_operacion',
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
        if ($table->hasColumn('voucher_path')) {
            $table->removeColumn('voucher_path')->update();
        }
    }
}
