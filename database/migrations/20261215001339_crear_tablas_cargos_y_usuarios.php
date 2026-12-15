<?php

declare(strict_types=1);

use Phinx\Db\Adapter\MysqlAdapter;
use Phinx\Migration\AbstractMigration;

final class CrearTablasCargosYUsuarios extends AbstractMigration
{
    public function change(): void
    {
        // Tabla de cargos / roles RBAC del ERP
        $cargos = $this->table('cargos', [
            'engine'    => 'InnoDB',
            'collation' => 'utf8mb4_unicode_ci',
        ]);

        $cargos
            ->addColumn('empresa_id', 'integer', ['signed' => false, 'default' => 1, 'null' => false])
            ->addColumn('codigo', 'string', ['limit' => 50, 'null' => false])
            ->addColumn('nombre', 'string', ['limit' => 80, 'null' => false])
            ->addColumn('descripcion', 'string', ['limit' => 200, 'null' => true])
            ->addColumn('estado', 'enum', ['values' => ['ACTIVO', 'INACTIVO'], 'default' => 'ACTIVO', 'null' => false])
            ->addColumn('created_by', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('updated_by', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP', 'null' => false])
            ->addColumn('updated_at', 'timestamp', ['null' => true, 'update' => 'CURRENT_TIMESTAMP'])
            ->addColumn('deleted_at', 'timestamp', ['null' => true])
            ->addIndex(['empresa_id', 'codigo'], ['unique' => true, 'name' => 'uq_cargos_empresa_codigo'])
            ->addIndex(['estado'], ['name' => 'idx_cargos_estado'])
            ->addIndex(['deleted_at'], ['name' => 'idx_cargos_deleted_at'])
            ->create();

        // Tabla de usuarios con acceso por usuario (username) y datos de perfil
        $usuarios = $this->table('usuarios', [
            'engine'    => 'InnoDB',
            'collation' => 'utf8mb4_unicode_ci',
        ]);

        $usuarios
            ->addColumn('empresa_id', 'integer', ['signed' => false, 'default' => 1, 'null' => false])
            ->addColumn('cargo_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('usuario', 'string', ['limit' => 50, 'null' => false])
            ->addColumn('password_hash', 'string', ['limit' => 255, 'null' => false])
            ->addColumn('nombres', 'string', ['limit' => 100, 'null' => false])
            ->addColumn('apellidos', 'string', ['limit' => 100, 'null' => false])
            ->addColumn('correo', 'string', ['limit' => 120, 'null' => true])
            ->addColumn('celular', 'string', ['limit' => 20, 'null' => true])
            ->addColumn('estado', 'enum', ['values' => ['ACTIVO', 'INACTIVO'], 'default' => 'ACTIVO', 'null' => false])
            ->addColumn('debe_cambiar_clave', 'boolean', ['default' => false, 'null' => false])
            ->addColumn('intentos_fallidos', 'integer', ['limit' => MysqlAdapter::INT_TINY, 'signed' => false, 'default' => 0, 'null' => false])
            ->addColumn('bloqueado_hasta', 'datetime', ['null' => true])
            ->addColumn('ultimo_acceso_at', 'datetime', ['null' => true])
            ->addColumn('created_by', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('updated_by', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP', 'null' => false])
            ->addColumn('updated_at', 'timestamp', ['null' => true, 'update' => 'CURRENT_TIMESTAMP'])
            ->addColumn('deleted_at', 'timestamp', ['null' => true])
            ->addIndex(['usuario'], ['unique' => true, 'name' => 'uq_usuarios_usuario'])
            ->addIndex(['correo'], ['unique' => true, 'name' => 'uq_usuarios_correo'])
            ->addIndex(['empresa_id'], ['name' => 'idx_usuarios_empresa_id'])
            ->addIndex(['cargo_id'], ['name' => 'idx_usuarios_cargo_id'])
            ->addIndex(['estado'], ['name' => 'idx_usuarios_estado'])
            ->addIndex(['deleted_at'], ['name' => 'idx_usuarios_deleted_at'])
            ->addForeignKey('cargo_id', 'cargos', 'id', [
                'delete'     => 'RESTRICT',
                'update'     => 'CASCADE',
                'constraint' => 'fk_usuarios_cargo_id',
            ])
            ->create();
    }
}
