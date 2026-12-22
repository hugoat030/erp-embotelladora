<?php

declare(strict_types=1);

namespace App\Services\Ventas;

use App\Core\Database;
use App\Repositories\Almacen\ItemRepository;
use App\Repositories\Configuracion\AlmacenRepository;
use App\Repositories\Configuracion\SucursalRepository;
use App\Repositories\Terceros\TerceroRepository;
use App\Repositories\Ventas\VentaRepository;
use App\Services\Almacen\EnvaseRetornableService;
use App\Services\Almacen\KardexService;
use App\Services\Seguridad\AuditLogger;
use DomainException;
use Dompdf\Dompdf;
use Dompdf\Options;
use PDO;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Throwable;

class VentaService
{
    public const IGV_TASA = 0.18;

    public const TIPO_COMPROBANTE_META = [
        'FACTURA'       => 'Factura',
        'BOLETA'        => 'Boleta de Venta',
        'GUIA_REMISION' => 'Guía de Remisión',
        'NOTA_VENTA'    => 'Nota de Venta interna',
    ];

    public const MODO_IGV_META = [
        'INCLUYE_IGV' => 'Precios incluyen IGV (18%)',
        'MAS_IGV'     => 'Precios más IGV (+18%)',
        'EXONERADO'   => 'Exonerado / Inafecto (0%)',
    ];

    private PDO $pdo;
    private VentaRepository $repository;
    private ItemRepository $itemRepo;
    private AlmacenRepository $almacenRepo;
    private SucursalRepository $sucursalRepo;
    private TerceroRepository $terceroRepo;
    private KardexService $kardexService;
    private EnvaseRetornableService $envaseService;
    private AuditLogger $auditLogger;

