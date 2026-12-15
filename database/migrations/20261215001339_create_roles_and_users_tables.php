<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreateRolesAndUsersTables extends AbstractMigration
{
    public function change(): void
    {
        // Tabla de roles del ERP
        $roles = $this->table('roles');
        $roles->addColumn('name', 'string', ['limit' => 50, 'null' => false])
              ->addColumn('description', 'string', ['limit' => 150, 'null' => true])
              ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP'])
              ->addIndex(['name'], ['unique' => true])
              ->create();

        // Tabla de usuarios vinculada a roles
        $users = $this->table('users');
        $users->addColumn('role_id', 'integer', ['signed' => false, 'null' => false])
              ->addColumn('full_name', 'string', ['limit' => 120, 'null' => false])
              ->addColumn('email', 'string', ['limit' => 120, 'null' => false])
              ->addColumn('password_hash', 'string', ['limit' => 255, 'null' => false])
              ->addColumn('is_active', 'boolean', ['default' => true, 'null' => false])
              ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP'])
              ->addColumn('updated_at', 'timestamp', ['null' => true, 'update' => 'CURRENT_TIMESTAMP'])
              ->addIndex(['email'], ['unique' => true])
              ->addForeignKey('role_id', 'roles', 'id', [
                  'delete' => 'RESTRICT',
                  'update' => 'CASCADE',
              ])
              ->create();
    }
}