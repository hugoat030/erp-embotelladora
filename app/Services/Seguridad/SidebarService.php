<?php

declare(strict_types=1);

namespace App\Services\Seguridad;

class SidebarService
{
    /**
     * Construye el menú lateral dinámico filtrado por permisos RBAC (o cargo base)
     * y detecta automáticamente la ruta activa y rutas disponibles en el sistema.
     *
     * @param string                    $cargoCodigo      Código del cargo (ej. ADMIN, ALMACEN, PRODUCCION, VENTAS).
     * @param string                    $rutaActual       Ruta HTTP actual (ej. '/dashboard').
     * @param array<int, string>|null   $permisosUsuario  Lista de códigos de permisos del cargo (cuando exista matriz RBAC).
     * @param array<string, mixed>|null $rutasRegistradas Rutas GET registradas en `config/routes/web.php`.
     * @return array<int, array{
     *     titulo: string,
     *     items: array<int, array{
     *         etiqueta: string,
     *         ruta: string,
     *         icono: string,
     *         activo: bool,
     *         disponible: bool,
     *         badge: ?array{texto: string, tipo: string}
     *     }>
     * }>
     */
    public function obtenerMenu(
        string $cargoCodigo,
        string $rutaActual,
        ?array $permisosUsuario = null,
        ?array $rutasRegistradas = null
    ): array {
        $rutaNormalizada = '/' . trim($rutaActual, '/');
        if ($rutaNormalizada === '//') {
            $rutaNormalizada = '/';
        }

        if ($rutasRegistradas === null) {
            $routes = require dirname(__DIR__, 3) . '/config/routes/web.php';
            $rutasRegistradas = is_array($routes['GET'] ?? null) ? $routes['GET'] : [];
        }

        $secciones = $this->definirCatalogoMenu();
        $resultado = [];
        $rutaActiva = null;
        $mejorLongitud = -1;

        foreach ($secciones as $seccion) {
            $itemsVisibles = [];

            foreach ($seccion['items'] as $item) {
                if (!$this->tieneAcceso($cargoCodigo, $item['permiso'], $item['cargos_defecto'], $permisosUsuario)) {
                    continue;
                }

                $rutaItem = $item['ruta'];
                $disponible = array_key_exists($rutaItem, $rutasRegistradas);
                $coincide = $rutaNormalizada === $rutaItem
                    || ($rutaItem !== '/' && $rutaItem !== '/dashboard' && str_starts_with($rutaNormalizada, $rutaItem . '/'));

                if ($coincide) {
                    $longitud = strlen($rutaItem);
                    if ($longitud > $mejorLongitud) {
                        $mejorLongitud = $longitud;
                        $rutaActiva = $rutaItem;
                    }
                }

                $itemsVisibles[] = [
                    'etiqueta'   => $item['etiqueta'],
                    'ruta'       => $rutaItem,
                    'icono'      => $item['icono'],
                    'activo'     => false,
                    'disponible' => $disponible,
                    'badge'      => $item['badge'] ?? null,
                ];
            }

            if (!empty($itemsVisibles)) {
                $resultado[] = [
                    'titulo' => $seccion['titulo'],
                    'items'  => $itemsVisibles,
                ];
            }
        }

        if ($rutaActiva !== null) {
            foreach ($resultado as &$seccion) {
                foreach ($seccion['items'] as &$item) {
                    $item['activo'] = $item['ruta'] === $rutaActiva;
                }
                unset($item);
            }
            unset($seccion);
        }

        return $resultado;
    }

