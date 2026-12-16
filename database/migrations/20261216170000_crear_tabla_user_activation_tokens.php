<?php

declare(strict_types=1);

use Phinx\Db\Adapter\MysqlAdapter;
use Phinx\Migration\AbstractMigration;

final class CrearTablaUserActivationTokens extends AbstractMigration
{
    public function change(): void
    {
        $table = $this->table('user_activation_tokens', [
            'engine'    => 'InnoDB',
            'collation' => 'utf8mb4_unicode_ci',
        ]);

        $table
            ->addColumn('empresa_id', 'integer', ['signed' => false, 'default' => 1, 'null' => false])
            ->addColumn('usuario_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('token_hash', 'char', ['limit' => 64, 'null' => false])
            ->addColumn('tipo', 'enum', [
                'values'  => ['ALTA', 'RECUPERACION'],
                'default' => 'ALTA',
                'null'    => false,
            ])
            ->addColumn('vigencia_horas', 'integer', [
                'limit'   => MysqlAdapter::INT_TINY,
                'signed'  => false,
                'default' => 24,
                'null'    => false,
            ])
            ->addColumn('expira_at', 'datetime', ['null' => false])
            ->addColumn('usado_at', 'datetime', ['null' => true])
            ->addColumn('revocado_at', 'datetime', ['null' => true])
            ->addColumn('usado_ip', 'string', ['limit' => 45, 'null' => true])
            ->addColumn('usado_user_agent', 'string', ['limit' => 255, 'null' => true])
            ->addColumn('created_by', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP', 'null' => false])
            ->addIndex(['token_hash'], ['unique' => true, 'name' => 'uq_user_activation_token_hash'])
            ->addIndex(['usuario_id', 'usado_at', 'revocado_at'], ['name' => 'idx_user_activation_usuario'])
            ->addIndex(['expira_at'], ['name' => 'idx_user_activation_expira'])
            ->addForeignKey('usuario_id', 'usuarios', 'id', [
                'delete'     => 'CASCADE',
                'update'     => 'CASCADE',
                'constraint' => 'fk_user_activation_usuario_id',
            ])
            ->create();
    }
}
