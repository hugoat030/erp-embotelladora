<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class EliminarTipoIndustrialAlmacenes extends AbstractMigration
{
    public function up(): void
    {
        if (!$this->hasTable('almacenes')) {
            return;
        }

        $table = $this->table('almacenes');

        if ($table->hasIndexByName('idx_almacenes_tipo_industrial')) {
            $table->removeIndexByName('idx_almacenes_tipo_industrial')->save();
        }

        if ($table->hasColumn('tipo_industrial')) {
            $table->removeColumn('tipo_industrial')->update();
        }
    }

    public function down(): void
    {
        if (!$this->hasTable('almacenes')) {
            return;
        }

        $table = $this->table('almacenes');

        if (!$table->hasColumn('tipo_industrial')) {
            $table->addColumn('tipo_industrial', 'enum', [
                'values'  => [
                    'MATERIA_PRIMA',
                    'SEMIELABORADO',
                    'PRODUCTO_TERMINADO',
                    'ENVASE_RETORNABLE',
                    'INSUMOS_GENERALES',
                    'MERMA_CUARENTENA',
                ],
                'default' => 'PRODUCTO_TERMINADO',
                'null'    => false,
                'after'   => 'nombre',
            ])->update();
        }

        if (!$table->hasIndexByName('idx_almacenes_tipo_industrial')) {
            $table->addIndex(['tipo_industrial'], ['name' => 'idx_almacenes_tipo_industrial'])->save();
        }
    }
}
