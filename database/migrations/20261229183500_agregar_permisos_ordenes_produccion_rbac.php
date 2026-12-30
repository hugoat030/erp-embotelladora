<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AgregarPermisosOrdenesProduccionRbac extends AbstractMigration
{
    public function up(): void
    {
        if (!$this->hasTable('permisos')) {
            return;
        }

        $catalogo = [
            ['PRODUCCION', 'Producción', 'ordenes', 'Órdenes de Producción', 'ver', 'Ver módulo', 'produccion.ordenes.ver', 'Visualizar listado, detalle e impresión de órdenes de producción', 161],
            ['PRODUCCION', 'Producción', 'ordenes', 'Órdenes de Producción', 'crear', 'Crear borrador', 'produccion.ordenes.crear', 'Programar nuevas órdenes de producción en estado borrador', 162],
            ['PRODUCCION', 'Producción', 'ordenes', 'Órdenes de Producción', 'editar', 'Editar borrador', 'produccion.ordenes.editar', 'Modificar órdenes de producción en estado borrador', 163],
            ['PRODUCCION', 'Producción', 'ordenes', 'Órdenes de Producción', 'confirmar', 'Confirmar y cerrar', 'produccion.ordenes.confirmar', 'Confirmar consumos reales generando movimientos atómicos en Kardex y envases', 164],
            ['PRODUCCION', 'Producción', 'ordenes', 'Órdenes de Producción', 'anular', 'Anular orden', 'produccion.ordenes.anular', 'Anular órdenes confirmadas revirtiendo Kardex y envases retornables no despachados', 165],
            ['PRODUCCION', 'Producción', 'ordenes', 'Órdenes de Producción', 'eliminar', 'Eliminar borrador', 'produccion.ordenes.eliminar', 'Eliminar lógicamente órdenes de producción en borrador', 166],
            ['PRODUCCION', 'Producción', 'ordenes', 'Órdenes de Producción', 'exportar', 'Exportar / PDF', 'produccion.ordenes.exportar', 'Descargar PDF e informes de órdenes de producción', 167],
        ];

        $pdo = $this->getAdapter()->getConnection();
        $stmtUpsert = $pdo->prepare(
            'INSERT INTO permisos (
                modulo, modulo_nombre, recurso, recurso_nombre, accion, accion_nombre, codigo, descripcion, orden
            ) VALUES (
                :modulo, :modulo_nombre, :recurso, :recurso_nombre, :accion, :accion_nombre, :codigo, :descripcion, :orden
            )
            ON DUPLICATE KEY UPDATE
                modulo = VALUES(modulo),
                modulo_nombre = VALUES(modulo_nombre),
                recurso = VALUES(recurso),
                recurso_nombre = VALUES(recurso_nombre),
                accion = VALUES(accion),
                accion_nombre = VALUES(accion_nombre),
                descripcion = VALUES(descripcion),
                orden = VALUES(orden)'
        );

        foreach ($catalogo as $item) {
            $stmtUpsert->execute([
                'modulo'         => $item[0],
                'modulo_nombre'  => $item[1],
                'recurso'        => $item[2],
                'recurso_nombre' => $item[3],
                'accion'         => $item[4],
                'accion_nombre'  => $item[5],
                'codigo'         => $item[6],
                'descripcion'    => $item[7],
                'orden'          => $item[8],
            ]);
        }

        if ($this->hasTable('cargo_permisos') && $this->hasTable('cargos')) {
            $this->execute(
                "INSERT IGNORE INTO cargo_permisos (cargo_id, permiso_id, created_by)
                 SELECT DISTINCT c.id, p.id, 1
                 FROM cargos c
                 INNER JOIN permisos p ON p.modulo = 'PRODUCCION' AND p.recurso = 'ordenes'
                 WHERE c.deleted_at IS NULL
                   AND (c.es_sistema = 1 OR c.codigo IN ('ADMIN', 'ADMIN_EMPRESA'))"
            );

            $this->execute(
                "INSERT IGNORE INTO cargo_permisos (cargo_id, permiso_id, created_by)
                 SELECT DISTINCT c.id, p.id, 1
                 FROM cargos c
                 INNER JOIN permisos p ON p.codigo IN (
                     'produccion.ordenes.ver',
                     'produccion.ordenes.crear',
                     'produccion.ordenes.editar',
                     'produccion.ordenes.confirmar',
                     'produccion.ordenes.exportar'
                 )
                 WHERE c.deleted_at IS NULL
                   AND c.codigo = 'PRODUCCION'"
            );
        }

        if ($this->hasTable('usuarios') && $this->table('usuarios')->hasColumn('permisos_version')) {
            $this->execute(
                "UPDATE usuarios u
                 INNER JOIN usuario_cargos uc ON uc.usuario_id = u.id
                 INNER JOIN cargo_permisos cp ON cp.cargo_id = uc.cargo_id
                 INNER JOIN permisos p ON p.id = cp.permiso_id
                 SET u.permisos_version = u.permisos_version + 1
                 WHERE p.modulo = 'PRODUCCION'
                   AND p.recurso = 'ordenes'
                   AND u.deleted_at IS NULL"
            );
        }
    }

    public function down(): void
    {
        if (!$this->hasTable('permisos')) {
            return;
        }

        if ($this->hasTable('cargo_permisos')) {
            $this->execute(
                "DELETE cp FROM cargo_permisos cp
                 INNER JOIN permisos p ON p.id = cp.permiso_id
                 WHERE p.modulo = 'PRODUCCION' AND p.recurso = 'ordenes'"
            );
        }

        $this->execute(
            "DELETE FROM permisos WHERE modulo = 'PRODUCCION' AND recurso = 'ordenes'"
        );
    }
}