    /**
     * Definición centralizada de secciones e ítems del Sidebar (Etapa 1).
     *
     * @return array<int, array{
     *     titulo: string,
     *     items: array<int, array{
     *         etiqueta: string,
     *         ruta: string,
     *         icono: string,
     *         permiso: ?string,
     *         cargos_defecto: array<int, string>,
     *         badge?: ?array{texto: string, tipo: string}
     *     }>
     * }>
     */
    private function definirCatalogoMenu(): array
    {
        return [
            [
                'titulo' => 'PRINCIPAL',
                'items'  => [
                    [
                        'etiqueta'       => 'Dashboard',
                        'ruta'           => '/dashboard',
                        'icono'          => 'dashboard',
                        'permiso'        => null,
                        'cargos_defecto' => ['*'],
                    ],
                    [
                        'etiqueta'       => 'Reportes',
                        'ruta'           => '/reportes',
                        'icono'          => 'reportes',
                        'permiso'        => 'almacen.reportes.ver',
                        'cargos_defecto' => ['ADMIN', 'ALMACEN', 'VENTAS'],
                    ],
                ],
            ],
            [
                'titulo' => 'ALMACÉN',
                'items'  => [
                    [
                        'etiqueta'       => 'Ítems',
                        'ruta'           => '/almacen/items',
                        'icono'          => 'items',
                        'permiso'        => 'almacen.items.ver',
                        'cargos_defecto' => ['ADMIN', 'ALMACEN'],
                    ],
                    [
                        'etiqueta'       => 'Inventario',
                        'ruta'           => '/almacen/stock',
                        'icono'          => 'stock',
                        'permiso'        => 'almacen.stock.ver',
                        'cargos_defecto' => ['ADMIN', 'ALMACEN', 'PRODUCCION', 'VENTAS'],
                    ],
                    [
                        'etiqueta'       => 'Kardex',
                        'ruta'           => '/almacen/kardex',
                        'icono'          => 'kardex',
                        'permiso'        => 'almacen.kardex.ver',
                        'cargos_defecto' => ['ADMIN', 'ALMACEN', 'PRODUCCION'],
                    ],
                    [
                        'etiqueta'       => 'Envases',
                        'ruta'           => '/almacen/envases',
                        'icono'          => 'envases',
                        'permiso'        => 'almacen.envases.ver',
                        'cargos_defecto' => ['ADMIN', 'ALMACEN', 'PRODUCCION', 'VENTAS'],
                    ],
                ],
            ],
            [
                'titulo' => 'PRODUCCIÓN',
                'items'  => [
                    [
                        'etiqueta'       => 'Recetas (BOM)',
                        'ruta'           => '/produccion/recetas',
                        'icono'          => 'recetas',
                        'permiso'        => 'produccion.recetas.ver',
                        'cargos_defecto' => ['ADMIN', 'PRODUCCION'],
                    ],
                    [
                        'etiqueta'       => 'Órdenes de Producción',
                        'ruta'           => '/produccion/ordenes',
                        'icono'          => 'produccion',
                        'permiso'        => 'produccion.ordenes.ver',
                        'cargos_defecto' => ['ADMIN', 'PRODUCCION'],
                    ],
                ],
            ],
            [
                'titulo' => 'COMPRAS',
                'items'  => [
                    [
                        'etiqueta'       => 'Compras',
                        'ruta'           => '/compras',
                        'icono'          => 'compras',
                        'permiso'        => 'compras.ordenes.ver',
                        'cargos_defecto' => ['ADMIN'],
                    ],
                ],
            ],
                        [
                'titulo' => 'VENTAS',
                'items'  => [
                    [
                        'etiqueta'       => 'Ventas',
                        'ruta'           => '/ventas',
                        'icono'          => 'ventas',
                        'permiso'        => 'ventas.ordenes.ver',
                        'cargos_defecto' => ['ADMIN'],
                    ],
                    [
                        'etiqueta'       => 'Listas de Precios',
                        'ruta'           => '/ventas/listas-precios',
                        'icono'          => 'categorias',
                        'permiso'        => 'ventas.listas_precios.ver',
                        'cargos_defecto' => ['ADMIN'],
                    ],
                ],
            ],
            [
                'titulo' => 'TESORERÍA',
                'items'  => [
                    [
                        'etiqueta'       => 'Cajas y Bancos',
                        'ruta'           => '/tesoreria/cuentas',
                        'icono'          => 'bancos',
                        'permiso'        => 'tesoreria.cuentas.ver',
                        'cargos_defecto' => ['ADMIN'],
                    ],
                    [
                        'etiqueta'       => 'Movimientos',
                        'ruta'           => '/tesoreria/movimientos',
                        'icono'          => 'billetera',
                        'permiso'        => 'tesoreria.movimientos.ver',
                        'cargos_defecto' => ['ADMIN'],
                    ],
                    [
                        'etiqueta'       => 'Cuentas por Cobrar',
                        'ruta'           => '/tesoreria/cxc',
                        'icono'          => 'cxc',
                        'permiso'        => 'tesoreria.cxc.ver',
                        'cargos_defecto' => ['ADMIN'],
                    ],
                    [
                        'etiqueta'       => 'Cuentas por Pagar',
                        'ruta'           => '/tesoreria/cxp',
                        'icono'          => 'cxp',
                        'permiso'        => 'tesoreria.cxp.ver',
                        'cargos_defecto' => ['ADMIN'],
                    ],
                    [
                        'etiqueta'       => 'Conceptos',
                        'ruta'           => '/tesoreria/conceptos',
                        'icono'          => 'categorias',
                        'permiso'        => 'tesoreria.conceptos.ver',
                        'cargos_defecto' => ['ADMIN'],
                    ],
                ],
            ],
            [
                'titulo' => 'DIRECTORIO',
                'items'  => [
                    [
                        'etiqueta'       => 'Terceros',
                        'ruta'           => '/directorio/terceros',
                        'icono'          => 'terceros',
                        'permiso'        => 'directorio.terceros.ver',
                        'cargos_defecto' => ['ADMIN', 'ALMACEN', 'VENTAS'],
                    ],
                ],
            ],
            [
                'titulo' => 'CONFIGURACIÓN',
                'items'  => [
                    [
                        'etiqueta'       => 'Empresas',
                        'ruta'           => '/configuracion/empresas',
                        'icono'          => 'empresas',
                        'permiso'        => 'configuracion.empresas.ver',
                        'cargos_defecto' => ['ADMIN'],
                    ],
                    [
                        'etiqueta'       => 'Sucursales',
                        'ruta'           => '/configuracion/sucursales',
                        'icono'          => 'sucursales',
                        'permiso'        => 'configuracion.sucursales.ver',
                        'cargos_defecto' => ['ADMIN'],
                    ],
                    [
                        'etiqueta'       => 'Almacenes',
                        'ruta'           => '/configuracion/almacenes',
                        'icono'          => 'almacenes',
                        'permiso'        => 'configuracion.almacenes.ver',
                        'cargos_defecto' => ['ADMIN', 'ALMACEN'],
                    ],
                    [
                        'etiqueta'       => 'Branding',
                        'ruta'           => '/configuracion/branding',
                        'icono'          => 'branding',
                        'permiso'        => 'configuracion.branding.ver',
                        'cargos_defecto' => ['ADMIN'],
                    ],
                ],
            ],
            [
                'titulo' => 'SEGURIDAD',
                'items'  => [
                    [
                        'etiqueta'       => 'Usuarios',
                        'ruta'           => '/seguridad/usuarios',
                        'icono'          => 'usuarios',
                        'permiso'        => 'seguridad.usuarios.ver',
                        'cargos_defecto' => ['ADMIN'],
                    ],
                    [
                        'etiqueta'       => 'Cargos y Permisos',
                        'ruta'           => '/seguridad/cargos',
                        'icono'          => 'cargos',
                        'permiso'        => 'seguridad.cargos.ver',
                        'cargos_defecto' => ['ADMIN'],
                    ],
                    [
                        'etiqueta'       => 'Auditoría',
                        'ruta'           => '/seguridad/auditoria',
                        'icono'          => 'auditoria',
                        'permiso'        => 'seguridad.auditoria.ver',
                        'cargos_defecto' => ['ADMIN'],
                    ],
                ],
            ],
        ];
    }

    /**
     * Evalúa si el usuario puede visualizar un ítem del menú.
     *
     * @param array<int, string>      $cargosDefecto
     * @param array<int, string>|null $permisosUsuario
     */
    private function tieneAcceso(
        string $cargoCodigo,
        ?string $permiso,
        array $cargosDefecto,
        ?array $permisosUsuario
    ): bool {
        if ($permiso === null || in_array('*', $cargosDefecto, true)) {
            return true;
        }

        if ($permisosUsuario !== null) {
            return in_array($permiso, $permisosUsuario, true);
        }

        $cargoUpper = strtoupper(trim($cargoCodigo));
        return $cargoUpper !== '' && in_array($cargoUpper, $cargosDefecto, true);
    }
}
