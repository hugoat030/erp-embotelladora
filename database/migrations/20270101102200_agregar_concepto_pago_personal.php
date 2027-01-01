<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AgregarConceptoPagoPersonal extends AbstractMigration
{
    public function up(): void
    {
        if (!$this->hasTable('tesoreria_conceptos') || !$this->hasTable('empresas')) {
            return;
        }

        $this->execute(
            "INSERT INTO tesoreria_conceptos (
                empresa_id, codigo, nombre, tipo_flujo, es_sistema, estado, created_by
             )
             SELECT e.id, 'PAGO_PERSONAL', 'Pago al personal / Planilla', 'EGRESO', 0, 'ACTIVO', 1
             FROM empresas e
             WHERE e.deleted_at IS NULL
               AND NOT EXISTS (
                   SELECT 1
                   FROM tesoreria_conceptos tc
                   WHERE tc.empresa_id = e.id
                     AND tc.codigo = 'PAGO_PERSONAL'
                     AND tc.deleted_at IS NULL
               )"
        );
    }

    public function down(): void
    {
        if (!$this->hasTable('tesoreria_conceptos')) {
            return;
        }

        $this->execute(
            "DELETE FROM tesoreria_conceptos
             WHERE codigo = 'PAGO_PERSONAL'
               AND es_sistema = 0
               AND id NOT IN (SELECT DISTINCT concepto_id FROM tesoreria_movimientos WHERE concepto_id IS NOT NULL)
               AND id NOT IN (SELECT DISTINCT concepto_id FROM compras WHERE concepto_id IS NOT NULL)"
        );
    }
}
