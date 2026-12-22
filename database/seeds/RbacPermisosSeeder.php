<?php

declare(strict_types=1);

use Phinx\Seed\AbstractSeed;

class RbacPermisosSeeder extends AbstractSeed
{
    public function run(): void
    {
        $pdo = $this->getAdapter()->getConnection();

        // 1. Proteger el cargo ADMIN base como cargo de sistema
        $pdo->exec("UPDATE cargos SET es_sistema = 1 WHERE codigo = 'ADMIN' AND deleted_at IS NULL");

        // 2. Catálogo oficial de permisos Etapa 1 (sincronizado 1:1 con SidebarService)
        $catalogo = [
            // --- ALMACÉN ---
            ['ALMACEN', 'Almacén', 'items', 'Ítems', 'ver', 'Ver módulo', 'almacen.items.ver', 'Visualizar catálogo de ítems y acceso en menú lateral', 100],
            ['ALMACEN', 'Almacén', 'items', 'Ítems', 'crear', 'Crear', 'almacen.items.crear', 'Registrar nuevos ítems en el catálogo', 101],
            ['ALMACEN', 'Almacén', 'items', 'Ítems', 'editar', 'Editar', 'almacen.items.editar', 'Modificar datos y conversiones de ítems', 102],
            ['ALMACEN', 'Almacén', 'items', 'Ítems', 'estado', 'Activar / Desactivar', 'almacen.items.estado', 'Habilitar o inhabilitar ítems del catálogo', 103],
            ['ALMACEN', 'Almacén', 'items', 'Ítems', 'eliminar', 'Eliminar', 'almacen.items.eliminar', 'Eliminar lógicamente ítems sin movimientos ni saldos de inventario', 104],

            ['ALMACEN', 'Almacén', 'unidades', 'Unidades de Medida', 'ver', 'Ver módulo', 'almacen.unidades.ver', 'Visualizar unidades de medida y equivalencias', 110],
            ['ALMACEN', 'Almacén', 'unidades', 'Unidades de Medida', 'crear', 'Crear', 'almacen.unidades.crear', 'Crear nuevas unidades de medida', 111],
            ['ALMACEN', 'Almacén', 'unidades', 'Unidades de Medida', 'editar', 'Editar', 'almacen.unidades.editar', 'Editar unidades de medida existentes', 112],
            ['ALMACEN', 'Almacén', 'unidades', 'Unidades de Medida', 'estado', 'Activar / Desactivar', 'almacen.unidades.estado', 'Activar o desactivar unidades de medida', 113],
            ['ALMACEN', 'Almacén', 'unidades', 'Unidades de Medida', 'eliminar', 'Eliminar', 'almacen.unidades.eliminar', 'Eliminar lógicamente unidades de medida sin ítems ni conversiones asociadas', 114],

            ['ALMACEN', 'Almacén', 'stock', 'Stock en Tiempo Real', 'ver', 'Ver módulo', 'almacen.stock.ver', 'Consultar saldos de stock por almacén y alertas mínimas', 120],
            ['ALMACEN', 'Almacén', 'stock', 'Stock en Tiempo Real', 'exportar', 'Exportar', 'almacen.stock.exportar', 'Exportar existencias a PDF o Excel', 121],

            ['ALMACEN', 'Almacén', 'kardex', 'Kardex Transaccional', 'ver', 'Ver módulo', 'almacen.kardex.ver', 'Consultar historial y detalle de movimientos de Kardex', 130],
            ['ALMACEN', 'Almacén', 'kardex', 'Kardex Transaccional', 'crear', 'Registrar movimiento', 'almacen.kardex.crear', 'Registrar entradas, salidas y transferencias entre almacenes', 131],
            ['ALMACEN', 'Almacén', 'kardex', 'Kardex Transaccional', 'ajustar', 'Ajustar / Mermas', 'almacen.kardex.ajustar', 'Registrar ajustes positivos/negativos por conteo físico, diferencias de recepción o mermas', 132],
            ['ALMACEN', 'Almacén', 'kardex', 'Kardex Transaccional', 'anular', 'Anular', 'almacen.kardex.anular', 'Anular movimientos confirmados generando contra-movimiento', 133],
            ['ALMACEN', 'Almacén', 'kardex', 'Kardex Transaccional', 'exportar', 'Exportar', 'almacen.kardex.exportar', 'Exportar reportes de Kardex a PDF o Excel', 134],

            ['ALMACEN', 'Almacén', 'envases', 'Envases Retornables', 'ver', 'Ver módulo', 'almacen.envases.ver', 'Consultar control de bidones vacíos, llenos y dañados', 140],
            ['ALMACEN', 'Almacén', 'envases', 'Envases Retornables', 'crear', 'Registrar', 'almacen.envases.crear', 'Registrar movimientos de envases retornables', 141],
            ['ALMACEN', 'Almacén', 'envases', 'Envases Retornables', 'editar', 'Ajustar estado', 'almacen.envases.editar', 'Actualizar estados operativos de envases retornables', 142],

            ['ALMACEN', 'Almacén', 'reportes', 'Reportes de Almacén', 'ver', 'Ver módulo', 'almacen.reportes.ver', 'Acceder al centro de reportes de inventario', 150],
            ['ALMACEN', 'Almacén', 'reportes', 'Reportes de Almacén', 'exportar', 'Exportar', 'almacen.reportes.exportar', 'Descargar reportes gerenciales PDF y Excel', 151],

            // --- COMPRAS ---
            ['COMPRAS', 'Compras', 'ordenes', 'Compras a Proveedores', 'ver', 'Ver módulo', 'compras.ordenes.ver', 'Visualizar listado y detalle de compras a proveedores', 160],
            ['COMPRAS', 'Compras', 'ordenes', 'Compras a Proveedores', 'crear', 'Crear borrador', 'compras.ordenes.crear', 'Registrar nuevas compras en borrador', 161],
            ['COMPRAS', 'Compras', 'ordenes', 'Compras a Proveedores', 'editar', 'Editar borrador', 'compras.ordenes.editar', 'Modificar compras en estado borrador', 162],
            ['COMPRAS', 'Compras', 'ordenes', 'Compras a Proveedores', 'confirmar', 'Confirmar e ingresar a Kardex', 'compras.ordenes.confirmar', 'Confirmar compras generando el ingreso automático en Kardex', 163],
            ['COMPRAS', 'Compras', 'ordenes', 'Compras a Proveedores', 'anular', 'Anular compra', 'compras.ordenes.anular', 'Anular compras confirmadas revirtiendo su movimiento en Kardex', 164],
            ['COMPRAS', 'Compras', 'ordenes', 'Compras a Proveedores', 'eliminar', 'Eliminar borrador', 'compras.ordenes.eliminar', 'Eliminar lógicamente compras en estado borrador', 165],
            ['COMPRAS', 'Compras', 'ordenes', 'Compras a Proveedores', 'exportar', 'Exportar', 'compras.ordenes.exportar', 'Exportar listado de compras a Excel', 166],
            ['COMPRAS', 'Compras', 'ordenes', 'Compras a Proveedores', 'completar_comprobante', 'Completar comprobante', 'compras.ordenes.completar_comprobante', 'Completar o actualizar datos de comprobante y guía en compras registradas sin alterar stock', 167],

            // --- VENTAS ---
            ['VENTAS', 'Ventas', 'ordenes', 'Ventas a Clientes', 'ver', 'Ver módulo', 'ventas.ordenes.ver', 'Visualizar listado y detalle de ventas a clientes', 170],
            ['VENTAS', 'Ventas', 'ordenes', 'Ventas a Clientes', 'crear', 'Crear borrador', 'ventas.ordenes.crear', 'Registrar nuevas ventas en borrador', 171],
            ['VENTAS', 'Ventas', 'ordenes', 'Ventas a Clientes', 'editar', 'Editar borrador', 'ventas.ordenes.editar', 'Modificar ventas en estado borrador', 172],
            ['VENTAS', 'Ventas', 'ordenes', 'Ventas a Clientes', 'confirmar', 'Confirmar y emitir salida', 'ventas.ordenes.confirmar', 'Confirmar ventas generando salida automática en Kardex', 173],
            ['VENTAS', 'Ventas', 'ordenes', 'Ventas a Clientes', 'anular', 'Anular venta', 'ventas.ordenes.anular', 'Anular ventas confirmadas revirtiendo su movimiento en Kardex', 174],
            ['VENTAS', 'Ventas', 'ordenes', 'Ventas a Clientes', 'eliminar', 'Eliminar borrador', 'ventas.ordenes.eliminar', 'Eliminar lógicamente ventas en estado borrador', 174],
            ['VENTAS', 'Ventas', 'ordenes', 'Ventas a Clientes', 'exportar', 'Exportar', 'ventas.ordenes.exportar', 'Exportar listado de ventas a Excel', 174],

            // --- DOCUMENTOS / ADJUNTOS ---
            ['DOCUMENTOS', 'Documentos', 'adjuntos', 'Evidencia y Adjuntos', 'ver', 'Ver adjuntos', 'adjuntos.documentos.ver', 'Visualizar y descargar archivos adjuntos de compras y ventas', 175],
            ['DOCUMENTOS', 'Documentos', 'adjuntos', 'Evidencia y Adjuntos', 'subir', 'Subir adjuntos', 'adjuntos.documentos.subir', 'Adjuntar evidencia documental (PDF/imágenes) en compras y ventas', 176],
            ['DOCUMENTOS', 'Documentos', 'adjuntos', 'Evidencia y Adjuntos', 'eliminar', 'Eliminar adjuntos', 'adjuntos.documentos.eliminar', 'Eliminar archivos adjuntos de compras y ventas', 177],
            ['TESORERIA', 'Tesorería', 'pagos', 'Caja y Pagos', 'rapido', 'Marcar como pagado ahora', 'tesoreria.pagos.rapido', 'Marcar compras o ventas al contado como pagadas al momento de registrar', 178],
            ['VENTAS', 'Ventas', 'proformas', 'Proformas / Cotizaciones', 'gestionar', 'Gestionar proformas', 'ventas.proformas.gestionar', 'Crear, revalidar, rechazar y convertir proformas a venta', 179],
            ['VENTAS', 'Ventas', 'ordenes', 'Ventas a Clientes', 'bonificar', 'Otorgar bonificaciones', 'ventas.ordenes.bonificar', 'Incluir unidades bonificadas (promociones 10+1) sin costo en ventas', 180],

            // --- DIRECTORIO ---
            ['DIRECTORIO', 'Directorio', 'terceros', 'Terceros', 'ver', 'Ver módulo', 'directorio.terceros.ver', 'Visualizar directorio unificado de clientes, proveedores, distribuidores y empleados', 180],
            ['DIRECTORIO', 'Directorio', 'terceros', 'Terceros', 'crear', 'Crear', 'directorio.terceros.crear', 'Registrar nuevos terceros con roles múltiples y consultar padrón DNI/RUC', 181],
            ['DIRECTORIO', 'Directorio', 'terceros', 'Terceros', 'editar', 'Editar', 'directorio.terceros.editar', 'Editar ficha de terceros y activar o desactivar sus roles', 182],
            ['DIRECTORIO', 'Directorio', 'terceros', 'Terceros', 'estado', 'Activar / Desactivar', 'directorio.terceros.estado', 'Habilitar o inhabilitar registros del directorio de terceros', 183],
            ['DIRECTORIO', 'Directorio', 'terceros', 'Terceros', 'eliminar', 'Eliminar', 'directorio.terceros.eliminar', 'Eliminar lógicamente terceros sin historial ni referencias operativas', 184],
            ['DIRECTORIO', 'Directorio', 'ficha_empleado', 'Ficha de Empleado', 'ver', 'Ver ficha sensible', 'directorio.ficha_empleado.ver', 'Visualizar fecha de nacimiento completa, contacto de emergencia, grupo sanguíneo y datos internos del personal', 185],
            ['DIRECTORIO', 'Directorio', 'ficha_empleado', 'Ficha de Empleado', 'editar', 'Editar ficha', 'directorio.ficha_empleado.editar', 'Registrar o actualizar la ficha de identificación, contacto de emergencia y datos internos de empleados', 186],
            ['DIRECTORIO', 'Directorio', 'cumpleanos', 'Cumpleaños del Personal', 'ver', 'Ver cumpleaños del mes', 'directorio.cumpleanos.ver', 'Visualizar el bloque de cumpleaños del mes (solo día y mes) en el Dashboard', 187],

            // --- CONFIGURACIÓN ---
            ['CONFIGURACION', 'Configuración', 'empresas', 'Empresas', 'ver', 'Ver módulo', 'configuracion.empresas.ver', 'Visualizar empresas registradas en el ERP', 200],
            ['CONFIGURACION', 'Configuración', 'empresas', 'Empresas', 'crear', 'Crear', 'configuracion.empresas.crear', 'Registrar nuevas empresas o razones sociales', 201],
            ['CONFIGURACION', 'Configuración', 'empresas', 'Empresas', 'editar', 'Editar', 'configuracion.empresas.editar', 'Modificar datos fiscales y comerciales de empresas', 202],
            ['CONFIGURACION', 'Configuración', 'empresas', 'Empresas', 'estado', 'Activar / Desactivar', 'configuracion.empresas.estado', 'Activar o desactivar empresas', 203],
            ['CONFIGURACION', 'Configuración', 'empresas', 'Empresas', 'eliminar', 'Eliminar', 'configuracion.empresas.eliminar', 'Eliminar lógicamente empresas sin registros vinculados', 204],

            ['CONFIGURACION', 'Configuración', 'sucursales', 'Sucursales', 'ver', 'Ver módulo', 'configuracion.sucursales.ver', 'Visualizar plantas y sucursales', 210],
            ['CONFIGURACION', 'Configuración', 'sucursales', 'Sucursales', 'crear', 'Crear', 'configuracion.sucursales.crear', 'Crear nuevas plantas o sucursales', 211],
            ['CONFIGURACION', 'Configuración', 'sucursales', 'Sucursales', 'editar', 'Editar', 'configuracion.sucursales.editar', 'Editar datos de plantas o sucursales', 212],
            ['CONFIGURACION', 'Configuración', 'sucursales', 'Sucursales', 'estado', 'Activar / Desactivar', 'configuracion.sucursales.estado', 'Activar o desactivar sucursales', 213],
            ['CONFIGURACION', 'Configuración', 'sucursales', 'Sucursales', 'eliminar', 'Eliminar', 'configuracion.sucursales.eliminar', 'Eliminar lógicamente sucursales sin almacenes vinculados', 214],

            ['CONFIGURACION', 'Configuración', 'almacenes', 'Almacenes', 'ver', 'Ver módulo', 'configuracion.almacenes.ver', 'Visualizar almacenes físicos configurados', 220],
            ['CONFIGURACION', 'Configuración', 'almacenes', 'Almacenes', 'crear', 'Crear', 'configuracion.almacenes.crear', 'Crear nuevos almacenes físicos', 221],
            ['CONFIGURACION', 'Configuración', 'almacenes', 'Almacenes', 'editar', 'Editar', 'configuracion.almacenes.editar', 'Editar parámetros de almacenes', 222],
            ['CONFIGURACION', 'Configuración', 'almacenes', 'Almacenes', 'estado', 'Activar / Desactivar', 'configuracion.almacenes.estado', 'Activar o desactivar almacenes', 223],
            ['CONFIGURACION', 'Configuración', 'almacenes', 'Almacenes', 'eliminar', 'Eliminar', 'configuracion.almacenes.eliminar', 'Eliminar lógicamente almacenes sin usuarios ni movimientos vinculados', 224],

            ['CONFIGURACION', 'Configuración', 'branding', 'Branding y Login', 'ver', 'Ver módulo', 'configuracion.branding.ver', 'Acceder a la personalización de identidad visual y sesión', 230],
            ['CONFIGURACION', 'Configuración', 'branding', 'Branding y Login', 'editar', 'Editar', 'configuracion.branding.editar', 'Modificar logo, nombre comercial, soporte y tiempo de sesión', 231],

            // --- SEGURIDAD ---
            ['SEGURIDAD', 'Seguridad', 'usuarios', 'Usuarios', 'ver', 'Ver módulo', 'seguridad.usuarios.ver', 'Listar y consultar cuentas de usuario del sistema', 300],
            ['SEGURIDAD', 'Seguridad', 'usuarios', 'Usuarios', 'crear', 'Crear', 'seguridad.usuarios.crear', 'Crear nuevos usuarios y asignar cargo inicial', 301],
            ['SEGURIDAD', 'Seguridad', 'usuarios', 'Usuarios', 'editar', 'Editar', 'seguridad.usuarios.editar', 'Editar perfil y reasignar roles de usuarios', 302],
            ['SEGURIDAD', 'Seguridad', 'usuarios', 'Usuarios', 'estado', 'Activar / Desactivar', 'seguridad.usuarios.estado', 'Activar o inhabilitar acceso de usuarios (Kill Switch)', 304],
            ['SEGURIDAD', 'Seguridad', 'usuarios', 'Usuarios', 'reset_clave', 'Restablecer clave', 'seguridad.usuarios.reset_clave', 'Asignar contraseña temporal y cerrar sesiones activas', 305],
            ['SEGURIDAD', 'Seguridad', 'usuarios', 'Usuarios', 'cerrar_sesiones', 'Cerrar sesiones', 'seguridad.usuarios.cerrar_sesiones', 'Revocar remotamente todas las sesiones activas de un usuario', 306],

            ['SEGURIDAD', 'Seguridad', 'cargos', 'Cargos y Permisos', 'ver', 'Ver módulo', 'seguridad.cargos.ver', 'Visualizar cargos/roles y su resumen de accesos', 310],
            ['SEGURIDAD', 'Seguridad', 'cargos', 'Cargos y Permisos', 'crear', 'Crear', 'seguridad.cargos.crear', 'Crear nuevos cargos o perfiles RBAC', 311],
            ['SEGURIDAD', 'Seguridad', 'cargos', 'Cargos y Permisos', 'editar', 'Editar', 'seguridad.cargos.editar', 'Modificar nombre y descripción de cargos', 312],
            ['SEGURIDAD', 'Seguridad', 'cargos', 'Cargos y Permisos', 'permisos', 'Gestionar matriz', 'seguridad.cargos.permisos', 'Asignar o revocar permisos en la matriz RBAC', 313],
            ['SEGURIDAD', 'Seguridad', 'cargos', 'Cargos y Permisos', 'estado', 'Activar / Desactivar', 'seguridad.cargos.estado', 'Activar o desactivar cargos personalizados', 315],
            ['SEGURIDAD', 'Seguridad', 'cargos', 'Cargos y Permisos', 'eliminar', 'Eliminar', 'seguridad.cargos.eliminar', 'Eliminar lógicamente cargos sin usuarios asignados', 316],

            ['SEGURIDAD', 'Seguridad', 'auditoria', 'Auditoría Forense', 'ver', 'Ver módulo', 'seguridad.auditoria.ver', 'Consultar bitácora forense de acciones críticas', 320],
            ['SEGURIDAD', 'Seguridad', 'auditoria', 'Auditoría Forense', 'exportar', 'Exportar', 'seguridad.auditoria.exportar', 'Exportar registros de auditoría', 321],
        ];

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

        // Mapear codigo => id
        $permisosMap = [];
        $stmtAll = $pdo->query('SELECT id, codigo FROM permisos');
        foreach ($stmtAll->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $permisosMap[(string) $row['codigo']] = (int) $row['id'];
        }

        // 3. Asignación inicial por cargo base (idempotente: solo si el cargo no tiene permisos o si es ADMIN agrega nuevos)
        $permisosPorCargo = [
            'ADMIN' => array_keys($permisosMap),
            'ALMACEN' => [
                'almacen.items.ver', 'almacen.items.crear', 'almacen.items.editar', 'almacen.items.estado',
                'almacen.unidades.ver', 'almacen.unidades.crear', 'almacen.unidades.editar', 'almacen.unidades.estado',
                'almacen.stock.ver', 'almacen.stock.exportar',
                'almacen.kardex.ver', 'almacen.kardex.crear', 'almacen.kardex.ajustar', 'almacen.kardex.anular', 'almacen.kardex.exportar',
                'almacen.envases.ver', 'almacen.envases.crear', 'almacen.envases.editar',
                'almacen.reportes.ver', 'almacen.reportes.exportar',
                'directorio.terceros.ver',
                'configuracion.almacenes.ver',
            ],
            'PRODUCCION' => [
                'almacen.stock.ver',
                'almacen.kardex.ver',
                'almacen.kardex.crear',
                'almacen.envases.ver',
            ],
            'VENTAS' => [
                'almacen.stock.ver',
                'almacen.envases.ver',
                'almacen.reportes.ver',
                'directorio.terceros.ver',
            ],
        ];

        $stmtCargos = $pdo->query('SELECT id, codigo FROM cargos WHERE deleted_at IS NULL');
        $stmtCount = $pdo->prepare('SELECT COUNT(*) FROM cargo_permisos WHERE cargo_id = :cargo_id');
        $stmtInsertPivot = $pdo->prepare(
            'INSERT IGNORE INTO cargo_permisos (cargo_id, permiso_id, created_by) VALUES (:cargo_id, :permiso_id, 1)'
        );

        foreach ($stmtCargos->fetchAll(\PDO::FETCH_ASSOC) as $cargo) {
            $codigoCargo = strtoupper((string) $cargo['codigo']);
            $cargoId = (int) $cargo['id'];

            if (!isset($permisosPorCargo[$codigoCargo])) {
                continue;
            }

            $stmtCount->execute(['cargo_id' => $cargoId]);
            $existentes = (int) $stmtCount->fetchColumn();

            // Para cargos no-ADMIN respetamos si ya fueron personalizados
            if ($codigoCargo !== 'ADMIN' && $existentes > 0) {
                continue;
            }

            foreach ($permisosPorCargo[$codigoCargo] as $codigoPermiso) {
                if (!isset($permisosMap[$codigoPermiso])) {
                    continue;
                }
                $stmtInsertPivot->execute([
                    'cargo_id'   => $cargoId,
                    'permiso_id' => $permisosMap[$codigoPermiso],
                ]);
            }
        }

        // 4. Sincronizar relación usuario_cargos en instalaciones limpias (cuando migrate corre antes de seed)
        $pdo->exec(
            'INSERT IGNORE INTO usuario_cargos (usuario_id, cargo_id, es_principal, created_by)
             SELECT id, cargo_id, 1, COALESCE(created_by, 1)
             FROM usuarios
             WHERE cargo_id IS NOT NULL
               AND deleted_at IS NULL'
        );
    }
}
