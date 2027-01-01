<?php

declare(strict_types=1);

namespace App\Services\Seguridad;

use App\Repositories\Seguridad\AuditLogRepository;
use DateTimeImmutable;
use Throwable;

class AuditService
{
    private const ENTIDAD_ETIQUETAS = [
        'usuarios'        => 'Usuarios',
        'cargos'          => 'Cargos y Permisos',
        'seguridad'              => 'Seguridad / Accesos',
        'user_sessions'          => 'Sesiones',
        'user_activation_tokens' => 'Enlaces de Activación',
        'branding_config' => 'Branding y Login',
        'audit_logs'      => 'Auditoría',
        'empresas'        => 'Empresas',
        'sucursales'      => 'Sucursales',
        'almacenes'       => 'Almacenes',
        'terceros'          => 'Directorio de Terceros',
        'empleado_perfiles' => 'Ficha de Empleado',
        'unidades_medida'   => 'Unidades de Medida',
        'item_categorias'   => 'Categorías de Ítems',
        'items'             => 'Ítems',
        'kardex'            => 'Kardex',
        'envases_retornables' => 'Envases Retornables',
        'reportes_almacen'  => 'Reportes de Almacén',
        'recetas'           => 'Recetas (BOM)',
        'ordenes_produccion'=> 'Órdenes de Producción',
        'compras'           => 'Compras a Proveedores',
        'ventas'            => 'Ventas a Clientes',
        'tesoreria_cuentas'      => 'Cajas y Bancos',
        'tesoreria_conceptos'    => 'Conceptos de Tesorería',
        'tesoreria_movimientos'  => 'Movimientos de Tesorería',
        'tesoreria_tipos_cambio' => 'Tipos de Cambio',
        'documento_adjuntos' => 'Evidencia y Adjuntos',
    ];

