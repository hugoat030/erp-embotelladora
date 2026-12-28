<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AgregarSinDocATerceros extends AbstractMigration
{
    public function up(): void
    {
        if (!$this->hasTable('terceros')) {
            return;
        }

        // 1. Ampliar ENUM tipo_documento para incluir 'SIN_DOC' y permitir numero_documento NULL
        $this->execute(
            "ALTER TABLE terceros
             MODIFY COLUMN tipo_documento ENUM('DNI', 'RUC', 'CE', 'PASAPORTE', 'SIN_DOC') NOT NULL DEFAULT 'DNI',
             MODIFY COLUMN numero_documento VARCHAR(20) NULL"
        );

        $table = $this->table('terceros');

        // 2. Código interno correlativo único (ej. CLI-000123) para terceros sin documento fiscal
        if (!$table->hasColumn('codigo_interno')) {
            $table->addColumn('codigo_interno', 'string', [
                'limit' => 20,
                'null'  => true,
                'after' => 'numero_documento',
            ]);
        }

        // 3. Indicador explícito de regularización fiscal pendiente
        if (!$table->hasColumn('requiere_regularizacion_fiscal')) {
            $table->addColumn('requiere_regularizacion_fiscal', 'boolean', [
                'default' => false,
                'null'    => false,
                'after'   => 'codigo_interno',
            ]);
        }

        $table->update();

        // 4. Índices de unicidad y filtrado operativo
        $table = $this->table('terceros');
        if (!$table->hasIndexByName('uq_terceros_empresa_codigo_interno')) {
            $table->addIndex(['empresa_id', 'codigo_interno'], [
                'unique' => true,
                'name'   => 'uq_terceros_empresa_codigo_interno',
            ]);
        }

        if (!$table->hasIndexByName('idx_terceros_empresa_reg_fiscal')) {
            $table->addIndex(['empresa_id', 'requiere_regularizacion_fiscal', 'deleted_at'], [
                'name' => 'idx_terceros_empresa_reg_fiscal',
            ]);
        }

        $table->update();
    }

    public function down(): void
    {
        if (!$this->hasTable('terceros')) {
            return;
        }

        $table = $this->table('terceros');

        if ($table->hasIndexByName('idx_terceros_empresa_reg_fiscal')) {
            $table->removeIndexByName('idx_terceros_empresa_reg_fiscal');
        }
        if ($table->hasIndexByName('uq_terceros_empresa_codigo_interno')) {
            $table->removeIndexByName('uq_terceros_empresa_codigo_interno');
        }
        if ($table->hasColumn('requiere_regularizacion_fiscal')) {
            $table->removeColumn('requiere_regularizacion_fiscal');
        }

        $table->update();

        // Evitar fallos si existieran registros SIN_DOC al revertir la migración
        $this->execute(
            "UPDATE terceros
             SET numero_documento = COALESCE(NULLIF(codigo_interno, ''), CONCAT('SD-', id)),
                 tipo_documento = 'CE'
             WHERE tipo_documento = 'SIN_DOC' OR numero_documento IS NULL"
        );

        $table = $this->table('terceros');
        if ($table->hasColumn('codigo_interno')) {
            $table->removeColumn('codigo_interno');
            $table->update();
        }

        $this->execute(
            "ALTER TABLE terceros
             MODIFY COLUMN tipo_documento ENUM('DNI', 'RUC', 'CE', 'PASAPORTE') NOT NULL DEFAULT 'DNI',
             MODIFY COLUMN numero_documento VARCHAR(20) NOT NULL"
        );
    }
}
