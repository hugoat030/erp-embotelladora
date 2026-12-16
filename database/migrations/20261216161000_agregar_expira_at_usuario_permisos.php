<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AgregarExpiraAtUsuarioPermisos extends AbstractMigration
{
    public function change(): void
    {
        $table = $this->table('usuario_permisos');
        $table
            ->addColumn('expira_at', 'datetime', [
                'null'  => true,
                'after' => 'motivo',
            ])
            ->addIndex(['usuario_id', 'expira_at'], [
                'name' => 'idx_usuario_permisos_expira_at',
            ])
            ->update();
    }
}
