<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AgregarProspectoDatosJsonVentas extends AbstractMigration
{
    public function up(): void
    {
        $table = $this->table('ventas');
        if (!$table->hasColumn('prospecto_datos_json')) {
            $table
                ->addColumn('prospecto_datos_json', 'text', [
                    'null'  => true,
                    'after' => 'prospecto_nombre',
                ])
                ->save();
        }
    }

    public function down(): void
    {
        $table = $this->table('ventas');
        if ($table->hasColumn('prospecto_datos_json')) {
            $table->removeColumn('prospecto_datos_json')->save();
        }
    }
}