    private const ACCION_META = [
        'LOGIN_EXITOSO'             => ['etiqueta' => 'Inicio de sesión', 'nivel' => 'success'],
        'LOGIN_FALLIDO'             => ['etiqueta' => 'Intento fallido de login', 'nivel' => 'danger'],
        'CUENTA_BLOQUEADA'          => ['etiqueta' => 'Cuenta bloqueada', 'nivel' => 'danger'],
        'LOGIN_BLOQUEADO'               => ['etiqueta' => 'Acceso rechazado (bloqueo)', 'nivel' => 'danger'],
        'ACCESO_DENEGADO'               => ['etiqueta' => 'Acceso denegado (403)', 'nivel' => 'danger'],
        'SESION_REVOCADA_EN_VIVO'       => ['etiqueta' => 'Sesión revocada en vivo', 'nivel' => 'danger'],
        'LOGOUT'                        => ['etiqueta' => 'Cierre de sesión', 'nivel' => 'info'],
        'SESION_EXPIRADA'           => ['etiqueta' => 'Sesión expirada', 'nivel' => 'warning'],
        'LOGOUT_GLOBAL'             => ['etiqueta' => 'Cierre global de sesiones', 'nivel' => 'warning'],
        'CAMBIO_CLAVE'              => ['etiqueta' => 'Cambio de contraseña', 'nivel' => 'info'],
        'ACTUALIZAR_BRANDING'       => ['etiqueta' => 'Actualización de Branding', 'nivel' => 'info'],
        'CREAR_CARGO'               => ['etiqueta' => 'Creación de cargo', 'nivel' => 'success'],
        'EDITAR_CARGO'              => ['etiqueta' => 'Edición de cargo', 'nivel' => 'info'],
        'ACTUALIZAR_PERMISOS_CARGO' => ['etiqueta' => 'Cambio de matriz RBAC', 'nivel' => 'warning'],
        'CAMBIAR_ESTADO_CARGO'      => ['etiqueta' => 'Cambio de estado de cargo', 'nivel' => 'warning'],
        'ELIMINAR_CARGO'            => ['etiqueta' => 'Eliminación de cargo', 'nivel' => 'danger'],
        'CREAR_USUARIO'             => ['etiqueta' => 'Creación de usuario', 'nivel' => 'success'],
        'EDITAR_USUARIO'                => ['etiqueta' => 'Edición de usuario', 'nivel' => 'info'],
        'CAMBIAR_ESTADO_USUARIO'        => ['etiqueta' => 'Cambio de estado de usuario', 'nivel' => 'danger'],
        'RESETEAR_CLAVE_USUARIO'        => ['etiqueta' => 'Restablecimiento de clave', 'nivel' => 'warning'],
        'GENERAR_ENLACE_RECUPERACION'   => ['etiqueta' => 'Enlace de recuperación emitido', 'nivel' => 'warning'],
        'ACTIVAR_CUENTA_ENLACE'         => ['etiqueta' => 'Activación de cuenta por enlace', 'nivel' => 'success'],
        'ENLACE_ACTIVACION_RECHAZADO'   => ['etiqueta' => 'Enlace de activación rechazado', 'nivel' => 'danger'],
        'REVOCAR_SESIONES_USUARIO'  => ['etiqueta' => 'Revocación remota de sesiones', 'nivel' => 'warning'],
        'EXPORTAR_AUDITORIA'        => ['etiqueta' => 'Exportación de bitácora', 'nivel' => 'info'],
        'CREAR_EMPRESA'             => ['etiqueta' => 'Creación de empresa', 'nivel' => 'success'],
        'EDITAR_EMPRESA'            => ['etiqueta' => 'Edición de empresa', 'nivel' => 'info'],
        'CAMBIAR_ESTADO_EMPRESA'    => ['etiqueta' => 'Cambio de estado de empresa', 'nivel' => 'warning'],
        'ELIMINAR_EMPRESA'          => ['etiqueta' => 'Eliminación de empresa', 'nivel' => 'danger'],
        'CREAR_SUCURSAL'            => ['etiqueta' => 'Creación de sucursal', 'nivel' => 'success'],
        'EDITAR_SUCURSAL'           => ['etiqueta' => 'Edición de sucursal', 'nivel' => 'info'],
        'CAMBIAR_ESTADO_SUCURSAL'   => ['etiqueta' => 'Cambio de estado de sucursal', 'nivel' => 'warning'],
        'ELIMINAR_SUCURSAL'         => ['etiqueta' => 'Eliminación de sucursal', 'nivel' => 'danger'],
        'CREAR_ALMACEN'             => ['etiqueta' => 'Creación de almacén', 'nivel' => 'success'],
        'EDITAR_ALMACEN'            => ['etiqueta' => 'Edición de almacén', 'nivel' => 'info'],
        'CAMBIAR_ESTADO_ALMACEN'    => ['etiqueta' => 'Cambio de estado de almacén', 'nivel' => 'warning'],
        'ELIMINAR_ALMACEN'          => ['etiqueta' => 'Eliminación de almacén', 'nivel' => 'danger'],
        'CREAR_TERCERO'             => ['etiqueta' => 'Creación de tercero', 'nivel' => 'success'],
        'EDITAR_TERCERO'            => ['etiqueta' => 'Edición de tercero', 'nivel' => 'info'],
        'REGULARIZAR_DOC_TERCERO'   => ['etiqueta' => 'Regularización fiscal de tercero', 'nivel' => 'warning'],
        'ACTUALIZAR_ROLES_TERCERO'  => ['etiqueta' => 'Cambio de roles de tercero', 'nivel' => 'warning'],
        'CAMBIAR_ESTADO_TERCERO'    => ['etiqueta' => 'Cambio de estado de tercero', 'nivel' => 'warning'],
        'ELIMINAR_TERCERO'          => ['etiqueta' => 'Eliminación de tercero', 'nivel' => 'danger'],
        'ACTUALIZAR_FICHA_EMPLEADO' => ['etiqueta' => 'Actualización de ficha de empleado', 'nivel' => 'warning'],
        'CREAR_UNIDAD'              => ['etiqueta' => 'Creación de unidad de medida', 'nivel' => 'success'],
        'EDITAR_UNIDAD'             => ['etiqueta' => 'Edición de unidad de medida', 'nivel' => 'info'],
        'CAMBIAR_ESTADO_UNIDAD'     => ['etiqueta' => 'Cambio de estado de unidad', 'nivel' => 'warning'],
        'ELIMINAR_UNIDAD'           => ['etiqueta' => 'Eliminación de unidad de medida', 'nivel' => 'danger'],
        'CREAR_CATEGORIA_ITEM'      => ['etiqueta' => 'Creación de categoría de ítems', 'nivel' => 'success'],
        'EDITAR_CATEGORIA_ITEM'     => ['etiqueta' => 'Edición de categoría de ítems', 'nivel' => 'info'],
        'ELIMINAR_CATEGORIA_ITEM'   => ['etiqueta' => 'Eliminación de categoría de ítems', 'nivel' => 'danger'],
        'CREAR_ITEM'                => ['etiqueta' => 'Creación de ítem', 'nivel' => 'success'],
        'EDITAR_ITEM'               => ['etiqueta' => 'Edición de ítem', 'nivel' => 'info'],
        'CAMBIAR_ESTADO_ITEM'       => ['etiqueta' => 'Cambio de estado de ítem', 'nivel' => 'warning'],
        'ELIMINAR_ITEM'             => ['etiqueta' => 'Eliminación de ítem', 'nivel' => 'danger'],
        'REGISTRAR_KARDEX'          => ['etiqueta' => 'Movimiento de Kardex', 'nivel' => 'success'],
        'AJUSTAR_KARDEX'            => ['etiqueta' => 'Ajuste / Merma de Kardex', 'nivel' => 'warning'],
        'ANULAR_KARDEX'             => ['etiqueta' => 'Anulación de Kardex', 'nivel' => 'danger'],
        'MOVIMIENTO_ENVASE_RETORNABLE' => ['etiqueta' => 'Movimiento de envase retornable', 'nivel' => 'info'],
        'REVERSION_ENVASE_RETORNABLE'  => ['etiqueta' => 'Reversión de llenado de envase', 'nivel' => 'warning'],
        'EXPORTAR_REPORTE_ALMACEN'  => ['etiqueta' => 'Exportación de reporte de Almacén', 'nivel' => 'info'],
        'CREAR_RECETA'              => ['etiqueta' => 'Creación de receta BOM', 'nivel' => 'success'],
        'EDITAR_RECETA'             => ['etiqueta' => 'Edición de receta BOM', 'nivel' => 'info'],
        'CLONAR_RECETA'             => ['etiqueta' => 'Clonación / versión de receta BOM', 'nivel' => 'info'],
        'CAMBIAR_ESTADO_RECETA'     => ['etiqueta' => 'Cambio de estado / vigencia de receta', 'nivel' => 'warning'],
        'ELIMINAR_RECETA'           => ['etiqueta' => 'Eliminación de receta BOM', 'nivel' => 'danger'],
        'CREAR_ORDEN_PRODUCCION'    => ['etiqueta' => 'Creación de orden de producción', 'nivel' => 'info'],
        'EDITAR_ORDEN_PRODUCCION'   => ['etiqueta' => 'Edición de borrador de orden', 'nivel' => 'info'],
        'CONFIRMAR_ORDEN_PRODUCCION'=> ['etiqueta' => 'Confirmación de orden (+Kardex)', 'nivel' => 'success'],
        'ANULAR_ORDEN_PRODUCCION'   => ['etiqueta' => 'Anulación de orden de producción', 'nivel' => 'danger'],
        'ELIMINAR_ORDEN_PRODUCCION' => ['etiqueta' => 'Eliminación de borrador de orden', 'nivel' => 'danger'],
        'CREAR_COMPRA'              => ['etiqueta' => 'Creación de borrador de compra', 'nivel' => 'info'],
        'EDITAR_COMPRA'             => ['etiqueta' => 'Edición de borrador de compra', 'nivel' => 'info'],
        'CONFIRMAR_COMPRA'          => ['etiqueta' => 'Confirmación de compra (+Kardex)', 'nivel' => 'success'],
        'ANULAR_COMPRA'             => ['etiqueta' => 'Anulación de compra (-Kardex)', 'nivel' => 'danger'],
        'ELIMINAR_COMPRA'           => ['etiqueta' => 'Eliminación de borrador de compra', 'nivel' => 'danger'],
        'EXPORTAR_COMPRAS'          => ['etiqueta' => 'Exportación de compras', 'nivel' => 'info'],
        'COMPLETAR_COMPROBANTE_COMPRA' => ['etiqueta' => 'Actualización de comprobante de compra', 'nivel' => 'info'],
        'CREAR_VENTA'               => ['etiqueta' => 'Creación de borrador de venta', 'nivel' => 'info'],
        'EDITAR_VENTA'              => ['etiqueta' => 'Edición de borrador de venta', 'nivel' => 'info'],
        'CONFIRMAR_VENTA'           => ['etiqueta' => 'Confirmación de venta (-Kardex)', 'nivel' => 'success'],
        'ANULAR_VENTA'              => ['etiqueta' => 'Anulación de venta (+Kardex)', 'nivel' => 'danger'],
        'ELIMINAR_VENTA'            => ['etiqueta' => 'Eliminación de borrador de venta', 'nivel' => 'danger'],
        'EXPORTAR_VENTAS'           => ['etiqueta' => 'Exportación de ventas', 'nivel' => 'info'],
        'REVALIDAR_PROFORMA'        => ['etiqueta' => 'Revalidación de proforma', 'nivel' => 'info'],
        'RECHAZAR_PROFORMA'         => ['etiqueta' => 'Rechazo de proforma', 'nivel' => 'warning'],
        'CONVERTIR_PROFORMA'        => ['etiqueta' => 'Conversión de proforma a venta', 'nivel' => 'success'],
        'CREAR_CUENTA_TESORERIA'          => ['etiqueta' => 'Creación de cuenta de tesorería', 'nivel' => 'success'],
        'EDITAR_CUENTA_TESORERIA'         => ['etiqueta' => 'Edición de cuenta de tesorería', 'nivel' => 'info'],
        'CAMBIAR_ESTADO_CUENTA_TESORERIA' => ['etiqueta' => 'Cambio de estado de cuenta', 'nivel' => 'warning'],
        'ELIMINAR_CUENTA_TESORERIA'       => ['etiqueta' => 'Eliminación de cuenta de tesorería', 'nivel' => 'danger'],
        'CREAR_CONCEPTO_TESORERIA'          => ['etiqueta' => 'Creación de concepto de tesorería', 'nivel' => 'success'],
        'EDITAR_CONCEPTO_TESORERIA'         => ['etiqueta' => 'Edición de concepto de tesorería', 'nivel' => 'info'],
        'CAMBIAR_ESTADO_CONCEPTO_TESORERIA' => ['etiqueta' => 'Cambio de estado de concepto', 'nivel' => 'warning'],
        'ELIMINAR_CONCEPTO_TESORERIA'       => ['etiqueta' => 'Eliminación de concepto de tesorería', 'nivel' => 'danger'],
        'REGISTRAR_MOVIMIENTO_TESORERIA'  => ['etiqueta' => 'Movimiento de tesorería', 'nivel' => 'success'],
        'COBRAR_VENTA_TESORERIA'          => ['etiqueta' => 'Cobro de venta (CxC)', 'nivel' => 'success'],
        'PAGAR_COMPRA_TESORERIA'          => ['etiqueta' => 'Pago de compra (CxP)', 'nivel' => 'success'],
        'ANULAR_MOVIMIENTO_TESORERIA'     => ['etiqueta' => 'Anulación de movimiento de tesorería', 'nivel' => 'danger'],
        'ACTUALIZAR_TIPO_CAMBIO'          => ['etiqueta' => 'Actualización de tipo de cambio', 'nivel' => 'warning'],
        'SUBIR_ADJUNTO'             => ['etiqueta' => 'Carga de documento adjunto', 'nivel' => 'info'],
        'ELIMINAR_ADJUNTO'          => ['etiqueta' => 'Eliminación de documento adjunto', 'nivel' => 'warning'],
    ];

