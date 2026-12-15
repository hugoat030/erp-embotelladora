<?php

declare(strict_types=1);

use Phinx\Seed\AbstractSeed;

class InitialSecuritySeeder extends AbstractSeed
{
    public function run(): void
    {
        $this->table('cargos')->insert([
            [
                'id'          => 1,
                'empresa_id'  => 1,
                'codigo'      => 'ADMIN',
                'nombre'      => 'Administrador General',
                'descripcion' => 'Control total de seguridad, configuración y operaciones del ERP',
                'estado'      => 'ACTIVO',
            ],
            [
                'id'          => 2,
                'empresa_id'  => 1,
                'codigo'      => 'ALMACEN',
                'nombre'      => 'Jefe de Almacén',
                'descripcion' => 'Control de insumos, envases retornables, stock y Kardex',
                'estado'      => 'ACTIVO',
            ],
            [
                'id'          => 3,
                'empresa_id'  => 1,
                'codigo'      => 'PRODUCCION',
                'nombre'      => 'Operario de Producción',
                'descripcion' => 'Gestión de soplado, embotellado y control de lotes',
                'estado'      => 'ACTIVO',
            ],
            [
                'id'          => 4,
                'empresa_id'  => 1,
                'codigo'      => 'VENTAS',
                'nombre'      => 'Ejecutivo Comercial',
                'descripcion' => 'Gestión de pedidos, clientes, recargas y despachos',
                'estado'      => 'ACTIVO',
            ],
        ])->saveData();

        $this->table('usuarios')->insert([
            [
                'empresa_id'         => 1,
                'cargo_id'           => 1,
                'usuario'            => 'admin',
                'password_hash'      => password_hash('Admin1234*', PASSWORD_DEFAULT),
                'nombres'            => 'Administrador',
                'apellidos'          => 'del Sistema',
                'correo'             => 'admin@embotelladora.local',
                'celular'            => '+51999999999',
                'estado'             => 'ACTIVO',
                'debe_cambiar_clave' => 0,
                'intentos_fallidos'  => 0,
            ],
        ])->saveData();
    }
}
