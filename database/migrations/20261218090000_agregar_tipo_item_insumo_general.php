<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AgregarTipoItemInsumoGeneral extends AbstractMigration
{
    public function up(): void
    {
        if ($this->hasTable('items')) {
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

    public function down(): void
    {
        if ($this->hasTable('items')) {
            // Reasignar registros de respaldo antes de retirar el valor del ENUM
            $this->execute("UPDATE items SET tipo_item = 'MATERIA_PRIMA' WHERE tipo_item = 'INSUMO_GENERAL'");

            $this->table('items')
                ->changeColumn('tipo_item', 'enum', [
                    'values'  => [
                        'MATERIA_PRIMA',
                        'SEMIELABORADO',
                        'PRODUCTO_TERMINADO',
                        'ENVASE_RETORNABLE',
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