    private AuditLogRepository $repository;
    private AuditLogger $auditLogger;

    public function __construct(?AuditLogRepository $repository = null, ?AuditLogger $auditLogger = null)
    {
        $this->repository = $repository ?? new AuditLogRepository();
        $this->auditLogger = $auditLogger ?? new AuditLogger($this->repository);
    }

    /**
     * Devuelve las opciones dinámicas para entidades y acciones (incluyendo cascada Entidad -> Acciones).
     * Los usuarios NO se precargan aquí para escalar a miles de cuentas vía búsqueda remota.
     *
     * @return array{
     *     entidades: array<int, array{valor: string, etiqueta: string}>,
     *     acciones: array<int, array{valor: string, etiqueta: string}>,
     *     acciones_por_entidad: array<string, array<int, array{valor: string, etiqueta: string}>>
     * }
     */
    public function obtenerOpcionesFiltros(int $empresaId): array
    {
        $pares = $this->repository->listarParesEntidadAccion($empresaId);

        $entidadesMap = [];
        $accionesMap = [];
        $accionesPorEntidad = [];

        foreach ($pares as $par) {
            $ent = $par['entidad'];
            $acc = $par['accion'];

            if (!isset($entidadesMap[$ent])) {
                $entidadesMap[$ent] = [
                    'valor'    => $ent,
                    'etiqueta' => self::etiquetaEntidad($ent),
                ];
            }

            $metaAcc = self::metaAccion($acc);
            $itemAcc = [
                'valor'    => $acc,
                'etiqueta' => $metaAcc['etiqueta'],
            ];

            if (!isset($accionesMap[$acc])) {
                $accionesMap[$acc] = $itemAcc;
            }

            $accionesPorEntidad[$ent][$acc] = $itemAcc;
        }

        $entidades = array_values($entidadesMap);
        usort($entidades, static fn (array $a, array $b): int => strcasecmp($a['etiqueta'], $b['etiqueta']));

        $acciones = array_values($accionesMap);
        usort($acciones, static fn (array $a, array $b): int => strcasecmp($a['etiqueta'], $b['etiqueta']));

        $mapaPorEntidad = [];
        foreach ($accionesPorEntidad as $ent => $accMap) {
            $lista = array_values($accMap);
            usort($lista, static fn (array $a, array $b): int => strcasecmp($a['etiqueta'], $b['etiqueta']));
            $mapaPorEntidad[$ent] = $lista;
        }

        return [
            'entidades'            => $entidades,
            'acciones'             => $acciones,
            'acciones_por_entidad' => $mapaPorEntidad,
        ];
    }

