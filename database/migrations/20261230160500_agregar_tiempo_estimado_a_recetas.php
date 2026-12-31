<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AgregarTiempoEstimadoARecetas extends AbstractMigration
{
    public function up(): void
    {
        if (!$this->hasTable('recetas')) {
            return;
        }

        $table = $this->table('recetas');
        if (!$table->hasColumn('tiempo_estimado_minutos')) {
            $table->addColumn('tiempo_estimado_minutos', 'integer', [
                'signed' => false,
                'null'   => true,
                'after'  => 'rendimiento_cantidad_base',
            ]);
        }
        if (!$table->hasColumn('tiempo_estimado_base')) {
            $table->addColumn('tiempo_estimado_base', 'enum', [
                'values'  => ['LOTE', 'UNIDAD_BASE'],
                'default' => 'LOTE',
                'null'    => false,
                'after'   => 'tiempo_estimado_minutos',
            ]);
        }
        $table->update();
    }

    public function down(): void
    {
        if (!$this->hasTable('recetas')) {
            return;
        }

        $table = $this->table('recetas');
        if ($table->hasColumn('tiempo_estimado_base')) {
            $table->removeColumn('tiempo_estimado_base');
        }
        if ($table->hasColumn('tiempo_estimado_minutos')) {
            $table->removeColumn('tiempo_estimado_minutos');
        }
        $table->update();
    }
}
