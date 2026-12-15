<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CrearTablaBrandingConfig extends AbstractMigration
{
    public function change(): void
    {
        $table = $this->table('branding_config', [
            'engine'    => 'InnoDB',
            'collation' => 'utf8mb4_unicode_ci',
        ]);

        $table
            ->addColumn('empresa_id', 'integer', ['signed' => false, 'default' => 1, 'null' => false])
            ->addColumn('nombre_comercial', 'string', ['limit' => 120, 'null' => false])
            ->addColumn('razon_social', 'string', ['limit' => 180, 'null' => true])
            ->addColumn('ruc', 'string', ['limit' => 11, 'null' => true])
            ->addColumn('direccion_fiscal', 'string', ['limit' => 255, 'null' => true])
            ->addColumn('subtitulo_login', 'string', ['limit' => 180, 'null' => true])
            ->addColumn('pie_login', 'string', ['limit' => 200, 'null' => true])
            ->addColumn('soporte_nombre', 'string', ['limit' => 120, 'null' => true])
            ->addColumn('soporte_telefono', 'string', ['limit' => 25, 'null' => true])
            ->addColumn('soporte_correo', 'string', ['limit' => 120, 'null' => true])
            ->addColumn('soporte_horario', 'string', ['limit' => 120, 'null' => true])
            ->addColumn('logo_path', 'string', ['limit' => 255, 'null' => true])
            ->addColumn('login_bg_path', 'string', ['limit' => 255, 'null' => true])
            ->addColumn('favicon_path', 'string', ['limit' => 255, 'null' => true])
            ->addColumn('session_timeout_minutes', 'integer', ['signed' => false, 'default' => 30, 'null' => false])
            ->addColumn('created_by', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('updated_by', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP', 'null' => false])
            ->addColumn('updated_at', 'timestamp', ['null' => true, 'update' => 'CURRENT_TIMESTAMP'])
            ->addColumn('deleted_at', 'timestamp', ['null' => true])
            ->addIndex(['empresa_id'], ['unique' => true, 'name' => 'uq_branding_config_empresa_id'])
            ->addIndex(['deleted_at'], ['name' => 'idx_branding_config_deleted_at'])
            ->create();
    }
}
