<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class Fase1ComprasFlexiblesYAdjuntos extends AbstractMigration
{
    public function up(): void
    {
        // 1. Compras flexibles: tipo_comprobante opcional, guía corta y estado documental
        if ($this->hasTable('compras')) {
            $compras = $this->table('compras');

            $compras->changeColumn('tipo_comprobante', 'enum', [
                'values'  => ['FACTURA', 'BOLETA', 'GUIA_REMISION', 'NOTA_COMPRA'],
                'null'    => true,
                'default' => null,
            ]);

            if (!$compras->hasColumn('nro_guia_referencia')) {
                $compras->addColumn('nro_guia_referencia', 'string', [
                    'limit' => 40,
                    'null'  => true,
                    'after' => 'numero_comprobante',
                ]);
            }

            if (!$compras->hasColumn('estado_documental')) {
                $compras->addColumn('estado_documental', 'enum', [
                    'values'  => ['PENDIENTE_COMPROBANTE', 'COMPLETO'],
                    'default' => 'COMPLETO',
                    'null'    => false,
                    'after'   => 'nro_guia_referencia',
                ]);
            }

            $compras->update();

            if (!$compras->hasIndex('idx_compras_guia_ref')) {
                $compras->addIndex(['empresa_id', 'nro_guia_referencia'], ['name' => 'idx_compras_guia_ref'])->update();
            }
            if (!$compras->hasIndex('idx_compras_estado_doc')) {
                $compras->addIndex(['empresa_id', 'estado_documental'], ['name' => 'idx_compras_estado_doc'])->update();
            }
        }

        // 2. Tabla transversal de evidencia documental (Compras y Ventas)
        if (!$this->hasTable('documento_adjuntos')) {
            $adjuntos = $this->table('documento_adjuntos', [
                'engine'    => 'InnoDB',
                'collation' => 'utf8mb4_unicode_ci',
            ]);

            $adjuntos
                ->addColumn('empresa_id', 'integer', ['signed' => false, 'null' => false])
                ->addColumn('entidad_tipo', 'enum', ['values' => ['COMPRA', 'VENTA'], 'null' => false])
                ->addColumn('entidad_id', 'integer', ['signed' => false, 'null' => false])
                ->addColumn('tipo_documento', 'string', ['limit' => 40, 'default' => 'COMPROBANTE', 'null' => false])
                ->addColumn('nombre_original', 'string', ['limit' => 180, 'null' => false])
                ->addColumn('nombre_archivo', 'string', ['limit' => 120, 'null' => false])
                ->addColumn('ruta_relativa', 'string', ['limit' => 255, 'null' => false])
                ->addColumn('mime_type', 'string', ['limit' => 100, 'null' => false])
                ->addColumn('tamano_bytes', 'integer', ['signed' => false, 'null' => false])
                ->addColumn('usuario_id', 'integer', ['signed' => false, 'null' => false])
                ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP', 'null' => false])
                ->addColumn('deleted_at', 'timestamp', ['null' => true])
                ->addIndex(['empresa_id', 'entidad_tipo', 'entidad_id', 'deleted_at'], ['name' => 'idx_adj_entidad'])
                ->addIndex(['usuario_id'], ['name' => 'idx_adj_usuario'])
                ->addForeignKey('empresa_id', 'empresas', 'id', [
                    'delete'     => 'RESTRICT',
                    'update'     => 'CASCADE',
                    'constraint' => 'fk_adjuntos_empresa_id',
                ])
                ->addForeignKey('usuario_id', 'usuarios', 'id', [
                    'delete'     => 'RESTRICT',
                    'update'     => 'CASCADE',
                    'constraint' => 'fk_adjuntos_usuario_id',
                ])
                ->create();
        }

        // 3. Permisos RBAC Fase 1
        if ($this->hasTable('permisos')) {
            $this->execute(
                "INSERT IGNORE INTO permisos (
                    modulo, modulo_nombre, recurso, recurso_nombre, accion, accion_nombre, codigo, descripcion, orden
                ) VALUES
                    ('COMPRAS', 'Compras', 'ordenes', 'Compras a Proveedores', 'completar_comprobante', 'Completar comprobante', 'compras.ordenes.completar_comprobante', 'Completar o actualizar datos de comprobante y guía en compras registradas sin alterar stock', 167),
                    ('DOCUMENTOS', 'Documentos', 'adjuntos', 'Evidencia y Adjuntos', 'ver', 'Ver adjuntos', 'adjuntos.documentos.ver', 'Visualizar y descargar archivos adjuntos de compras y ventas', 175),
                    ('DOCUMENTOS', 'Documentos', 'adjuntos', 'Evidencia y Adjuntos', 'subir', 'Subir adjuntos', 'adjuntos.documentos.subir', 'Adjuntar evidencia documental (PDF/imágenes) en compras y ventas', 176),
                    ('DOCUMENTOS', 'Documentos', 'adjuntos', 'Evidencia y Adjuntos', 'eliminar', 'Eliminar adjuntos', 'adjuntos.documentos.eliminar', 'Eliminar archivos adjuntos de compras y ventas', 177)"
            );

            if ($this->hasTable('cargo_permisos') && $this->hasTable('cargos')) {
                $this->execute(
                    "INSERT IGNORE INTO cargo_permisos (cargo_id, permiso_id, created_by)
                     SELECT c.id, p.id, 1
                     FROM cargos c
                     INNER JOIN permisos p ON p.codigo IN (
                         'compras.ordenes.completar_comprobante',
                         'adjuntos.documentos.ver',
                         'adjuntos.documentos.subir',
                         'adjuntos.documentos.eliminar'
                     )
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
                 WHERE p.codigo IN (
                     'compras.ordenes.completar_comprobante',
                     'adjuntos.documentos.ver',
                     'adjuntos.documentos.subir',
                     'adjuntos.documentos.eliminar'
                 )"
            );
            $this->execute(
                "DELETE FROM permisos WHERE codigo IN (
                    'compras.ordenes.completar_comprobante',
                    'adjuntos.documentos.ver',
                    'adjuntos.documentos.subir',
                    'adjuntos.documentos.eliminar'
                )"
            );
        }

        if ($this->hasTable('documento_adjuntos')) {
            $this->table('documento_adjuntos')->drop()->save();
        }

        if ($this->hasTable('compras')) {
            $compras = $this->table('compras');
            if ($compras->hasIndex('idx_compras_guia_ref')) {
                $compras->removeIndexByName('idx_compras_guia_ref')->update();
            }
            if ($compras->hasIndex('idx_compras_estado_doc')) {
                $compras->removeIndexByName('idx_compras_estado_doc')->update();
            }
            if ($compras->hasColumn('estado_documental')) {
                $compras->removeColumn('estado_documental');
            }
            if ($compras->hasColumn('nro_guia_referencia')) {
                $compras->removeColumn('nro_guia_referencia');
            }
            $compras->changeColumn('tipo_comprobante', 'enum', [
                'values'  => ['FACTURA', 'BOLETA', 'GUIA_REMISION', 'NOTA_COMPRA'],
                'default' => 'FACTURA',
                'null'    => false,
            ]);
            $compras->update();
        }
    }
}
