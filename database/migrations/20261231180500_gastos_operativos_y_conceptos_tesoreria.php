<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class GastosOperativosYConceptosTesoreria extends AbstractMigration
{
    public function up(): void
    {
        // 1. Extender tabla compras para soportar GASTO_SERVICIO (una sola cabecera/línea sin Kardex)
        if ($this->hasTable('compras')) {
            $compras = $this->table('compras');
            $changed = false;

            if (!$compras->hasColumn('tipo_compra')) {
                $compras->addColumn('tipo_compra', 'enum', [
                    'values'  => ['MERCADERIA', 'GASTO_SERVICIO'],
                    'default' => 'MERCADERIA',
                    'null'    => false,
                    'after'   => 'codigo_compra',
                ]);
                $changed = true;
            }

            if (!$compras->hasColumn('concepto_id')) {
                $compras->addColumn('concepto_id', 'integer', [
                    'signed' => false,
                    'null'   => true,
                    'after'  => 'tipo_compra',
                ]);
                $changed = true;
            }

            if (!$compras->hasColumn('descripcion_gasto')) {
                $compras->addColumn('descripcion_gasto', 'string', [
                    'limit' => 255,
                    'null'  => true,
                    'after' => 'concepto_id',
                ]);
                $changed = true;
            }

            if (!$compras->hasIndexByName('idx_compras_emp_tipo_est_del')) {
                $compras->addIndex(['empresa_id', 'tipo_compra', 'estado', 'deleted_at'], [
                    'name' => 'idx_compras_emp_tipo_est_del',
                ]);
                $changed = true;
            }

            if (!$compras->hasIndexByName('idx_compras_concepto_id')) {
                $compras->addIndex(['concepto_id'], [
                    'name' => 'idx_compras_concepto_id',
                ]);
                $changed = true;
            }

            if ($this->hasTable('tesoreria_conceptos') && !$compras->hasForeignKey('concepto_id')) {
                $compras->addForeignKey('concepto_id', 'tesoreria_conceptos', 'id', [
                    'delete'     => 'RESTRICT',
                    'update'     => 'CASCADE',
                    'constraint' => 'fk_compras_concepto_id',
                ]);
                $changed = true;
            }

            if ($changed) {
                $compras->update();
            }
        }

        // 2. Sembrar conceptos operativos frecuentes (es_sistema = 0 para permitir edición/desactivación)
        if ($this->hasTable('tesoreria_conceptos') && $this->hasTable('empresas')) {
            $this->execute(
                "INSERT IGNORE INTO tesoreria_conceptos (empresa_id, codigo, nombre, tipo_flujo, es_sistema, estado, created_by)
                 SELECT e.id, c.codigo, c.nombre, 'EGRESO', 0, 'ACTIVO', 1
                 FROM empresas e
                 CROSS JOIN (
                     SELECT 'SERV_LUZ' AS codigo, 'Servicio de Luz / Energía Eléctrica' AS nombre
                     UNION ALL SELECT 'SERV_AGUA', 'Servicio de Agua y Desagüe'
                     UNION ALL SELECT 'SERV_INTERNET', 'Servicio de Internet / Telefonía'
                     UNION ALL SELECT 'FLETE_TRANSPORTE', 'Fletes y Transporte'
                     UNION ALL SELECT 'COMBUSTIBLE', 'Gasolina / Combustible'
                     UNION ALL SELECT 'MANTENIMIENTO', 'Mantenimiento y Reparaciones'
                     UNION ALL SELECT 'ALQUILER', 'Alquiler de Local / Planta'
                 ) c
                 WHERE e.deleted_at IS NULL"
            );
        }

        // 3. Permisos RBAC para CRUD de conceptos de tesorería
        if ($this->hasTable('permisos')) {
            $this->execute(
                "INSERT INTO permisos (
                    modulo, modulo_nombre, recurso, recurso_nombre, accion, accion_nombre, codigo, descripcion, orden
                ) VALUES
                    ('TESORERIA', 'Tesorería', 'conceptos', 'Conceptos de Tesorería', 'ver', 'Ver conceptos', 'tesoreria.conceptos.ver', 'Visualizar catálogo de conceptos de ingresos y gastos operativos', 197),
                    ('TESORERIA', 'Tesorería', 'conceptos', 'Conceptos de Tesorería', 'crear', 'Crear concepto', 'tesoreria.conceptos.crear', 'Registrar nuevos conceptos de ingresos o gastos', 198),
                    ('TESORERIA', 'Tesorería', 'conceptos', 'Conceptos de Tesorería', 'editar', 'Editar concepto', 'tesoreria.conceptos.editar', 'Modificar conceptos no restringidos', 199),
                    ('TESORERIA', 'Tesorería', 'conceptos', 'Conceptos de Tesorería', 'estado', 'Activar/Desactivar concepto', 'tesoreria.conceptos.estado', 'Cambiar estado operativo de conceptos de tesorería', 200),
                    ('TESORERIA', 'Tesorería', 'conceptos', 'Conceptos de Tesorería', 'eliminar', 'Eliminar concepto', 'tesoreria.conceptos.eliminar', 'Eliminar lógicamente conceptos sin movimientos ni compras asociadas', 201)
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

            if ($this->hasTable('cargo_permisos') && $this->hasTable('cargos')) {
                $this->execute(
                    "INSERT IGNORE INTO cargo_permisos (cargo_id, permiso_id, created_by)
                     SELECT c.id, p.id, 1
                     FROM cargos c
                     INNER JOIN permisos p ON p.modulo = 'TESORERIA' AND p.recurso = 'conceptos'
                     WHERE c.es_sistema = 1 AND c.deleted_at IS NULL"
                );
            }

            if ($this->hasTable('usuarios') && $this->table('usuarios')->hasColumn('permisos_version')) {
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
                 WHERE p.modulo = 'TESORERIA' AND p.recurso = 'conceptos'"
            );
            $this->execute("DELETE FROM permisos WHERE modulo = 'TESORERIA' AND recurso = 'conceptos'");
        }

        if ($this->hasTable('compras')) {
            $compras = $this->table('compras');
            $changed = false;

            if ($compras->hasForeignKey('concepto_id')) {
                $compras->dropForeignKey('concepto_id');
                $changed = true;
            }
            if ($compras->hasIndexByName('idx_compras_concepto_id')) {
                $compras->removeIndexByName('idx_compras_concepto_id');
                $changed = true;
            }
            if ($compras->hasIndexByName('idx_compras_emp_tipo_est_del')) {
                $compras->removeIndexByName('idx_compras_emp_tipo_est_del');
                $changed = true;
            }
            if ($compras->hasColumn('descripcion_gasto')) {
                $compras->removeColumn('descripcion_gasto');
                $changed = true;
            }
            if ($compras->hasColumn('concepto_id')) {
                $compras->removeColumn('concepto_id');
                $changed = true;
            }
            if ($compras->hasColumn('tipo_compra')) {
                $compras->removeColumn('tipo_compra');
                $changed = true;
            }

            if ($changed) {
                $compras->update();
            }
        }
    }
}
