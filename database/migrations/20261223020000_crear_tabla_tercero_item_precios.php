<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CrearTablaTerceroItemPrecios extends AbstractMigration
{
    public function up(): void
    {
        if (!$this->hasTable('tercero_item_precios')) {
            $table = $this->table('tercero_item_precios', [
                'engine'    => 'InnoDB',
                'collation' => 'utf8mb4_unicode_ci',
            ]);

            $table
                ->addColumn('empresa_id', 'integer', ['signed' => false, 'null' => false])
                ->addColumn('tercero_id', 'integer', ['signed' => false, 'null' => false])
                ->addColumn('item_id', 'integer', ['signed' => false, 'null' => false])
                ->addColumn('precio_pactado', 'decimal', ['precision' => 12, 'scale' => 4, 'null' => false])
                ->addColumn('created_by', 'integer', ['signed' => false, 'null' => true])
                ->addColumn('updated_by', 'integer', ['signed' => false, 'null' => true])
                ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP', 'null' => false])
                ->addColumn('updated_at', 'timestamp', ['null' => true, 'update' => 'CURRENT_TIMESTAMP'])
                ->addIndex(['empresa_id', 'tercero_id', 'item_id'], [
                    'unique' => true,
                    'name'   => 'uq_tercero_item_precio',
                ])
                ->addIndex(['tercero_id'], ['name' => 'idx_tip_tercero_id'])
                ->addIndex(['item_id'], ['name' => 'idx_tip_item_id'])
                ->addForeignKey('empresa_id', 'empresas', 'id', [
                    'delete'     => 'RESTRICT',
                    'update'     => 'CASCADE',
                    'constraint' => 'fk_tip_empresa_id',
                ])
                ->addForeignKey('tercero_id', 'terceros', 'id', [
                    'delete'     => 'CASCADE',
                    'update'     => 'CASCADE',
                    'constraint' => 'fk_tip_tercero_id',
                ])
                ->addForeignKey('item_id', 'items', 'id', [
                    'delete'     => 'RESTRICT',
                    'update'     => 'CASCADE',
                    'constraint' => 'fk_tip_item_id',
                ])
                ->create();
        }
    }

    public function down(): void
    {
        if ($this->hasTable('tercero_item_precios')) {
            $this->table('tercero_item_precios')->drop()->save();
        }
    }
}
