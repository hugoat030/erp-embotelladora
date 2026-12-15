<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CrearTablasSesionesYAuditoria extends AbstractMigration
{
    public function change(): void
    {
        // Tabla de sesiones activas multi-dispositivo (control en servidor + Kill Switch)
        $sessions = $this->table('user_sessions', [
            'engine'    => 'InnoDB',
            'collation' => 'utf8mb4_unicode_ci',
        ]);

        $sessions
            ->addColumn('empresa_id', 'integer', ['signed' => false, 'default' => 1, 'null' => false])
            ->addColumn('usuario_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('session_token', 'string', ['limit' => 128, 'null' => false])
            ->addColumn('ip_address', 'string', ['limit' => 45, 'null' => true])
            ->addColumn('user_agent', 'string', ['limit' => 255, 'null' => true])
            ->addColumn('ultima_actividad', 'datetime', ['null' => false])
            ->addColumn('revocada_at', 'datetime', ['null' => true])
            ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP', 'null' => false])
            ->addIndex(['session_token'], ['unique' => true, 'name' => 'uq_user_sessions_token'])
            ->addIndex(['usuario_id', 'revocada_at'], ['name' => 'idx_user_sessions_usuario_revocada'])
            ->addIndex(['ultima_actividad'], ['name' => 'idx_user_sessions_actividad'])
            ->addForeignKey('usuario_id', 'usuarios', 'id', [
                'delete'     => 'CASCADE',
                'update'     => 'CASCADE',
                'constraint' => 'fk_user_sessions_usuario_id',
            ])
            ->create();

        // Tabla de bitácora forense (Audit Trail)
        $auditLogs = $this->table('audit_logs', [
            'engine'    => 'InnoDB',
            'collation' => 'utf8mb4_unicode_ci',
        ]);

        $auditLogs
            ->addColumn('empresa_id', 'integer', ['signed' => false, 'default' => 1, 'null' => false])
            ->addColumn('usuario_id', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('ip_address', 'string', ['limit' => 45, 'null' => true])
            ->addColumn('user_agent', 'string', ['limit' => 255, 'null' => true])
            ->addColumn('accion', 'string', ['limit' => 80, 'null' => false])
            ->addColumn('entidad', 'string', ['limit' => 80, 'null' => false])
            ->addColumn('entidad_id', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('datos_anteriores', 'text', ['null' => true])
            ->addColumn('datos_nuevos', 'text', ['null' => true])
            ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP', 'null' => false])
            ->addIndex(['empresa_id'], ['name' => 'idx_audit_logs_empresa_id'])
            ->addIndex(['usuario_id'], ['name' => 'idx_audit_logs_usuario_id'])
            ->addIndex(['accion'], ['name' => 'idx_audit_logs_accion'])
            ->addIndex(['entidad', 'entidad_id'], ['name' => 'idx_audit_logs_entidad'])
            ->addIndex(['created_at'], ['name' => 'idx_audit_logs_created_at'])
            ->addForeignKey('usuario_id', 'usuarios', 'id', [
                'delete'     => 'SET_NULL',
                'update'     => 'CASCADE',
                'constraint' => 'fk_audit_logs_usuario_id',
            ])
            ->create();
    }
}
