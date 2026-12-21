<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CrearTablasYPermisosCompras extends AbstractMigration
{
    public function up(): void
    {
        // 1. Cabecera de Compras (PEN base, compatible con Contabilidad, Finanzas e IA Human-in-the-Loop)
        $compras = $this->table('compras', [
            'engine'    => 'InnoDB',
            'collation' => 'utf8mb4_unicode_ci',
        ]);

        $compras
            ->addColumn('empresa_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('sucursal_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('almacen_destino_id', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('tercero_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('codigo_compra', 'string', ['limit' => 30, 'null' => false])
            ->addColumn('tipo_comprobante', 'enum', [
                'values'  => ['FACTURA', 'BOLETA', 'GUIA_REMISION', 'NOTA_COMPRA'],
                'default' => 'FACTURA',
                'null'    => false,
            ])
            ->addColumn('serie_comprobante', 'string', ['limit' => 10, 'null' => true])
            ->addColumn('numero_comprobante', 'string', ['limit' => 20, 'null' => true])
            ->addColumn('fecha_emision', 'date', ['null' => false])
            ->addColumn('fecha_vencimiento', 'date', ['null' => true])
            ->addColumn('condicion_pago', 'enum', [
                'values'  => ['CONTADO', 'CREDITO'],
                'default' => 'CONTADO',
                'null'    => false,
            ])
            ->addColumn('moneda', 'char', ['limit' => 3, 'default' => 'PEN', 'null' => false])
            ->addColumn('modo_igv', 'enum', [
                'values'  => ['INCLUYE_IGV', 'MAS_IGV', 'EXONERADO'],
                'default' => 'INCLUYE_IGV',
                'null'    => false,
            ])
            ->addColumn('igv_porcentaje', 'decimal', ['precision' => 5, 'scale' => 2, 'default' => 18.00, 'null' => false])
            ->addColumn('subtotal_neto', 'decimal', ['precision' => 12, 'scale' => 2, 'default' => 0, 'null' => false])
            ->addColumn('igv_monto', 'decimal', ['precision' => 12, 'scale' => 2, 'default' => 0, 'null' => false])
            ->addColumn('total', 'decimal', ['precision' => 12, 'scale' => 2, 'default' => 0, 'null' => false])
            ->addColumn('kardex_documento_id', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('observaciones', 'text', ['null' => true])
            ->addColumn('origen', 'enum', [
                'values'  => ['MANUAL', 'IA_VOZ', 'IA_IMAGEN', 'IA_CHAT', 'SISTEMA'],
                'default' => 'MANUAL',
                'null'    => false,
            ])
            ->addColumn('estado', 'enum', [
                'values'  => ['BORRADOR', 'CONFIRMADO', 'ANULADO'],
                'default' => 'BORRADOR',
                'null'    => false,
            ])
            ->addColumn('confirmado_by', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('confirmado_at', 'datetime', ['null' => true])
            ->addColumn('anulado_by', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('anulado_at', 'datetime', ['null' => true])
            ->addColumn('motivo_anulacion', 'string', ['limit' => 255, 'null' => true])
            ->addColumn('created_by', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('updated_by', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP', 'null' => false])
            ->addColumn('updated_at', 'timestamp', ['null' => true, 'update' => 'CURRENT_TIMESTAMP'])
            ->addColumn('deleted_at', 'timestamp', ['null' => true])
            ->addIndex(['empresa_id', 'codigo_compra'], ['unique' => true, 'name' => 'uq_compras_empresa_codigo'])
            ->addIndex(['empresa_id', 'estado', 'deleted_at'], ['name' => 'idx_compras_empresa_estado_del'])
            ->addIndex(['empresa_id', 'fecha_emision'], ['name' => 'idx_compras_empresa_fecha'])
            ->addIndex(['tercero_id'], ['name' => 'idx_compras_tercero_id'])
            ->addIndex(['almacen_destino_id'], ['name' => 'idx_compras_almacen_destino'])
            ->addIndex(['kardex_documento_id'], ['name' => 'idx_compras_kardex_doc'])
            ->addIndex(['deleted_at'], ['name' => 'idx_compras_deleted_at'])
            ->addForeignKey('empresa_id', 'empresas', 'id', [
                'delete'     => 'RESTRICT',
                'update'     => 'CASCADE',
                'constraint' => 'fk_compras_empresa_id',
            ])
            ->addForeignKey('sucursal_id', 'sucursales', 'id', [
                'delete'     => 'RESTRICT',
                'update'     => 'CASCADE',
                'constraint' => 'fk_compras_sucursal_id',
            ])
            ->addForeignKey('almacen_destino_id', 'almacenes', 'id', [
                'delete'     => 'RESTRICT',
                'update'     => 'CASCADE',
                'constraint' => 'fk_compras_almacen_destino',
            ])
            ->addForeignKey('tercero_id', 'terceros', 'id', [
                'delete'     => 'RESTRICT',
                'update'     => 'CASCADE',
                'constraint' => 'fk_compras_tercero_id',
            ])
            ->addForeignKey('kardex_documento_id', 'kardex_documentos', 'id', [
                'delete'     => 'SET_NULL',
                'update'     => 'CASCADE',
                'constraint' => 'fk_compras_kardex_doc_id',
            ])
            ->create();

        // 2. Detalle de Ítems de Compra (precisión DECIMAL(12,4) en cantidades/costos unitarios y DECIMAL(12,2) en montos)
        $detalles = $this->table('compra_detalles', [
            'engine'    => 'InnoDB',
            'collation' => 'utf8mb4_unicode_ci',
        ]);

        $detalles
            ->addColumn('empresa_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('compra_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('item_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('unidad_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('item_unidad_id', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('factor_conversion', 'decimal', ['precision' => 12, 'scale' => 4, 'default' => 1, 'null' => false])
            ->addColumn('cantidad', 'decimal', ['precision' => 12, 'scale' => 4, 'null' => false])
            ->addColumn('cantidad_base', 'decimal', ['precision' => 12, 'scale' => 4, 'null' => false])
            ->addColumn('precio_unitario_ingresado', 'decimal', ['precision' => 12, 'scale' => 4, 'null' => false])
            ->addColumn('costo_unitario_base', 'decimal', ['precision' => 12, 'scale' => 4, 'null' => false])
            ->addColumn('subtotal_neto', 'decimal', ['precision' => 12, 'scale' => 2, 'default' => 0, 'null' => false])
            ->addColumn('igv_monto', 'decimal', ['precision' => 12, 'scale' => 2, 'default' => 0, 'null' => false])
            ->addColumn('total_linea', 'decimal', ['precision' => 12, 'scale' => 2, 'default' => 0, 'null' => false])
            ->addColumn('lote_codigo', 'string', ['limit' => 50, 'null' => true])
            ->addColumn('fecha_vencimiento', 'date', ['null' => true])
            ->addColumn('controla_stock', 'boolean', ['default' => true, 'null' => false])
            ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP', 'null' => false])
            ->addIndex(['compra_id'], ['name' => 'idx_compra_det_compra_id'])
            ->addIndex(['empresa_id', 'item_id'], ['name' => 'idx_compra_det_empresa_item'])
            ->addIndex(['unidad_id'], ['name' => 'idx_compra_det_unidad_id'])
            ->addForeignKey('empresa_id', 'empresas', 'id', [
                'delete'     => 'RESTRICT',
                'update'     => 'CASCADE',
                'constraint' => 'fk_compra_det_empresa_id',
            ])
            ->addForeignKey('compra_id', 'compras', 'id', [
                'delete'     => 'CASCADE',
                'update'     => 'CASCADE',
                'constraint' => 'fk_compra_det_compra_id',
            ])
            ->addForeignKey('item_id', 'items', 'id', [
                'delete'     => 'RESTRICT',
                'update'     => 'CASCADE',
                'constraint' => 'fk_compra_det_item_id',
            ])
            ->addForeignKey('unidad_id', 'unidades_medida', 'id', [
                'delete'     => 'RESTRICT',
                'update'     => 'CASCADE',
                'constraint' => 'fk_compra_det_unidad_id',
            ])
            ->create();

        // 3. Permisos RBAC de Compras
        if ($this->hasTable('permisos')) {
            $this->execute(
                "INSERT INTO permisos (
                    modulo, modulo_nombre, recurso, recurso_nombre, accion, accion_nombre, codigo, descripcion, orden
                ) VALUES
                    ('COMPRAS', 'Compras', 'ordenes', 'Compras a Proveedores', 'ver', 'Ver módulo', 'compras.ordenes.ver', 'Visualizar listado y detalle de compras a proveedores', 160),
                    ('COMPRAS', 'Compras', 'ordenes', 'Compras a Proveedores', 'crear', 'Crear borrador', 'compras.ordenes.crear', 'Registrar nuevas compras en borrador', 161),
                    ('COMPRAS', 'Compras', 'ordenes', 'Compras a Proveedores', 'editar', 'Editar borrador', 'compras.ordenes.editar', 'Modificar compras en estado borrador', 162),
                    ('COMPRAS', 'Compras', 'ordenes', 'Compras a Proveedores', 'confirmar', 'Confirmar e ingresar a Kardex', 'compras.ordenes.confirmar', 'Confirmar compras generando el ingreso automático en Kardex', 163),
                    ('COMPRAS', 'Compras', 'ordenes', 'Compras a Proveedores', 'anular', 'Anular compra', 'compras.ordenes.anular', 'Anular compras confirmadas revirtiendo su movimiento en Kardex', 164),
                    ('COMPRAS', 'Compras', 'ordenes', 'Compras a Proveedores', 'eliminar', 'Eliminar borrador', 'compras.ordenes.eliminar', 'Eliminar lógicamente compras en estado borrador', 165),
                    ('COMPRAS', 'Compras', 'ordenes', 'Compras a Proveedores', 'exportar', 'Exportar', 'compras.ordenes.exportar', 'Exportar listado de compras a Excel', 166)
                ON DUPLICATE KEY UPDATE
                    modulo = VALUES(modulo),
                    modulo_nombre = VALUES(modulo_nombre),
                    recurso = VALUES(recurso),
                    recurso_nombre = VALUES(recurso_nombre),
                    accion = VALUES(accion),
                    accion_nombre = VALUES(accion_nombre),
                    descripcion = VALUES(descripcion),
                    orden = VALUES(orden)"
            );
        }

        if ($this->hasTable('cargo_permisos') && $this->hasTable('cargos')) {
            $this->execute(
                "INSERT IGNORE INTO cargo_permisos (cargo_id, permiso_id, created_by)
                 SELECT c.id, p.id, 1
                 FROM cargos c
                 INNER JOIN permisos p ON p.modulo = 'COMPRAS'
                 WHERE c.es_sistema = 1
                   AND c.deleted_at IS NULL"
            );
        }

        if ($this->hasTable('usuarios') && $this->table('usuarios')->hasColumn('permisos_version')) {
            $this->execute(
                'UPDATE usuarios u
                 INNER JOIN usuario_cargos uc ON uc.usuario_id = u.id
                 INNER JOIN cargos c ON c.id = uc.cargo_id
                 SET u.permisos_version = u.permisos_version + 1
                 WHERE c.es_sistema = 1
                   AND u.deleted_at IS NULL'
            );
        }
    }

    public function down(): void
    {
        if ($this->hasTable('cargo_permisos') && $this->hasTable('permisos')) {
            $this->execute(
                "DELETE cp FROM cargo_permisos cp
                 INNER JOIN permisos p ON p.id = cp.permiso_id
                 WHERE p.modulo = 'COMPRAS'"
            );
            $this->execute("DELETE FROM permisos WHERE modulo = 'COMPRAS'");
        }

        if ($this->hasTable('compra_detalles')) {
            $this->table('compra_detalles')->drop()->save();
        }
        if ($this->hasTable('compras')) {
            $this->table('compras')->drop()->save();
        }
    }
}
