<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class RevertirExcepcionesPermisosYDuplicarCargos extends AbstractMigration
{
    public function up(): void
    {
        // 1. Eliminar tabla de excepciones individuales de permisos por usuario
        if ($this->hasTable('usuario_permisos')) {
            $this->table('usuario_permisos')->drop()->save();
        }

        // 2. Retirar permisos RBAC obsoletos de `cargo_permisos` y `permisos`
        $this->execute(
            "DELETE cp FROM cargo_permisos cp
             INNER JOIN permisos p ON p.id = cp.permiso_id
             WHERE p.codigo IN ('seguridad.usuarios.permisos', 'seguridad.cargos.duplicar')"
        );

        $this->execute(
            "DELETE FROM permisos
             WHERE codigo IN ('seguridad.usuarios.permisos', 'seguridad.cargos.duplicar')"
        );

        // 3. Incrementar versión de permisos para refrescar sesiones activas en vivo
        if ($this->hasTable('usuarios') && $this->table('usuarios')->hasColumn('permisos_version')) {
            $this->execute('UPDATE usuarios SET permisos_version = permisos_version + 1 WHERE deleted_at IS NULL');
        }
    }

    public function down(): void
    {
        if (!$this->hasTable('usuario_permisos')) {
            $usuarioPermisos = $this->table('usuario_permisos', [
                'engine'    => 'InnoDB',
                'collation' => 'utf8mb4_unicode_ci',
            ]);

            $usuarioPermisos
                ->addColumn('usuario_id', 'integer', ['signed' => false, 'null' => false])
                ->addColumn('permiso_id', 'integer', ['signed' => false, 'null' => false])
                ->addColumn('tipo', 'enum', ['values' => ['PERMITIR', 'DENEGAR'], 'null' => false])
                ->addColumn('motivo', 'string', ['limit' => 200, 'null' => true])
                ->addColumn('expira_at', 'datetime', ['null' => true])
                ->addColumn('created_by', 'integer', ['signed' => false, 'null' => true])
                ->addColumn('updated_by', 'integer', ['signed' => false, 'null' => true])
                ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP', 'null' => false])
                ->addColumn('updated_at', 'timestamp', ['null' => true, 'update' => 'CURRENT_TIMESTAMP'])
                ->addIndex(['usuario_id', 'permiso_id'], ['unique' => true, 'name' => 'uq_usuario_permisos_pair'])
                ->addIndex(['permiso_id'], ['name' => 'idx_usuario_permisos_permiso_id'])
                ->addIndex(['usuario_id', 'tipo'], ['name' => 'idx_usuario_permisos_tipo'])
                ->addIndex(['usuario_id', 'expira_at'], ['name' => 'idx_usuario_permisos_expira_at'])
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
    }
}
