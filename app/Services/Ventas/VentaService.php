<?php

declare(strict_types=1);

namespace App\Services\Ventas;

use App\Core\Database;
use App\Repositories\Almacen\ItemRepository;
use App\Repositories\Almacen\StockRepository;
use App\Repositories\Configuracion\AlmacenRepository;
use App\Repositories\Configuracion\SucursalRepository;
use App\Repositories\Terceros\TerceroRepository;
use App\Repositories\Tesoreria\CuentaRepository;
use App\Repositories\Ventas\VentaRepository;
use App\Services\Almacen\EnvaseRetornableService;
use App\Services\Almacen\KardexService;
use App\Services\Seguridad\AuditLogger;
use App\Services\Tesoreria\CuentaService;
use App\Services\Tesoreria\TesoreriaService;
use DomainException;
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
                'fecha_despacho'       => !empty($row['fecha_despacho']) ? (string) $row['fecha_despacho'] : null,
                'fecha_vencimiento'    => $row['fecha_vencimiento'] !== null ? (string) $row['fecha_vencimiento'] : null,
                'condicion_pago'       => (string) $row['condicion_pago'],
                'estado_pago'          => (string) ($row['estado_pago'] ?? 'PENDIENTE'),
                'es_bonificacion'      => !empty($row['es_bonificacion']),
                'motivo_bonificacion'  => (string) ($row['motivo_bonificacion'] ?? ''),
                'monto_pagado'         => (float) ($row['monto_pagado'] ?? 0),
                'moneda'               => (string) ($row['moneda'] ?? 'PEN'),
                'tipo_cambio_snapshot' => (float) ($row['tipo_cambio_snapshot'] ?? 1.0),
                'modo_igv'             => (string) $row['modo_igv'],
                'cliente_nombre'         => (string) ($row['cliente_nombre'] ?? ''),
                'cliente_codigo_interno' => (string) ($row['cliente_codigo_interno'] ?? ''),
                'cliente_telefono'       => (string) ($row['cliente_telefono'] ?? ''),
                'cliente_direccion'      => (string) ($row['cliente_direccion'] ?? ''),
                'cliente_sin_doc'        => ((string) ($row['cliente_tipo_doc'] ?? '') === 'SIN_DOC') || !empty($row['cliente_sin_doc']),
                'tercero_id'             => $row['tercero_id'] !== null ? (int) $row['tercero_id'] : null,
                'es_prospecto'           => $row['tercero_id'] === null,
                'prospecto_tipo_doc'     => (string) ($row['prospecto_tipo_doc'] ?? ''),
                'prospecto_documento'    => (string) ($row['prospecto_documento'] ?? ''),
                'prospecto_nombre'       => (string) ($row['prospecto_nombre'] ?? ''),
                'prospecto_datos_json'   => !empty($row['prospecto_datos_json']) ? (json_decode((string) $row['prospecto_datos_json'], true) ?: null) : null,
                'cliente_documento'      => ((string) ($row['cliente_tipo_doc'] ?? '') === 'SIN_DOC')
                    ? trim('Sin RUC/DNI' . (!empty($row['cliente_codigo_interno']) ? ' · ' . (string) $row['cliente_codigo_interno'] : ''))
                    : trim((string) ($row['cliente_tipo_doc'] ?? '') . ' ' . (string) ($row['cliente_documento'] ?? '')),
                'almacen_codigo'       => (string) ($row['almacen_codigo'] ?? ''),
                'almacen_nombre'       => (string) ($row['almacen_nombre'] ?? ''),
                'almacenes_count'      => (int) ($row['almacenes_count'] ?? (!empty($row['almacen_codigo']) ? 1 : 0)),
                'kardex_codigo'        => (string) ($row['kardex_codigo'] ?? ''),
                'kardex_codigos'       => (string) ($row['kardex_codigos'] ?? $row['kardex_codigo'] ?? ''),
                'kardex_count'         => (int) ($row['kardex_count'] ?? (!empty($row['kardex_codigo']) ? 1 : 0)),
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
                'observaciones'        => trim((string) ($row['observaciones'] ?? '')),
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
        $docsKardex = $this->kardexService->listarDocumentosPorReferencia($empresaId, 'VENTA', $ventaId, null, false);
        $kardexCodigosList = array_values(array_filter(array_map(
            static fn (array $kd): string => (string) ($kd['codigo_documento'] ?? ''),
            $docsKardex
        )));
        $kardexCodigosTxt = !empty($kardexCodigosList)
            ? implode(', ', $kardexCodigosList)
            : (string) ($row['kardex_codigo'] ?? '');

        $almacenIdsSet = [];
        foreach ($detalles as $dTmp) {
            $aid = $dTmp['almacen_id'] !== null
                ? (int) $dTmp['almacen_id']
                : ($row['almacen_origen_id'] !== null ? (int) $row['almacen_origen_id'] : 0);
            if ($aid > 0) {
                $almacenIdsSet[$aid] = true;
            }
        }
        $almacenesCount = count($almacenIdsSet) > 0
            ? count($almacenIdsSet)
            : ($row['almacen_origen_id'] !== null ? 1 : 0);

        $headerAlmId = $row['almacen_origen_id'] !== null ? (int) $row['almacen_origen_id'] : null;
        $headerAlmCod = (string) ($row['almacen_codigo'] ?? '');
        $headerAlmNom = (string) ($row['almacen_nombre'] ?? '');

        $prospectoDatos = null;
        if (!empty($row['prospecto_datos_json'])) {
            $decodedP = json_decode((string) $row['prospecto_datos_json'], true);
            $prospectoDatos = is_array($decodedP) ? $decodedP : null;
        }
        $clienteDireccion = trim((string) ($row['cliente_direccion'] ?? ''));
        if ($clienteDireccion === '' && is_array($prospectoDatos) && !empty($prospectoDatos['direccion'])) {
            $clienteDireccion = trim((string) $prospectoDatos['direccion']);
        }

        return [
            'ok'      => true,
            'message' => 'Detalle de venta obtenido.',
            'data'    => [
                'venta' => [
                    'id'                   => (int) $row['id'],
                    'codigo_venta'         => (string) $row['codigo_venta'],
                    'tercero_id'           => $row['tercero_id'] !== null ? (int) $row['tercero_id'] : null,
                    'es_prospecto'         => $row['tercero_id'] === null,
                    'prospecto_tipo_doc'   => (string) ($row['prospecto_tipo_doc'] ?? ''),
                    'prospecto_documento'  => (string) ($row['prospecto_documento'] ?? ''),
                    'prospecto_nombre'     => (string) ($row['prospecto_nombre'] ?? ''),
                    'prospecto_datos_json' => $prospectoDatos,
                    'cliente_nombre'         => (string) ($row['cliente_nombre'] ?? ''),
                    'cliente_codigo_interno' => (string) ($row['cliente_codigo_interno'] ?? ''),
                    'cliente_telefono'       => (string) ($row['cliente_telefono'] ?? ''),
                    'cliente_sin_doc'        => ((string) ($row['cliente_tipo_doc'] ?? '') === 'SIN_DOC') || !empty($row['cliente_sin_doc']),
                    'cliente_documento'      => ((string) ($row['cliente_tipo_doc'] ?? '') === 'SIN_DOC')
                        ? trim('Sin RUC/DNI' . (!empty($row['cliente_codigo_interno']) ? ' · ' . (string) $row['cliente_codigo_interno'] : ''))
                        : trim((string) ($row['cliente_tipo_doc'] ?? '') . ' ' . (string) ($row['cliente_documento'] ?? '')),
                    'cliente_direccion'      => $clienteDireccion,
                    'almacen_origen_id'    => $row['almacen_origen_id'] !== null ? (int) $row['almacen_origen_id'] : null,
                    'almacen_codigo'       => (string) ($row['almacen_codigo'] ?? ''),
                    'almacen_nombre'       => (string) ($row['almacen_nombre'] ?? ''),
                    'sucursal_nombre'      => (string) ($row['sucursal_nombre'] ?? ''),
                    'tipo_comprobante'     => (string) $row['tipo_comprobante'],
                    'tipo_etiqueta'        => self::TIPO_COMPROBANTE_META[(string) $row['tipo_comprobante']] ?? (string) $row['tipo_comprobante'],
                    'serie_comprobante'    => (string) ($row['serie_comprobante'] ?? ''),
                    'numero_comprobante'   => (string) ($row['numero_comprobante'] ?? ''),
                    'fecha_emision'        => (string) $row['fecha_emision'],
                    'fecha_despacho'       => !empty($row['fecha_despacho']) ? (string) $row['fecha_despacho'] : null,
                    'fecha_vencimiento'    => $row['fecha_vencimiento'] !== null ? (string) $row['fecha_vencimiento'] : '',
                    'condicion_pago'       => (string) $row['condicion_pago'],
                    'estado_pago'          => (string) ($row['estado_pago'] ?? 'PENDIENTE'),
                    'es_bonificacion'      => !empty($row['es_bonificacion']),
                    'motivo_bonificacion'  => (string) ($row['motivo_bonificacion'] ?? ''),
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
                    'kardex_codigos'       => $kardexCodigosTxt,
                    'almacenes_count'      => $almacenesCount,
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
                    'almacen_id'                  => $d['almacen_id'] !== null ? (int) $d['almacen_id'] : $headerAlmId,
                    'almacen_codigo'              => $d['almacen_id'] !== null ? (string) ($d['almacen_codigo'] ?? '') : $headerAlmCod,
                    'almacen_nombre'              => $d['almacen_id'] !== null ? (string) ($d['almacen_nombre'] ?? '') : $headerAlmNom,
                    'item_id'                     => (int) $d['item_id'],
                    'sku'                         => (string) $d['sku'],
                    'item_nombre'                 => (string) $d['item_nombre'],
                    'categoria_nombre'            => (string) ($d['categoria_nombre'] ?? ''),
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
                    'tipo_linea'                  => (string) ($d['tipo_linea'] ?? 'REGULAR'),
                    'motivo_bonificacion'         => (string) ($d['motivo_bonificacion'] ?? ''),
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
        $estadoObjetivo = 'BORRADOR';
        $esProspecto = !empty($data['es_prospecto']) || $data['tercero_id'] === null;

        if ($esProspecto) {
            $prospTipoDoc = strtoupper((string) ($data['prospecto_tipo_doc'] ?? ''));
            $tipoComprobante = strtoupper((string) ($data['tipo_comprobante'] ?? 'NOTA_VENTA'));
            if ($prospTipoDoc === 'SIN_DOC' && in_array($tipoComprobante, ['FACTURA', 'BOLETA'], true)) {
                $msgFiscal = $tipoComprobante === 'FACTURA'
                    ? 'No se puede emitir Factura para un prospecto sin RUC/DNI. Ingresa su documento fiscal o emite Nota de Venta.'
                    : 'No se puede emitir Boleta fiscal directa para un prospecto sin documento. Completa su DNI/RUC o usa Nota de Venta.';
                return [
                    'ok'      => false,
                    'message' => $msgFiscal,
                    'errors'  => ['tipo_comprobante' => $msgFiscal],
                    'data'    => ['requiere_regularizacion_fiscal' => true],
                ];
            }
        } else {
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

            $esClienteSinDoc = ((string) ($tercero['tipo_documento'] ?? '') === 'SIN_DOC');
            $tipoComprobante = strtoupper((string) ($data['tipo_comprobante'] ?? 'NOTA_VENTA'));
            if ($esClienteSinDoc && in_array($tipoComprobante, ['FACTURA', 'BOLETA'], true)) {
                $msgFiscal = $tipoComprobante === 'FACTURA'
                    ? 'No se puede emitir Factura para un cliente sin RUC/DNI. Completa sus datos fiscales en Directorio → Terceros o emite Nota de Venta.'
                    : 'No se puede emitir Boleta fiscal directa para un cliente sin documento. Regulariza su DNI/RUC en Terceros o usa "Clientes Varios" / Nota de Venta.';
                return [
                    'ok'      => false,
                    'message' => $msgFiscal,
                    'errors'  => ['tipo_comprobante' => $msgFiscal],
                    'data'    => ['requiere_regularizacion_fiscal' => true],
                ];
            }

            $condicionPago = strtoupper((string) ($data['condicion_pago'] ?? 'CONTADO'));
            if ($esClienteSinDoc && $condicionPago === 'CREDITO') {
                $errorCredito = $this->validarCreditoSinDoc($empresaId, (int) $data['tercero_id'], 0.0, $esEdicion ? (int) ($data['id'] ?? 0) : null);
                if ($errorCredito !== null) {
                    return [
                        'ok'      => false,
                        'message' => $errorCredito,
                        'errors'  => ['condicion_pago' => $errorCredito],
                        'data'    => [],
                    ];
                }
            }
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
        $esBonificacion = !empty($data['es_bonificacion']);
        $estadoPago = $esBonificacion ? 'NO_APLICA' : 'PENDIENTE';
        $montoPagado = '0.00';

        $this->pdo->beginTransaction();
        try {
            $seriePrefijo = $estadoObjetivo === 'PROFORMA' ? 'PRO' : 'NV';
            if ($esEdicion) {
                $id = (int) $data['id'];
                $actual = $this->repository->buscarPorId($id, $empresaId, true);
                if ($actual === null) {
                    throw new DomainException('La venta solicitada no existe.');
                }
                if (!in_array((string) $actual['estado'], ['BORRADOR', 'PROFORMA'], true)) {
                    throw new DomainException('Solo se pueden editar ventas en estado BORRADOR o PROFORMA.');
                }

                $serieActual = (string) ($actual['serie_comprobante'] ?? '');
                $numActual = (string) ($actual['numero_comprobante'] ?? '');
                if ($serieActual === '' || $numActual === '' || $serieActual !== $seriePrefijo) {
                    $compGen = $this->repository->generarSiguienteComprobante($empresaId, $seriePrefijo);
                    $serieActual = $compGen['serie'];
                    $numActual = $compGen['numero'];
                }

                $this->repository->actualizarBorrador($id, $empresaId, array_merge($data, [
                    'sucursal_id'          => $sucursalId,
                    'serie_comprobante'    => $serieActual,
                    'numero_comprobante'   => $numActual,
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
                $serieComp = trim((string) ($data['serie_comprobante'] ?? ''));
                $numComp = trim((string) ($data['numero_comprobante'] ?? ''));
                if ($serieComp === '' || $numComp === '') {
                    $compGen = $this->repository->generarSiguienteComprobante($empresaId, $seriePrefijo);
                    $serieComp = $compGen['serie'];
                    $numComp = $compGen['numero'];
                }
                $id = $this->repository->crear(array_merge($data, [
                    'empresa_id'           => $empresaId,
                    'sucursal_id'          => $sucursalId,
                    'codigo_venta'         => $codigoVenta,
                    'serie_comprobante'    => $serieComp,
                    'numero_comprobante'   => $numComp,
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

            // Actualizar lista de precios pactados del cliente si el usuario marcó el check en vivo
            if (!$esProspecto && $data['tercero_id'] !== null) {
                $precioRepo = new \App\Repositories\Terceros\TerceroPrecioRepository($this->pdo);
                foreach ($data['lineas'] as $lnRaw) {
                    if (
                        !empty($lnRaw['actualizar_precio_cliente'])
                        && ($lnRaw['tipo_linea'] ?? 'REGULAR') !== 'PROMO_BONIFICACION'
                        && (float) ($lnRaw['precio_unitario'] ?? 0) > 0
                    ) {
                        $precioRepo->guardarUpsert(
                            $empresaId,
                            (int) $data['tercero_id'],
                            (int) $lnRaw['item_id'],
                            number_format((float) $lnRaw['precio_unitario'], 4, '.', ''),
                            $usuarioId
                        );
                    }
                }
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
                'tercero_id'           => $data['tercero_id'],
                'prospecto_nombre'     => $data['prospecto_nombre'] ?? null,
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
     * Devuelve el contexto de disponibilidad de stock por almacén y la preselección inteligente
     * para abrir el modal de Confirmar Venta.
     *
     * @return array{ok: bool, message: string, data: array<string, mixed>}
     */
    public function obtenerContextoConfirmacion(int $empresaId, int $usuarioId, int $ventaId): array
    {
        $venta = $this->repository->buscarPorId($ventaId, $empresaId);
        if ($venta === null) {
            return ['ok' => false, 'message' => 'La venta solicitada no existe.', 'data' => []];
        }
        if (!in_array((string) $venta['estado'], ['BORRADOR', 'PROFORMA'], true)) {
            return ['ok' => false, 'message' => 'Solo se pueden confirmar ventas en estado BORRADOR o PROFORMA.', 'data' => []];
        }

        $detalles = $this->repository->listarDetalles($ventaId, $empresaId);
        if (empty($detalles)) {
            return ['ok' => false, 'message' => 'La venta no tiene líneas de detalle para confirmar.', 'data' => []];
        }

        $permitidos = $this->obtenerAlmacenesPermitidos($usuarioId, $empresaId);
        $almacenesIds = array_map(static fn (array $a): int => (int) $a['id'], $permitidos);
        $itemIds = array_map(static fn (array $d): int => (int) $d['item_id'], $detalles);

        $stockRepo = new StockRepository($this->pdo);
        $mapaStock = $stockRepo->obtenerMapaStockPorAlmacenes($empresaId, $itemIds, $almacenesIds);

        $fechaEmision = (string) $venta['fecha_emision'];
        $hoy = date('Y-m-d');
        $fechaDespachoSugerida = $hoy >= $fechaEmision ? $hoy : $fechaEmision;

        $lineas = [];
        foreach ($detalles as $d) {
            $itemId = (int) $d['item_id'];
            $cant = (float) $d['cantidad'];
            $cantBonif = (float) ($d['cantidad_bonificada'] ?? 0);
            $factor = max(0.0001, (float) $d['factor_conversion']);
            $cantFisicaTotal = round($cant + $cantBonif, 4);
            $cantBaseTotal = round($cantFisicaTotal * $factor, 4);
            $requiereAlmacen = ((bool) $d['controla_stock']) || ((bool) ($d['es_envase_retornable'] ?? false));

            $stocksPorAlmacen = [];
            $almacenesConStock = [];
            $almacenesStockPositivo = [];

            foreach ($permitidos as $alm) {
                $almId = (int) $alm['id'];
                $stockBase = (float) ($mapaStock[$itemId][$almId] ?? 0.0);
                $stockEnUnidad = round($stockBase / $factor, 4);
                $suficiente = !$requiereAlmacen || ($stockBase + 0.00001 >= $cantBaseTotal);
                $stocksPorAlmacen[$almId] = [
                    'stock_base'      => $stockBase,
                    'stock_en_unidad' => $stockEnUnidad,
                    'suficiente'      => $suficiente,
                ];
                if ($requiereAlmacen && $stockBase > 0.00001) {
                    $almacenesStockPositivo[] = $almId;
                }
                if ($requiereAlmacen && $stockBase + 0.00001 >= $cantBaseTotal) {
                    $almacenesConStock[] = $almId;
                }
            }

            // Preselección inteligente:
            // Si un ítem solo tiene stock suficiente en un único almacén, preseleccionarlo automáticamente.
            $almacenSugeridoId = null;
            if ($requiereAlmacen && count($almacenesConStock) === 1) {
                $almacenSugeridoId = $almacenesConStock[0];
            }

            $lineas[] = [
                'detalle_id'            => (int) $d['id'],
                'item_id'               => $itemId,
                'sku'                   => (string) $d['sku'],
                'item_nombre'           => (string) $d['item_nombre'],
                'unidad_abrev'          => (string) $d['unidad_abrev'],
                'unidad_base_abrev'     => (string) $d['unidad_base_abrev'],
                'factor_conversion'     => $factor,
                'cantidad'              => $cant,
                'cantidad_bonificada'   => $cantBonif,
                'cantidad_fisica_total' => $cantFisicaTotal,
                'cantidad_base'         => $cantBaseTotal,
                'controla_stock'        => (bool) $d['controla_stock'],
                'es_envase_retornable'  => (bool) ($d['es_envase_retornable'] ?? false),
                'requiere_almacen'      => $requiereAlmacen,
                'almacen_sugerido_id'   => $almacenSugeridoId,
                'almacenes_suficientes' => count($almacenesConStock),
                'almacenes_con_stock'   => count($almacenesStockPositivo),
                'stocks'                => $stocksPorAlmacen,
            ];
        }

        $monedaVenta = strtoupper(trim((string) ($venta['moneda'] ?? 'PEN')));
        if (!in_array($monedaVenta, ['PEN', 'USD'], true)) {
            $monedaVenta = 'PEN';
        }
        $cuentasActivas = (new CuentaRepository($this->pdo))->listarActivas($empresaId, $monedaVenta);

        return [
            'ok'      => true,
            'message' => 'Contexto de confirmación obtenido.',
            'data'    => [
                'venta' => [
                    'id'                      => (int) $venta['id'],
                    'codigo_venta'            => (string) $venta['codigo_venta'],
                    'estado'                  => (string) $venta['estado'],
                    'condicion_pago'          => strtoupper((string) ($venta['condicion_pago'] ?? 'CONTADO')),
                    'es_bonificacion'         => !empty($venta['es_bonificacion']),
                    'motivo_bonificacion'     => (string) ($venta['motivo_bonificacion'] ?? ''),
                    'fecha_emision'           => $fechaEmision,
                    'fecha_despacho_sugerida' => $fechaDespachoSugerida,
                    'almacen_origen_id'       => $venta['almacen_origen_id'] !== null ? (int) $venta['almacen_origen_id'] : null,
                    'tercero_id'              => $venta['tercero_id'] !== null ? (int) $venta['tercero_id'] : null,
                    'cliente_nombre'          => (string) ($venta['cliente_nombre'] ?? ''),
                    'moneda'                  => $monedaVenta,
                    'total'                   => (float) $venta['total'],
                ],
                'almacenes' => array_map(static fn (array $a): array => [
                    'id'     => (int) $a['id'],
                    'codigo' => (string) ($a['codigo'] ?? ''),
                    'nombre' => (string) ($a['nombre'] ?? ''),
                ], $permitidos),
                'cuentas_tesoreria' => array_map(static fn (array $c): array => [
                    'id'                      => (int) $c['id'],
                    'codigo'                  => (string) ($c['codigo'] ?? ''),
                    'nombre'                  => (string) ($c['nombre'] ?? ''),
                    'tipo'                    => (string) ($c['tipo'] ?? ''),
                    'moneda'                  => (string) ($c['moneda'] ?? $monedaVenta),
                    'saldo_actual'            => (float) ($c['saldo_actual'] ?? 0),
                    'es_principal'            => (int) ($c['es_principal'] ?? 0),
                    'metodos_pago_permitidos' => is_array($c['metodos_pago_permitidos'] ?? null)
                        ? array_values($c['metodos_pago_permitidos'])
                        : CuentaService::resolverMetodosPermitidos((string) ($c['tipo'] ?? 'CAJA_EFECTIVO')),
                ], $cuentasActivas),
                'lineas' => $lineas,
            ],
        ];
    }

    /**
     * @param array<int, int|array<string, mixed>> $lineasAlmacen
     * @param array{registrar_cobro?: bool, cuenta_id?: ?int, metodo_pago?: string, numero_operacion?: ?string} $cobroInmediato
     * @return array{ok: bool, message: string, data: array<string, mixed>}
     */
    public function confirmar(
        int $empresaId,
        int $usuarioId,
        int $ventaId,
        ?int $almacenOrigenId = null,
        ?int $terceroIdOverride = null,
        string $modoPrecio = 'MANTENER',
        ?string $fechaDespacho = null,
        array $lineasAlmacen = [],
        array $cobroInmediato = []
    ): array {
        $venta = $this->repository->buscarPorId($ventaId, $empresaId);
        if ($venta === null) {
            return ['ok' => false, 'message' => 'La venta solicitada no existe.', 'data' => []];
        }
        $estadoActual = (string) $venta['estado'];
        if (!in_array($estadoActual, ['BORRADOR', 'PROFORMA'], true)) {
            return ['ok' => false, 'message' => 'Solo se pueden confirmar ventas en estado BORRADOR.', 'data' => []];
        }

        $esBonificacion = !empty($venta['es_bonificacion']);
        $motivoBonif = trim((string) ($venta['motivo_bonificacion'] ?? ''));
        if ($esBonificacion) {
            if (mb_strlen($motivoBonif, 'UTF-8') < 5) {
                return [
                    'ok'      => false,
                    'message' => 'Edita el borrador e indica el motivo de la bonificación o donación (mínimo 5 caracteres) antes de confirmar.',
                    'data'    => [],
                ];
            }
        } elseif ((float) $venta['total'] <= 0) {
            return [
                'ok'      => false,
                'message' => 'No se puede confirmar una venta con total S/ 0.00. Ingresa precios mayores a 0 o marca "Es bonificación / donación" con su motivo.',
                'data'    => [],
            ];
        }

        $fechaEmision = (string) $venta['fecha_emision'];
        $fechaDespachoEfectiva = $fechaDespacho !== null && trim($fechaDespacho) !== ''
            ? trim($fechaDespacho)
            : max(date('Y-m-d'), $fechaEmision);

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaDespachoEfectiva)) {
            return ['ok' => false, 'message' => 'La fecha de despacho no tiene un formato válido (YYYY-MM-DD).', 'data' => []];
        }
        if ($fechaDespachoEfectiva < $fechaEmision) {
            return [
                'ok'      => false,
                'message' => sprintf(
                    'La fecha de despacho (%s) no puede ser anterior a la fecha de emisión (%s).',
                    date('d/m/Y', strtotime($fechaDespachoEfectiva)),
                    date('d/m/Y', strtotime($fechaEmision))
                ),
                'data'    => [],
            ];
        }

        $terceroEfectivoId = $venta['tercero_id'] !== null ? (int) $venta['tercero_id'] : null;
        if ($terceroIdOverride !== null && $terceroIdOverride > 0) {
            $terceroRow = $this->terceroRepo->buscarPorId($terceroIdOverride, $empresaId);
            if ($terceroRow === null || ($terceroRow['estado'] ?? '') !== 'ACTIVO') {
                return ['ok' => false, 'message' => 'El cliente vinculado no existe o está inactivo.', 'data' => []];
            }
            $terceroEfectivoId = $terceroIdOverride;
        }
        if ($terceroEfectivoId === null) {
            return [
                'ok'      => false,
                'message' => 'Debes registrar el prospecto como Cliente en Terceros antes de confirmar la venta.',
                'data'    => ['requiere_tercero' => true],
            ];
        }

        $terceroRowEfectivo = $this->terceroRepo->buscarPorId($terceroEfectivoId, $empresaId);
        if ($terceroRowEfectivo !== null && (string) ($terceroRowEfectivo['tipo_documento'] ?? '') === 'SIN_DOC') {
            $tipoCompConf = strtoupper((string) ($venta['tipo_comprobante'] ?? 'NOTA_VENTA'));
            if (in_array($tipoCompConf, ['FACTURA', 'BOLETA'], true)) {
                return [
                    'ok'      => false,
                    'message' => 'Este cliente no tiene RUC/DNI registrado. Regulariza sus datos fiscales en Directorio → Terceros antes de confirmar una Factura o Boleta.',
                    'data'    => ['requiere_regularizacion_fiscal' => true],
                ];
            }
            if (strtoupper((string) ($venta['condicion_pago'] ?? 'CONTADO')) === 'CREDITO') {
                $errCred = $this->validarCreditoSinDoc($empresaId, $terceroEfectivoId, (float) ($venta['total_pen'] ?? 0), $ventaId);
                if ($errCred !== null) {
                    return [
                        'ok'      => false,
                        'message' => $errCred,
                        'data'    => [],
                    ];
                }
            }
        }

        $detalles = $this->repository->listarDetalles($ventaId, $empresaId);
        if (empty($detalles)) {
            return ['ok' => false, 'message' => 'La venta no tiene líneas de detalle para confirmar.', 'data' => []];
        }

        // Si se eligió actualizar a tarifas vigentes antes de confirmar
        if (strtoupper($modoPrecio) === 'ACTUALIZAR') {
            $lineasAct = [];
            foreach ($detalles as $d) {
                $precio = (float) $d['precio_unitario_ingresado'];
                $tarifa = $this->obtenerTarifaVigente(
                    $empresaId,
                    $terceroEfectivoId,
                    (int) $d['item_id'],
                    (float) ($d['precio_referencial'] ?? 0),
                    (float) ($d['cantidad'] ?? 1)
                );
                if ($tarifa > 0) {
                    $precio = $tarifa;
                }
                $lineasAct[] = [
                    'item_id'             => (int) $d['item_id'],
                    'unidad_id'           => (int) $d['unidad_id'],
                    'item_unidad_id'      => $d['item_unidad_id'] !== null ? (int) $d['item_unidad_id'] : null,
                    'cantidad'            => (float) $d['cantidad'],
                    'cantidad_bonificada' => (float) ($d['cantidad_bonificada'] ?? 0),
                    'precio_unitario'     => $precio,
                    'lote_codigo'         => ($d['lote_codigo'] ?? '') !== '' ? (string) $d['lote_codigo'] : null,
                ];
            }
            $preparado = $this->prepararLineasYTotales(
                $empresaId,
                $lineasAct,
                (string) $venta['modo_igv'],
                $almacenOrigenId ?? ($venta['almacen_origen_id'] !== null ? (int) $venta['almacen_origen_id'] : null),
                true
            );
            $tcSnapshot = (float) ($venta['tipo_cambio_snapshot'] ?? 1.0);
            $totalPen = round($preparado['total'] * $tcSnapshot, 2);

            $this->pdo->beginTransaction();
            try {
                $this->repository->actualizarRevalidacionProforma($ventaId, $empresaId, [
                    'fecha_emision'     => date('Y-m-d'),
                    'fecha_vencimiento' => null,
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
            $detalles = $this->repository->listarDetalles($ventaId, $empresaId);
            $venta = $this->repository->buscarPorId($ventaId, $empresaId) ?? $venta;
        }

        $permitidos = $this->obtenerAlmacenesPermitidos($usuarioId, $empresaId);
        $almMap = [];
        foreach ($permitidos as $a) {
            $almMap[(int) $a['id']] = $a;
        }

        if ($almacenOrigenId !== null && $almacenOrigenId > 0 && !isset($almMap[$almacenOrigenId])) {
            return [
                'ok'      => false,
                'message' => 'No tienes autorización operativa sobre el almacén origen seleccionado.',
                'data'    => [],
            ];
        }

        $almHeaderFallback = ($almacenOrigenId !== null && $almacenOrigenId > 0)
            ? $almacenOrigenId
            : ($venta['almacen_origen_id'] !== null ? (int) $venta['almacen_origen_id'] : null);

        // Normalizar asignaciones de almacén (soporta formato dividido [{detalle_id, almacen_id, cantidad}] y mapa legacy [detId => almId])
        $asignacionesPorDetalle = [];
        foreach ($lineasAlmacen as $k => $v) {
            if (is_array($v)) {
                $dId = (int) ($v['detalle_id'] ?? 0);
                $aId = (int) ($v['almacen_id'] ?? 0);
                $cRaw = $v['cantidad'] ?? null;
                $cVal = ($cRaw !== null && $cRaw !== '' && is_numeric($cRaw)) ? round((float) $cRaw, 4) : null;
            } else {
                $dId = (int) $k;
                $aId = (int) $v;
                $cVal = null;
            }
            if ($dId > 0 && $aId > 0) {
                $asignacionesPorDetalle[$dId][] = ['almacen_id' => $aId, 'cantidad' => $cVal];
            }
        }

        $gruposKardex = [];
        $gruposEnvases = [];
        $almacenPorDetalle = [];
        $almacenesUsados = [];

        foreach ($detalles as $d) {
            $detalleId = (int) $d['id'];
            $cantTotalFisica = round((float) $d['cantidad'] + (float) ($d['cantidad_bonificada'] ?? 0), 4);
            $factor = (float) $d['factor_conversion'];
            $controlaStock = (bool) $d['controla_stock'];
            $esEnvase = (bool) ($d['es_envase_retornable'] ?? false) && $cantTotalFisica > 0;

            if (!$controlaStock && !$esEnvase) {
                $almacenPorDetalle[$detalleId] = null;
                continue;
            }

            $asigs = $asignacionesPorDetalle[$detalleId] ?? [];
            if (empty($asigs)) {
                if ($almHeaderFallback === null || $almHeaderFallback <= 0) {
                    return [
                        'ok'      => false,
                        'message' => sprintf('Selecciona un almacén de salida para el ítem %s.', (string) $d['item_nombre']),
                        'data'    => ['requiere_almacen' => true],
                    ];
                }
                $asigs = [['almacen_id' => $almHeaderFallback, 'cantidad' => $cantTotalFisica]];
            }

            // Resolver cantidades exactas, impedir almacenes duplicados y validar suma == cantidad física total
            $vistosAlm = [];
            $sumaAsignada = 0.0;
            $splitsNormalizados = [];
            foreach ($asigs as $asig) {
                $almLineaId = (int) $asig['almacen_id'];
                if (!isset($almMap[$almLineaId])) {
                    return [
                        'ok'      => false,
                        'message' => sprintf('No tienes autorización operativa sobre el almacén seleccionado para %s.', (string) $d['item_nombre']),
                        'data'    => [],
                    ];
                }
                if (isset($vistosAlm[$almLineaId])) {
                    return [
                        'ok'      => false,
                        'message' => sprintf('No puedes seleccionar el mismo almacén dos veces para el ítem %s.', (string) $d['item_nombre']),
                        'data'    => [],
                    ];
                }
                $vistosAlm[$almLineaId] = true;

                $cantAsig = $asig['cantidad'] !== null
                    ? round((float) $asig['cantidad'], 4)
                    : (count($asigs) === 1 ? $cantTotalFisica : 0.0);

                if ($cantAsig <= 0) {
                    return [
                        'ok'      => false,
                        'message' => sprintf('La cantidad asignada en cada almacén para %s debe ser mayor a 0.', (string) $d['item_nombre']),
                        'data'    => [],
                    ];
                }

                $sumaAsignada = round($sumaAsignada + $cantAsig, 4);
                $splitsNormalizados[] = [
                    'almacen_id' => $almLineaId,
                    'cantidad'   => $cantAsig,
                    'cant_base'  => round($cantAsig * $factor, 4),
                ];
            }

            if (abs($sumaAsignada - $cantTotalFisica) > 0.0001) {
                return [
                    'ok'      => false,
                    'message' => sprintf(
                        'La suma asignada (%s) para %s no coincide con la cantidad física total requerida (%s).',
                        rtrim(rtrim(number_format($sumaAsignada, 4, '.', ''), '0'), '.'),
                        (string) $d['item_nombre'],
                        rtrim(rtrim(number_format($cantTotalFisica, 4, '.', ''), '0'), '.')
                    ),
                    'data'    => [],
                ];
            }

            $almacenPorDetalle[$detalleId] = $splitsNormalizados[0]['almacen_id'];
            foreach ($splitsNormalizados as $sp) {
                $almLineaId = $sp['almacen_id'];
                $almacenesUsados[$almLineaId] = true;

                if ($controlaStock) {
                    $gruposKardex[$almLineaId][] = [
                        'item_id'        => (int) $d['item_id'],
                        'unidad_id'      => (int) $d['unidad_id'],
                        'item_unidad_id' => $d['item_unidad_id'] !== null ? (int) $d['item_unidad_id'] : null,
                        'cantidad'       => $sp['cantidad'],
                        'costo_unitario' => (float) $d['precio_unitario_base'],
                        'lote_codigo'    => $d['lote_codigo'] !== null && $d['lote_codigo'] !== '' ? (string) $d['lote_codigo'] : null,
                    ];
                }

                if ($esEnvase && $sp['cant_base'] > 0) {
                    $gruposEnvases[$almLineaId][] = [
                        'item_id'  => (int) $d['item_id'],
                        'cantidad' => $sp['cant_base'],
                    ];
                }
            }
        }

        $almacenesIdsUsados = array_keys($almacenesUsados);
        $almPrincipalId = !empty($almacenesIdsUsados) ? (int) $almacenesIdsUsados[0] : $almHeaderFallback;

        $esContado = strtoupper((string) ($venta['condicion_pago'] ?? 'CONTADO')) === 'CONTADO';
        $cobrarAhora = !$esBonificacion && $esContado && !empty($cobroInmediato['registrar_cobro']);
        $cuentaCobroId = isset($cobroInmediato['cuenta_id']) ? (int) $cobroInmediato['cuenta_id'] : 0;
        if ($cobrarAhora && $cuentaCobroId <= 0) {
            return [
                'ok'      => false,
                'message' => 'Selecciona una cuenta destino activa para registrar el cobro inmediato.',
                'data'    => [],
            ];
        }

        $kardexDocIdPrincipal = null;
        $kardexCodigos = [];
        $kardexDocsCreados = [];
        $cobroRegistrado = null;

        $this->pdo->beginTransaction();
        try {
            $locked = $this->repository->buscarPorId($ventaId, $empresaId, true);
            if ($locked === null || !in_array((string) $locked['estado'], ['BORRADOR', 'PROFORMA'], true)) {
                throw new DomainException('La venta ya fue procesada por otro usuario.');
            }

            if ($venta['tercero_id'] === null && $terceroEfectivoId !== null) {
                $this->repository->vincularTercero($ventaId, $empresaId, $terceroEfectivoId, $usuarioId);
            }

            // Persistir almacén asignado por cada línea de detalle
            foreach ($almacenPorDetalle as $detId => $almIdDet) {
                $this->repository->actualizarAlmacenDetalle($detId, $ventaId, $empresaId, $almIdDet);
            }

            if ($almPrincipalId !== null && (int) ($locked['almacen_origen_id'] ?? 0) !== $almPrincipalId) {
                $stmtUpdAlm = $this->pdo->prepare(
                    'UPDATE ventas SET almacen_origen_id = :almacen_id, updated_by = :updated_by WHERE id = :id AND empresa_id = :empresa_id'
                );
                $stmtUpdAlm->execute([
                    'almacen_id' => $almPrincipalId,
                    'updated_by' => $usuarioId,
                    'id'         => $ventaId,
                    'empresa_id' => $empresaId,
                ]);
            }

            if (!empty($gruposKardex)) {
                $serieNum = trim(implode('-', array_filter([
                    (string) ($venta['serie_comprobante'] ?? ''),
                    (string) ($venta['numero_comprobante'] ?? ''),
                ])));
                $docRef = $serieNum !== '' ? $serieNum : (string) $venta['codigo_venta'];
                $fechaMov = $fechaDespachoEfectiva . ' ' . date('H:i:s');

                foreach ($gruposKardex as $almId => $lineasGrupo) {
                    $almNombre = (string) ($almMap[$almId]['nombre'] ?? '');
                    $resKx = $this->kardexService->registrarMovimiento($empresaId, $usuarioId, [
                        'tipo_operacion'       => 'SALIDA',
                        'subtipo'              => 'VENTA',
                        'fecha_movimiento'     => $fechaMov,
                        'almacen_origen_id'    => (int) $almId,
                        'almacen_destino_id'   => null,
                        'tercero_id'           => (int) $terceroEfectivoId,
                        'documento_referencia' => $docRef,
                        'referencia_tipo'      => 'VENTA',
                        'referencia_id'        => $ventaId,
                        'motivo'               => sprintf('Salida por Venta %s (%s)%s', (string) $venta['codigo_venta'], (string) $venta['cliente_nombre'], count($gruposKardex) > 1 && $almNombre !== '' ? ' — ' . $almNombre : ''),
                        'observaciones'        => $venta['observaciones'],
                        'origen'               => (string) ($venta['origen'] ?? 'MANUAL'),
                        'lineas'               => $lineasGrupo,
                    ]);

                    if (!$resKx['ok']) {
                        throw new DomainException($resKx['message'] ?? 'No se pudo generar la salida en Kardex.');
                    }

                    $docIdKx = (int) $resKx['data']['id'];
                    $codKx = (string) $resKx['data']['codigo_documento'];
                    $kardexDocsCreados[] = [
                        'id'               => $docIdKx,
                        'codigo_documento' => $codKx,
                        'almacen_id'       => (int) $almId,
                    ];
                    $kardexCodigos[] = $codKx;
                    if ($kardexDocIdPrincipal === null) {
                        $kardexDocIdPrincipal = $docIdKx;
                    }
                }
            }

            foreach ($gruposEnvases as $almId => $envLista) {
                foreach ($envLista as $env) {
                    $resEnv = $this->envaseService->registrarEvento($empresaId, $usuarioId, [
                        'tipo_evento'          => 'ENTREGA_TERCERO',
                        'almacen_id'           => (int) $almId,
                        'item_id'              => $env['item_id'],
                        'tercero_id'           => (int) $terceroEfectivoId,
                        'cantidad'             => $env['cantidad'],
                        'documento_referencia' => (string) $venta['codigo_venta'],
                        'motivo'               => sprintf('Entrega por Venta %s (incluye bonificación)', (string) $venta['codigo_venta']),
                    ]);
                    if (!$resEnv['ok']) {
                        throw new DomainException($resEnv['message'] ?? 'No se pudo registrar la entrega de envases retornables.');
                    }
                }
            }

            $estadoPagoFinal = $esBonificacion ? 'NO_APLICA' : 'PENDIENTE';
            $this->repository->marcarConfirmada($ventaId, $empresaId, $kardexDocIdPrincipal, $usuarioId, $fechaDespachoEfectiva, $estadoPagoFinal);

            if ($cobrarAhora) {
                $sucursalVentaId = $almPrincipalId !== null && isset($almMap[$almPrincipalId]['sucursal_id'])
                    ? (int) $almMap[$almPrincipalId]['sucursal_id']
                    : (int) ($venta['sucursal_id'] ?? 1);
                $monedaVenta = strtoupper(trim((string) ($venta['moneda'] ?? 'PEN')));
                if (!in_array($monedaVenta, ['PEN', 'USD'], true)) {
                    $monedaVenta = 'PEN';
                }

                $tesoreriaService = new TesoreriaService($this->pdo, $this->auditLogger);
                $cobroRegistrado = $tesoreriaService->registrarPagoRapidoDesdeDocumento(
                    $empresaId,
                    $sucursalVentaId,
                    $usuarioId,
                    'VENTA',
                    $ventaId,
                    $monedaVenta,
                    (float) $venta['total'],
                    (int) $terceroEfectivoId,
                    (string) $venta['codigo_venta'],
                    $cuentaCobroId,
                    (string) ($cobroInmediato['metodo_pago'] ?? 'EFECTIVO'),
                    $cobroInmediato['numero_operacion'] ?? null,
                    $cobroInmediato['voucher_path'] ?? null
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

        $kardexCodigoTxt = implode(', ', $kardexCodigos);
        $accionAudit = $estadoActual === 'PROFORMA' ? 'CONVERTIR_PROFORMA' : 'CONFIRMAR_VENTA';
        $this->auditLogger->registrar(
            $accionAudit,
            'ventas',
            $ventaId,
            ['estado' => $estadoActual],
            [
                'estado'              => 'CONFIRMADO',
                'codigo_venta'        => $venta['codigo_venta'],
                'fecha_despacho'      => $fechaDespachoEfectiva,
                'almacenes_ids'       => $almacenesIdsUsados,
                'kardex_documento_id' => $kardexDocIdPrincipal,
                'kardex_codigo'       => $kardexCodigoTxt,
                'kardex_documentos'   => $kardexDocsCreados,
                'total_pen'           => (float) $venta['total_pen'],
                'es_bonificacion'     => $esBonificacion,
                'motivo_bonificacion' => $esBonificacion ? $motivoBonif : null,
                'estado_pago'         => $esBonificacion ? 'NO_APLICA' : ($cobroRegistrado !== null ? 'PAGADO' : 'PENDIENTE'),
                'cobro_movimiento'    => $cobroRegistrado['codigo_movimiento'] ?? null,
            ],
            $usuarioId,
            $empresaId
        );

        if ($cobroRegistrado !== null) {
            $this->auditLogger->registrar(
                'COBRAR_VENTA_TESORERIA',
                'tesoreria_movimientos',
                (int) $cobroRegistrado['id'],
                null,
                [
                    'codigo_movimiento' => $cobroRegistrado['codigo_movimiento'],
                    'cuenta_id'         => $cobroRegistrado['cuenta_id'],
                    'metodo_pago'       => $cobroRegistrado['metodo_pago'],
                    'moneda'            => $cobroRegistrado['moneda'],
                    'monto'             => $cobroRegistrado['monto'],
                    'documentos'        => 1,
                    'codigo_venta'      => (string) $venta['codigo_venta'],
                ],
                $usuarioId,
                $empresaId
            );
        }

        $msg = $kardexCodigoTxt !== ''
            ? sprintf(
                'Venta %s confirmada. %s: %s.',
                (string) $venta['codigo_venta'],
                count($kardexCodigos) > 1 ? 'Salidas generadas en Kardex' : 'Salida generada en Kardex',
                $kardexCodigoTxt
            )
            : sprintf('Venta %s (solo servicios) confirmada correctamente.', (string) $venta['codigo_venta']);

        if ($cobroRegistrado !== null) {
            $msg .= sprintf(
                ' Cobro registrado en %s (%s).',
                (string) $cobroRegistrado['cuenta_nombre'],
                (string) $cobroRegistrado['codigo_movimiento']
            );
        }

        return [
            'ok'      => true,
            'message' => $msg,
            'data'    => [
                'id'                => $ventaId,
                'fecha_despacho'    => $fechaDespachoEfectiva,
                'kardex_codigo'     => $kardexCodigoTxt,
                'kardex_documentos' => $kardexDocsCreados,
                'cobro'             => $cobroRegistrado,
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
        $kardexDocIdHeader = $venta['kardex_documento_id'] !== null ? (int) $venta['kardex_documento_id'] : null;
        $terceroEfectivoId = (int) $venta['tercero_id'];
        $contraCodigos = [];

        $this->pdo->beginTransaction();
        try {
            $locked = $this->repository->buscarPorId($ventaId, $empresaId, true);
            if ($locked === null || (string) $locked['estado'] !== 'CONFIRMADO') {
                throw new DomainException('La venta ya fue anulada o modificada por otro usuario.');
            }
            if ((float) ($locked['monto_pagado'] ?? 0) > 0) {
                throw new DomainException('La venta tiene cobros activos registrados en Tesorería.');
            }

            // Anulación multi-almacén: obtener TODOS los documentos de Kardex confirmados asociados a esta venta
            $docsKardex = $this->kardexService->listarDocumentosPorReferencia($empresaId, 'VENTA', $ventaId, 'CONFIRMADO', true);
            $docIdsARevertir = array_map(static fn (array $kd): int => (int) $kd['id'], $docsKardex);
            if ($kardexDocIdHeader !== null && !in_array($kardexDocIdHeader, $docIdsARevertir, true)) {
                $docIdsARevertir[] = $kardexDocIdHeader;
            }

            // Mapear movimientos reales por ítem/almacén antes de anular para revertir envases retornables con exactitud en ventas divididas
            $kardexMovsEnvases = [];
            $kxRepo = new \App\Repositories\Almacen\KardexRepository($this->pdo);
            foreach ($docIdsARevertir as $docIdKx) {
                foreach ($kxRepo->listarLineasDocumento($docIdKx, $empresaId) as $movKx) {
                    $itKx = (int) $movKx['item_id'];
                    $alKx = (int) $movKx['almacen_id'];
                    $kardexMovsEnvases[$itKx][$alKx] = round(($kardexMovsEnvases[$itKx][$alKx] ?? 0.0) + (float) $movKx['cantidad_base'], 4);
                }

                $resAnu = $this->kardexService->anularDocumento(
                    $empresaId,
                    $usuarioId,
                    $docIdKx,
                    sprintf('Anulación de Venta %s: %s', (string) $venta['codigo_venta'], $motivo)
                );
                if (!$resAnu['ok']) {
                    throw new DomainException($resAnu['message'] ?? 'No se pudo revertir la salida en Kardex.');
                }
                $codContra = (string) ($resAnu['data']['contra_codigo'] ?? '');
                if ($codContra !== '') {
                    $contraCodigos[] = $codContra;
                }
            }

            foreach ($detalles as $d) {
                if (!(bool) ($d['es_envase_retornable'] ?? false)) {
                    continue;
                }
                $itemIdEnv = (int) $d['item_id'];
                if (!empty($kardexMovsEnvases[$itemIdEnv])) {
                    foreach ($kardexMovsEnvases[$itemIdEnv] as $almEnvaseId => $cantBaseRev) {
                        if ($almEnvaseId <= 0 || $cantBaseRev <= 0) {
                            continue;
                        }
                        $resEnv = $this->envaseService->registrarEvento($empresaId, $usuarioId, [
                            'tipo_evento'          => 'DEVOLUCION_TERCERO',
                            'almacen_id'           => $almEnvaseId,
                            'item_id'              => $itemIdEnv,
                            'tercero_id'           => $terceroEfectivoId,
                            'cantidad'             => $cantBaseRev,
                            'documento_referencia' => (string) $venta['codigo_venta'],
                            'motivo'               => sprintf('Reversión por anulación de Venta %s: %s', (string) $venta['codigo_venta'], $motivo),
                        ]);
                        if (!$resEnv['ok']) {
                            throw new DomainException($resEnv['message'] ?? 'No se pudo revertir el movimiento de envases retornables.');
                        }
                    }
                    continue;
                }

                $almEnvaseId = $d['almacen_id'] !== null
                    ? (int) $d['almacen_id']
                    : ($venta['almacen_origen_id'] !== null ? (int) $venta['almacen_origen_id'] : 0);
                if ($almEnvaseId <= 0) {
                    continue;
                }
                $cantTotalFisica = round((float) $d['cantidad'] + (float) ($d['cantidad_bonificada'] ?? 0), 4);
                $cantBaseTotal = round($cantTotalFisica * (float) $d['factor_conversion'], 4);
                if ($cantBaseTotal <= 0) {
                    continue;
                }
                $resEnv = $this->envaseService->registrarEvento($empresaId, $usuarioId, [
                    'tipo_evento'          => 'DEVOLUCION_TERCERO',
                    'almacen_id'           => $almEnvaseId,
                    'item_id'              => $itemIdEnv,
                    'tercero_id'           => $terceroEfectivoId,
                    'cantidad'             => $cantBaseTotal,
                    'documento_referencia' => (string) $venta['codigo_venta'],
                    'motivo'               => sprintf('Reversión por anulación de Venta %s: %s', (string) $venta['codigo_venta'], $motivo),
                ]);
                if (!$resEnv['ok']) {
                    throw new DomainException($resEnv['message'] ?? 'No se pudo revertir el movimiento de envases retornables.');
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

        $contraCodigo = implode(', ', $contraCodigos);
        $this->auditLogger->registrar(
            'ANULAR_VENTA',
            'ventas',
            $ventaId,
            ['estado' => 'CONFIRMADO', 'codigo_venta' => $venta['codigo_venta']],
            [
                'estado'           => 'ANULADO',
                'motivo_anulacion' => $motivo,
                'contra_kardex'    => $contraCodigo,
                'contra_codigos'   => $contraCodigos,
            ],
            $usuarioId,
            $empresaId
        );

        $msg = $contraCodigo !== ''
            ? sprintf('Venta %s anulada y revertida en Kardex (%s).', (string) $venta['codigo_venta'], $contraCodigo)
            : sprintf('Venta %s anulada correctamente.', (string) $venta['codigo_venta']);

        return ['ok' => true, 'message' => $msg, 'data' => ['id' => $ventaId, 'contra_kardex' => $contraCodigo]];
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
     * Prevalida stock y diferencias de precio antes de convertir una proforma a venta.
     *
     * @return array{ok: bool, message: string, data: array<string, mixed>}
     */
    public function prevalidarConversionProforma(int $empresaId, int $usuarioId, int $ventaId): array
    {
        $venta = $this->repository->buscarPorId($ventaId, $empresaId);
        if ($venta === null || !in_array((string) $venta['estado'], ['BORRADOR', 'PROFORMA'], true)) {
            return ['ok' => false, 'message' => 'La venta solicitada no existe o ya fue procesada.', 'data' => []];
        }

        $detalles = $this->repository->listarDetalles($ventaId, $empresaId);
        if (empty($detalles)) {
            return ['ok' => false, 'message' => 'El documento no tiene líneas de detalle.', 'data' => []];
        }

        $terceroId = $venta['tercero_id'] !== null ? (int) $venta['tercero_id'] : 0;
        $vencida = $venta['fecha_vencimiento'] !== null && (string) $venta['fecha_vencimiento'] < date('Y-m-d');
        $cambiosPrecio = [];
        $almacenId = $venta['almacen_origen_id'] !== null ? (int) $venta['almacen_origen_id'] : null;
        $sinStock = [];

        foreach ($detalles as $d) {
            $precioCotizado = (float) $d['precio_unitario_ingresado'];
            $tarifaVigente = $terceroId > 0
                ? $this->obtenerTarifaVigente(
                    $empresaId,
                    $terceroId,
                    (int) $d['item_id'],
                    (float) ($d['precio_referencial'] ?? 0),
                    (float) ($d['cantidad'] ?? 1)
                )
                : $this->obtenerTarifaVigente(
                    $empresaId,
                    0,
                    (int) $d['item_id'],
                    (float) ($d['precio_referencial'] ?? 0),
                    (float) ($d['cantidad'] ?? 1)
                );
            if ($tarifaVigente > 0 && abs($tarifaVigente - $precioCotizado) > 0.0001) {
                $cambiosPrecio[] = [
                    'sku'             => (string) $d['sku'],
                    'nombre'          => (string) $d['item_nombre'],
                    'precio_cotizado' => $precioCotizado,
                    'precio_actual'   => $tarifaVigente,
                ];
            }

            if ((bool) $d['controla_stock']) {
                if ($almacenId !== null) {
                    $cantReq = round(((float) $d['cantidad'] + (float) ($d['cantidad_bonificada'] ?? 0)) * (float) $d['factor_conversion'], 4);
                    $disp = $this->consultarStockActual($empresaId, $almacenId, (int) $d['item_id']);
                    if ($disp < $cantReq) {
                        $sinStock[] = sprintf('%s: requerido %.2f, disponible %.2f.', (string) $d['sku'], $cantReq, $disp);
                    }
                }
            }
        }

        $requiereAlmacen = $almacenId === null && array_reduce(
            $detalles,
            static fn (bool $acc, array $d): bool => $acc || (bool) $d['controla_stock'] || (bool) ($d['es_envase_retornable'] ?? false),
            false
        );

        return [
            'ok'      => true,
            'message' => 'Prevalidación completada.',
            'data'    => [
                'id'               => $ventaId,
                'codigo_venta'     => (string) $venta['codigo_venta'],
                'proforma_vencida' => $vencida,
                'fecha_vencimiento'=> $venta['fecha_vencimiento'],
                'cambios_precio'   => $cambiosPrecio,
                'sin_stock'        => $sinStock,
                'requiere_almacen' => $requiereAlmacen,
            ],
        ];
    }

    /**
     * Convierte una proforma (vigente o vencida) a Venta confirmada con salida de Kardex.
     *
     * @return array{ok: bool, message: string, data: array<string, mixed>}
     */
    public function convertirProforma(
        int $empresaId,
        int $usuarioId,
        int $ventaId,
        string $modoPrecio = 'MANTENER',
        ?int $almacenOrigenId = null
    ): array {
        $venta = $this->repository->buscarPorId($ventaId, $empresaId);
        if ($venta === null || (string) $venta['estado'] !== 'PROFORMA') {
            return ['ok' => false, 'message' => 'La proforma solicitada no existe o ya fue procesada.', 'data' => []];
        }

        $detalles = $this->repository->listarDetalles($ventaId, $empresaId);
        if (empty($detalles)) {
            return ['ok' => false, 'message' => 'La proforma no tiene líneas de detalle.', 'data' => []];
        }

        $terceroId = (int) $venta['tercero_id'];
        $hoy = date('Y-m-d');
        $esVencida = $venta['fecha_vencimiento'] !== null && (string) $venta['fecha_vencimiento'] < $hoy;

        if ($modoPrecio === 'ACTUALIZAR' || $esVencida) {
            $lineasAct = [];
            foreach ($detalles as $d) {
                $precio = (float) $d['precio_unitario_ingresado'];
                if ($modoPrecio === 'ACTUALIZAR') {
                    $tarifa = $this->obtenerTarifaVigente(
                        $empresaId,
                        $terceroId,
                        (int) $d['item_id'],
                        (float) ($d['precio_referencial'] ?? 0),
                        (float) ($d['cantidad'] ?? 1)
                    );
                    if ($tarifa > 0) {
                        $precio = $tarifa;
                    }
                }
                $lineasAct[] = [
                    'item_id'             => (int) $d['item_id'],
                    'unidad_id'           => (int) $d['unidad_id'],
                    'item_unidad_id'      => $d['item_unidad_id'] !== null ? (int) $d['item_unidad_id'] : null,
                    'cantidad'            => (float) $d['cantidad'],
                    'cantidad_bonificada' => (float) ($d['cantidad_bonificada'] ?? 0),
                    'precio_unitario'     => $precio,
                    'lote_codigo'         => $d['lote_codigo'] !== '' ? (string) $d['lote_codigo'] : null,
                ];
            }

            $preparado = $this->prepararLineasYTotales(
                $empresaId,
                $lineasAct,
                (string) $venta['modo_igv'],
                $venta['almacen_origen_id'] !== null ? (int) $venta['almacen_origen_id'] : null,
                true
            );
            $tcSnapshot = (float) ($venta['tipo_cambio_snapshot'] ?? 1.0);
            $totalPen = round($preparado['total'] * $tcSnapshot, 2);

            $this->pdo->beginTransaction();
            try {
                $this->repository->actualizarRevalidacionProforma($ventaId, $empresaId, [
                    'fecha_emision'     => $hoy,
                    'fecha_vencimiento' => null,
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
        }

        // Si tenía serie PRO, generar correlativo de Nota de Venta NV-XXXXXX antes de confirmar
        if ((string) ($venta['serie_comprobante'] ?? '') === 'PRO' || (string) ($venta['serie_comprobante'] ?? '') === '') {
            $this->pdo->beginTransaction();
            try {
                $compNv = $this->repository->generarSiguienteComprobante($empresaId, 'NV');
                $this->repository->actualizarComprobante($ventaId, $empresaId, $compNv['serie'], $compNv['numero'], $usuarioId);
                $this->pdo->commit();
            } catch (Throwable $e) {
                if ($this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
                throw $e;
            }
        }

        return $this->confirmar($empresaId, $usuarioId, $ventaId, $almacenOrigenId);
    }

    private function obtenerTarifaVigente(
        int $empresaId,
        int $terceroId,
        int $itemId,
        float $precioCatalogo,
        float $cantidad = 1.0
    ): float {
        if ($terceroId > 0) {
            try {
                $mapaCliente = (new \App\Repositories\Terceros\TerceroPrecioRepository($this->pdo))->obtenerMapaPorItems($empresaId, $terceroId, [$itemId]);
                if (isset($mapaCliente[$itemId]) && $mapaCliente[$itemId] > 0) {
                    return (float) $mapaCliente[$itemId];
                }
            } catch (Throwable) {
                // Silencioso si no existe la tabla
            }
        }

        $lpRepo = new \App\Repositories\Ventas\ListaPrecioRepository($this->pdo);

        if ($terceroId > 0) {
            try {
                $listaInfo = $lpRepo->obtenerPreciosListaDeTercero($empresaId, $terceroId);
                if (!empty($listaInfo['lista_id'])) {
                    $precioTramo = $lpRepo->resolverPrecioPorCantidad($empresaId, (int) $listaInfo['lista_id'], $itemId, $cantidad);
                    if ($precioTramo !== null && $precioTramo > 0) {
                        return $precioTramo;
                    }
                }
            } catch (Throwable) {
                // Silencioso si no existe la tabla
            }
        }

        try {
            $defaultInfo = $lpRepo->obtenerListaDefault($empresaId);
            if (!empty($defaultInfo['lista_id'])) {
                $precioDefault = $lpRepo->resolverPrecioPorCantidad($empresaId, (int) $defaultInfo['lista_id'], $itemId, $cantidad);
                if ($precioDefault !== null && $precioDefault > 0) {
                    return $precioDefault;
                }
            }
        } catch (Throwable) {
            // Silencioso si no existe la tabla
        }

        return $precioCatalogo;
    }

    private function consultarStockActual(int $empresaId, int $almacenId, int $itemId): float
    {
        $stmt = $this->pdo->prepare(
            "SELECT COALESCE(stock_actual, 0)
             FROM stock_almacen
             WHERE empresa_id = :empresa_id AND almacen_id = :almacen_id AND item_id = :item_id
             LIMIT 1"
        );
        $stmt->execute([
            'empresa_id' => $empresaId,
            'almacen_id' => $almacenId,
            'item_id'    => $itemId,
        ]);

        return (float) ($stmt->fetchColumn() ?: 0);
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
        $itemsVistos = [];

        foreach ($lineasInput as $idx => $ln) {
            $nLinea = $idx + 1;
            $itemId = (int) $ln['item_id'];
            if (isset($itemsVistos[$itemId])) {
                throw new DomainException(sprintf('Línea %d: el ítem ya fue agregado en otra línea; ajusta la cantidad en la línea existente.', $nLinea));
            }
            $itemsVistos[$itemId] = true;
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

            $tipoLinea = strtoupper((string) ($ln['tipo_linea'] ?? 'REGULAR'));
            if (!in_array($tipoLinea, ['REGULAR', 'PROMO_BONIFICACION'], true)) {
                $tipoLinea = 'REGULAR';
            }
            $motivoBonifLinea = trim((string) ($ln['motivo_bonificacion'] ?? ''));
            $esLineaPromo = $tipoLinea === 'PROMO_BONIFICACION';

            $cantBonif = $esLineaPromo ? 0.0 : (float) ($ln['cantidad_bonificada'] ?? 0);
            if (($cantBonif > 0 || $esLineaPromo) && !$puedeBonificar) {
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
            $precioIngresado = $esLineaPromo ? 0.0 : (float) $ln['precio_unitario'];

            if ($esLineaPromo) {
                $subtotalLinea = 0.0;
                $igvLinea = 0.0;
                $totalLinea = 0.0;
                $precioBase = 0.0;
            } elseif ($modoIgv === 'INCLUYE_IGV') {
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
                'tipo_linea'                  => $tipoLinea,
                'motivo_bonificacion'         => ($esLineaPromo || $cantBonif > 0) && $motivoBonifLinea !== '' ? $motivoBonifLinea : null,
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

    /**
     * Valida la política configurable de crédito para terceros SIN_DOC.
     * Devuelve mensaje de error o null si cumple.
     */
    private function validarCreditoSinDoc(int $empresaId, int $terceroId, float $nuevoMontoPen, ?int $excluirVentaId = null): ?string
    {
        $appConfig = require dirname(__DIR__, 3) . '/config/app.php';
        $cfg = is_array($appConfig['terceros'] ?? null) ? $appConfig['terceros'] : [];
        $permitirCredito = (bool) ($cfg['sin_doc_permitir_credito'] ?? false);
        $limiteCredito = max(0.0, (float) ($cfg['sin_doc_limite_credito'] ?? 0));

        if (!$permitirCredito) {
            return 'Los clientes sin RUC/DNI no tienen crédito habilitado. Usa condición CONTADO o regulariza su documento fiscal en Directorio → Terceros.';
        }

        if ($limiteCredito > 0) {
            $saldoActual = $this->repository->sumarSaldoPendientePorTercero($empresaId, $terceroId, $excluirVentaId);
            if (($saldoActual + $nuevoMontoPen) > $limiteCredito + 0.001) {
                return sprintf(
                    'El cliente sin documento superaría su tope de crédito permitido (saldo pendiente: S/ %.2f · límite: S/ %.2f). Regulariza su RUC/DNI o cobra documentos pendientes.',
                    $saldoActual,
                    $limiteCredito
                );
            }
        }

        return null;
    }

    private function esc(string $valor): string
    {
        return htmlspecialchars($valor, ENT_QUOTES, 'UTF-8');
    }
}