    public function __construct(
        ?VentaRepository $repository = null,
        ?ItemRepository $itemRepo = null,
        ?AlmacenRepository $almacenRepo = null,
        ?SucursalRepository $sucursalRepo = null,
        ?TerceroRepository $terceroRepo = null,
        ?KardexService $kardexService = null,
        ?EnvaseRetornableService $envaseService = null,
        ?AuditLogger $auditLogger = null,
        ?PDO $pdo = null
    ) {
        $this->pdo = $pdo ?? Database::getConnection();
        $this->repository = $repository ?? new VentaRepository($this->pdo);
        $this->itemRepo = $itemRepo ?? new ItemRepository($this->pdo);
        $this->almacenRepo = $almacenRepo ?? new AlmacenRepository($this->pdo);
        $this->sucursalRepo = $sucursalRepo ?? new SucursalRepository($this->pdo);
        $this->terceroRepo = $terceroRepo ?? new TerceroRepository($this->pdo);
        $this->kardexService = $kardexService ?? new KardexService(null, null, $this->itemRepo, $this->almacenRepo, $this->terceroRepo, null, $this->pdo);
        $this->envaseService = $envaseService ?? new EnvaseRetornableService(null, $this->almacenRepo, $this->itemRepo, $this->terceroRepo, null, $this->pdo);
        $this->auditLogger = $auditLogger ?? new AuditLogger();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function obtenerAlmacenesPermitidos(int $usuarioId, int $empresaId): array
    {
        return $this->almacenRepo->obtenerAlmacenesPermitidosUsuario($usuarioId, $empresaId);
    }

    /**
     * @param array<string, mixed> $filtros
     * @return array<string, mixed>
     */
    public function listarPaginado(
        int $empresaId,
        int $usuarioId,
        array $filtros,
        int $page,
        int $perPage
    ): array {
        $permitidos = $this->obtenerAlmacenesPermitidos($usuarioId, $empresaId);
        $idsPermitidos = array_map(static fn (array $a): int => (int) $a['id'], $permitidos);
        $inicioMes = date('Y-m-01');

        $res = $this->repository->paginar($empresaId, $idsPermitidos, $filtros, $page, $perPage, $inicioMes);
        $items = [];

        foreach ($res['items'] as $row) {
            $tipo = (string) $row['tipo_comprobante'];
            $serieNum = trim(implode('-', array_filter([
                (string) ($row['serie_comprobante'] ?? ''),
                (string) ($row['numero_comprobante'] ?? ''),
            ])));

            $items[] = [
                'id'                   => (int) $row['id'],
                'codigo_venta'         => (string) $row['codigo_venta'],
                'tipo_comprobante'     => $tipo,
                'tipo_etiqueta'        => self::TIPO_COMPROBANTE_META[$tipo] ?? $tipo,
                'comprobante_texto'    => $serieNum !== '' ? $serieNum : '—',
                'fecha_emision'        => (string) $row['fecha_emision'],
                'fecha_vencimiento'    => $row['fecha_vencimiento'] !== null ? (string) $row['fecha_vencimiento'] : null,
                'condicion_pago'       => (string) $row['condicion_pago'],
                'estado_pago'          => (string) ($row['estado_pago'] ?? 'PENDIENTE'),
                'monto_pagado'         => (float) ($row['monto_pagado'] ?? 0),
                'moneda'               => (string) ($row['moneda'] ?? 'PEN'),
                'tipo_cambio_snapshot' => (float) ($row['tipo_cambio_snapshot'] ?? 1.0),
                'modo_igv'             => (string) $row['modo_igv'],
                'cliente_nombre'       => (string) $row['cliente_nombre'],
                'cliente_documento'    => trim((string) ($row['cliente_tipo_doc'] ?? '') . ' ' . (string) ($row['cliente_documento'] ?? '')),
                'almacen_codigo'       => (string) ($row['almacen_codigo'] ?? ''),
                'almacen_nombre'       => (string) ($row['almacen_nombre'] ?? ''),
                'kardex_codigo'        => (string) ($row['kardex_codigo'] ?? ''),
                'total_items'          => (int) ($row['total_items'] ?? 0),
                'adjuntos_count'       => (int) ($row['adjuntos_count'] ?? 0),
                'subtotal_neto'        => (float) $row['subtotal_neto'],
                'igv_monto'            => (float) $row['igv_monto'],
                'total'                => (float) $row['total'],
                'total_pen'            => (float) $row['total_pen'],
                'peso_total_kg'        => (float) ($row['peso_total_kg'] ?? 0),
                'estado'               => (string) $row['estado'],
                'proforma_vencida'     => ((string) $row['estado'] === 'PROFORMA'
                    && $row['fecha_vencimiento'] !== null
                    && (string) $row['fecha_vencimiento'] < date('Y-m-d')),
                'origen'               => (string) $row['origen'],
                'actor_nombre'         => trim((string) ($row['actor_nombre'] ?? $row['actor_usuario'] ?? '')),
            ];
        }

        return [
            'items'   => $items,
            'meta'    => $res['meta'],
            'resumen' => $res['resumen'],
        ];
    }

    /**
     * @return array{ok: bool, message: string, data: array<string, mixed>}
     */
    public function obtenerDetalle(int $ventaId, int $empresaId, int $usuarioId): array
    {
        $row = $this->repository->buscarPorId($ventaId, $empresaId);
        if ($row === null) {
            return ['ok' => false, 'message' => 'La venta solicitada no existe.', 'data' => []];
        }

        if ($row['almacen_origen_id'] !== null) {
            $permitidos = $this->obtenerAlmacenesPermitidos($usuarioId, $empresaId);
            $ids = array_map(static fn (array $a): int => (int) $a['id'], $permitidos);
            if (!in_array((int) $row['almacen_origen_id'], $ids, true)) {
                return ['ok' => false, 'message' => 'No tienes acceso al almacén origen de esta venta.', 'data' => []];
            }
        }

        $detalles = $this->repository->listarDetalles($ventaId, $empresaId);

        return [
            'ok'      => true,
            'message' => 'Detalle de venta obtenido.',
            'data'    => [
                'venta' => [
                    'id'                   => (int) $row['id'],
                    'codigo_venta'         => (string) $row['codigo_venta'],
                    'tercero_id'           => (int) $row['tercero_id'],
                    'cliente_nombre'       => (string) $row['cliente_nombre'],
                    'cliente_documento'    => trim((string) ($row['cliente_tipo_doc'] ?? '') . ' ' . (string) ($row['cliente_documento'] ?? '')),
                    'cliente_direccion'    => (string) ($row['cliente_direccion'] ?? ''),
                    'almacen_origen_id'    => $row['almacen_origen_id'] !== null ? (int) $row['almacen_origen_id'] : null,
                    'almacen_codigo'       => (string) ($row['almacen_codigo'] ?? ''),
                    'almacen_nombre'       => (string) ($row['almacen_nombre'] ?? ''),
                    'sucursal_nombre'      => (string) ($row['sucursal_nombre'] ?? ''),
                    'tipo_comprobante'     => (string) $row['tipo_comprobante'],
                    'tipo_etiqueta'        => self::TIPO_COMPROBANTE_META[(string) $row['tipo_comprobante']] ?? (string) $row['tipo_comprobante'],
                    'serie_comprobante'    => (string) ($row['serie_comprobante'] ?? ''),
                    'numero_comprobante'   => (string) ($row['numero_comprobante'] ?? ''),
                    'fecha_emision'        => (string) $row['fecha_emision'],
                    'fecha_vencimiento'    => $row['fecha_vencimiento'] !== null ? (string) $row['fecha_vencimiento'] : '',
                    'condicion_pago'       => (string) $row['condicion_pago'],
                    'estado_pago'          => (string) ($row['estado_pago'] ?? 'PENDIENTE'),
                    'monto_pagado'         => (float) ($row['monto_pagado'] ?? 0),
                    'moneda'               => (string) ($row['moneda'] ?? 'PEN'),
                    'tipo_cambio_snapshot' => (float) ($row['tipo_cambio_snapshot'] ?? 1.0),
                    'modo_igv'             => (string) $row['modo_igv'],
                    'modo_igv_etiqueta'    => self::MODO_IGV_META[(string) $row['modo_igv']] ?? (string) $row['modo_igv'],
                    'subtotal_neto'        => (float) $row['subtotal_neto'],
                    'igv_monto'            => (float) $row['igv_monto'],
                    'total'                => (float) $row['total'],
                    'total_pen'            => (float) $row['total_pen'],
                    'peso_total_kg'        => (float) ($row['peso_total_kg'] ?? 0),
                    'kardex_documento_id'  => $row['kardex_documento_id'] !== null ? (int) $row['kardex_documento_id'] : null,
                    'kardex_codigo'        => (string) ($row['kardex_codigo'] ?? ''),
                    'observaciones'        => (string) ($row['observaciones'] ?? ''),
                    'origen'               => (string) $row['origen'],
                    'estado'               => (string) $row['estado'],
                    'proforma_vencida'     => ((string) $row['estado'] === 'PROFORMA'
                        && $row['fecha_vencimiento'] !== null
                        && (string) $row['fecha_vencimiento'] < date('Y-m-d')),
                    'actor_nombre'         => trim((string) ($row['actor_nombre'] ?? $row['actor_usuario'] ?? '')),
                    'confirmado_usuario'   => (string) ($row['confirmado_usuario'] ?? ''),
                    'confirmado_at'        => $row['confirmado_at'] !== null ? (string) $row['confirmado_at'] : null,
                    'anulado_usuario'      => (string) ($row['anulado_usuario'] ?? ''),
                    'anulado_at'           => $row['anulado_at'] !== null ? (string) $row['anulado_at'] : null,
                    'motivo_anulacion'     => (string) ($row['motivo_anulacion'] ?? ''),
                ],
                'detalles' => array_map(static fn (array $d): array => [
                    'id'                          => (int) $d['id'],
                    'item_id'                     => (int) $d['item_id'],
                    'sku'                         => (string) $d['sku'],
                    'item_nombre'                 => (string) $d['item_nombre'],
                    'controla_lote'               => (bool) $d['controla_lote'],
                    'controla_stock'              => (bool) $d['controla_stock'],
                    'es_envase_retornable'        => (bool) ($d['es_envase_retornable'] ?? false),
                    'peso_unitario_kg'            => (float) ($d['peso_unitario_kg'] ?? 0),
                    'unidad_id'                   => (int) $d['unidad_id'],
                    'item_unidad_id'              => $d['item_unidad_id'] !== null ? (int) $d['item_unidad_id'] : null,
                    'unidad_nombre'               => (string) $d['unidad_nombre'],
                    'unidad_abrev'                => (string) $d['unidad_abrev'],
                    'unidad_base_abrev'           => (string) $d['unidad_base_abrev'],
                    'presentacion_etiqueta'       => (string) ($d['presentacion_etiqueta'] ?? ''),
                    'factor_conversion'           => (float) $d['factor_conversion'],
                    'cantidad'                    => (float) $d['cantidad'],
                    'cantidad_bonificada'         => (float) ($d['cantidad_bonificada'] ?? 0),
                    'cantidad_fisica_total'       => round((float) $d['cantidad'] + (float) ($d['cantidad_bonificada'] ?? 0), 4),
                    'cantidad_base'               => (float) $d['cantidad_base'],
                    'precio_unitario_ingresado' => (float) $d['precio_unitario_ingresado'],
                    'precio_unitario_base'        => (float) $d['precio_unitario_base'],
                    'subtotal_neto'               => (float) $d['subtotal_neto'],
                    'igv_monto'                   => (float) $d['igv_monto'],
                    'total_linea'                 => (float) $d['total_linea'],
                    'peso_subtotal_kg'            => (float) ($d['peso_subtotal_kg'] ?? 0),
                    'lote_codigo'                 => (string) ($d['lote_codigo'] ?? ''),
                ], $detalles),
            ],
        ];
    }

    /**
     * @param array<string, mixed> $data
     * @return array{ok: bool, message: string, errors: array<string, string>, data: array<string, mixed>}
     */
    public function guardarBorrador(int $empresaId, int $usuarioId, array $data, bool $esEdicion): array
    {
        $estadoObjetivo = strtoupper(trim((string) ($data['estado_objetivo'] ?? 'BORRADOR')));
        if (!in_array($estadoObjetivo, ['BORRADOR', 'PROFORMA'], true)) {
            $estadoObjetivo = 'BORRADOR';
        }
        if ($estadoObjetivo === 'PROFORMA' && empty($data['puede_gestionar_proforma'])) {
            return [
                'ok'      => false,
                'message' => 'No tienes permiso para gestionar proformas.',
                'errors'  => ['estado_objetivo' => 'Sin permiso para proformas.'],
                'data'    => [],
            ];
        }

        $tercero = $this->terceroRepo->buscarPorId((int) $data['tercero_id'], $empresaId);
        if ($tercero === null || ($tercero['estado'] ?? '') !== 'ACTIVO') {
            return [
                'ok'      => false,
                'message' => 'El cliente seleccionado no existe o está inactivo.',
                'errors'  => ['tercero_id' => 'Cliente inválido.'],
                'data'    => [],
            ];
        }
        $esCliente = false;
        foreach ($tercero['roles_detalle'] ?? [] as $rol) {
            if (($rol['rol'] ?? '') === 'CLIENTE' && ($rol['estado'] ?? '') === 'ACTIVO') {
                $esCliente = true;
                break;
            }
        }
        if (!$esCliente) {
            return [
                'ok'      => false,
                'message' => 'El tercero seleccionado no tiene el rol activo de Cliente.',
                'errors'  => ['tercero_id' => 'Debe tener rol Cliente activo.'],
                'data'    => [],
            ];
        }

        $almOrigenId = $data['almacen_origen_id'] !== null ? (int) $data['almacen_origen_id'] : null;
        if ($almOrigenId !== null) {
            $permitidos = $this->obtenerAlmacenesPermitidos($usuarioId, $empresaId);
            $almMap = [];
            foreach ($permitidos as $a) {
                $almMap[(int) $a['id']] = $a;
            }
            if (!isset($almMap[$almOrigenId])) {
                return [
                    'ok'      => false,
                    'message' => 'No tienes autorización operativa sobre el almacén origen seleccionado.',
                    'errors'  => ['almacen_origen_id' => 'Almacén origen no autorizado.'],
                    'data'    => [],
                ];
            }
            $sucursalId = (int) $almMap[$almOrigenId]['sucursal_id'];
        } else {
            $sucursalId = $this->resolverSucursalPrincipal($empresaId);
        }

        $moneda = strtoupper(trim((string) ($data['moneda'] ?? 'PEN')));
        if (!in_array($moneda, ['PEN', 'USD'], true)) {
            $moneda = 'PEN';
        }
        $tcSnapshot = $moneda === 'USD'
            ? max(0.0001, (float) ($data['tipo_cambio_snapshot'] ?? 1.0))
            : 1.0;

        try {
            $preparado = $this->prepararLineasYTotales(
                $empresaId,
                $data['lineas'],
                (string) $data['modo_igv'],
                $almOrigenId,
                !empty($data['puede_bonificar'])
            );
        } catch (DomainException $e) {
            return [
                'ok'      => false,
                'message' => $e->getMessage(),
                'errors'  => ['lineas' => $e->getMessage()],
                'data'    => [],
            ];
        }

        $igvPct = (string) $data['modo_igv'] === 'EXONERADO' ? '0.00' : '18.00';
        $totalPen = round($preparado['total'] * $tcSnapshot, 2);
        $pagadoRapido = $estadoObjetivo !== 'PROFORMA'
            && ((string) $data['condicion_pago']) === 'CONTADO'
            && !empty($data['marcar_pagado'])
            && !empty($data['puede_pago_rapido']);
        $estadoPago = $pagadoRapido ? 'PAGADO' : 'PENDIENTE';
        $montoPagado = $pagadoRapido ? number_format($preparado['total'], 2, '.', '') : '0.00';

        $this->pdo->beginTransaction();
        try {
            if ($esEdicion) {
                $id = (int) $data['id'];
                $actual = $this->repository->buscarPorId($id, $empresaId, true);
                if ($actual === null) {
                    throw new DomainException('La venta solicitada no existe.');
                }
                if (!in_array((string) $actual['estado'], ['BORRADOR', 'PROFORMA'], true)) {
                    throw new DomainException('Solo se pueden editar ventas en estado BORRADOR o PROFORMA.');
                }

                $this->repository->actualizarBorrador($id, $empresaId, array_merge($data, [
                    'sucursal_id'          => $sucursalId,
                    'estado'               => $estadoObjetivo,
                    'estado_pago'          => $estadoPago,
                    'monto_pagado'         => $montoPagado,
                    'moneda'               => $moneda,
                    'tipo_cambio_snapshot' => number_format($tcSnapshot, 4, '.', ''),
                    'igv_porcentaje'       => $igvPct,
                    'subtotal_neto'        => number_format($preparado['subtotal_neto'], 2, '.', ''),
                    'igv_monto'            => number_format($preparado['igv_monto'], 2, '.', ''),
                    'total'                => number_format($preparado['total'], 2, '.', ''),
                    'total_pen'            => number_format($totalPen, 2, '.', ''),
                    'peso_total_kg'        => number_format($preparado['peso_total_kg'], 4, '.', ''),
                    'updated_by'           => $usuarioId,
                ]));
                $this->repository->reemplazarDetalles($id, $empresaId, $preparado['lineas']);
                $codigoVenta = (string) $actual['codigo_venta'];
            } else {
                $anio = substr((string) $data['fecha_emision'], 0, 4);
                $codigoVenta = $this->repository->generarSiguienteCodigo($empresaId, $anio);
                $id = $this->repository->crear(array_merge($data, [
                    'empresa_id'           => $empresaId,
                    'sucursal_id'          => $sucursalId,
                    'codigo_venta'         => $codigoVenta,
                    'estado'               => $estadoObjetivo,
                    'estado_pago'          => $estadoPago,
                    'monto_pagado'         => $montoPagado,
                    'moneda'               => $moneda,
                    'tipo_cambio_snapshot' => number_format($tcSnapshot, 4, '.', ''),
                    'igv_porcentaje'       => $igvPct,
                    'subtotal_neto'        => number_format($preparado['subtotal_neto'], 2, '.', ''),
                    'igv_monto'            => number_format($preparado['igv_monto'], 2, '.', ''),
                    'total'                => number_format($preparado['total'], 2, '.', ''),
                    'total_pen'            => number_format($totalPen, 2, '.', ''),
                    'peso_total_kg'        => number_format($preparado['peso_total_kg'], 4, '.', ''),
                    'origen'               => $data['origen'] ?? 'MANUAL',
                    'created_by'           => $usuarioId,
                ]));
                $this->repository->reemplazarDetalles($id, $empresaId, $preparado['lineas']);
            }

            $this->pdo->commit();
        } catch (DomainException $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            return [
                'ok'      => false,
                'message' => $e->getMessage(),
                'errors'  => ['lineas' => $e->getMessage()],
                'data'    => [],
            ];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $this->auditLogger->registrar(
            $esEdicion ? 'EDITAR_VENTA' : 'CREAR_VENTA',
            'ventas',
            $id,
            null,
            [
                'codigo_venta'         => $codigoVenta,
                'tercero_id'           => (int) $data['tercero_id'],
                'moneda'               => $moneda,
                'tipo_cambio_snapshot' => $tcSnapshot,
                'total'                => round($preparado['total'], 2),
                'total_pen'            => $totalPen,
                'peso_total_kg'        => $preparado['peso_total_kg'],
                'estado'               => $estadoObjetivo,
            ],
            $usuarioId,
            $empresaId
        );

        $etq = $estadoObjetivo === 'PROFORMA' ? 'Proforma' : 'Borrador de venta';
        return [
            'ok'      => true,
            'message' => sprintf('%s %s guardado correctamente.', $etq, $codigoVenta),
            'errors'  => [],
            'data'    => ['id' => $id, 'codigo_venta' => $codigoVenta, 'estado' => $estadoObjetivo],
        ];
    }

    /**
     * @return array{ok: bool, message: string, data: array<string, mixed>}
     */
    public function confirmar(int $empresaId, int $usuarioId, int $ventaId): array
    {
        $venta = $this->repository->buscarPorId($ventaId, $empresaId);
        if ($venta === null) {
            return ['ok' => false, 'message' => 'La venta solicitada no existe.', 'data' => []];
        }
        $estadoActual = (string) $venta['estado'];
        if (!in_array($estadoActual, ['BORRADOR', 'PROFORMA'], true)) {
            return ['ok' => false, 'message' => 'Solo se pueden confirmar ventas en estado BORRADOR o PROFORMA.', 'data' => []];
        }
        if ($estadoActual === 'PROFORMA' && $venta['fecha_vencimiento'] !== null && (string) $venta['fecha_vencimiento'] < date('Y-m-d')) {
            return [
                'ok'      => false,
                'message' => 'Esta proforma está vencida. Usa "Revalidar / Actualizar" para renovar su vigencia y precios antes de convertirla a venta.',
                'data'    => [],
            ];
        }

        $detalles = $this->repository->listarDetalles($ventaId, $empresaId);
        if (empty($detalles)) {
            return ['ok' => false, 'message' => 'La venta no tiene líneas de detalle para confirmar.', 'data' => []];
        }

        $lineasKardex = [];
        $lineasEnvases = [];
        foreach ($detalles as $d) {
            $cantTotalFisica = round((float) $d['cantidad'] + (float) ($d['cantidad_bonificada'] ?? 0), 4);
            $cantBaseTotal = round($cantTotalFisica * (float) $d['factor_conversion'], 4);

            if ((bool) $d['controla_stock']) {
                $lineasKardex[] = [
                    'item_id'        => (int) $d['item_id'],
                    'unidad_id'      => (int) $d['unidad_id'],
                    'item_unidad_id' => $d['item_unidad_id'] !== null ? (int) $d['item_unidad_id'] : null,
                    'cantidad'       => $cantTotalFisica,
                    'costo_unitario' => (float) $d['precio_unitario_base'],
                    'lote_codigo'    => $d['lote_codigo'] !== null && $d['lote_codigo'] !== '' ? (string) $d['lote_codigo'] : null,
                ];
            }

            if ((bool) ($d['es_envase_retornable'] ?? false) && $cantBaseTotal > 0) {
                $lineasEnvases[] = [
                    'item_id'  => (int) $d['item_id'],
                    'cantidad' => $cantBaseTotal,
                ];
            }
        }

        if ((!empty($lineasKardex) || !empty($lineasEnvases)) && $venta['almacen_origen_id'] === null) {
            return [
                'ok'      => false,
                'message' => 'Debes asignar un almacén origen antes de confirmar una venta con ítems inventariables o envases retornables.',
                'data'    => [],
            ];
        }

        $kardexDocId = null;
        $kardexCodigo = '';

        $this->pdo->beginTransaction();
        try {
            $locked = $this->repository->buscarPorId($ventaId, $empresaId, true);
            if ($locked === null || !in_array((string) $locked['estado'], ['BORRADOR', 'PROFORMA'], true)) {
                throw new DomainException('La venta ya fue procesada por otro usuario.');
            }

            if (!empty($lineasKardex)) {
                $serieNum = trim(implode('-', array_filter([
                    (string) ($venta['serie_comprobante'] ?? ''),
                    (string) ($venta['numero_comprobante'] ?? ''),
                ])));
                $docRef = $serieNum !== '' ? $serieNum : (string) $venta['codigo_venta'];
                $fechaMov = (string) $venta['fecha_emision'] . ' ' . date('H:i:s');

                $resKx = $this->kardexService->registrarMovimiento($empresaId, $usuarioId, [
                    'tipo_operacion'       => 'SALIDA',
                    'subtipo'              => 'VENTA',
                    'fecha_movimiento'     => $fechaMov,
                    'almacen_origen_id'    => (int) $venta['almacen_origen_id'],
                    'almacen_destino_id'   => null,
                    'tercero_id'           => (int) $venta['tercero_id'],
                    'documento_referencia' => $docRef,
                    'referencia_tipo'      => 'VENTA',
                    'referencia_id'        => $ventaId,
                    'motivo'               => sprintf('Salida por Venta %s (%s)', (string) $venta['codigo_venta'], (string) $venta['cliente_nombre']),
                    'observaciones'        => $venta['observaciones'],
                    'origen'               => (string) ($venta['origen'] ?? 'MANUAL'),
                    'lineas'               => $lineasKardex,
                ]);

                if (!$resKx['ok']) {
                    throw new DomainException($resKx['message'] ?? 'No se pudo generar la salida en Kardex.');
                }

                $kardexDocId = (int) $resKx['data']['id'];
                $kardexCodigo = (string) $resKx['data']['codigo_documento'];
            }

            foreach ($lineasEnvases as $env) {
                $resEnv = $this->envaseService->registrarEvento($empresaId, $usuarioId, [
                    'tipo_evento'          => 'ENTREGA_TERCERO',
                    'almacen_id'           => (int) $venta['almacen_origen_id'],
                    'item_id'              => $env['item_id'],
                    'tercero_id'           => (int) $venta['tercero_id'],
                    'cantidad'             => $env['cantidad'],
                    'documento_referencia' => (string) $venta['codigo_venta'],
                    'motivo'               => sprintf('Entrega por Venta %s (incluye bonificación)', (string) $venta['codigo_venta']),
                ]);
                if (!$resEnv['ok']) {
                    throw new DomainException($resEnv['message'] ?? 'No se pudo registrar la entrega de envases retornables.');
                }
            }

            $this->repository->marcarConfirmada($ventaId, $empresaId, $kardexDocId, $usuarioId);

            if ((string) ($venta['estado_pago'] ?? 'PENDIENTE') === 'PAGADO' && (float) ($venta['monto_pagado'] ?? 0) > 0) {
                $tesoreria = new \App\Services\Tesoreria\TesoreriaService($this->pdo, $this->auditLogger);
                $tesoreria->registrarPagoRapidoDesdeDocumento(
                    $empresaId,
                    (int) $venta['sucursal_id'],
                    $usuarioId,
                    'VENTA',
                    $ventaId,
                    (string) ($venta['moneda'] ?? 'PEN'),
                    (float) $venta['monto_pagado'],
                    (int) $venta['tercero_id'],
                    (string) $venta['codigo_venta']
                );
            }

            $this->pdo->commit();
        } catch (DomainException $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            return ['ok' => false, 'message' => $e->getMessage(), 'data' => []];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $accionAudit = $estadoActual === 'PROFORMA' ? 'CONVERTIR_PROFORMA' : 'CONFIRMAR_VENTA';
        $this->auditLogger->registrar(
            $accionAudit,
            'ventas',
            $ventaId,
            ['estado' => $estadoActual],
            [
                'estado'              => 'CONFIRMADO',
                'codigo_venta'        => $venta['codigo_venta'],
                'kardex_documento_id' => $kardexDocId,
                'kardex_codigo'       => $kardexCodigo,
                'total_pen'           => (float) $venta['total_pen'],
            ],
            $usuarioId,
            $empresaId
        );

        $msg = $kardexCodigo !== ''
            ? sprintf('Venta %s confirmada. Salida generada en Kardex: %s.', (string) $venta['codigo_venta'], $kardexCodigo)
            : sprintf('Venta %s (solo servicios) confirmada correctamente.', (string) $venta['codigo_venta']);

        return [
            'ok'      => true,
            'message' => $msg,
            'data'    => [
                'id'            => $ventaId,
                'kardex_codigo' => $kardexCodigo,
            ],
        ];
    }

    /**
     * @return array{ok: bool, message: string, data: array<string, mixed>}
     */
    public function anular(int $empresaId, int $usuarioId, int $ventaId, string $motivo): array
    {
        $venta = $this->repository->buscarPorId($ventaId, $empresaId);
        if ($venta === null) {
            return ['ok' => false, 'message' => 'La venta solicitada no existe.', 'data' => []];
        }
        if ((string) $venta['estado'] !== 'CONFIRMADO') {
            return ['ok' => false, 'message' => 'Solo se pueden anular ventas en estado CONFIRMADO.', 'data' => []];
        }
        if ((float) ($venta['monto_pagado'] ?? 0) > 0) {
            return [
                'ok'      => false,
                'message' => sprintf(
                    'La venta %s tiene cobros activos registrados (%s %s). Anula primero el cobro en Tesorería antes de anular la venta.',
                    (string) $venta['codigo_venta'],
                    (string) ($venta['moneda'] ?? 'PEN'),
                    number_format((float) $venta['monto_pagado'], 2)
                ),
                'data'    => [],
            ];
        }

        $detalles = $this->repository->listarDetalles($ventaId, $empresaId);
        $kardexDocId = $venta['kardex_documento_id'] !== null ? (int) $venta['kardex_documento_id'] : null;
        $contraCodigo = '';

        $this->pdo->beginTransaction();
        try {
            if ($kardexDocId !== null) {
                $resAnu = $this->kardexService->anularDocumento(
                    $empresaId,
                    $usuarioId,
                    $kardexDocId,
                    sprintf('Anulación de Venta %s: %s', (string) $venta['codigo_venta'], $motivo)
                );
                if (!$resAnu['ok']) {
                    throw new DomainException($resAnu['message'] ?? 'No se pudo revertir la salida en Kardex.');
                }
                $contraCodigo = (string) ($resAnu['data']['contra_codigo'] ?? '');
            }

            if ($venta['almacen_origen_id'] !== null) {
                foreach ($detalles as $d) {
                    if (!(bool) ($d['es_envase_retornable'] ?? false)) {
                        continue;
                    }
                    $cantTotalFisica = round((float) $d['cantidad'] + (float) ($d['cantidad_bonificada'] ?? 0), 4);
                    $cantBaseTotal = round($cantTotalFisica * (float) $d['factor_conversion'], 4);
                    if ($cantBaseTotal <= 0) {
                        continue;
                    }
                    $resEnv = $this->envaseService->registrarEvento($empresaId, $usuarioId, [
                        'tipo_evento'          => 'DEVOLUCION_TERCERO',
                        'almacen_id'           => (int) $venta['almacen_origen_id'],
                        'item_id'              => (int) $d['item_id'],
                        'tercero_id'           => (int) $venta['tercero_id'],
                        'cantidad'             => $cantBaseTotal,
                        'documento_referencia' => (string) $venta['codigo_venta'],
                        'motivo'               => sprintf('Reversión por anulación de Venta %s: %s', (string) $venta['codigo_venta'], $motivo),
                    ]);
                    if (!$resEnv['ok']) {
                        throw new DomainException($resEnv['message'] ?? 'No se pudo revertir el movimiento de envases retornables.');
                    }
                }
            }

            $this->repository->marcarAnulada($ventaId, $empresaId, $usuarioId, $motivo);
            $this->pdo->commit();
        } catch (DomainException $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            return ['ok' => false, 'message' => $e->getMessage(), 'data' => []];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $this->auditLogger->registrar(
            'ANULAR_VENTA',
            'ventas',
            $ventaId,
            ['estado' => 'CONFIRMADO', 'codigo_venta' => $venta['codigo_venta']],
            ['estado' => 'ANULADO', 'motivo_anulacion' => $motivo, 'contra_kardex' => $contraCodigo],
            $usuarioId,
            $empresaId
        );

        $msg = $contraCodigo !== ''
            ? sprintf('Venta %s anulada y revertida en Kardex (%s).', (string) $venta['codigo_venta'], $contraCodigo)
            : sprintf('Venta %s anulada correctamente.', (string) $venta['codigo_venta']);

        return ['ok' => true, 'message' => $msg, 'data' => ['id' => $ventaId]];
    }

    /**
     * @return array{ok: bool, message: string, data: array<string, mixed>}
     */
    public function eliminarBorrador(int $empresaId, int $usuarioId, int $ventaId): array
    {
        $venta = $this->repository->buscarPorId($ventaId, $empresaId);
        if ($venta === null) {
            return ['ok' => false, 'message' => 'La venta no existe o ya fue eliminada.', 'data' => []];
        }
        if (!in_array((string) $venta['estado'], ['BORRADOR', 'PROFORMA'], true)) {
            return ['ok' => false, 'message' => 'Solo se pueden eliminar borradores o proformas. Una venta confirmada debe anularse.', 'data' => []];
        }

        $codOrig = (string) $venta['codigo_venta'];
        $sufijo = '__D' . $ventaId;
        $codArch = substr($codOrig, 0, max(1, 30 - strlen($sufijo))) . $sufijo;

        $this->pdo->beginTransaction();
        try {
            $this->repository->eliminarBorradorLogico($ventaId, $empresaId, $codArch, $usuarioId);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $this->auditLogger->registrar(
            'ELIMINAR_VENTA',
            'ventas',
            $ventaId,
            ['codigo_venta' => $codOrig, 'estado' => 'BORRADOR', 'total' => (float) $venta['total']],
            ['eliminado_logico' => true, 'codigo_archivado' => $codArch],
            $usuarioId,
            $empresaId
        );

        return [
            'ok'      => true,
            'message' => sprintf('Borrador %s eliminado correctamente.', $codOrig),
            'data'    => ['id' => $ventaId],
        ];
    }

    /**
     * Revalida una PROFORMA sobre el mismo registro: consulta precios referenciales vigentes,
     * renueva emisión/vigencia (+7 días) y audita cambios.
     *
     * @return array{ok: bool, message: string, data: array<string, mixed>}
     */
    public function revalidarProforma(int $empresaId, int $usuarioId, int $ventaId): array
    {
        $venta = $this->repository->buscarPorId($ventaId, $empresaId);
        if ($venta === null) {
            return ['ok' => false, 'message' => 'La proforma solicitada no existe.', 'data' => []];
        }
        if ((string) $venta['estado'] !== 'PROFORMA') {
            return ['ok' => false, 'message' => 'Solo se pueden revalidar documentos en estado PROFORMA.', 'data' => []];
        }

        $detalles = $this->repository->listarDetalles($ventaId, $empresaId);
        if (empty($detalles)) {
            return ['ok' => false, 'message' => 'La proforma no tiene líneas de detalle.', 'data' => []];
        }

        $cambiosPrecio = [];
        $lineasReval = [];
        foreach ($detalles as $d) {
            $precioAnterior = (float) $d['precio_unitario_ingresado'];
            $precioCatalogo = (float) ($d['precio_referencial'] ?? 0);
            $precioNuevo = $precioCatalogo > 0 ? $precioCatalogo : $precioAnterior;
            if (abs($precioNuevo - $precioAnterior) > 0.0001) {
                $cambiosPrecio[] = sprintf('%s: %s → %s', (string) $d['sku'], number_format($precioAnterior, 2), number_format($precioNuevo, 2));
            }
            $lineasReval[] = [
                'item_id'             => (int) $d['item_id'],
                'unidad_id'           => (int) $d['unidad_id'],
                'item_unidad_id'      => $d['item_unidad_id'] !== null ? (int) $d['item_unidad_id'] : null,
                'cantidad'            => (float) $d['cantidad'],
                'cantidad_bonificada' => (float) ($d['cantidad_bonificada'] ?? 0),
                'precio_unitario'     => $precioNuevo,
                'lote_codigo'         => $d['lote_codigo'] !== '' ? (string) $d['lote_codigo'] : null,
            ];
        }

        $preparado = $this->prepararLineasYTotales(
            $empresaId,
            $lineasReval,
            (string) $venta['modo_igv'],
            $venta['almacen_origen_id'] !== null ? (int) $venta['almacen_origen_id'] : null,
            true
        );

        $hoy = date('Y-m-d');
        $nuevaVigencia = (new \DateTimeImmutable($hoy))->modify('+7 days')->format('Y-m-d');
        $tcSnapshot = (float) ($venta['tipo_cambio_snapshot'] ?? 1.0);
        $totalPen = round($preparado['total'] * $tcSnapshot, 2);

        $this->pdo->beginTransaction();
        try {
            $this->repository->actualizarRevalidacionProforma($ventaId, $empresaId, [
                'fecha_emision'     => $hoy,
                'fecha_vencimiento' => $nuevaVigencia,
                'subtotal_neto'     => number_format($preparado['subtotal_neto'], 2, '.', ''),
                'igv_monto'         => number_format($preparado['igv_monto'], 2, '.', ''),
                'total'             => number_format($preparado['total'], 2, '.', ''),
                'total_pen'         => number_format($totalPen, 2, '.', ''),
                'peso_total_kg'     => number_format($preparado['peso_total_kg'], 4, '.', ''),
                'updated_by'        => $usuarioId,
            ]);
            $this->repository->reemplazarDetalles($ventaId, $empresaId, $preparado['lineas']);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $this->auditLogger->registrar(
            'REVALIDAR_PROFORMA',
            'ventas',
            $ventaId,
            ['fecha_vencimiento' => $venta['fecha_vencimiento'], 'total' => (float) $venta['total']],
            ['fecha_emision' => $hoy, 'fecha_vencimiento' => $nuevaVigencia, 'total' => $preparado['total'], 'cambios_precio' => $cambiosPrecio],
            $usuarioId,
            $empresaId
        );

        $extra = !empty($cambiosPrecio) ? ' Precios actualizados: ' . implode('; ', $cambiosPrecio) : ' Sin variaciones de precio.';
        return [
            'ok'      => true,
            'message' => sprintf('Proforma %s revalidada hasta %s.%s', (string) $venta['codigo_venta'], date('d/m/Y', strtotime($nuevaVigencia)), $extra),
            'data'    => ['id' => $ventaId, 'cambios_precio' => $cambiosPrecio],
        ];
    }

    /**
     * @return array{ok: bool, message: string, data: array<string, mixed>}
     */
    public function rechazarProforma(int $empresaId, int $usuarioId, int $ventaId, string $motivo): array
    {
        $venta = $this->repository->buscarPorId($ventaId, $empresaId);
        if ($venta === null) {
            return ['ok' => false, 'message' => 'La proforma solicitada no existe.', 'data' => []];
        }
        if ((string) $venta['estado'] !== 'PROFORMA') {
            return ['ok' => false, 'message' => 'Solo se pueden rechazar documentos en estado PROFORMA.', 'data' => []];
        }

        $this->repository->marcarRechazada($ventaId, $empresaId, $usuarioId, $motivo);
        $this->auditLogger->registrar(
            'RECHAZAR_PROFORMA',
            'ventas',
            $ventaId,
            ['estado' => 'PROFORMA'],
            ['estado' => 'RECHAZADA', 'motivo' => $motivo],
            $usuarioId,
            $empresaId
        );

        return [
            'ok'      => true,
            'message' => sprintf('Proforma %s marcada como rechazada.', (string) $venta['codigo_venta']),
            'data'    => ['id' => $ventaId],
        ];
    }

    /**
     * @param array<int, array<string, mixed>> $lineasInput
     * @return array{subtotal_neto: float, igv_monto: float, total: float, peso_total_kg: float, lineas: array<int, array<string, mixed>>}
     */
    private function prepararLineasYTotales(
        int $empresaId,
        array $lineasInput,
        string $modoIgv,
        ?int $almacenOrigenId,
        bool $puedeBonificar = false
    ): array {
        $lineasPreparadas = [];
        $subtotalDoc = 0.0;
        $igvDoc = 0.0;
        $totalDoc = 0.0;
        $pesoTotalDoc = 0.0;
        $tieneStock = false;

        foreach ($lineasInput as $idx => $ln) {
            $nLinea = $idx + 1;
            $itemId = (int) $ln['item_id'];
            $item = $this->itemRepo->buscarPorId($itemId, $empresaId);

            if ($item === null || ($item['estado'] ?? '') !== 'ACTIVO') {
                throw new DomainException(sprintf('Línea %d: el ítem seleccionado no existe o está inactivo.', $nLinea));
            }
            if (!(bool) ($item['es_vendible'] ?? true)) {
                throw new DomainException(sprintf('Línea %d (%s): este ítem no está habilitado como vendible en el catálogo.', $nLinea, (string) $item['sku']));
            }

            $controlaStock = (bool) $item['controla_stock'];
            if ($controlaStock || (bool) ($item['es_envase_retornable'] ?? false)) {
                $tieneStock = true;
            }
            if ((bool) $item['controla_lote'] && ($ln['lote_codigo'] === null || trim((string) $ln['lote_codigo']) === '')) {
                throw new DomainException(sprintf('Línea %d (%s): este ítem controla lote; indica el código de lote.', $nLinea, (string) $item['sku']));
            }

            $cantBonif = (float) ($ln['cantidad_bonificada'] ?? 0);
            if ($cantBonif > 0 && !$puedeBonificar) {
                throw new DomainException(sprintf('Línea %d: no tienes permiso para otorgar unidades bonificadas.', $nLinea));
            }

            $conv = $this->resolverConversionLinea(
                $item,
                (int) $ln['unidad_id'],
                $ln['item_unidad_id'] !== null ? (int) $ln['item_unidad_id'] : null,
                $empresaId,
                $nLinea
            );

            $cant = (float) $ln['cantidad'];
            $cantBase = round($cant * $conv['factor'], 4);
            $cantFisicaBase = round(($cant + $cantBonif) * $conv['factor'], 4);
            $pesoUnitKg = $item['peso_unitario_kg'] !== null ? (float) $item['peso_unitario_kg'] : 0.0;
            $pesoLineaKg = round($cantFisicaBase * $pesoUnitKg, 4);
            $precioIngresado = (float) $ln['precio_unitario'];

            if ($modoIgv === 'INCLUYE_IGV') {
                $totalLinea = round($cantBase * $precioIngresado, 2);
                $subtotalLinea = round($totalLinea / (1 + self::IGV_TASA), 2);
                $igvLinea = round($totalLinea - $subtotalLinea, 2);
                $precioBase = $cantBase > 0 ? round($precioIngresado / (1 + self::IGV_TASA), 4) : 0.0;
            } elseif ($modoIgv === 'MAS_IGV') {
                $subtotalLinea = round($cantBase * $precioIngresado, 2);
                $igvLinea = round($subtotalLinea * self::IGV_TASA, 2);
                $totalLinea = round($subtotalLinea + $igvLinea, 2);
                $precioBase = round($precioIngresado, 4);
            } else {
                $subtotalLinea = round($cantBase * $precioIngresado, 2);
                $igvLinea = 0.0;
                $totalLinea = $subtotalLinea;
                $precioBase = round($precioIngresado, 4);
            }

            $subtotalDoc += $subtotalLinea;
            $igvDoc += $igvLinea;
            $totalDoc += $totalLinea;
            $pesoTotalDoc += $pesoLineaKg;

            $lineasPreparadas[] = [
                'item_id'                     => $itemId,
                'unidad_id'                   => $conv['unidad_id'],
                'item_unidad_id'              => $conv['item_unidad_id'],
                'factor_conversion'           => number_format($conv['factor'], 4, '.', ''),
                'cantidad'                    => number_format($cant, 4, '.', ''),
                'cantidad_bonificada'         => number_format($cantBonif, 4, '.', ''),
                'cantidad_base'               => number_format($cantBase, 4, '.', ''),
                'precio_unitario_ingresado' => number_format($precioIngresado, 4, '.', ''),
                'precio_unitario_base'        => number_format($precioBase, 4, '.', ''),
                'subtotal_neto'               => number_format($subtotalLinea, 2, '.', ''),
                'igv_monto'                   => number_format($igvLinea, 2, '.', ''),
                'total_linea'                 => number_format($totalLinea, 2, '.', ''),
                'peso_subtotal_kg'            => number_format($pesoLineaKg, 4, '.', ''),
                'lote_codigo'                 => $ln['lote_codigo'],
                'controla_stock'              => $controlaStock,
            ];
        }

        if ($tieneStock && $almacenOrigenId === null) {
            throw new DomainException('Selecciona un almacén origen porque la venta incluye ítems con control de stock o envases retornables.');
        }

        return [
            'subtotal_neto' => round($subtotalDoc, 2),
            'igv_monto'     => round($igvDoc, 2),
            'total'         => round($totalDoc, 2),
            'peso_total_kg' => round($pesoTotalDoc, 4),
            'lineas'        => $lineasPreparadas,
        ];
    }

    /**
     * @param array<string, mixed> $item
     * @return array{unidad_id: int, item_unidad_id: ?int, factor: float}
     */
    private function resolverConversionLinea(array $item, int $unidadId, ?int $itemUnidadId, int $empresaId, int $nLinea): array
    {
        if ($itemUnidadId !== null && $itemUnidadId > 0) {
            $conv = $this->itemRepo->buscarConversionPorId($itemUnidadId, (int) $item['id'], $empresaId);
            if ($conv !== null && (float) $conv['factor_conversion'] > 0) {
                return [
                    'unidad_id'      => (int) $conv['unidad_id'],
                    'item_unidad_id' => $itemUnidadId,
                    'factor'         => (float) $conv['factor_conversion'],
                ];
            }
            throw new DomainException(sprintf('Línea %d (%s): la presentación seleccionada ya no está activa.', $nLinea, (string) $item['sku']));
        }

        if ($unidadId === (int) $item['unidad_base_id']) {
            return [
                'unidad_id'      => $unidadId,
                'item_unidad_id' => null,
                'factor'         => 1.0,
            ];
        }

        foreach ($this->itemRepo->listarConversiones((int) $item['id'], $empresaId) as $c) {
            if ((int) $c['unidad_id'] === $unidadId && (string) $c['estado'] === 'ACTIVO' && (float) $c['factor_conversion'] > 0) {
                return [
                    'unidad_id'      => $unidadId,
                    'item_unidad_id' => (int) $c['id'],
                    'factor'         => (float) $c['factor_conversion'],
                ];
            }
        }

        throw new DomainException(sprintf('Línea %d (%s): unidad de medida inválida para este ítem.', $nLinea, (string) $item['sku']));
    }

    private function resolverSucursalPrincipal(int $empresaId): int
    {
        foreach ($this->sucursalRepo->listarActivas($empresaId) as $s) {
            return (int) $s['id'];
        }
        throw new DomainException('No existe una sucursal activa configurada para esta empresa.');
    }

    /**
     * Genera comprobante PDF individual de la venta con Dompdf.
     *
     * @return array{ok: bool, message?: string, filename?: string, content?: string}
     */
    public function generarPdfVenta(int $ventaId, int $empresaId, int $usuarioId): array
    {
        $res = $this->obtenerDetalle($ventaId, $empresaId, $usuarioId);
        if (!$res['ok']) {
            return ['ok' => false, 'message' => $res['message']];
        }

        $v = $res['data']['venta'];
        $detalles = $res['data']['detalles'];
        $compTexto = trim(implode('-', array_filter([$v['serie_comprobante'], $v['numero_comprobante']])));
        $simbolo = ((string) ($v['moneda'] ?? 'PEN')) === 'USD' ? '$ ' : 'S/ ';

        $filasHtml = '';
        foreach ($detalles as $idx => $d) {
            $undTxt = $d['unidad_nombre'];
            if ($d['presentacion_etiqueta'] !== '') {
                $undTxt .= ' (' . $d['presentacion_etiqueta'] . ' ×' . number_format($d['factor_conversion'], 4) . ')';
            } elseif ((float) $d['factor_conversion'] !== 1.0) {
                $undTxt .= ' (×' . number_format($d['factor_conversion'], 4) . ')';
            }

            $filasHtml .= sprintf(
                '<tr>
                    <td class="center">%d</td>
                    <td class="mono">%s</td>
                    <td>%s%s</td>
                    <td>%s</td>
                    <td class="num mono">%s</td>
                    <td class="num mono">%s %s</td>
                    <td class="num mono">%s%s</td>
                    <td class="num mono">%s%s</td>
                </tr>',
                $idx + 1,
                $this->esc($d['sku']),
                $this->esc($d['item_nombre']),
                $d['lote_codigo'] !== '' ? '<br><span class="muted">Lote: ' . $this->esc($d['lote_codigo']) . '</span>' : '',
                $this->esc($undTxt),
                number_format($d['cantidad'], 2),
                number_format($d['cantidad_base'], 2),
                $this->esc($d['unidad_base_abrev']),
                $simbolo,
                number_format($d['precio_unitario_ingresado'], 4),
                $simbolo,
                number_format($d['total_linea'], 2)
            );
        }

        $html = '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><style>
            body { font-family: DejaVu Sans, sans-serif; font-size: 9.5px; color: #0f172a; }
            .hdr { border-bottom: 2px solid #0f4c81; padding-bottom: 8px; margin-bottom: 12px; }
            .hdr h1 { margin: 0 0 3px; font-size: 14px; color: #0f4c81; }
            .muted { color: #64748b; font-size: 8px; }
            .meta { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
            .meta td { padding: 4px 6px; border: 1px solid #cbd5e1; }
            .lbl { background: #f8fafc; font-weight: bold; width: 18%; color: #475569; }
            table.det { width: 100%; border-collapse: collapse; }
            table.det th { background: #0f4c81; color: #fff; padding: 5px; font-size: 8.5px; text-align: left; }
            table.det td { border-bottom: 1px solid #dce3ec; padding: 5px; vertical-align: top; }
            .num { text-align: right; } .center { text-align: center; }
            .mono { font-family: DejaVu Sans Mono, monospace; }
            .totales { width: 270px; margin-left: auto; margin-top: 12px; border-collapse: collapse; }
            .totales td { padding: 4px 6px; border: 1px solid #cbd5e1; }
            .totales tr.grand td { background: #e7f1fa; font-weight: bold; color: #0f4c81; font-size: 10.5px; }
        </style></head><body>
            <div class="hdr">
                <h1>Documento de Venta — ' . $this->esc($v['codigo_venta']) . ' (' . $this->esc($v['estado']) . ')</h1>
                <div class="muted">ERP Embotelladora · Emitido el ' . date('d/m/Y H:i') . '</div>
            </div>
            <table class="meta">
                <tr>
                    <td class="lbl">Cliente</td><td>' . $this->esc($v['cliente_nombre']) . ' (' . $this->esc($v['cliente_documento']) . ')</td>
                    <td class="lbl">Comprobante</td><td class="mono">' . $this->esc($v['tipo_etiqueta']) . ($compTexto !== '' ? ' · ' . $this->esc($compTexto) : '') . '</td>
                </tr>
                <tr>
                    <td class="lbl">Almacén Origen</td><td>' . ($v['almacen_nombre'] !== '' ? $this->esc($v['almacen_codigo'] . ' — ' . $v['almacen_nombre']) : 'Solo servicios') . '</td>
                    <td class="lbl">Fecha Emisión</td><td class="mono">' . $this->esc(date('d/m/Y', strtotime($v['fecha_emision']))) . '</td>
                </tr>
                <tr>
                    <td class="lbl">Condición / IGV</td><td>' . $this->esc($v['condicion_pago']) . ' · ' . $this->esc($v['modo_igv_etiqueta']) . '</td>
                    <td class="lbl">Kardex Vinculado</td><td class="mono">' . $this->esc($v['kardex_codigo'] !== '' ? $v['kardex_codigo'] : '—') . '</td>
                </tr>
            </table>
            <table class="det">
                <thead>
                    <tr>
                        <th class="center">#</th><th>SKU</th><th>Ítem</th><th>Unidad</th>
                        <th class="num">Cant.</th><th class="num">Cant. Base</th>
                        <th class="num">Precio Unit.</th><th class="num">Total Línea</th>
                    </tr>
                </thead>
                <tbody>' . $filasHtml . '</tbody>
            </table>
            <table class="totales">
                <tr><td>Subtotal Neto</td><td class="num mono">' . $simbolo . number_format($v['subtotal_neto'], 2) . '</td></tr>
                <tr><td>IGV (18%)</td><td class="num mono">' . $simbolo . number_format($v['igv_monto'], 2) . '</td></tr>
                <tr class="grand"><td>Total (' . $this->esc($v['moneda']) . ')</td><td class="num mono">' . $simbolo . number_format($v['total'], 2) . '</td></tr>
                ' . ($v['moneda'] === 'USD' ? '<tr><td>Equivalente PEN (TC ' . number_format($v['tipo_cambio_snapshot'], 4) . ')</td><td class="num mono">S/ ' . number_format($v['total_pen'], 2) . '</td></tr>' : '') . '
            </table>
        </body></html>';

        $options = new Options();
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');
        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        return [
            'ok'       => true,
            'filename' => sprintf('venta_%s.pdf', preg_replace('/[^A-Za-z0-9_-]/', '_', $v['codigo_venta'])),
            'content'  => $dompdf->output(),
        ];
    }

    /**
     * Genera reporte Excel (.xlsx sanitizado) de ventas según filtros activos.
     *
     * @param array<string, mixed> $filtros
     * @return array{filename: string, content: string}
     */
    public function exportarExcel(int $empresaId, int $usuarioId, array $filtros): array
    {
        $permitidos = $this->obtenerAlmacenesPermitidos($usuarioId, $empresaId);
        $ids = array_map(static fn (array $a): int => (int) $a['id'], $permitidos);
        $filas = $this->repository->listarParaExportar($empresaId, $ids, $filtros);

        $headers = [
            'Código Venta', 'Fecha Emisión', 'Cliente', 'Doc. Cliente',
            'Comprobante', 'Serie-Número', 'Almacén Origen', 'Condición',
            'Moneda', 'Modo IGV', 'Subtotal Neto', 'IGV', 'Total',
            'Total (PEN)', 'Kardex', 'Estado',
        ];

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Ventas');

        $sheet->setCellValue('A1', 'ERP Embotelladora — Registro de Ventas a Clientes');
        $sheet->mergeCells('A1:P1');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13)->getColor()->setARGB('FF0F4C81');
        $sheet->setCellValue('A2', 'Generado el ' . date('d/m/Y H:i') . ' (America/Lima)');
        $sheet->mergeCells('A2:P2');
        $sheet->getStyle('A2')->getFont()->setSize(9)->getColor()->setARGB('FF475569');

        $colIdx = 1;
        foreach ($headers as $h) {
            $cellRef = Coordinate::stringFromColumnIndex($colIdx) . '4';
            $sheet->setCellValue($cellRef, $h);
            $colIdx++;
        }
        $sheet->getStyle('A4:P4')->applyFromArray([
            'font'      => ['bold' => true, 'color' => ['ARGB' => 'FFFFFFFF'], 'size' => 10],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['ARGB' => 'FF0F4C81']],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension(4)->setRowHeight(22);

        $rowNum = 5;
        foreach ($filas as $r) {
            $serieNum = trim(implode('-', array_filter([
                (string) ($r['serie_comprobante'] ?? ''),
                (string) ($r['numero_comprobante'] ?? ''),
            ])));
            $vals = [
                (string) $r['codigo_venta'],
                date('d/m/Y', strtotime((string) $r['fecha_emision'])),
                (string) $r['cliente_nombre'],
                trim((string) ($r['cliente_tipo_doc'] ?? '') . ' ' . (string) ($r['cliente_documento'] ?? '')),
                self::TIPO_COMPROBANTE_META[(string) $r['tipo_comprobante']] ?? (string) $r['tipo_comprobante'],
                $serieNum !== '' ? $serieNum : '—',
                $r['almacen_codigo'] ? ((string) $r['almacen_codigo'] . ' - ' . (string) $r['almacen_nombre']) : 'Solo servicios',
                (string) $r['condicion_pago'],
                (string) ($r['moneda'] ?? 'PEN'),
                (string) $r['modo_igv'],
                (float) $r['subtotal_neto'],
                (float) $r['igv_monto'],
                (float) $r['total'],
                (float) $r['total_pen'],
                (string) ($r['kardex_codigo'] ?? '—'),
                (string) $r['estado'],
            ];

            $cIdx = 1;
            foreach ($vals as $val) {
                $cellRef = Coordinate::stringFromColumnIndex($cIdx) . $rowNum;
                if (is_float($val)) {
                    $sheet->setCellValue($cellRef, $val);
                    $sheet->getStyle($cellRef)->getNumberFormat()->setFormatCode('#,##0.00');
                    $sheet->getStyle($cellRef)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                } else {
                    $sheet->setCellValue($cellRef, $this->sanitizarCeldaExcel((string) $val));
                }
                $cIdx++;
            }
            $rowNum++;
        }

        if ($rowNum > 5) {
            $sheet->getStyle('A4:P' . ($rowNum - 1))->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        }
        for ($i = 1; $i <= 16; $i++) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($i))->setAutoSize(true);
        }

        $tmpFile = tempnam(sys_get_temp_dir(), 'erp_vnt_');
        if ($tmpFile === false) {
            throw new \RuntimeException('No se pudo crear archivo temporal para Excel.');
        }
        (new Xlsx($spreadsheet))->save($tmpFile);
        $content = (string) file_get_contents($tmpFile);
        @unlink($tmpFile);

        $this->auditLogger->registrar(
            'EXPORTAR_VENTAS',
            'ventas',
            null,
            null,
            ['filas' => count($filas), 'filtros' => $filtros],
            $usuarioId,
            $empresaId
        );

        return [
            'filename' => sprintf('ventas_%s.xlsx', date('Ymd_His')),
            'content'  => $content,
        ];
    }

    private function sanitizarCeldaExcel(string $valor): string
    {
        if ($valor !== '' && in_array($valor[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $valor;
        }
        return $valor;
    }

    private function esc(string $valor): string
    {
        return htmlspecialchars($valor, ENT_QUOTES, 'UTF-8');
    }
}