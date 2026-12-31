<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AgregarTipoItemMaterialEmpaque extends AbstractMigration
{
    public function up(): void
    {
        if ($this->hasTable('items')) {
            $this->table('items')
                ->changeColumn('tipo_item', 'enum', [
                    'values'  => [
                        'MATERIA_PRIMA',
                        'MATERIAL_EMPAQUE',
                        'SEMIELABORADO',
                        'PRODUCTO_TERMINADO',
                        'ENVASE_RETORNABLE',
                        'INSUMO_GENERAL',
                        'MERCADERIA',
                        'SERVICIO',
                    ],
                    'default' => 'PRODUCTO_TERMINADO',
                    'null'    => false,
                ])
                ->update();
        }
    }

    public function down(): void
    {
        if ($this->hasTable('items')) {
            // Reasignar registros de respaldo antes de retirar el valor del ENUM
            $this->execute("UPDATE items SET tipo_item = 'INSUMO_GENERAL' WHERE tipo_item = 'MATERIAL_EMPAQUE'");

            $this->table('items')
                ->changeColumn('tipo_item', 'enum', [
                    'values'  => [
                        'MATERIA_PRIMA',
                        'SEMIELABORADO',
                        'PRODUCTO_TERMINADO',
                        'ENVASE_RETORNABLE',
                        'INSUMO_GENERAL',
                        'MERCADERIA',
                        'SERVICIO',
                    ],
                    'default' => 'PRODUCTO_TERMINADO',
                    'null'    => false,
                ])
                ->update();
        }
    }
}
