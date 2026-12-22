<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CrearTablasYPermisosVentas extends AbstractMigration
{
    public function up(): void
    {
        // 1. Cabecera de Ventas (PEN base + snapshot USD opcional para tipo de cambio)
        $ventas = $this->table('ventas', [
            'engine'    => 'InnoDB',
            'collation' => 'utf8mb4_unicode_ci',
        ]);

        $ventas
            ->addColumn('empresa_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('sucursal_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('almacen_origen_id', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('tercero_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('codigo_venta', 'string', ['limit' => 30, 'null' => false])
            ->addColumn('tipo_comprobante', 'enum', [
                'values'  => ['FACTURA', 'BOLETA', 'GUIA_REMISION', 'NOTA_VENTA'],
                'default' => 'NOTA_VENTA',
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
            ->addColumn('tipo_cambio_snapshot', 'decimal', ['precision' => 10, 'scale' => 4, 'default' => 1.0000, 'null' => false])
            ->addColumn('modo_igv', 'enum', [
                'values'  => ['INCLUYE_IGV', 'MAS_IGV', 'EXONERADO'],
                'default' => 'INCLUYE_IGV',
                'null'    => false,
            ])
            ->addColumn('igv_porcentaje', 'decimal', ['precision' => 5, 'scale' => 2, 'default' => 18.00, 'null' => false])
            ->addColumn('subtotal_neto', 'decimal', ['precision' => 12, 'scale' => 2, 'default' => 0, 'null' => false])
            ->addColumn('igv_monto', 'decimal', ['precision' => 12, 'scale' => 2, 'default' => 0, 'null' => false])
            ->addColumn('total', 'decimal', ['precision' => 12, 'scale' => 2, 'default' => 0, 'null' => false])
            ->addColumn('total_pen', 'decimal', ['precision' => 12, 'scale' => 2, 'default' => 0, 'null' => false])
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
            ->addIndex(['empresa_id', 'codigo_venta'], ['unique' => true, 'name' => 'uq_ventas_empresa_codigo'])
            ->addIndex(['empresa_id', 'estado', 'deleted_at'], ['name' => 'idx_ventas_empresa_estado_del'])
            ->addIndex(['empresa_id', 'fecha_emision'], ['name' => 'idx_ventas_empresa_fecha'])
            ->addIndex(['tercero_id'], ['name' => 'idx_ventas_tercero_id'])
            ->addIndex(['almacen_origen_id'], ['name' => 'idx_ventas_almacen_origen'])
            ->addIndex(['kardex_documento_id'], ['name' => 'idx_ventas_kardex_doc'])
            ->addIndex(['deleted_at'], ['name' => 'idx_ventas_deleted_at'])
            ->addForeignKey('empresa_id', 'empresas', 'id', [
                'delete'     => 'RESTRICT',
                'update'     => 'CASCADE',
                'constraint' => 'fk_ventas_empresa_id',
            ])
            ->addForeignKey('sucursal_id', 'sucursales', 'id', [
                'delete'     => 'RESTRICT',
                'update'     => 'CASCADE',
                'constraint' => 'fk_ventas_sucursal_id',
            ])
            ->addForeignKey('almacen_origen_id', 'almacenes', 'id', [
                'delete'     => 'RESTRICT',
                'update'     => 'CASCADE',
                'constraint' => 'fk_ventas_almacen_origen',
            ])
            ->addForeignKey('tercero_id', 'terceros', 'id', [
                'delete'     => 'RESTRICT',
                'update'     => 'CASCADE',
                'constraint' => 'fk_ventas_tercero_id',
            ])
            ->addForeignKey('kardex_documento_id', 'kardex_documentos', 'id', [
                'delete'     => 'SET_NULL',
                'update'     => 'CASCADE',
                'constraint' => 'fk_ventas_kardex_doc_id',
            ])
            ->create();

        // 2. Detalle de Ítems de Venta
        $detalles = $this->table('venta_detalles', [
            'engine'    => 'InnoDB',
            'collation' => 'utf8mb4_unicode_ci',
        ]);

        $detalles
            ->addColumn('empresa_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('venta_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('item_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('unidad_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('item_unidad_id', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('factor_conversion', 'decimal', ['precision' => 12, 'scale' => 4, 'default' => 1, 'null' => false])
            ->addColumn('cantidad', 'decimal', ['precision' => 12, 'scale' => 4, 'null' => false])
            ->addColumn('cantidad_base', 'decimal', ['precision' => 12, 'scale' => 4, 'null' => false])
            ->addColumn('precio_unitario_ingresado', 'decimal', ['precision' => 12, 'scale' => 4, 'null' => false])
            ->addColumn('precio_unitario_base', 'decimal', ['precision' => 12, 'scale' => 4, 'null' => false])
            ->addColumn('subtotal_neto', 'decimal', ['precision' => 12, 'scale' => 2, 'default' => 0, 'null' => false])
            ->addColumn('igv_monto', 'decimal', ['precision' => 12, 'scale' => 2, 'default' => 0, 'null' => false])
            ->addColumn('total_linea', 'decimal', ['precision' => 12, 'scale' => 2, 'default' => 0, 'null' => false])
            ->addColumn('lote_codigo', 'string', ['limit' => 50, 'null' => true])
            ->addColumn('controla_stock', 'boolean', ['default' => true, 'null' => false])
            ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP', 'null' => false])
            ->addIndex(['venta_id'], ['name' => 'idx_venta_det_venta_id'])
            ->addIndex(['empresa_id', 'item_id'], ['name' => 'idx_venta_det_empresa_item'])
            ->addIndex(['unidad_id'], ['name' => 'idx_venta_det_unidad_id'])
            ->addForeignKey('empresa_id', 'empresas', 'id', [
                'delete'     => 'RESTRICT',
                'update'     => 'CASCADE',
                'constraint' => 'fk_venta_det_empresa_id',
            ])
            ->addForeignKey('venta_id', 'ventas', 'id', [
                'delete'     => 'CASCADE',
                'update'     => 'CASCADE',
                'constraint' => 'fk_venta_det_venta_id',
            ])
            ->addForeignKey('item_id', 'items', 'id', [
                'delete'     => 'RESTRICT',
                'update'     => 'CASCADE',
                'constraint' => 'fk_venta_det_item_id',
            ])
            ->addForeignKey('unidad_id', 'unidades_medida', 'id', [
                'delete'     => 'RESTRICT',
                'update'     => 'CASCADE',
                'constraint' => 'fk_venta_det_unidad_id',
            ])
            ->create();

        // 3. Permisos RBAC de Ventas
        if ($this->hasTable('permisos')) {
            $this->execute(
                "INSERT INTO permisos (
                    modulo, modulo_nombre, recurso, recurso_nombre, accion, accion_nombre, codigo, descripcion, orden
                ) VALUES
                    ('VENTAS', 'Ventas', 'ordenes', 'Ventas a Clientes', 'ver', 'Ver módulo', 'ventas.ordenes.ver', 'Visualizar listado y detalle de ventas a clientes', 170),
                    ('VENTAS', 'Ventas', 'ordenes', 'Ventas a Clientes', 'crear', 'Crear borrador', 'ventas.ordenes.crear', 'Registrar nuevas ventas en borrador', 171),
                    ('VENTAS', 'Ventas', 'ordenes', 'Ventas a Clientes', 'editar', 'Editar borrador', 'ventas.ordenes.editar', 'Modificar ventas en estado borrador', 172),
                    ('VENTAS', 'Ventas', 'ordenes', 'Ventas a Clientes', 'confirmar', 'Confirmar y descontar Kardex', 'ventas.ordenes.confirmar', 'Confirmar ventas generando la salida automática en Kardex', 173),
                    ('VENTAS', 'Ventas', 'ordenes', 'Ventas a Clientes', 'anular', 'Anular venta', 'ventas.ordenes.anular', 'Anular ventas confirmadas revirtiendo su salida en Kardex', 174),
                    ('VENTAS', 'Ventas', 'ordenes', 'Ventas a Clientes', 'eliminar', 'Eliminar borrador', 'ventas.ordenes.eliminar', 'Eliminar lógicamente ventas en estado borrador', 175),
                    ('VENTAS', 'Ventas', 'ordenes', 'Ventas a Clientes', 'exportar', 'Exportar', 'ventas.ordenes.exportar', 'Exportar listado de ventas a Excel', 176)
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
                 INNER JOIN permisos p ON p.modulo = 'VENTAS'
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
                 WHERE p.modulo = 'VENTAS'"
            );
            $this->execute("DELETE FROM permisos WHERE modulo = 'VENTAS'");
        }

        if ($this->hasTable('venta_detalles')) {
            $this->table('venta_detalles')->drop()->save();
        }
        if ($this->hasTable('ventas')) {
            $this->table('ventas')->drop()->save();
        }
    }
}