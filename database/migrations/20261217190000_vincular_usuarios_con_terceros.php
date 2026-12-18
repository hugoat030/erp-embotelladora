<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class VincularUsuariosConTerceros extends AbstractMigration
{
    public function up(): void
    {
        if (!$this->hasTable('usuarios') || !$this->hasTable('terceros')) {
            return;
        }

        $usuarios = $this->table('usuarios');

        if (!$usuarios->hasColumn('tercero_id')) {
            $usuarios
                ->addColumn('tercero_id', 'integer', [
                    'signed' => false,
                    'null'   => true,
                    'after'  => 'empresa_id',
                ])
                ->addIndex(['tercero_id'], [
                    'unique' => true,
                    'name'   => 'uq_usuarios_tercero_id',
                ])
                ->addForeignKey('tercero_id', 'terceros', 'id', [
                    'delete'     => 'RESTRICT',
                    'update'     => 'CASCADE',
                    'constraint' => 'fk_usuarios_tercero_id',
                ])
                ->update();
        }
    }

    public function down(): void
    {
        if (!$this->hasTable('usuarios')) {
            return;
        }

        $usuarios = $this->table('usuarios');
        if ($usuarios->hasColumn('tercero_id')) {
            if ($usuarios->hasForeignKey('tercero_id')) {
                $usuarios->dropForeignKey('tercero_id')->save();
            }
            if ($usuarios->hasIndexByName('uq_usuarios_tercero_id')) {
                $usuarios->removeIndexByName('uq_usuarios_tercero_id')->save();
            }
            $usuarios->removeColumn('tercero_id')->update();
        }
    }
}
