<?php

declare(strict_types=1);

use Phinx\Seed\AbstractSeed;

class InitialSecuritySeeder extends AbstractSeed
{
    public function run(): void
    {
        $this->table('roles')->insert([
            ['id' => 1, 'name' => 'admin', 'description' => 'Administrador general del ERP'],
            ['id' => 2, 'name' => 'almacen', 'description' => 'Control de insumos, envases e inventario'],
            ['id' => 3, 'name' => 'produccion', 'description' => 'Órdenes de embotellado y lotes'],
            ['id' => 4, 'name' => 'ventas', 'description' => 'Pedidos, clientes y despachos'],
        ])->saveData();

        $this->table('users')->insert([
            [
                'role_id'       => 1,
                'full_name'     => 'Administrador ERP',
                'email'         => 'admin@embotelladora.local',
                'password_hash' => password_hash('Admin1234*', PASSWORD_DEFAULT),
                'is_active'     => 1,
            ],
        ])->saveData();
    }
}