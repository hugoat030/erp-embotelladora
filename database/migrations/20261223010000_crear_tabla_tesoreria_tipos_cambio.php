<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CrearTablaTesoreriaTiposCambio extends AbstractMigration
{
    public function up(): void
    {
        if (!$this->hasTable('tesoreria_tipos_cambio')) {
            $table = $this->table('tesoreria_tipos_cambio', [
                'engine'    => 'InnoDB',
                'collation' => 'utf8mb4_unicode_ci',
            ]);

            $table
                ->addColumn('empresa_id', 'integer', ['signed' => false, 'null' => false])
                ->addColumn('moneda', 'enum', [
                    'values'  => ['USD'],
                    'default' => 'USD',
                    'null'    => false,
                ])
                ->addColumn('fecha', 'date', ['null' => false])
                ->addColumn('tipo_cambio_compra', 'decimal', ['precision' => 10, 'scale' => 4, 'default' => 3.7000, 'null' => false])
                ->addColumn('tipo_cambio_venta', 'decimal', ['precision' => 10, 'scale' => 4, 'default' => 3.7500, 'null' => false])
                ->addColumn('created_by', 'integer', ['signed' => false, 'null' => true])
                ->addColumn('updated_by', 'integer', ['signed' => false, 'null' => true])
                ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP', 'null' => false])
                ->addColumn('updated_at', 'timestamp', ['null' => true, 'update' => 'CURRENT_TIMESTAMP'])
                ->addIndex(['empresa_id', 'moneda', 'fecha'], ['unique' => true, 'name' => 'uq_tes_tc_emp_mon_fecha'])
                ->addForeignKey('empresa_id', 'empresas', 'id', [
                    'delete'     => 'RESTRICT',
                    'update'     => 'CASCADE',
                    'constraint' => 'fk_tes_tc_empresa_id',
                ])
                ->create();

            if ($this->hasTable('empresas')) {
                $this->execute(
                    "INSERT IGNORE INTO tesoreria_tipos_cambio (empresa_id, moneda, fecha, tipo_cambio_compra, tipo_cambio_venta, created_by)
                     SELECT id, 'USD', CURDATE(), 3.7000, 3.7500, 1
                     FROM empresas
                     WHERE deleted_at IS NULL"
                );
            }
        }
    }

    public function down(): void
    {
        if ($this->hasTable('tesoreria_tipos_cambio')) {
            $this->table('tesoreria_tipos_cambio')->drop()->save();
        }
    }
}
