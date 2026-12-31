<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CrearTesoreriaAnticiposYAuditoriaAplicaciones extends AbstractMigration
{
    public function up(): void
    {
        // 1. Auditoría temporal en tesoreria_movimiento_aplicaciones
        if ($this->hasTable('tesoreria_movimiento_aplicaciones')) {
            $apl = $this->table('tesoreria_movimiento_aplicaciones');
            $changed = false;

            if (!$apl->hasColumn('fecha_aplicacion')) {
                $apl->addColumn('fecha_aplicacion', 'datetime', [
                    'null'  => true,
                    'after' => 'monto_aplicado',
                ]);
                $changed = true;
            }
            if (!$apl->hasColumn('created_by')) {
                $apl->addColumn('created_by', 'integer', [
                    'signed' => false,
                    'null'   => true,
                    'after'  => 'estado',
                ]);
                $changed = true;
            }
            if (!$apl->hasColumn('anulado_by')) {
                $apl->addColumn('anulado_by', 'integer', [
                    'signed' => false,
                    'null'   => true,
                    'after'  => 'created_by',
                ]);
                $changed = true;
            }
            if (!$apl->hasColumn('anulado_at')) {
                $apl->addColumn('anulado_at', 'datetime', [
                    'null'  => true,
                    'after' => 'anulado_by',
                ]);
                $changed = true;
            }

            if ($changed) {
                $apl->update();
            }

            // Backfill fecha_aplicacion y created_by desde tesoreria_movimientos
            $this->execute(
                "UPDATE tesoreria_movimiento_aplicaciones a
                 INNER JOIN tesoreria_movimientos m ON m.id = a.movimiento_id
                 SET a.fecha_aplicacion = COALESCE(a.fecha_aplicacion, m.fecha_movimiento),
                     a.created_by = COALESCE(a.created_by, m.created_by)
                 WHERE a.fecha_aplicacion IS NULL OR a.created_by IS NULL"
            );
        }

        // 2. Tabla de anticipos / saldos a favor por tercero y moneda
        if (!$this->hasTable('tesoreria_anticipos')) {
            $anticipos = $this->table('tesoreria_anticipos', [
                'engine'    => 'InnoDB',
                'collation' => 'utf8mb4_unicode_ci',
            ]);

            $anticipos
                ->addColumn('empresa_id', 'integer', ['signed' => false, 'null' => false])
                ->addColumn('sucursal_id', 'integer', ['signed' => false, 'null' => false])
                ->addColumn('tercero_id', 'integer', ['signed' => false, 'null' => false])
                ->addColumn('tipo', 'enum', [
                    'values' => ['CXC', 'CXP'],
                    'null'   => false,
                ])
                ->addColumn('moneda', 'enum', [
                    'values'  => ['PEN', 'USD'],
                    'default' => 'PEN',
                    'null'    => false,
                ])
                ->addColumn('movimiento_origen_id', 'integer', ['signed' => false, 'null' => false])
                ->addColumn('monto_original', 'decimal', ['precision' => 12, 'scale' => 2, 'null' => false])
                ->addColumn('monto_disponible', 'decimal', ['precision' => 12, 'scale' => 2, 'null' => false])
                ->addColumn('estado', 'enum', [
                    'values'  => ['DISPONIBLE', 'AGOTADO', 'ANULADO'],
                    'default' => 'DISPONIBLE',
                    'null'    => false,
                ])
                ->addColumn('anulado_by', 'integer', ['signed' => false, 'null' => true])
                ->addColumn('anulado_at', 'datetime', ['null' => true])
                ->addColumn('motivo_anulacion', 'string', ['limit' => 255, 'null' => true])
                ->addColumn('created_by', 'integer', ['signed' => false, 'null' => true])
                ->addColumn('updated_by', 'integer', ['signed' => false, 'null' => true])
                ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP', 'null' => false])
                ->addColumn('updated_at', 'timestamp', ['null' => true, 'update' => 'CURRENT_TIMESTAMP'])
                ->addColumn('deleted_at', 'timestamp', ['null' => true])
                ->addIndex(['movimiento_origen_id'], ['unique' => true, 'name' => 'uq_tes_ant_mov_origen'])
                ->addIndex(['empresa_id', 'tercero_id', 'tipo', 'moneda', 'estado'], ['name' => 'idx_tes_ant_terc_tipo_mon_est'])
                ->addIndex(['sucursal_id'], ['name' => 'idx_tes_ant_sucursal'])
                ->addForeignKey('empresa_id', 'empresas', 'id', [
                    'delete'     => 'RESTRICT',
                    'update'     => 'CASCADE',
                    'constraint' => 'fk_tes_ant_empresa_id',
                ])
                ->addForeignKey('sucursal_id', 'sucursales', 'id', [
                    'delete'     => 'RESTRICT',
                    'update'     => 'CASCADE',
                    'constraint' => 'fk_tes_ant_sucursal_id',
                ])
                ->addForeignKey('tercero_id', 'terceros', 'id', [
                    'delete'     => 'RESTRICT',
                    'update'     => 'CASCADE',
                    'constraint' => 'fk_tes_ant_tercero_id',
                ])
                ->addForeignKey('movimiento_origen_id', 'tesoreria_movimientos', 'id', [
                    'delete'     => 'RESTRICT',
                    'update'     => 'CASCADE',
                    'constraint' => 'fk_tes_ant_mov_origen_id',
                ])
                ->create();
        }

        // 3. Conceptos de sistema para anticipos puros
        if ($this->hasTable('empresas') && $this->hasTable('tesoreria_conceptos')) {
            $this->execute(
                "INSERT IGNORE INTO tesoreria_conceptos (empresa_id, codigo, nombre, tipo_flujo, es_sistema, estado, created_by)
                 SELECT e.id, c.codigo, c.nombre, c.tipo_flujo, 1, 'ACTIVO', 1
                 FROM empresas e
                 CROSS JOIN (
                     SELECT 'ANTICIPO_CLIENTE' AS codigo, 'Anticipo de Cliente (Saldo a favor)' AS nombre, 'INGRESO' AS tipo_flujo
                     UNION ALL SELECT 'ANTICIPO_PROVEEDOR', 'Anticipo a Proveedor (Saldo a favor)', 'EGRESO'
                 ) c
                 WHERE e.deleted_at IS NULL"
            );
        }
    }

    public function down(): void
    {
        if ($this->hasTable('tesoreria_conceptos')) {
            $this->execute(
                "DELETE FROM tesoreria_conceptos WHERE codigo IN ('ANTICIPO_CLIENTE', 'ANTICIPO_PROVEEDOR')"
            );
        }

        if ($this->hasTable('tesoreria_anticipos')) {
            $this->table('tesoreria_anticipos')->drop()->save();
        }

        if ($this->hasTable('tesoreria_movimiento_aplicaciones')) {
            $apl = $this->table('tesoreria_movimiento_aplicaciones');
            foreach (['anulado_at', 'anulado_by', 'created_by', 'fecha_aplicacion'] as $col) {
                if ($apl->hasColumn($col)) {
                    $apl->removeColumn($col);
                }
            }
            $apl->update();
        }
    }
}
