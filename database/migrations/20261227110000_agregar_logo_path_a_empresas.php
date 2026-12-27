<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AgregarLogoPathAEmpresas extends AbstractMigration
{
    public function up(): void
    {
        if (!$this->hasTable('empresas')) {
            return;
        }

        $table = $this->table('empresas');
        if (!$table->hasColumn('logo_path')) {
            $table->addColumn('logo_path', 'string', [
                'limit' => 255,
                'null'  => true,
                'after' => 'correo',
            ])->update();
        }

        if ($this->hasTable('branding_config')) {
            $this->execute(
                "UPDATE empresas e
                 INNER JOIN branding_config b
                    ON b.empresa_id = e.id
                   AND b.deleted_at IS NULL
                 SET e.logo_path = b.logo_path
                 WHERE e.es_principal = 1
                   AND e.deleted_at IS NULL
                   AND (e.logo_path IS NULL OR e.logo_path = '')
                   AND b.logo_path IS NOT NULL
                   AND b.logo_path <> ''"
            );
        }
    }

    public function down(): void
    {
        if (!$this->hasTable('empresas')) {
            return;
        }

        $table = $this->table('empresas');
        if ($table->hasColumn('logo_path')) {
            $table->removeColumn('logo_path')->update();
        }
    }
}
