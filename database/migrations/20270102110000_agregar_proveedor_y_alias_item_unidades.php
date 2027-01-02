<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AgregarProveedorYAliasItemUnidades extends AbstractMigration
{
    public function up(): void
    {
        if (!$this->hasTable('item_unidades')) {
            return;
        }

        $table = $this->table('item_unidades');

        // 1. Agregar tercero_id opcional (NULL = presentación general; >0 = presentación habitual de proveedor)
        if (!$table->hasColumn('tercero_id')) {
            $table->addColumn('tercero_id', 'integer', [
                'signed' => false,
                'null'   => true,
                'after'  => 'item_id',
            ])->update();
        }

        // 2. Ampliar etiqueta a 120 caracteres para alias comerciales de proveedor (ej. TAPA FENIX - CAJA X 5200)
        if ($table->hasColumn('etiqueta')) {
            $table->changeColumn('etiqueta', 'string', [
                'limit' => 120,
                'null'  => true,
            ])->update();
        } else {
            $table->addColumn('etiqueta', 'string', [
                'limit' => 120,
                'null'  => true,
                'after' => 'unidad_id',
            ])->update();
        }

        // 3. Crear índice normal (no único) con item_id al inicio antes de retirar el UNIQUE anterior
        //    para preservar el respaldo de fk_item_unidades_item_id en InnoDB y permitir que 2 proveedores
        //    usen el mismo factor con distinto alias (o conservar filas INACTIVO históricas).
        if (!$table->hasIndexByName('idx_item_unidades_item_und_factor')) {
            $table->addIndex(['item_id', 'unidad_id', 'factor_conversion'], [
                'unique' => false,
                'name'   => 'idx_item_unidades_item_und_factor',
            ])->update();
        }

        if ($table->hasIndexByName('uq_item_unidades_item_und_factor')) {
            $table->removeIndexByName('uq_item_unidades_item_und_factor')->update();
        }

        // 4. Índice y llave foránea hacia terceros (ON DELETE SET NULL para nunca bloquear ni romper historial)
        if (!$table->hasIndexByName('idx_item_unidades_tercero_id')) {
            $table->addIndex(['tercero_id'], [
                'name' => 'idx_item_unidades_tercero_id',
            ])->update();
        }

        if ($this->hasTable('terceros') && !$table->hasForeignKey('tercero_id')) {
            $table->addForeignKey('tercero_id', 'terceros', 'id', [
                'delete'     => 'SET_NULL',
                'update'     => 'CASCADE',
                'constraint' => 'fk_item_unidades_tercero_id',
            ])->update();
        }
    }

    public function down(): void
    {
        if (!$this->hasTable('item_unidades')) {
            return;
        }

        $table = $this->table('item_unidades');

        if ($table->hasForeignKey('tercero_id')) {
            $table->dropForeignKey('tercero_id')->update();
        }

        if ($table->hasIndexByName('idx_item_unidades_tercero_id')) {
            $table->removeIndexByName('idx_item_unidades_tercero_id')->update();
        }

        if ($table->hasColumn('tercero_id')) {
            $table->removeColumn('tercero_id')->update();
        }
    }
}
