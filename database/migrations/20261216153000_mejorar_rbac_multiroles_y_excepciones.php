<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class MejorarRbacMultirolesYExcepciones extends AbstractMigration
{
    public function up(): void
    {
        // 1. Extender `usuarios` con documento opcional (desambiguación de homónimos) y `permisos_version` (recarga O(1))
        $usuarios = $this->table('usuarios');
        $usuarios
            ->addColumn('documento_tipo', 'enum', [
                'values' => ['DNI', 'CE', 'PASAPORTE'],
                'null'   => true,
                'after'  => 'apellidos',
            ])
            ->addColumn('documento_numero', 'string', [
                'limit' => 20,
                'null'  => true,
                'after' => 'documento_tipo',
            ])
            ->addColumn('permisos_version', 'integer', [
                'signed'  => false,
                'default' => 1,
                'null'    => false,
                'after'   => 'acceso_todos_almacenes',
            ])
            ->addIndex(['empresa_id', 'documento_tipo', 'documento_numero'], [
                'unique' => true,
                'name'   => 'uq_usuarios_empresa_documento',
            ])
            ->addIndex(['empresa_id', 'nombres', 'apellidos'], [
                'name' => 'idx_usuarios_nombres_apellidos',
            ])
            ->update();

        // 2. Relación N:M Usuario <-> Cargos/Roles (multi-rol con marca de cargo principal)
        $usuarioCargos = $this->table('usuario_cargos', [
            'engine'    => 'InnoDB',
            'collation' => 'utf8mb4_unicode_ci',
        ]);

        $usuarioCargos
            ->addColumn('usuario_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('cargo_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('es_principal', 'boolean', ['default' => false, 'null' => false])
            ->addColumn('created_by', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP', 'null' => false])
            ->addIndex(['usuario_id', 'cargo_id'], ['unique' => true, 'name' => 'uq_usuario_cargos_pair'])
            ->addIndex(['cargo_id'], ['name' => 'idx_usuario_cargos_cargo_id'])
            ->addIndex(['usuario_id', 'es_principal'], ['name' => 'idx_usuario_cargos_principal'])
            ->addForeignKey('usuario_id', 'usuarios', 'id', [
                'delete'     => 'CASCADE',
                'update'     => 'CASCADE',
                'constraint' => 'fk_usuario_cargos_usuario_id',
            ])
            ->addForeignKey('cargo_id', 'cargos', 'id', [
                'delete'     => 'RESTRICT',
                'update'     => 'CASCADE',
                'constraint' => 'fk_usuario_cargos_cargo_id',
            ])
            ->create();

        // Backfill no destructivo desde `usuarios.cargo_id`
        $this->execute(
            'INSERT IGNORE INTO usuario_cargos (usuario_id, cargo_id, es_principal, created_by)
             SELECT id, cargo_id, 1, created_by
             FROM usuarios
             WHERE cargo_id IS NOT NULL'
        );

        // 3. Excepciones individuales de permisos por usuario (PERMITIR / DENEGAR)
        $usuarioPermisos = $this->table('usuario_permisos', [
            'engine'    => 'InnoDB',
            'collation' => 'utf8mb4_unicode_ci',
        ]);

        $usuarioPermisos
            ->addColumn('usuario_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('permiso_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('tipo', 'enum', ['values' => ['PERMITIR', 'DENEGAR'], 'null' => false])
            ->addColumn('motivo', 'string', ['limit' => 200, 'null' => true])
            ->addColumn('created_by', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('updated_by', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP', 'null' => false])
            ->addColumn('updated_at', 'timestamp', ['null' => true, 'update' => 'CURRENT_TIMESTAMP'])
            ->addIndex(['usuario_id', 'permiso_id'], ['unique' => true, 'name' => 'uq_usuario_permisos_pair'])
            ->addIndex(['permiso_id'], ['name' => 'idx_usuario_permisos_permiso_id'])
            ->addIndex(['usuario_id', 'tipo'], ['name' => 'idx_usuario_permisos_tipo'])
            ->addForeignKey('usuario_id', 'usuarios', 'id', [
                'delete'     => 'CASCADE',
                'update'     => 'CASCADE',
                'constraint' => 'fk_usuario_permisos_usuario_id',
            ])
            ->addForeignKey('permiso_id', 'permisos', 'id', [
                'delete'     => 'CASCADE',
                'update'     => 'CASCADE',
                'constraint' => 'fk_usuario_permisos_permiso_id',
            ])
            ->create();
    }

    public function down(): void
    {
        if ($this->hasTable('usuario_permisos')) {
            $this->table('usuario_permisos')->drop()->save();
        }

        if ($this->hasTable('usuario_cargos')) {
            $this->table('usuario_cargos')->drop()->save();
        }

        $usuarios = $this->table('usuarios');
        if ($usuarios->hasIndexByName('uq_usuarios_empresa_documento')) {
            $usuarios->removeIndexByName('uq_usuarios_empresa_documento');
        }
        if ($usuarios->hasIndexByName('idx_usuarios_nombres_apellidos')) {
            $usuarios->removeIndexByName('idx_usuarios_nombres_apellidos');
        }
        if ($usuarios->hasColumn('permisos_version')) {
            $usuarios->removeColumn('permisos_version');
        }
        if ($usuarios->hasColumn('documento_numero')) {
            $usuarios->removeColumn('documento_numero');
        }
        if ($usuarios->hasColumn('documento_tipo')) {
            $usuarios->removeColumn('documento_tipo');
        }
        $usuarios->update();
    }
}
