<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CrearTablasPermisosRbac extends AbstractMigration
{
    public function change(): void
    {
        // 1. Extender `cargos` con bandera de sistema (protección anti-lockout) y versión de permisos para recarga en vivo
        $cargos = $this->table('cargos');
        $cargos
            ->addColumn('es_sistema', 'boolean', [
                'default' => false,
                'null'    => false,
                'after'   => 'descripcion',
            ])
            ->addColumn('permisos_version', 'integer', [
                'signed'  => false,
                'default' => 1,
                'null'    => false,
                'after'   => 'es_sistema',
            ])
            ->update();

        // 2. Catálogo maestro de permisos granulares (`modulo.recurso.accion`)
        $permisos = $this->table('permisos', [
            'engine'    => 'InnoDB',
            'collation' => 'utf8mb4_unicode_ci',
        ]);

        $permisos
            ->addColumn('modulo', 'string', ['limit' => 40, 'null' => false])
            ->addColumn('modulo_nombre', 'string', ['limit' => 60, 'null' => false])
            ->addColumn('recurso', 'string', ['limit' => 50, 'null' => false])
            ->addColumn('recurso_nombre', 'string', ['limit' => 80, 'null' => false])
            ->addColumn('accion', 'string', ['limit' => 40, 'null' => false])
            ->addColumn('accion_nombre', 'string', ['limit' => 60, 'null' => false])
            ->addColumn('codigo', 'string', ['limit' => 100, 'null' => false])
            ->addColumn('descripcion', 'string', ['limit' => 200, 'null' => true])
            ->addColumn('orden', 'integer', ['signed' => false, 'default' => 0, 'null' => false])
            ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP', 'null' => false])
            ->addIndex(['codigo'], ['unique' => true, 'name' => 'uq_permisos_codigo'])
            ->addIndex(['modulo', 'recurso'], ['name' => 'idx_permisos_modulo_recurso'])
            ->addIndex(['orden'], ['name' => 'idx_permisos_orden'])
            ->create();

        // 3. Relación N:M entre cargos y permisos (matriz RBAC)
        $cargoPermisos = $this->table('cargo_permisos', [
            'engine'    => 'InnoDB',
            'collation' => 'utf8mb4_unicode_ci',
        ]);

        $cargoPermisos
            ->addColumn('cargo_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('permiso_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('created_by', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP', 'null' => false])
            ->addIndex(['cargo_id', 'permiso_id'], ['unique' => true, 'name' => 'uq_cargo_permisos_pair'])
            ->addIndex(['permiso_id'], ['name' => 'idx_cargo_permisos_permiso_id'])
            ->addForeignKey('cargo_id', 'cargos', 'id', [
                'delete'     => 'CASCADE',
                'update'     => 'CASCADE',
                'constraint' => 'fk_cargo_permisos_cargo_id',
            ])
            ->addForeignKey('permiso_id', 'permisos', 'id', [
                'delete'     => 'CASCADE',
                'update'     => 'CASCADE',
                'constraint' => 'fk_cargo_permisos_permiso_id',
            ])
            ->create();
    }
}
