<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AgregarIndicesCompuestosAuditLogs extends AbstractMigration
{
    public function change(): void
    {
        $table = $this->table('audit_logs');
        $table
            ->addIndex(['empresa_id', 'created_at'], [
                'name' => 'idx_audit_logs_empresa_created',
            ])
            ->addIndex(['empresa_id', 'entidad', 'accion'], [
                'name' => 'idx_audit_logs_empresa_entidad_accion',
            ])
            ->addIndex(['empresa_id', 'usuario_id', 'created_at'], [
                'name' => 'idx_audit_logs_empresa_usuario_created',
            ])
            ->update();
    }
}
