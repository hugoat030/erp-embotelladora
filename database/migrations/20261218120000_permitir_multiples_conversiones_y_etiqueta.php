<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class PermitirMultiplesConversionesYEtiqueta extends AbstractMigration
{
    public function up(): void
    {
        if (!$this->hasTable('item_unidades')) {
            return;
        }

        $table = $this->table('item_unidades');

        if (!$table->hasColumn('etiqueta')) {
            $table->addColumn('etiqueta', 'string', [
                'limit' => 60,
                'null'  => true,
                'after' => 'unidad_id',
            ])->update();
        }

        // Crear el nuevo índice compuesto (con item_id al inicio) ANTES de quitar el anterior
        // para preservar el respaldo de la llave foránea fk_item_unidades_item_id en InnoDB.
        if (!$table->hasIndexByName('uq_item_unidades_item_und_factor')) {
            $table->addIndex(['item_id', 'unidad_id', 'factor_conversion'], [
                'unique' => true,
                'name'   => 'uq_item_unidades_item_und_factor',
            ])->update();
        }

        if ($table->hasIndexByName('uq_item_unidades_pair')) {
            $table->removeIndexByName('uq_item_unidades_pair')->update();
        }
    }

    public function down(): void
    {
        if (!$this->hasTable('item_unidades')) {
            return;
        }

        $table = $this->table('item_unidades');

        if (!$table->hasIndexByName('uq_item_unidades_pair')) {
            $table->addIndex(['item_id', 'unidad_id'], [
                'unique' => true,
                'name'   => 'uq_item_unidades_pair',
            ])->update();
        }

        if ($table->hasIndexByName('uq_item_unidades_item_und_factor')) {
            $table->removeIndexByName('uq_item_unidades_item_und_factor')->update();
        }

        if ($table->hasColumn('etiqueta')) {
            $table->removeColumn('etiqueta')->update();
        }
    }
}
