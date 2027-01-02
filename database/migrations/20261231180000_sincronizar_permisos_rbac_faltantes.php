<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class SincronizarPermisosRbacFaltantes extends AbstractMigration
{
    public function up(): void
    {
        if (!$this->hasTable('permisos')) {
            return;
        }

        $catalogo = [
            ['DIRECTORIO', 'Directorio', 'terceros', 'Terceros', 'regularizar_doc', 'Regularizar documento fiscal', 'directorio.terceros.regularizar_doc', 'Asignar DNI, RUC, CE o Pasaporte a un tercero registrado inicialmente sin documento (SIN_DOC), conservando su historial', 255],
            ['VENTAS', 'Ventas', 'listas_precios', 'Listas de Precios', 'exportar', 'Exportar', 'ventas.listas_precios.exportar', 'Exportar tarifarios y listas de precios a PDF o Excel', 209],
            ['TESORERIA', 'Tesorería', 'tipo_cambio', 'Tipo de Cambio', 'editar', 'Actualizar TC', 'tesoreria.tipo_cambio.editar', 'Registrar o actualizar el tipo de cambio de compra y venta', 236],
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
            // 1. Asignar a cargos de sistema / ADMIN / ADMIN_EMPRESA
            $this->execute(
                "INSERT IGNORE INTO cargo_permisos (cargo_id, permiso_id, created_by)
                 SELECT DISTINCT c.id, p.id, 1
                 FROM cargos c
                 INNER JOIN permisos p ON p.codigo IN (
                     'directorio.terceros.regularizar_doc',
                     'ventas.listas_precios.exportar',
                     'tesoreria.tipo_cambio.editar'
                 )
                 WHERE c.deleted_at IS NULL
                   AND (c.es_sistema = 1 OR c.codigo IN ('ADMIN', 'ADMIN_EMPRESA'))"
            );

            // 2. Herencia segura para no romper roles existentes
            $herencias = [
                'directorio.terceros.regularizar_doc' => 'directorio.terceros.editar',
                'ventas.listas_precios.exportar'      => 'ventas.listas_precios.ver',
                'tesoreria.tipo_cambio.editar'        => 'tesoreria.cuentas.editar',
            ];

            $stmtHerencia = $pdo->prepare(
                'INSERT IGNORE INTO cargo_permisos (cargo_id, permiso_id, created_by)
                 SELECT DISTINCT cp.cargo_id, p_new.id, 1
                 FROM cargo_permisos cp
                 INNER JOIN permisos p_old ON p_old.id = cp.permiso_id AND p_old.codigo = :old_code
                 INNER JOIN permisos p_new ON p_new.codigo = :new_code'
            );

            foreach ($herencias as $nuevo => $actual) {
                $stmtHerencia->execute([
                    'old_code' => $actual,
                    'new_code' => $nuevo,
                ]);
            }
        }

        if ($this->hasTable('usuarios') && $this->table('usuarios')->hasColumn('permisos_version')) {
            $this->execute(
                "UPDATE usuarios u
                 INNER JOIN usuario_cargos uc ON uc.usuario_id = u.id
                 INNER JOIN cargo_permisos cp ON cp.cargo_id = uc.cargo_id
                 INNER JOIN permisos p ON p.id = cp.permiso_id
                 SET u.permisos_version = u.permisos_version + 1
                 WHERE p.codigo IN (
                     'directorio.terceros.regularizar_doc',
                     'ventas.listas_precios.exportar',
                     'tesoreria.tipo_cambio.editar'
                 )
                   AND u.deleted_at IS NULL"
            );
        }
    }

    public function down(): void
    {
        if (!$this->hasTable('permisos')) {
            return;
        }

        // Solo revertir los 2 permisos nuevos (regularizar_doc pertenece a su migración original)
        $codigos = "'ventas.listas_precios.exportar', 'tesoreria.tipo_cambio.editar'";
        if ($this->hasTable('cargo_permisos')) {
            $this->execute(
                "DELETE cp FROM cargo_permisos cp
                 INNER JOIN permisos p ON p.id = cp.permiso_id
                 WHERE p.codigo IN ($codigos)"
            );
        }

        $this->execute("DELETE FROM permisos WHERE codigo IN ($codigos)");
    }
}