    /**
     * Busca usuarios acotados para el selector remoto de Auditoría (Tom Select).
     *
     * @return array<int, array{value: string, label: string, sublabel: string}>
     */
    public function buscarUsuariosParaFiltro(int $empresaId, string $q = '', int $limit = 20): array
    {
        $filas = $this->repository->buscarUsuariosFiltro($empresaId, $q, $limit);
        $items = [];

        foreach ($filas as $u) {
            $nombre = trim((string) $u['nombres'] . ' ' . (string) $u['apellidos']);
            $usuario = (string) $u['usuario'];
            $estado = strtoupper((string) ($u['estado'] ?? 'ACTIVO'));
            $sublabel = $usuario . ($estado === 'INACTIVO' ? ' · Inactivo' : '');

            $items[] = [
                'value'    => (string) (int) $u['id'],
                'label'    => $nombre !== '' ? $nombre : $usuario,
                'sublabel' => $sublabel,
            ];
        }

        return $items;
    }

    /**
     * Lista eventos de bitácora paginados y formateados para la tabla principal.
     *
     * @param array<string, mixed> $filtros
     * @return array<string, mixed>
     */
    public function listarPaginado(int $empresaId, array $filtros, int $page, int $perPage): array
    {
        $ahora = new DateTimeImmutable('now');
        $inicioHoy = $ahora->format('Y-m-d') . ' 00:00:00';
        $inicioHace7Dias = $ahora->modify('-7 days')->format('Y-m-d H:i:s');

        $resultado = $this->repository->paginar($empresaId, $filtros, $page, $perPage, $inicioHoy, $inicioHace7Dias);

        $items = [];
        foreach ($resultado['items'] as $row) {
            $accion = (string) $row['accion'];
            $entidad = (string) $row['entidad'];
            $metaAccion = self::metaAccion($accion);

            $datosAnt = self::decodificarJson($row['datos_anteriores'] ?? null);
            $datosNew = self::decodificarJson($row['datos_nuevos'] ?? null);

            $actorNombre = trim((string) ($row['actor_nombres'] ?? '') . ' ' . (string) ($row['actor_apellidos'] ?? ''));
            $actorUsuario = (string) ($row['actor_usuario'] ?? '');

            $items[] = [
                'id'              => (int) $row['id'],
                'fecha_ui'        => self::formatearFechaUi((string) $row['created_at']),
                'accion'          => $accion,
                'accion_etiqueta' => $metaAccion['etiqueta'],
                'nivel'           => $metaAccion['nivel'],
                'entidad'         => $entidad,
                'entidad_etiqueta' => self::etiquetaEntidad($entidad),
                'entidad_id'      => $row['entidad_id'] !== null ? (int) $row['entidad_id'] : null,
                'actor_nombre'    => $actorNombre !== '' ? $actorNombre : 'Sistema / Anónimo',
                'actor_usuario'   => $actorUsuario,
                'actor_cargo'     => (string) ($row['actor_cargo_nombre'] ?? ''),
                'ip_address'      => (string) ($row['ip_address'] ?? '—'),
                'dispositivo'     => self::resumirUserAgent((string) ($row['user_agent'] ?? '')),
                'resumen'         => self::construirResumenBreve($accion, $datosAnt, $datosNew),
                'tiene_detalle'   => $datosAnt !== null || $datosNew !== null,
            ];
        }

        return [
            'items'   => $items,
            'meta'    => $resultado['meta'],
            'resumen' => $resultado['resumen'],
        ];
    }

