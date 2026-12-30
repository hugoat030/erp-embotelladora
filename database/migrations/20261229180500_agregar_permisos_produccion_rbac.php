<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AgregarPermisosProduccionRbac extends AbstractMigration
{
    public function up(): void
    {
        if (!$this->hasTable('permisos')) {
            return;
        }

        $catalogo = [
            // Recetas BOM
            ['PRODUCCION', 'Producción', 'recetas', 'Recetas (BOM)', 'ver', 'Ver módulo', 'produccion.recetas.ver', 'Visualizar catálogo y detalle de recetas BOM', 155],
            ['PRODUCCION', 'Producción', 'recetas', 'Recetas (BOM)', 'crear', 'Crear / Clonar', 'produccion.recetas.crear', 'Registrar nuevas recetas BOM y crear versiones clonadas', 156],
            ['PRODUCCION', 'Producción', 'recetas', 'Recetas (BOM)', 'editar', 'Editar', 'produccion.recetas.editar', 'Modificar recetas BOM y sus insumos', 157],
            ['PRODUCCION', 'Producción', 'recetas', 'Recetas (BOM)', 'estado', 'Activar / Desactivar', 'produccion.recetas.estado', 'Habilitar, deshabilitar o marcar vigente una receta BOM', 158],
            ['PRODUCCION', 'Producción', 'recetas', 'Recetas (BOM)', 'eliminar', 'Eliminar', 'produccion.recetas.eliminar', 'Eliminar lógicamente recetas sin órdenes de producción vinculadas', 159],
            ['PRODUCCION', 'Producción', 'recetas', 'Recetas (BOM)', 'simular', 'Simular explosión', 'produccion.recetas.simular', 'Ejecutar simulaciones de explosión de materiales por cantidad de lotes', 160],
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
            // Asignar a ADMIN / ADMIN_EMPRESA (y es_sistema = 1)
            $this->execute(
                "INSERT IGNORE INTO cargo_permisos (cargo_id, permiso_id, created_by)
                 SELECT DISTINCT c.id, p.id, 1
                 FROM cargos c
                 INNER JOIN permisos p ON p.modulo = 'PRODUCCION' AND p.recurso = 'recetas'
                 WHERE c.deleted_at IS NULL
                   AND (c.es_sistema = 1 OR c.codigo IN ('ADMIN', 'ADMIN_EMPRESA'))"
            );

            // Asignar acceso operativo base al cargo PRODUCCION
            $this->execute(
                "INSERT IGNORE INTO cargo_permisos (cargo_id, permiso_id, created_by)
                 SELECT DISTINCT c.id, p.id, 1
                 FROM cargos c
                 INNER JOIN permisos p ON p.codigo IN ('produccion.recetas.ver', 'produccion.recetas.simular')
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
                   AND p.recurso = 'recetas'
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
                 WHERE p.modulo = 'PRODUCCION' AND p.recurso = 'recetas'"
            );
        }

        $this->execute(
            "DELETE FROM permisos WHERE modulo = 'PRODUCCION' AND recurso = 'recetas'"
        );
    }
}
