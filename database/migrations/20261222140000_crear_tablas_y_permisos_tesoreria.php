<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CrearTablasYPermisosTesoreria extends AbstractMigration
{
    public function up(): void
    {
        // 1. Cajas, Cuentas Bancarias y Billeteras Digitales
        $cuentas = $this->table('tesoreria_cuentas', [
            'engine'    => 'InnoDB',
            'collation' => 'utf8mb4_unicode_ci',
        ]);

        $cuentas
            ->addColumn('empresa_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('sucursal_id', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('codigo', 'string', ['limit' => 30, 'null' => false])
            ->addColumn('nombre', 'string', ['limit' => 120, 'null' => false])
            ->addColumn('tipo', 'enum', [
                'values'  => ['CAJA_EFECTIVO', 'CUENTA_BANCARIA', 'BILLETERA_DIGITAL', 'POS_TARJETA'],
                'default' => 'CAJA_EFECTIVO',
                'null'    => false,
            ])
            ->addColumn('banco_nombre', 'string', ['limit' => 80, 'null' => true])
            ->addColumn('numero_cuenta', 'string', ['limit' => 50, 'null' => true])
            ->addColumn('cci', 'string', ['limit' => 30, 'null' => true])
            ->addColumn('moneda', 'enum', [
                'values'  => ['PEN', 'USD'],
                'default' => 'PEN',
                'null'    => false,
            ])
            ->addColumn('saldo_actual', 'decimal', ['precision' => 12, 'scale' => 2, 'default' => 0, 'null' => false])
            ->addColumn('es_principal', 'boolean', ['default' => false, 'null' => false])
            ->addColumn('estado', 'enum', [
                'values'  => ['ACTIVO', 'INACTIVO'],
                'default' => 'ACTIVO',
                'null'    => false,
            ])
            ->addColumn('created_by', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('updated_by', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP', 'null' => false])
            ->addColumn('updated_at', 'timestamp', ['null' => true, 'update' => 'CURRENT_TIMESTAMP'])
            ->addColumn('deleted_at', 'timestamp', ['null' => true])
            ->addIndex(['empresa_id', 'codigo'], ['unique' => true, 'name' => 'uq_tes_cuentas_emp_cod'])
            ->addIndex(['empresa_id', 'estado', 'deleted_at'], ['name' => 'idx_tes_cuentas_emp_est_del'])
            ->addIndex(['empresa_id', 'moneda', 'es_principal'], ['name' => 'idx_tes_cuentas_emp_mon_prin'])
            ->addIndex(['sucursal_id'], ['name' => 'idx_tes_cuentas_sucursal'])
            ->addForeignKey('empresa_id', 'empresas', 'id', [
                'delete'     => 'RESTRICT',
                'update'     => 'CASCADE',
                'constraint' => 'fk_tes_cuentas_empresa_id',
            ])
            ->addForeignKey('sucursal_id', 'sucursales', 'id', [
                'delete'     => 'RESTRICT',
                'update'     => 'CASCADE',
                'constraint' => 'fk_tes_cuentas_sucursal_id',
            ])
            ->create();

        // 2. Conceptos de Tesorería (compatibles con futuro mapeo contable PCGE)
        $conceptos = $this->table('tesoreria_conceptos', [
            'engine'    => 'InnoDB',
            'collation' => 'utf8mb4_unicode_ci',
        ]);

        $conceptos
            ->addColumn('empresa_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('codigo', 'string', ['limit' => 40, 'null' => false])
            ->addColumn('nombre', 'string', ['limit' => 120, 'null' => false])
            ->addColumn('tipo_flujo', 'enum', [
                'values'  => ['INGRESO', 'EGRESO', 'AMBOS'],
                'default' => 'AMBOS',
                'null'    => false,
            ])
            ->addColumn('es_sistema', 'boolean', ['default' => false, 'null' => false])
            ->addColumn('estado', 'enum', [
                'values'  => ['ACTIVO', 'INACTIVO'],
                'default' => 'ACTIVO',
                'null'    => false,
            ])
            ->addColumn('created_by', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('updated_by', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP', 'null' => false])
            ->addColumn('updated_at', 'timestamp', ['null' => true, 'update' => 'CURRENT_TIMESTAMP'])
            ->addColumn('deleted_at', 'timestamp', ['null' => true])
            ->addIndex(['empresa_id', 'codigo'], ['unique' => true, 'name' => 'uq_tes_conceptos_emp_cod'])
            ->addIndex(['empresa_id', 'tipo_flujo', 'estado'], ['name' => 'idx_tes_conceptos_emp_flujo'])
            ->addForeignKey('empresa_id', 'empresas', 'id', [
                'delete'     => 'RESTRICT',
                'update'     => 'CASCADE',
                'constraint' => 'fk_tes_conceptos_empresa_id',
            ])
            ->create();

        // 3. Movimientos de Tesorería (Ingresos, Egresos, Transferencias Internas)
        $movimientos = $this->table('tesoreria_movimientos', [
            'engine'    => 'InnoDB',
            'collation' => 'utf8mb4_unicode_ci',
        ]);

        $movimientos
            ->addColumn('empresa_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('sucursal_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('codigo_movimiento', 'string', ['limit' => 30, 'null' => false])
            ->addColumn('cuenta_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('cuenta_destino_id', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('concepto_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('tercero_id', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('tipo_movimiento', 'enum', [
                'values'  => ['INGRESO', 'EGRESO', 'TRANSFERENCIA_INTERNA'],
                'null'    => false,
            ])
            ->addColumn('metodo_pago', 'enum', [
                'values'  => ['EFECTIVO', 'TRANSFERENCIA', 'YAPE_PLIN', 'DEPOSITO', 'TARJETA', 'CHEQUE'],
                'default' => 'EFECTIVO',
                'null'    => false,
            ])
            ->addColumn('moneda', 'enum', [
                'values'  => ['PEN', 'USD'],
                'default' => 'PEN',
                'null'    => false,
            ])
            ->addColumn('monto', 'decimal', ['precision' => 12, 'scale' => 2, 'null' => false])
            ->addColumn('fecha_movimiento', 'datetime', ['null' => false])
            ->addColumn('numero_operacion', 'string', ['limit' => 60, 'null' => true])
            ->addColumn('observaciones', 'text', ['null' => true])
            ->addColumn('origen', 'enum', [
                'values'  => ['MANUAL', 'IA_VOZ', 'IA_IMAGEN', 'IA_CHAT', 'SISTEMA'],
                'default' => 'MANUAL',
                'null'    => false,
            ])
            ->addColumn('estado', 'enum', [
                'values'  => ['BORRADOR', 'CONFIRMADO', 'ANULADO'],
                'default' => 'CONFIRMADO',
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
            ->addIndex(['empresa_id', 'codigo_movimiento'], ['unique' => true, 'name' => 'uq_tes_mov_emp_codigo'])
            ->addIndex(['empresa_id', 'fecha_movimiento'], ['name' => 'idx_tes_mov_emp_fecha'])
            ->addIndex(['empresa_id', 'cuenta_id', 'estado'], ['name' => 'idx_tes_mov_emp_cta_est'])
            ->addIndex(['empresa_id', 'tipo_movimiento', 'estado'], ['name' => 'idx_tes_mov_emp_tipo_est'])
            ->addIndex(['empresa_id', 'tercero_id'], ['name' => 'idx_tes_mov_emp_tercero'])
            ->addIndex(['cuenta_destino_id'], ['name' => 'idx_tes_mov_cta_destino'])
            ->addIndex(['concepto_id'], ['name' => 'idx_tes_mov_concepto'])
            ->addForeignKey('empresa_id', 'empresas', 'id', [
                'delete'     => 'RESTRICT',
                'update'     => 'CASCADE',
                'constraint' => 'fk_tes_mov_empresa_id',
            ])
            ->addForeignKey('sucursal_id', 'sucursales', 'id', [
                'delete'     => 'RESTRICT',
                'update'     => 'CASCADE',
                'constraint' => 'fk_tes_mov_sucursal_id',
            ])
            ->addForeignKey('cuenta_id', 'tesoreria_cuentas', 'id', [
                'delete'     => 'RESTRICT',
                'update'     => 'CASCADE',
                'constraint' => 'fk_tes_mov_cuenta_id',
            ])
            ->addForeignKey('cuenta_destino_id', 'tesoreria_cuentas', 'id', [
                'delete'     => 'RESTRICT',
                'update'     => 'CASCADE',
                'constraint' => 'fk_tes_mov_cuenta_dest_id',
            ])
            ->addForeignKey('concepto_id', 'tesoreria_conceptos', 'id', [
                'delete'     => 'RESTRICT',
                'update'     => 'CASCADE',
                'constraint' => 'fk_tes_mov_concepto_id',
            ])
            ->addForeignKey('tercero_id', 'terceros', 'id', [
                'delete'     => 'RESTRICT',
                'update'     => 'CASCADE',
                'constraint' => 'fk_tes_mov_tercero_id',
            ])
            ->create();

        // 4. Aplicaciones de Movimientos a Documentos (CxC Ventas / CxP Compras)
        $aplicaciones = $this->table('tesoreria_movimiento_aplicaciones', [
            'engine'    => 'InnoDB',
            'collation' => 'utf8mb4_unicode_ci',
        ]);

        $aplicaciones
            ->addColumn('empresa_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('movimiento_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('documento_tipo', 'enum', [
                'values' => ['VENTA', 'COMPRA'],
                'null'   => false,
            ])
            ->addColumn('documento_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('monto_aplicado', 'decimal', ['precision' => 12, 'scale' => 2, 'null' => false])
            ->addColumn('estado', 'enum', [
                'values'  => ['ACTIVO', 'ANULADO'],
                'default' => 'ACTIVO',
                'null'    => false,
            ])
            ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP', 'null' => false])
            ->addIndex(['movimiento_id'], ['name' => 'idx_tes_apl_movimiento'])
            ->addIndex(['empresa_id', 'documento_tipo', 'documento_id', 'estado'], ['name' => 'idx_tes_apl_doc_estado'])
            ->addForeignKey('empresa_id', 'empresas', 'id', [
                'delete'     => 'RESTRICT',
                'update'     => 'CASCADE',
                'constraint' => 'fk_tes_apl_empresa_id',
            ])
            ->addForeignKey('movimiento_id', 'tesoreria_movimientos', 'id', [
                'delete'     => 'CASCADE',
                'update'     => 'CASCADE',
                'constraint' => 'fk_tes_apl_movimiento_id',
            ])
            ->create();

        // 5. Sembrar Conceptos de Sistema y Caja Principal PEN por cada empresa activa
        if ($this->hasTable('empresas')) {
            $this->execute(
                "INSERT INTO tesoreria_conceptos (empresa_id, codigo, nombre, tipo_flujo, es_sistema, estado, created_by)
                 SELECT e.id, c.codigo, c.nombre, c.tipo_flujo, 1, 'ACTIVO', 1
                 FROM empresas e
                 CROSS JOIN (
                     SELECT 'COBRO_VENTA' AS codigo, 'Cobro de Venta (CxC)' AS nombre, 'INGRESO' AS tipo_flujo
                     UNION ALL SELECT 'PAGO_COMPRA', 'Pago de Compra (CxP)', 'EGRESO'
                     UNION ALL SELECT 'TRANSFERENCIA_INTERNA', 'Transferencia entre Cuentas', 'AMBOS'
                     UNION ALL SELECT 'GASTO_OPERATIVO', 'Gasto Operativo / Caja Chica', 'EGRESO'
                     UNION ALL SELECT 'GARANTIA_ENVASE', 'Depósito / Garantía de Envase', 'INGRESO'
                     UNION ALL SELECT 'DEVOLUCION_GARANTIA', 'Devolución de Garantía de Envase', 'EGRESO'
                     UNION ALL SELECT 'OTRO_INGRESO', 'Otros Ingresos de Tesorería', 'INGRESO'
                     UNION ALL SELECT 'OTRO_EGRESO', 'Otros Egresos de Tesorería', 'EGRESO'
                 ) c
                 WHERE e.deleted_at IS NULL"
            );

            $this->execute(
                "INSERT INTO tesoreria_cuentas (
                    empresa_id, sucursal_id, codigo, nombre, tipo, moneda, saldo_actual, es_principal, estado, created_by
                 )
                 SELECT
                    e.id,
                    (SELECT s.id FROM sucursales s WHERE s.empresa_id = e.id AND s.deleted_at IS NULL ORDER BY s.es_principal DESC, s.id ASC LIMIT 1),
                    'CAJA-PRIN',
                    'Caja Principal Soles',
                    'CAJA_EFECTIVO',
                    'PEN',
                    0.00,
                    1,
                    'ACTIVO',
                    1
                 FROM empresas e
                 WHERE e.deleted_at IS NULL"
            );
        }

        // 6. Permisos RBAC de Tesorería
        if ($this->hasTable('permisos')) {
            $this->execute(
                "INSERT IGNORE INTO permisos (
                    modulo, modulo_nombre, recurso, recurso_nombre, accion, accion_nombre, codigo, descripcion, orden
                ) VALUES
                    ('TESORERIA', 'Tesorería', 'cuentas', 'Cajas y Bancos', 'ver', 'Ver cuentas', 'tesoreria.cuentas.ver', 'Visualizar cajas, cuentas bancarias y billeteras', 185),
                    ('TESORERIA', 'Tesorería', 'cuentas', 'Cajas y Bancos', 'crear', 'Crear cuenta', 'tesoreria.cuentas.crear', 'Registrar nuevas cajas o cuentas bancarias', 186),
                    ('TESORERIA', 'Tesorería', 'cuentas', 'Cajas y Bancos', 'editar', 'Editar cuenta', 'tesoreria.cuentas.editar', 'Modificar cajas o cuentas bancarias', 187),
                    ('TESORERIA', 'Tesorería', 'cuentas', 'Cajas y Bancos', 'estado', 'Activar/Desactivar cuenta', 'tesoreria.cuentas.estado', 'Cambiar estado operativo de cuentas de tesorería', 188),
                    ('TESORERIA', 'Tesorería', 'cuentas', 'Cajas y Bancos', 'eliminar', 'Eliminar cuenta', 'tesoreria.cuentas.eliminar', 'Eliminar lógicamente cuentas sin movimientos ni uso', 189),
                    ('TESORERIA', 'Tesorería', 'movimientos', 'Movimientos de Caja y Bancos', 'ver', 'Ver movimientos', 'tesoreria.movimientos.ver', 'Visualizar ingresos, egresos y transferencias de tesorería', 190),
                    ('TESORERIA', 'Tesorería', 'movimientos', 'Movimientos de Caja y Bancos', 'crear', 'Registrar movimiento', 'tesoreria.movimientos.crear', 'Registrar ingresos, egresos y transferencias entre cuentas', 191),
                    ('TESORERIA', 'Tesorería', 'movimientos', 'Movimientos de Caja y Bancos', 'anular', 'Anular movimiento', 'tesoreria.movimientos.anular', 'Anular movimientos de tesorería y revertir saldos', 192),
                    ('TESORERIA', 'Tesorería', 'cxc', 'Cuentas por Cobrar', 'ver', 'Ver CxC', 'tesoreria.cxc.ver', 'Visualizar cuentas por cobrar de clientes', 193),
                    ('TESORERIA', 'Tesorería', 'cxc', 'Cuentas por Cobrar', 'cobrar', 'Registrar cobros', 'tesoreria.cxc.cobrar', 'Registrar cobros parciales o totales sobre ventas', 194),
                    ('TESORERIA', 'Tesorería', 'cxp', 'Cuentas por Pagar', 'ver', 'Ver CxP', 'tesoreria.cxp.ver', 'Visualizar cuentas por pagar a proveedores', 195),
                    ('TESORERIA', 'Tesorería', 'cxp', 'Cuentas por Pagar', 'pagar', 'Registrar pagos', 'tesoreria.cxp.pagar', 'Registrar pagos parciales o totales sobre compras', 196)"
            );

            if ($this->hasTable('cargo_permisos') && $this->hasTable('cargos')) {
                $this->execute(
                    "INSERT IGNORE INTO cargo_permisos (cargo_id, permiso_id, created_by)
                     SELECT c.id, p.id, 1
                     FROM cargos c
                     INNER JOIN permisos p ON p.modulo = 'TESORERIA'
                     WHERE c.es_sistema = 1 AND c.deleted_at IS NULL"
                );
            }

            if ($this->hasTable('usuarios')) {
                $this->execute('UPDATE usuarios SET permisos_version = permisos_version + 1 WHERE deleted_at IS NULL');
            }
        }
    }

    public function down(): void
    {
        if ($this->hasTable('cargo_permisos') && $this->hasTable('permisos')) {
            $this->execute(
                "DELETE cp FROM cargo_permisos cp
                 INNER JOIN permisos p ON p.id = cp.permiso_id
                 WHERE p.modulo = 'TESORERIA' AND p.codigo <> 'tesoreria.pagos.rapido'"
            );
            $this->execute(
                "DELETE FROM permisos WHERE modulo = 'TESORERIA' AND codigo <> 'tesoreria.pagos.rapido'"
            );
        }

        if ($this->hasTable('tesoreria_movimiento_aplicaciones')) {
            $this->table('tesoreria_movimiento_aplicaciones')->drop()->save();
        }
        if ($this->hasTable('tesoreria_movimientos')) {
            $this->table('tesoreria_movimientos')->drop()->save();
        }
        if ($this->hasTable('tesoreria_conceptos')) {
            $this->table('tesoreria_conceptos')->drop()->save();
        }
        if ($this->hasTable('tesoreria_cuentas')) {
            $this->table('tesoreria_cuentas')->drop()->save();
        }
    }
}