    /**
     * Obtiene el detalle forense completo y calcula el Diff Antes vs. Después campo a campo.
     *
     * @return array{ok: bool, message: string, data: array<string, mixed>}
     */
    public function obtenerDetalle(int $id, int $empresaId): array
    {
        $row = $this->repository->buscarPorId($id, $empresaId);
        if ($row === null) {
            return [
                'ok'      => false,
                'message' => 'El registro de auditoría solicitado no existe.',
                'data'    => [],
            ];
        }

        $accion = (string) $row['accion'];
        $entidad = (string) $row['entidad'];
        $metaAccion = self::metaAccion($accion);

        $datosAnt = self::decodificarJson($row['datos_anteriores'] ?? null);
        $datosNew = self::decodificarJson($row['datos_nuevos'] ?? null);

        $actorNombre = trim((string) ($row['actor_nombres'] ?? '') . ' ' . (string) ($row['actor_apellidos'] ?? ''));

        // Delta especializado para cambios en matriz de permisos RBAC
        $permisosDelta = null;
        if (
            is_array($datosAnt)
            && is_array($datosNew)
            && isset($datosAnt['permisos'], $datosNew['permisos'])
            && is_array($datosAnt['permisos'])
            && is_array($datosNew['permisos'])
        ) {
            $antesList = array_map('strval', $datosAnt['permisos']);
            $despuesList = array_map('strval', $datosNew['permisos']);
            $agregados = array_values(array_diff($despuesList, $antesList));
            $retirados = array_values(array_diff($antesList, $despuesList));
            sort($agregados);
            sort($retirados);

            $permisosDelta = [
                'agregados'      => $agregados,
                'retirados'      => $retirados,
                'total_anterior' => count($antesList),
                'total_nuevo'    => count($despuesList),
            ];
        }

        return [
            'ok'      => true,
            'message' => 'Detalle de auditoría cargado correctamente.',
            'data'    => [
                'registro' => [
                    'id'               => (int) $row['id'],
                    'fecha_ui'         => self::formatearFechaUi((string) $row['created_at']),
                    'accion'           => $accion,
                    'accion_etiqueta'  => $metaAccion['etiqueta'],
                    'nivel'            => $metaAccion['nivel'],
                    'entidad'          => $entidad,
                    'entidad_etiqueta' => self::etiquetaEntidad($entidad),
                    'entidad_id'       => $row['entidad_id'] !== null ? (int) $row['entidad_id'] : null,
                    'actor_nombre'     => $actorNombre !== '' ? $actorNombre : 'Sistema / Anónimo',
                    'actor_usuario'    => (string) ($row['actor_usuario'] ?? ''),
                    'actor_cargo'      => (string) ($row['actor_cargo_nombre'] ?? ''),
                    'ip_address'       => (string) ($row['ip_address'] ?? '—'),
                    'dispositivo'      => self::resumirUserAgent((string) ($row['user_agent'] ?? '')),
                    'user_agent'       => (string) ($row['user_agent'] ?? ''),
                ],
                'diff'           => self::construirDiff($datosAnt, $datosNew),
                'permisos_delta' => $permisosDelta,
                'json_anterior'  => $datosAnt !== null ? json_encode($datosAnt, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
                'json_nuevo'     => $datosNew !== null ? json_encode($datosNew, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
            ],
        ];
    }

    /**
     * Genera el contenido CSV (UTF-8 BOM) sanitizado contra inyección de fórmulas y audita la descarga.
     *
     * @param array<string, mixed> $filtros
     * @return array{filename: string, content: string, total: int}
     */
    public function generarCsvExportacion(int $empresaId, array $filtros, int $actorId): array
    {
        $filas = $this->repository->listarParaExportacion($empresaId, $filtros, 5000);

        $stream = fopen('php://temp', 'r+');
        if ($stream === false) {
            throw new \RuntimeException('No se pudo crear el flujo temporal de exportación.');
        }

        // BOM UTF-8 para apertura limpia de acentos en Excel (Windows)
        fwrite($stream, "\xEF\xBB\xBF");

        fputcsv($stream, [
            'ID',
            'Fecha y Hora',
            'Usuario',
            'Nombre Completo',
            'Acción',
            'Código Acción',
            'Entidad',
            'ID Registro',
            'Dirección IP',
            'Dispositivo',
            'Resumen / Cambios',
        ], ';');

        foreach ($filas as $row) {
            $accion = (string) $row['accion'];
            $metaAccion = self::metaAccion($accion);
            $datosAnt = self::decodificarJson($row['datos_anteriores'] ?? null);
            $datosNew = self::decodificarJson($row['datos_nuevos'] ?? null);
            $actorNombre = trim((string) ($row['actor_nombres'] ?? '') . ' ' . (string) ($row['actor_apellidos'] ?? ''));

            $linea = [
                (string) $row['id'],
                self::formatearFechaUi((string) $row['created_at']),
                self::sanitizarCeldaExcel((string) ($row['actor_usuario'] ?? 'sistema')),
                self::sanitizarCeldaExcel($actorNombre !== '' ? $actorNombre : 'Sistema / Anónimo'),
                self::sanitizarCeldaExcel($metaAccion['etiqueta']),
                self::sanitizarCeldaExcel($accion),
                self::sanitizarCeldaExcel(self::etiquetaEntidad((string) $row['entidad'])),
                $row['entidad_id'] !== null ? (string) $row['entidad_id'] : '',
                self::sanitizarCeldaExcel((string) ($row['ip_address'] ?? '')),
                self::sanitizarCeldaExcel(self::resumirUserAgent((string) ($row['user_agent'] ?? ''))),
                self::sanitizarCeldaExcel(self::construirResumenBreve($accion, $datosAnt, $datosNew)),
            ];

            fputcsv($stream, $linea, ';');
        }

        rewind($stream);
        $contenido = (string) stream_get_contents($stream);
        fclose($stream);

        $this->auditLogger->registrar(
            'EXPORTAR_AUDITORIA',
            'audit_logs',
            null,
            null,
            [
                'registros_exportados' => count($filas),
                'filtros'              => array_filter($filtros, static fn ($v): bool => $v !== '' && $v !== 0 && $v !== null),
            ],
            $actorId,
            $empresaId
        );

        return [
            'filename' => sprintf('auditoria_erp_%s.csv', date('Ymd_His')),
            'content'  => $contenido,
            'total'    => count($filas),
        ];
    }

    /**
     * Construye filas comparativas campo por campo entre estado anterior y estado nuevo.
     *
     * @param array<string, mixed>|null $anterior
     * @param array<string, mixed>|null $nuevo
     * @return array<int, array{campo: string, anterior: string, nuevo: string, tipo: string}>
     */
    private static function construirDiff(?array $anterior, ?array $nuevo): array
    {
        $ant = $anterior ?? [];
        $nvo = $nuevo ?? [];

        $claves = array_values(array_unique(array_merge(array_keys($ant), array_keys($nvo))));
        $filas = [];

        foreach ($claves as $clave) {
            // El arreglo largo de `permisos` se muestra en su sección visual dedicada
            if ($clave === 'permisos' && (is_array($ant[$clave] ?? null) || is_array($nvo[$clave] ?? null))) {
                continue;
            }

            $existeAnt = array_key_exists($clave, $ant);
            $existeNvo = array_key_exists($clave, $nvo);

            $valAnt = $existeAnt ? self::formatearValorCampo($ant[$clave]) : '—';
            $valNvo = $existeNvo ? self::formatearValorCampo($nvo[$clave]) : '—';

            if (!$existeAnt && $existeNvo) {
                $tipo = 'agregado';
            } elseif ($existeAnt && !$existeNvo) {
                $tipo = 'eliminado';
            } elseif ($valAnt !== $valNvo) {
                $tipo = 'modificado';
            } else {
                $tipo = 'sin_cambio';
            }

            $filas[] = [
                'campo'    => self::formatearNombreCampo((string) $clave),
                'anterior' => $valAnt,
                'nuevo'    => $valNvo,
                'tipo'     => $tipo,
            ];
        }

        return $filas;
    }

    /**
     * Genera un resumen legible de 1 línea para la tabla principal (evitando mostrar JSON crudo).
     *
     * @param array<string, mixed>|null $anterior
     * @param array<string, mixed>|null $nuevo
     */
    private static function construirResumenBreve(string $accion, ?array $anterior, ?array $nuevo): string
    {
        if ($accion === 'ACTUALIZAR_PERMISOS_CARGO' && is_array($anterior) && is_array($nuevo)) {
            $antes = is_array($anterior['permisos'] ?? null) ? array_map('strval', $anterior['permisos']) : [];
            $despues = is_array($nuevo['permisos'] ?? null) ? array_map('strval', $nuevo['permisos']) : [];
            $add = count(array_diff($despues, $antes));
            $rem = count(array_diff($antes, $despues));
            return sprintf('Total %d permisos (+%d agregados, -%d retirados)', count($despues), $add, $rem);
        }

        if ($accion === 'ACTUALIZAR_ROLES_TERCERO' && is_array($nuevo)) {
            $doc = (string) ($nuevo['documento'] ?? '');
            $act = is_array($nuevo['activados'] ?? null) ? array_map('strval', $nuevo['activados']) : [];
            $des = is_array($nuevo['desactivados'] ?? null) ? array_map('strval', $nuevo['desactivados']) : [];
            $partes = [];
            if ($doc !== '') {
                $partes[] = $doc;
            }
            if (!empty($act)) {
                $partes[] = 'Activados: ' . implode(', ', $act);
            }
            if (!empty($des)) {
                $partes[] = 'Desactivados: ' . implode(', ', $des);
            }
            if (!empty($partes)) {
                return implode(' · ', $partes);
            }
        }

        if ($accion === 'ACCESO_DENEGADO' && is_array($nuevo)) {
            $metodo = (string) ($nuevo['metodo'] ?? '');
            $ruta = (string) ($nuevo['ruta'] ?? '');
            $perm = (string) ($nuevo['permiso_requerido'] ?? '');
            return trim(sprintf('%s %s — faltó permiso "%s"', $metodo, $ruta, $perm));
        }

        if ($accion === 'LOGIN_FALLIDO' && is_array($nuevo)) {
            $usr = (string) ($nuevo['usuario'] ?? ($nuevo['usuario_intentado'] ?? ''));
            $motivo = (string) ($nuevo['motivo'] ?? 'credenciales');
            return trim(sprintf('Usuario "%s" — motivo: %s', $usr, str_replace('_', ' ', $motivo)));
        }

        if (is_array($nuevo) && !empty($nuevo)) {
            $partes = [];
            foreach ($nuevo as $k => $v) {
                if (is_array($v)) {
                    continue;
                }
                $partes[] = sprintf('%s: %s', self::formatearNombreCampo((string) $k), self::formatearValorCampo($v));
                if (count($partes) >= 3) {
                    break;
                }
            }
            if (!empty($partes)) {
                return implode(' · ', $partes);
            }
        }

        return 'Evento registrado correctamente.';
    }

    /**
     * @return array{etiqueta: string, nivel: string}
     */
    private static function metaAccion(string $accion): array
    {
        $upper = strtoupper(trim($accion));
        if (isset(self::ACCION_META[$upper])) {
            return self::ACCION_META[$upper];
        }

        $nivel = 'info';
        if (str_contains($upper, 'ANULAR') || str_contains($upper, 'ELIMINAR') || str_contains($upper, 'BLOQUE') || str_contains($upper, 'FALLID')) {
            $nivel = 'danger';
        } elseif (str_contains($upper, 'CREAR') || str_contains($upper, 'EXITO')) {
            $nivel = 'success';
        } elseif (str_contains($upper, 'ESTADO') || str_contains($upper, 'RESET') || str_contains($upper, 'PERMISO') || str_contains($upper, 'REVOCAR')) {
            $nivel = 'warning';
        }

        $etiqueta = ucfirst(strtolower(str_replace('_', ' ', $upper)));
        return ['etiqueta' => $etiqueta, 'nivel' => $nivel];
    }

    private static function etiquetaEntidad(string $entidad): string
    {
        $key = strtolower(trim($entidad));
        return self::ENTIDAD_ETIQUETAS[$key] ?? ucfirst(str_replace('_', ' ', $key));
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function decodificarJson(mixed $raw): ?array
    {
        if (!is_string($raw) || trim($raw) === '') {
            return null;
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : null;
    }

    private static function formatearNombreCampo(string $campo): string
    {
        return ucfirst(str_replace('_', ' ', trim($campo)));
    }

    private static function formatearValorCampo(mixed $valor): string
    {
        if ($valor === null || $valor === '') {
            return '—';
        }
        if (is_bool($valor)) {
            return $valor ? 'Sí' : 'No';
        }
        if (is_array($valor)) {
            return (string) json_encode($valor, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        return (string) $valor;
    }

    /**
     * Sanitiza celdas contra inyección de fórmulas en Excel (`=`, `+`, `-`, `@`, TAB, CR).
     */
    private static function sanitizarCeldaExcel(string $valor): string
    {
        $limpio = str_replace(["\r", "\n"], ' ', $valor);
        if ($limpio !== '' && preg_match('/^[=+\-@\t]/', $limpio)) {
            return "'" . $limpio;
        }
        return $limpio;
    }

    private static function formatearFechaUi(string $fechaDb): string
    {
        try {
            return (new DateTimeImmutable($fechaDb))->format('d/m/Y H:i:s');
        } catch (Throwable) {
            return $fechaDb;
        }
    }

    private static function resumirUserAgent(string $ua): string
    {
        if (trim($ua) === '') {
            return 'Desconocido';
        }

        $navegador = 'Navegador web';
        if (str_contains($ua, 'Edg/')) {
            $navegador = 'Microsoft Edge';
        } elseif (str_contains($ua, 'Chrome/') && !str_contains($ua, 'Chromium')) {
            $navegador = 'Google Chrome';
        } elseif (str_contains($ua, 'Firefox/')) {
            $navegador = 'Mozilla Firefox';
        } elseif (str_contains($ua, 'Safari/') && !str_contains($ua, 'Chrome')) {
            $navegador = 'Safari';
        }

        $sistema = 'Equipo';
        if (str_contains($ua, 'Android')) {
            $sistema = 'Android';
        } elseif (str_contains($ua, 'iPhone') || str_contains($ua, 'iPad')) {
            $sistema = 'iOS';
        } elseif (str_contains($ua, 'Windows')) {
            $sistema = 'Windows';
        } elseif (str_contains($ua, 'Macintosh') || str_contains($ua, 'Mac OS')) {
            $sistema = 'macOS';
        } elseif (str_contains($ua, 'Linux')) {
            $sistema = 'Linux';
        }

        return $navegador . ' en ' . $sistema;
    }
}
