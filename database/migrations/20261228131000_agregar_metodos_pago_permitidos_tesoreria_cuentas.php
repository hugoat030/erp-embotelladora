<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AgregarMetodosPagoPermitidosTesoreriaCuentas extends AbstractMigration
{
    public function up(): void
    {
        if (!$this->hasTable('tesoreria_cuentas')) {
            return;
        }

        $table = $this->table('tesoreria_cuentas');
        if (!$table->hasColumn('metodos_pago_permitidos')) {
            $table->addColumn('metodos_pago_permitidos', 'json', [
                'null'  => true,
                'after' => 'cci',
            ])->update();
        }

        $this->execute(
            "UPDATE tesoreria_cuentas
             SET metodos_pago_permitidos = CASE tipo
                 WHEN 'CAJA_EFECTIVO' THEN '[\"EFECTIVO\"]'
                 WHEN 'BILLETERA_DIGITAL' THEN '[\"YAPE_PLIN\"]'
                 WHEN 'CUENTA_BANCARIA' THEN '[\"TRANSFERENCIA\",\"DEPOSITO\",\"YAPE_PLIN\",\"CHEQUE\"]'
                 WHEN 'POS_TARJETA' THEN '[\"TARJETA\"]'
                 ELSE '[\"EFECTIVO\"]'
             END
             WHERE metodos_pago_permitidos IS NULL"
        );
    }

    public function down(): void
    {
        if (!$this->hasTable('tesoreria_cuentas')) {
            return;
        }

        $table = $this->table('tesoreria_cuentas');
        if ($table->hasColumn('metodos_pago_permitidos')) {
            $table->removeColumn('metodos_pago_permitidos')->update();
        }
    }
}
