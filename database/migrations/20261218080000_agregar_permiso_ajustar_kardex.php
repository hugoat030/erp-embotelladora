<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AgregarPermisoAjustarKardex extends AbstractMigration
{
    public function up(): void
    {
        if ($this->hasTable('permisos')) {
            // Actualizar descripción de crear (sin ajustes) y registrar permiso dedicado para ajustes y mermas
            $this->execute(
                "UPDATE permisos
                 SET descripcion = 'Registrar entradas, salidas y transferencias entre almacenes'
                 WHERE codigo = 'almacen.kardex.crear'"
            );

            $this->execute(
                "INSERT INTO permisos (
                    modulo, modulo_nombre, recurso, recurso_nombre, accion, accion_nombre, codigo, descripcion, orden
                ) VALUES (
                    'ALMACEN', 'Almacén', 'kardex', 'Kardex Transaccional', 'ajustar', 'Ajustar / Mermas',
                    'almacen.kardex.ajustar', 'Registrar ajustes positivos/negativos por conteo físico, diferencias de recepción o mermas', 132
                )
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

            $this->execute("UPDATE permisos SET orden = 133 WHERE codigo = 'almacen.kardex.anular'");
            $this->execute("UPDATE permisos SET orden = 134 WHERE codigo = 'almacen.kardex.exportar'");
        }

        // Asignar por defecto a cargos de sistema (ADMIN) y al cargo ALMACEN (responsable de almacén), nunca a PRODUCCION
        if ($this->hasTable('cargo_permisos') && $this->hasTable('cargos') && $this->hasTable('permisos')) {
            $this->execute(
                "INSERT IGNORE INTO cargo_permisos (cargo_id, permiso_id, created_by)
                 SELECT c.id, p.id, 1
                 FROM cargos c
                 INNER JOIN permisos p ON p.codigo = 'almacen.kardex.ajustar'
                 WHERE (c.es_sistema = 1 OR UPPER(c.codigo) = 'ALMACEN')
                   AND c.deleted_at IS NULL"
            );
        }

        // Incrementar permisos_version para refrescar sesiones en vivo de usuarios afectados
        if ($this->hasTable('usuarios') && $this->table('usuarios')->hasColumn('permisos_version')) {
            $this->execute(
                "UPDATE usuarios u
                 INNER JOIN usuario_cargos uc ON uc.usuario_id = u.id
                 INNER JOIN cargos c ON c.id = uc.cargo_id
                 SET u.permisos_version = u.permisos_version + 1
                 WHERE (c.es_sistema = 1 OR UPPER(c.codigo) = 'ALMACEN')
                   AND u.deleted_at IS NULL"
            );
        }
    }

    public function down(): void
    {
        if ($this->hasTable('cargo_permisos') && $this->hasTable('permisos')) {
            $this->execute(
                "DELETE cp FROM cargo_permisos cp
                 INNER JOIN permisos p ON p.id = cp.permiso_id
                 WHERE p.codigo = 'almacen.kardex.ajustar'"
            );
            $this->execute("DELETE FROM permisos WHERE codigo = 'almacen.kardex.ajustar'");
            $this->execute(
                "UPDATE permisos
                 SET descripcion = 'Registrar entradas, salidas, transferencias y ajustes'
                 WHERE codigo = 'almacen.kardex.crear'"
            );
            $this->execute("UPDATE permisos SET orden = 132 WHERE codigo = 'almacen.kardex.anular'");
            $this->execute("UPDATE permisos SET orden = 133 WHERE codigo = 'almacen.kardex.exportar'");
        }
    }
}
