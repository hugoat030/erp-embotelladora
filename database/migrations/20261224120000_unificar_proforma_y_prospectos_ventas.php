<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class UnificarProformaYProspectosVentas extends AbstractMigration
{
    public function up(): void
    {
        $table = $this->table('ventas');

        if ($table->hasForeignKey('tercero_id')) {
            $table->dropForeignKey('tercero_id')->save();
        }

        $table = $this->table('ventas');
        $table
            ->changeColumn('tercero_id', 'integer', [
                'signed' => false,
                'null'   => true,
            ]);

        if (!$table->hasColumn('prospecto_tipo_doc')) {
            $table->addColumn('prospecto_tipo_doc', 'string', [
                'limit' => 10,
                'null'  => true,
                'after' => 'tercero_id',
            ]);
        }

        if (!$table->hasColumn('prospecto_documento')) {
            $table->addColumn('prospecto_documento', 'string', [
                'limit' => 20,
                'null'  => true,
                'after' => 'prospecto_tipo_doc',
            ]);
        }

        if (!$table->hasColumn('prospecto_nombre')) {
            $table->addColumn('prospecto_nombre', 'string', [
                'limit' => 200,
                'null'  => true,
                'after' => 'prospecto_documento',
            ]);
        }

        $table
            ->addForeignKey('tercero_id', 'terceros', 'id', [
                'delete'     => 'RESTRICT',
                'update'     => 'CASCADE',
                'constraint' => 'fk_ventas_tercero_id',
            ])
            ->save();
    }

    public function down(): void
    {
        $table = $this->table('ventas');

        if ($table->hasForeignKey('tercero_id')) {
            $table->dropForeignKey('tercero_id')->save();
        }

        $table = $this->table('ventas');

        if ($table->hasColumn('prospecto_nombre')) {
            $table->removeColumn('prospecto_nombre');
        }
        if ($table->hasColumn('prospecto_documento')) {
            $table->removeColumn('prospecto_documento');
        }
        if ($table->hasColumn('prospecto_tipo_doc')) {
            $table->removeColumn('prospecto_tipo_doc');
        }

        $table
            ->changeColumn('tercero_id', 'integer', [
                'signed' => false,
                'null'   => false,
            ])
            ->addForeignKey('tercero_id', 'terceros', 'id', [
                'delete'     => 'RESTRICT',
                'update'     => 'CASCADE',
                'constraint' => 'fk_ventas_tercero_id',
            ])
            ->save();
    }
}
