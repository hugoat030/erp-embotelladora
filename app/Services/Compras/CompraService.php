<?php

declare(strict_types=1);

namespace App\Services\Compras;

use App\Core\Database;
use App\Repositories\Almacen\ItemRepository;
use App\Repositories\Compras\CompraRepository;
use App\Repositories\Configuracion\AlmacenRepository;
use App\Repositories\Configuracion\SucursalRepository;
use App\Repositories\Terceros\TerceroRepository;
use App\Repositories\Tesoreria\CuentaRepository;
use App\Services\Almacen\ItemService;
use App\Services\Almacen\KardexService;
use App\Services\Seguridad\AuditLogger;
use App\Services\Tesoreria\CuentaService;
use App\Services\Tesoreria\TesoreriaService;
use Dompdf\Dompdf;
use Dompdf\Options;
use DomainException;
use PDO;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Throwable;

class CompraService
{
    public const IGV_TASA = 0.18;

    public const TIPO_COMPROBANTE_META = [
        'FACTURA'       => 'Factura',
        'BOLETA'        => 'Boleta de Venta',
        'GUIA_REMISION' => 'Guía de Remisión',
        'NOTA_COMPRA'   => 'Nota / Recibo interno',
    ];

    public const MODO_IGV_META = [
        'INCLUYE_IGV' => 'Precios incluyen IGV (18%)',
        'MAS_IGV'     => 'Precios más IGV (+18%)',
        'EXONERADO'   => 'Exonerado / Inafecto (0%)',
    ];

    private PDO $pdo;
    private CompraRepository $repository;
    private ItemRepository $itemRepo;
    private AlmacenRepository $almacenRepo;
    private SucursalRepository $sucursalRepo;
    private TerceroRepository $terceroRepo;
    private KardexService $kardexService;
    private AuditLogger $auditLogger;

    public function __construct(
        ?CompraRepository $repository = null,
        ?ItemRepository $itemRepo = null,
        ?AlmacenRepository $almacenRepo = null,
        ?SucursalRepository $sucursalRepo = null,
        ?TerceroRepository $terceroRepo = null,
        ?KardexService $kardexService = null,
        ?AuditLogger $auditLogger = null,
        ?PDO $pdo = null
    ) {
        $this->pdo = $pdo ?? Database::getConnection();
        $this->repository = $repository ?? new CompraRepository($this->pdo);
        $this->itemRepo = $itemRepo ?? new ItemRepository($this->pdo);
        $this->almacenRepo = $almacenRepo ?? new AlmacenRepository($this->pdo);
        $this->sucursalRepo = $sucursalRepo ?? new SucursalRepository($this->pdo);
        $this->terceroRepo = $terceroRepo ?? new TerceroRepository($this->pdo);
        $this->kardexService = $kardexService ?? new KardexService(null, null, $this->itemRepo, $this->almacenRepo, $this->terceroRepo, null, $this->pdo);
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
            $tipo = $row['tipo_comprobante'] !== null ? (string) $row['tipo_comprobante'] : '';
            $serieNum = trim(implode('-', array_filter([
                (string) ($row['serie_comprobante'] ?? ''),
                (string) ($row['numero_comprobante'] ?? ''),
            ])));

            $items[] = [
                'id'                  => (int) $row['id'],
                'codigo_compra'       => (string) $row['codigo_compra'],
                'tipo_compra'         => (string) ($row['tipo_compra'] ?? 'MERCADERIA'),
                'concepto_id'         => $row['concepto_id'] !== null ? (int) $row['concepto_id'] : null,
                'concepto_nombre'     => (string) ($row['concepto_nombre'] ?? ''),
                'descripcion_gasto'   => (string) ($row['descripcion_gasto'] ?? ''),
                'tipo_comprobante'    => $tipo,
                'tipo_etiqueta'       => $tipo !== '' ? (self::TIPO_COMPROBANTE_META[$tipo] ?? $tipo) : 'Pendiente comprobante',
                'comprobante_texto'   => $serieNum !== '' ? $serieNum : '—',
                'nro_guia_referencia' => (string) ($row['nro_guia_referencia'] ?? ''),
                'estado_documental'   => (string) ($row['estado_documental'] ?? 'COMPLETO'),
                'adjuntos_count'      => (int) ($row['adjuntos_count'] ?? 0),
                'fecha_emision'       => (string) $row['fecha_emision'],
                'fecha_recepcion'     => !empty($row['fecha_recepcion']) ? (string) $row['fecha_recepcion'] : null,
                'fecha_vencimiento'   => $row['fecha_vencimiento'] !== null ? (string) $row['fecha_vencimiento'] : null,
                'condicion_pago'      => (string) $row['condicion_pago'],
                'estado_pago'         => (string) ($row['estado_pago'] ?? 'PENDIENTE'),
                'es_bonificacion'     => !empty($row['es_bonificacion']),
                'motivo_bonificacion' => (string) ($row['motivo_bonificacion'] ?? ''),
                'monto_pagado'        => (float) ($row['monto_pagado'] ?? 0),
                'moneda'              => (string) ($row['moneda'] ?? 'PEN'),
                'tipo_cambio_snapshot' => (float) ($row['tipo_cambio_snapshot'] ?? 1.0),
                'modo_igv'            => (string) $row['modo_igv'],
                'proveedor_nombre'    => (string) $row['proveedor_nombre'],
                'proveedor_documento' => trim((string) ($row['proveedor_tipo_doc'] ?? '') . ' ' . (string) ($row['proveedor_documento'] ?? '')),
                'almacen_codigo'      => (string) ($row['almacen_codigo'] ?? ''),
                'almacen_nombre'      => (string) ($row['almacen_nombre'] ?? ''),
                'almacenes_count'     => (int) ($row['almacenes_count'] ?? (!empty($row['almacen_codigo']) ? 1 : 0)),
                'kardex_codigo'       => (string) ($row['kardex_codigo'] ?? ''),
                'kardex_codigos'      => (string) ($row['kardex_codigos'] ?? $row['kardex_codigo'] ?? ''),
                'kardex_count'        => (int) ($row['kardex_count'] ?? (!empty($row['kardex_codigo']) ? 1 : 0)),
                'total_items'         => (int) ($row['total_items'] ?? 0),
                'subtotal_neto'       => (float) $row['subtotal_neto'],
                'igv_monto'           => (float) $row['igv_monto'],
                'total'               => (float) $row['total'],
                'total_pen'           => (float) ($row['total_pen'] ?? $row['total']),
                'estado'              => (string) $row['estado'],
                'origen'              => (string) $row['origen'],
                'actor_nombre'        => trim((string) ($row['actor_nombre'] ?? $row['actor_usuario'] ?? '')),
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
    public function obtenerDetalle(int $compraId, int $empresaId, int $usuarioId): array
    {
        $row = $this->repository->buscarPorId($compraId, $empresaId);
        if ($row === null) {
            return ['ok' => false, 'message' => 'La compra solicitada no existe.', 'data' => []];
        }

        if ($row['almacen_destino_id'] !== null) {
            $permitidos = $this->obtenerAlmacenesPermitidos($usuarioId, $empresaId);
            $ids = array_map(static fn (array $a): int => (int) $a['id'], $permitidos);
            if (!in_array((int) $row['almacen_destino_id'], $ids, true)) {
                return ['ok' => false, 'message' => 'No tienes acceso al almacén destino de esta compra.', 'data' => []];
            }
        }

        $detalles = $this->repository->listarDetalles($compraId, $empresaId);
        $docsKardex = $this->kardexService->listarDocumentosPorReferencia($empresaId, 'COMPRA', $compraId, null, false);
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
                : ($row['almacen_destino_id'] !== null ? (int) $row['almacen_destino_id'] : 0);
            if ($aid > 0) {
                $almacenIdsSet[$aid] = true;
            }
        }
        $almacenesCount = count($almacenIdsSet) > 0
            ? count($almacenIdsSet)
            : ($row['almacen_destino_id'] !== null ? 1 : 0);

        $headerAlmId = $row['almacen_destino_id'] !== null ? (int) $row['almacen_destino_id'] : null;
        $headerAlmCod = (string) ($row['almacen_codigo'] ?? '');
        $headerAlmNom = (string) ($row['almacen_nombre'] ?? '');

        $terceroCompraId = (int) $row['tercero_id'];
        $modoIgvDoc = (string) $row['modo_igv'];
        $igvPctDoc = (float) ($row['igv_porcentaje'] ?? 18.0);
        $tasaIgvDoc = $modoIgvDoc === 'EXONERADO' ? 0.0 : ($igvPctDoc > 0 ? $igvPctDoc / 100.0 : self::IGV_TASA);

        $detItemIds = array_map(static fn (array $d): int => (int) $d['item_id'], $detalles);
        $convBatch = $this->itemRepo->listarConversionesBatch($detItemIds, $empresaId, $terceroCompraId);

        return [
            'ok'      => true,
            'message' => 'Detalle de compra obtenido.',
            'data'    => [
                'compra' => [
                    'id'                   => (int) $row['id'],
                    'empresa_id'           => (int) $row['empresa_id'],
                    'codigo_compra'        => (string) $row['codigo_compra'],
                    'tipo_compra'          => (string) ($row['tipo_compra'] ?? 'MERCADERIA'),
                    'concepto_id'          => $row['concepto_id'] !== null ? (int) $row['concepto_id'] : null,
                    'concepto_nombre'      => (string) ($row['concepto_nombre'] ?? ''),
                    'descripcion_gasto'    => (string) ($row['descripcion_gasto'] ?? ''),
                    'tercero_id'           => $terceroCompraId,
                    'proveedor_nombre'     => (string) $row['proveedor_nombre'],
                    'proveedor_documento'  => trim((string) ($row['proveedor_tipo_doc'] ?? '') . ' ' . (string) ($row['proveedor_documento'] ?? '')),
                    'proveedor_direccion'  => (string) ($row['proveedor_direccion'] ?? ''),
                    'almacen_destino_id'   => $headerAlmId,
                    'almacen_codigo'       => $headerAlmCod,
                    'almacen_nombre'       => $headerAlmNom,
                    'almacenes_count'      => $almacenesCount,
                    'sucursal_nombre'      => (string) ($row['sucursal_nombre'] ?? ''),
                    'tipo_comprobante'     => (string) ($row['tipo_comprobante'] ?? ''),
                    'tipo_etiqueta'        => ($row['tipo_comprobante'] ?? null) !== null ? (self::TIPO_COMPROBANTE_META[(string) $row['tipo_comprobante']] ?? (string) $row['tipo_comprobante']) : 'Pendiente comprobante',
                    'serie_comprobante'    => (string) ($row['serie_comprobante'] ?? ''),
                    'numero_comprobante'   => (string) ($row['numero_comprobante'] ?? ''),
                    'nro_guia_referencia'  => (string) ($row['nro_guia_referencia'] ?? ''),
                    'estado_documental'    => (string) ($row['estado_documental'] ?? 'COMPLETO'),
                    'fecha_emision'        => (string) $row['fecha_emision'],
                    'fecha_recepcion'      => !empty($row['fecha_recepcion']) ? (string) $row['fecha_recepcion'] : null,
                    'fecha_vencimiento'    => $row['fecha_vencimiento'] !== null ? (string) $row['fecha_vencimiento'] : '',
                    'condicion_pago'       => (string) $row['condicion_pago'],
                    'estado_pago'          => (string) ($row['estado_pago'] ?? 'PENDIENTE'),
                    'es_bonificacion'      => !empty($row['es_bonificacion']),
                    'motivo_bonificacion'  => (string) ($row['motivo_bonificacion'] ?? ''),
                    'monto_pagado'         => (float) ($row['monto_pagado'] ?? 0),
                    'moneda'               => (string) ($row['moneda'] ?? 'PEN'),
                    'tipo_cambio_snapshot' => (float) ($row['tipo_cambio_snapshot'] ?? 1.0),
                    'modo_igv'             => $modoIgvDoc,
                    'modo_igv_etiqueta'    => self::MODO_IGV_META[$modoIgvDoc] ?? $modoIgvDoc,
                    'subtotal_neto'        => (float) $row['subtotal_neto'],
                    'igv_monto'            => (float) $row['igv_monto'],
                    'total'                => (float) $row['total'],
                    'total_pen'            => (float) ($row['total_pen'] ?? $row['total']),
                    'kardex_documento_id'  => $row['kardex_documento_id'] !== null ? (int) $row['kardex_documento_id'] : null,
                    'kardex_codigo'        => (string) ($row['kardex_codigo'] ?? ''),
                    'kardex_codigos'       => $kardexCodigosTxt,
                    'observaciones'        => (string) ($row['observaciones'] ?? ''),
                    'origen'               => (string) $row['origen'],
                    'estado'               => (string) $row['estado'],
                    'actor_nombre'         => trim((string) ($row['actor_nombre'] ?? $row['actor_usuario'] ?? '')),
                    'confirmado_usuario'   => (string) ($row['confirmado_usuario'] ?? ''),
                    'confirmado_at'        => $row['confirmado_at'] !== null ? (string) $row['confirmado_at'] : null,
                    'anulado_usuario'      => (string) ($row['anulado_usuario'] ?? ''),
                    'anulado_at'           => $row['anulado_at'] !== null ? (string) $row['anulado_at'] : null,
                    'motivo_anulacion'     => (string) ($row['motivo_anulacion'] ?? ''),
                ],
                'detalles' => array_map(static function (array $d) use ($headerAlmId, $headerAlmCod, $headerAlmNom, $convBatch, $modoIgvDoc, $tasaIgvDoc): array {
                    $itemId = (int) $d['item_id'];
                    $unidadBaseId = (int) ($d['unidad_base_id'] ?? $d['unidad_id']);
                    $unidadesLinea = [
                        [
                            'item_unidad_id'    => null,
                            'unidad_id'         => $unidadBaseId,
                            'codigo'            => (string) ($d['unidad_base_codigo'] ?? $d['unidad_codigo'] ?? ''),
                            'nombre'            => (string) ($d['unidad_base_nombre'] ?? $d['unidad_nombre'] ?? ''),
                            'etiqueta'          => '',
                            'abreviatura'       => (string) $d['unidad_base_abrev'],
                            'factor_conversion' => 1.0,
                            'es_base'           => true,
                        ],
                    ];

                    $itemUnidadActual = $d['item_unidad_id'] !== null ? (int) $d['item_unidad_id'] : null;
                    $encontroActual = $itemUnidadActual === null;
                    foreach ($convBatch[$itemId] ?? [] as $cv) {
                        $cvId = (int) $cv['id'];
                        if ($itemUnidadActual !== null && $cvId === $itemUnidadActual) {
                            $encontroActual = true;
                        }
                        $unidadesLinea[] = [
                            'item_unidad_id'    => $cvId,
                            'unidad_id'         => (int) $cv['unidad_id'],
                            'codigo'            => (string) $cv['unidad_codigo'],
                            'nombre'            => (string) $cv['unidad_nombre'],
                            'etiqueta'          => (string) ($cv['etiqueta'] ?? ''),
                            'abreviatura'       => (string) $cv['unidad_abrev'],
                            'factor_conversion' => (float) $cv['factor_conversion'],
                            'es_base'           => false,
                        ];
                    }
                    if (!$encontroActual && $itemUnidadActual !== null) {
                        $unidadesLinea[] = [
                            'item_unidad_id'    => $itemUnidadActual,
                            'unidad_id'         => (int) $d['unidad_id'],
                            'codigo'            => (string) ($d['unidad_codigo'] ?? ''),
                            'nombre'            => (string) $d['unidad_nombre'],
                            'etiqueta'          => (string) ($d['presentacion_etiqueta'] ?? ''),
                            'abreviatura'       => (string) $d['unidad_abrev'],
                            'factor_conversion' => (float) $d['factor_conversion'],
                            'es_base'           => false,
                        ];
                    }

                    $cant = (float) $d['cantidad'];
                    $cantBase = (float) $d['cantidad_base'];
                    $factor = max(0.0001, (float) $d['factor_conversion']);
                    $totalLn = (float) $d['total_linea'];
                    $precioPresentacion = ItemService::normalizarPrecioPresentacion(
                        (float) $d['precio_unitario_ingresado'],
                        $cant,
                        $cantBase,
                        $factor,
                        $totalLn,
                        $modoIgvDoc,
                        $tasaIgvDoc
                    );

                    return [
                        'id'                        => (int) $d['id'],
                        'almacen_id'                => $d['almacen_id'] !== null ? (int) $d['almacen_id'] : $headerAlmId,
                        'almacen_codigo'            => $d['almacen_id'] !== null ? (string) ($d['almacen_codigo'] ?? '') : $headerAlmCod,
                        'almacen_nombre'            => $d['almacen_id'] !== null ? (string) ($d['almacen_nombre'] ?? '') : $headerAlmNom,
                        'item_id'                   => $itemId,
                        'sku'                       => (string) $d['sku'],
                        'item_nombre'               => (string) $d['item_nombre'],
                        'controla_lote'             => (bool) $d['controla_lote'],
                        'controla_stock'            => (bool) $d['controla_stock'],
                        'unidad_base_id'            => $unidadBaseId,
                        'unidad_id'                 => (int) $d['unidad_id'],
                        'item_unidad_id'            => $itemUnidadActual,
                        'unidad_nombre'             => (string) $d['unidad_nombre'],
                        'unidad_abrev'              => (string) $d['unidad_abrev'],
                        'unidad_base_abrev'         => (string) $d['unidad_base_abrev'],
                        'presentacion_etiqueta'     => (string) ($d['presentacion_etiqueta'] ?? ''),
                        'factor_conversion'         => $factor,
                        'cantidad'                  => $cant,
                        'cantidad_base'             => $cantBase,
                        'precio_unitario_ingresado' => $precioPresentacion,
                        'costo_unitario_base'       => (float) $d['costo_unitario_base'],
                        'subtotal_neto'             => (float) $d['subtotal_neto'],
                        'igv_monto'                 => (float) $d['igv_monto'],
                        'total_linea'               => $totalLn,
                        'lote_codigo'               => (string) ($d['lote_codigo'] ?? ''),
                        'fecha_vencimiento'         => (string) ($d['fecha_vencimiento'] ?? ''),
                        'unidades'                  => $unidadesLinea,
                    ];
                }, $detalles),
            ],
        ];
    }

    /**
     * Devuelve el mapa de la última compra confirmada por ítem para un proveedor,
     * normalizando el precio por presentación y el costo base neto sin IGV de alta precisión.
     *
     * @return array<int, array<string, mixed>>
     */
    public function obtenerUltimosPreciosProveedor(int $empresaId, int $terceroId): array
    {
        if ($terceroId <= 0) {
            return [];
        }

        $filas = $this->repository->listarUltimasComprasPorProveedor($empresaId, $terceroId);
        $resultado = [];

        foreach ($filas as $r) {
            $factor = max(0.0001, (float) $r['factor_conversion']);
            $cant = (float) $r['cantidad'];
            $cantBase = (float) $r['cantidad_base'];
            $modoIgv = (string) $r['modo_igv'];
            $igvPct = (float) ($r['igv_porcentaje'] ?? 18.0);
            $tasaIgv = $modoIgv === 'EXONERADO' ? 0.0 : ($igvPct > 0 ? $igvPct / 100.0 : self::IGV_TASA);

            $precioPres = ItemService::normalizarPrecioPresentacion(
                (float) $r['precio_unitario_ingresado'],
                $cant,
                $cantBase,
                $factor,
                (float) $r['total_linea'],
                $modoIgv,
                $tasaIgv
            );

            $precioPresSinIgv = $modoIgv === 'INCLUYE_IGV'
                ? ($precioPres / (1.0 + $tasaIgv))
                : $precioPres;
            $costoBaseExacto = $precioPresSinIgv / $factor;

            $resultado[] = [
                'item_id'               => (int) $r['item_id'],
                'unidad_id'             => (int) $r['unidad_id'],
                'item_unidad_id'        => $r['item_unidad_id'] !== null ? (int) $r['item_unidad_id'] : null,
                'factor_conversion'     => $factor,
                'moneda'                => strtoupper(trim((string) ($r['moneda'] ?? 'PEN'))),
                'modo_igv'              => $modoIgv,
                'igv_porcentaje'        => $igvPct > 0 ? $igvPct : 18.0,
                'precio_presentacion'   => $precioPres,
                'costo_base_sin_igv'    => round($costoBaseExacto, 8),
                'fecha_emision'         => (string) $r['fecha_emision'],
                'codigo_compra'         => (string) $r['codigo_compra'],
            ];
        }

        return $resultado;
    }

    /**
     * Crea o actualiza un borrador de compra (`estado = BORRADOR`), sin mover Kardex todavía.
     *
     * @param array<string, mixed> $data
     * @return array{ok: bool, message: string, errors: array<string, string>, data: array<string, mixed>}
     */
    public function guardarBorrador(int $empresaId, int $usuarioId, array $data, bool $esEdicion): array
    {
        $tercero = $this->terceroRepo->buscarPorId((int) $data['tercero_id'], $empresaId);
        if ($tercero === null || ($tercero['estado'] ?? '') !== 'ACTIVO') {
            return [
                'ok'      => false,
                'message' => 'El proveedor seleccionado no existe o está inactivo.',
                'errors'  => ['tercero_id' => 'Proveedor inválido.'],
                'data'    => [],
            ];
        }
        $esProveedor = false;
        foreach ($tercero['roles_detalle'] ?? [] as $rol) {
            if (($rol['rol'] ?? '') === 'PROVEEDOR' && ($rol['estado'] ?? '') === 'ACTIVO') {
                $esProveedor = true;
                break;
            }
        }
        if (!$esProveedor) {
            return [
                'ok'      => false,
                'message' => 'El tercero seleccionado no tiene el rol activo de Proveedor.',
                'errors'  => ['tercero_id' => 'Debe tener rol Proveedor activo.'],
                'data'    => [],
            ];
        }

        $almDestinoId = $data['almacen_destino_id'] !== null ? (int) $data['almacen_destino_id'] : null;
        $sucursalId = 0;
        if ($almDestinoId !== null) {
            $permitidos = $this->obtenerAlmacenesPermitidos($usuarioId, $empresaId);
            $almMap = [];
            foreach ($permitidos as $a) {
                $almMap[(int) $a['id']] = $a;
            }
            if (!isset($almMap[$almDestinoId])) {
                return [
                    'ok'      => false,
                    'message' => 'No tienes autorización operativa sobre el almacén destino seleccionado.',
                    'errors'  => ['almacen_destino_id' => 'Almacén destino no autorizado.'],
                    'data'    => [],
                ];
            }
            $sucursalId = (int) $almMap[$almDestinoId]['sucursal_id'];
        } else {
            $sucursalId = $this->resolverSucursalPrincipal($empresaId);
        }

        $tipoCompra = strtoupper(trim((string) ($data['tipo_compra'] ?? 'MERCADERIA')));
        $esGastoServicio = $tipoCompra === 'GASTO_SERVICIO';

        if ($esGastoServicio) {
            $conceptoId = (int) ($data['concepto_id'] ?? 0);
            $conceptoRepo = new \App\Repositories\Tesoreria\ConceptoRepository($this->pdo);
            $concepto = $conceptoRepo->buscarPorId($conceptoId, $empresaId, true);
            if ($concepto === null) {
                return [
                    'ok'      => false,
                    'message' => 'El concepto de gasto seleccionado no existe o está inactivo.',
                    'errors'  => ['concepto_id' => 'Concepto inválido.'],
                    'data'    => [],
                ];
            }
            if (!in_array((string) $concepto['tipo_flujo'], ['EGRESO', 'AMBOS'], true)) {
                return [
                    'ok'      => false,
                    'message' => 'El concepto seleccionado no corresponde a un egreso o gasto.',
                    'errors'  => ['concepto_id' => 'Debe ser un concepto de EGRESO.'],
                    'data'    => [],
                ];
            }

            $almDestinoId = null;
            $sucursalId = $this->resolverSucursalPrincipal($empresaId);
            $montoInput = round((float) ($data['monto_gasto'] ?? 0), 2);
            $modoIgv = (string) $data['modo_igv'];
            if ($modoIgv === 'INCLUYE_IGV') {
                $totalG = $montoInput;
                $subtotalG = round($totalG / (1 + self::IGV_TASA), 2);
                $igvG = round($totalG - $subtotalG, 2);
            } elseif ($modoIgv === 'MAS_IGV') {
                $subtotalG = $montoInput;
                $igvG = round($subtotalG * self::IGV_TASA, 2);
                $totalG = round($subtotalG + $igvG, 2);
            } else {
                $subtotalG = $montoInput;
                $igvG = 0.0;
                $totalG = $subtotalG;
            }
            $preparado = [
                'subtotal_neto' => $subtotalG,
                'igv_monto'     => $igvG,
                'total'         => $totalG,
                'lineas'        => [],
            ];
        } else {
            try {
                $preparado = $this->prepararLineasYTotales(
                    $empresaId,
                    $data['lineas'],
                    (string) $data['modo_igv'],
                    $almDestinoId
                );
            } catch (DomainException $e) {
                return [
                    'ok'      => false,
                    'message' => $e->getMessage(),
                    'errors'  => ['lineas' => $e->getMessage()],
                    'data'    => [],
                ];
            }
        }

        $moneda = strtoupper(trim((string) ($data['moneda'] ?? 'PEN')));
        if (!in_array($moneda, ['PEN', 'USD'], true)) {
            $moneda = 'PEN';
        }
        $tcSnapshot = $moneda === 'USD'
            ? max(0.0001, (float) ($data['tipo_cambio_snapshot'] ?? 1.0))
            : 1.0;

        $igvPct = (string) $data['modo_igv'] === 'EXONERADO' ? '0.00' : '18.00';
        $totalPen = round($preparado['total'] * $tcSnapshot, 2);
        $hasCompFields = !empty($data['has_comprobante_fields']);
        $estadoDoc = $this->resolverEstadoDocumental(
            $data['tipo_comprobante'] ?? null,
            $data['serie_comprobante'] ?? null,
            $data['numero_comprobante'] ?? null
        );
        $esBonificacion = !empty($data['es_bonificacion']);
        $estadoPago = $esBonificacion ? 'NO_APLICA' : 'PENDIENTE';
        $montoPagado = '0.00';

        $this->pdo->beginTransaction();
        try {
            if ($esEdicion) {
                $id = (int) $data['id'];
                $actual = $this->repository->buscarPorId($id, $empresaId, true);
                if ($actual === null) {
                    throw new DomainException('La compra solicitada no existe.');
                }
                if ((string) $actual['estado'] !== 'BORRADOR') {
                    throw new DomainException('Solo se pueden editar compras en estado BORRADOR.');
                }

                // Preservar comprobante completado previamente si el modal de borrador no envió esos campos
                $tipoCompSave = $hasCompFields ? ($data['tipo_comprobante'] ?? null) : ($actual['tipo_comprobante'] ?? null);
                $serieSave = $hasCompFields ? ($data['serie_comprobante'] ?? null) : ($actual['serie_comprobante'] ?? null);
                $numSave = $hasCompFields ? ($data['numero_comprobante'] ?? null) : ($actual['numero_comprobante'] ?? null);
                $estadoDocSave = $this->resolverEstadoDocumental($tipoCompSave, $serieSave, $numSave);

                $this->repository->actualizarBorrador($id, $empresaId, array_merge($data, [
                    'sucursal_id'          => $sucursalId,
                    'tipo_comprobante'     => $tipoCompSave,
                    'serie_comprobante'    => $serieSave,
                    'numero_comprobante'   => $numSave,
                    'estado_documental'    => $estadoDocSave,
                    'moneda'               => $moneda,
                    'tipo_cambio_snapshot' => number_format($tcSnapshot, 4, '.', ''),
                    'igv_porcentaje'       => $igvPct,
                    'subtotal_neto'        => number_format($preparado['subtotal_neto'], 2, '.', ''),
                    'igv_monto'            => number_format($preparado['igv_monto'], 2, '.', ''),
                    'total'                => number_format($preparado['total'], 2, '.', ''),
                    'total_pen'            => number_format($totalPen, 2, '.', ''),
                    'updated_by'           => $usuarioId,
                ]));
                $this->repository->reemplazarDetalles($id, $empresaId, $preparado['lineas']);
                $codigoCompra = (string) $actual['codigo_compra'];
            } else {
                $anio = substr((string) $data['fecha_emision'], 0, 4);
                $codigoCompra = $this->repository->generarSiguienteCodigo($empresaId, $anio);
                $id = $this->repository->crear(array_merge($data, [
                    'empresa_id'           => $empresaId,
                    'sucursal_id'          => $sucursalId,
                    'codigo_compra'        => $codigoCompra,
                    'estado_documental'    => $estadoDoc,
                    'estado_pago'          => $estadoPago,
                    'monto_pagado'         => $montoPagado,
                    'moneda'               => $moneda,
                    'tipo_cambio_snapshot' => number_format($tcSnapshot, 4, '.', ''),
                    'igv_porcentaje'       => $igvPct,
                    'subtotal_neto'        => number_format($preparado['subtotal_neto'], 2, '.', ''),
                    'igv_monto'            => number_format($preparado['igv_monto'], 2, '.', ''),
                    'total'                => number_format($preparado['total'], 2, '.', ''),
                    'total_pen'            => number_format($totalPen, 2, '.', ''),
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
            $esEdicion ? 'EDITAR_COMPRA' : 'CREAR_COMPRA',
            'compras',
            $id,
            null,
            [
                'codigo_compra' => $codigoCompra,
                'tercero_id'    => (int) $data['tercero_id'],
                'total'         => round($preparado['total'], 2),
                'estado'        => 'BORRADOR',
            ],
            $usuarioId,
            $empresaId
        );

        return [
            'ok'      => true,
            'message' => sprintf('Borrador de compra %s guardado correctamente.', $codigoCompra),
            'errors'  => [],
            'data'    => ['id' => $id, 'codigo_compra' => $codigoCompra],
        ];
    }

    /**
     * Devuelve el contexto para abrir el modal de Confirmar Compra (almacenes activos autorizados,
     * líneas con lote/vencimiento y cuentas de tesorería para pago inmediato opcional).
     * Regla 6.3.5: en ingresos se muestran todos los almacenes activos autorizados sin filtrar por stock.
     *
     * @return array{ok: bool, message: string, data: array<string, mixed>}
     */
    public function obtenerContextoConfirmacion(int $empresaId, int $usuarioId, int $compraId): array
    {
        $compra = $this->repository->buscarPorId($compraId, $empresaId);
        if ($compra === null) {
            return ['ok' => false, 'message' => 'La compra solicitada no existe.', 'data' => []];
        }
        if ((string) $compra['estado'] !== 'BORRADOR') {
            return ['ok' => false, 'message' => 'Solo se pueden confirmar compras en estado BORRADOR.', 'data' => []];
        }

        $esBonificacion = !empty($compra['es_bonificacion']);
        $motivoBonif = trim((string) ($compra['motivo_bonificacion'] ?? ''));
        if ($esBonificacion) {
            if (mb_strlen($motivoBonif) < 5) {
                return [
                    'ok'      => false,
                    'message' => 'Edita el borrador e indica el motivo de la bonificación o donación (mínimo 5 caracteres) antes de confirmar.',
                    'data'    => [],
                ];
            }
        } elseif ((float) $compra['total'] <= 0) {
            return [
                'ok'      => false,
                'message' => 'No se puede confirmar una compra con total S/ 0.00. Ingresa precios mayores a 0 o marca "Es bonificación / donación" con su motivo.',
                'data'    => [],
            ];
        }

        $esGastoServicio = (string) ($compra['tipo_compra'] ?? 'MERCADERIA') === 'GASTO_SERVICIO';
        $detalles = $esGastoServicio ? [] : $this->repository->listarDetalles($compraId, $empresaId);
        if (!$esGastoServicio && empty($detalles)) {
            return ['ok' => false, 'message' => 'La compra no tiene líneas de detalle para confirmar.', 'data' => []];
        }

        $permitidos = $this->obtenerAlmacenesPermitidos($usuarioId, $empresaId);
        $fechaEmision = (string) $compra['fecha_emision'];
        $hoy = date('Y-m-d');
        $fechaRecepcionSugerida = $hoy >= $fechaEmision ? $hoy : $fechaEmision;

        $monedaCompra = strtoupper(trim((string) ($compra['moneda'] ?? 'PEN')));
        if (!in_array($monedaCompra, ['PEN', 'USD'], true)) {
            $monedaCompra = 'PEN';
        }
        $cuentasActivas = (new CuentaRepository($this->pdo))->listarActivas($empresaId, $monedaCompra);

        $lineas = array_map(static fn (array $d): array => [
            'detalle_id'          => (int) $d['id'],
            'item_id'             => (int) $d['item_id'],
            'sku'                 => (string) $d['sku'],
            'item_nombre'         => (string) $d['item_nombre'],
            'unidad_abrev'        => (string) $d['unidad_abrev'],
            'unidad_base_abrev'   => (string) $d['unidad_base_abrev'],
            'factor_conversion'   => max(0.0001, (float) $d['factor_conversion']),
            'cantidad'            => (float) $d['cantidad'],
            'cantidad_base'       => (float) $d['cantidad_base'],
            'costo_unitario_base' => (float) $d['costo_unitario_base'],
            'controla_stock'      => (bool) $d['controla_stock'],
            'controla_lote'       => (bool) $d['controla_lote'],
            'lote_codigo'         => (string) ($d['lote_codigo'] ?? ''),
            'fecha_vencimiento'   => (string) ($d['fecha_vencimiento'] ?? ''),
            'almacen_sugerido_id' => $d['almacen_id'] !== null
                ? (int) $d['almacen_id']
                : ($compra['almacen_destino_id'] !== null ? (int) $compra['almacen_destino_id'] : (count($permitidos) === 1 ? (int) $permitidos[0]['id'] : null)),
        ], $detalles);

        return [
            'ok'      => true,
            'message' => 'Contexto de confirmación obtenido.',
            'data'    => [
                'compra' => [
                    'id'                       => (int) $compra['id'],
                    'codigo_compra'            => (string) $compra['codigo_compra'],
                    'tipo_compra'              => (string) ($compra['tipo_compra'] ?? 'MERCADERIA'),
                    'concepto_nombre'          => (string) ($compra['concepto_nombre'] ?? ''),
                    'descripcion_gasto'        => (string) ($compra['descripcion_gasto'] ?? ''),
                    'estado'                   => (string) $compra['estado'],
                    'condicion_pago'           => strtoupper((string) ($compra['condicion_pago'] ?? 'CONTADO')),
                    'es_bonificacion'          => !empty($compra['es_bonificacion']),
                    'motivo_bonificacion'      => (string) ($compra['motivo_bonificacion'] ?? ''),
                    'fecha_emision'            => $fechaEmision,
                    'fecha_recepcion_sugerida' => $fechaRecepcionSugerida,
                    'almacen_destino_id'       => $compra['almacen_destino_id'] !== null ? (int) $compra['almacen_destino_id'] : null,
                    'proveedor_nombre'         => (string) ($compra['proveedor_nombre'] ?? ''),
                    'moneda'                   => $monedaCompra,
                    'total'                    => (float) $compra['total'],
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
                    'moneda'                  => (string) ($c['moneda'] ?? $monedaCompra),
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
     * Confirma una compra en BORRADOR y genera automáticamente la ENTRADA en Kardex
     * (uno por almacén destino) dentro de una única transacción ACID con bloqueo pesimista.
     *
     * @param array<int, int|array<string, mixed>> $lineasAlmacen
     * @param array{registrar_pago?: bool, cuenta_id?: ?int, metodo_pago?: string, numero_operacion?: ?string} $pagoInmediato
     * @return array{ok: bool, message: string, data: array<string, mixed>}
     */
    public function confirmar(
        int $empresaId,
        int $usuarioId,
        int $compraId,
        ?int $almacenDestinoId = null,
        ?string $fechaRecepcion = null,
        array $lineasAlmacen = [],
        array $pagoInmediato = []
    ): array {
        $compra = $this->repository->buscarPorId($compraId, $empresaId);
        if ($compra === null) {
            return ['ok' => false, 'message' => 'La compra solicitada no existe.', 'data' => []];
        }
        if ((string) $compra['estado'] !== 'BORRADOR') {
            return ['ok' => false, 'message' => 'Solo se pueden confirmar compras en estado BORRADOR.', 'data' => []];
        }

        $esBonificacion = !empty($compra['es_bonificacion']);
        $motivoBonif = trim((string) ($compra['motivo_bonificacion'] ?? ''));
        if ($esBonificacion) {
            if (mb_strlen($motivoBonif) < 5) {
                return [
                    'ok'      => false,
                    'message' => 'Edita el borrador e indica el motivo de la bonificación o donación (mínimo 5 caracteres) antes de confirmar.',
                    'data'    => [],
                ];
            }
        } elseif ((float) $compra['total'] <= 0) {
            return [
                'ok'      => false,
                'message' => 'No se puede confirmar una compra con total S/ 0.00. Ingresa precios mayores a 0 o marca "Es bonificación / donación" con su motivo.',
                'data'    => [],
            ];
        }

        $fechaEmision = (string) $compra['fecha_emision'];
        $fechaRecEfectiva = $fechaRecepcion !== null && trim($fechaRecepcion) !== ''
            ? trim($fechaRecepcion)
            : max(date('Y-m-d'), $fechaEmision);

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaRecEfectiva)) {
            return ['ok' => false, 'message' => 'La fecha de recepción no tiene un formato válido (YYYY-MM-DD).', 'data' => []];
        }
        if ($fechaRecEfectiva < $fechaEmision) {
            return [
                'ok'      => false,
                'message' => sprintf(
                    'La fecha de recepción (%s) no puede ser anterior a la fecha de emisión (%s).',
                    date('d/m/Y', strtotime($fechaRecEfectiva)),
                    date('d/m/Y', strtotime($fechaEmision))
                ),
                'data'    => [],
            ];
        }

        $esGastoServicio = (string) ($compra['tipo_compra'] ?? 'MERCADERIA') === 'GASTO_SERVICIO';
        $detalles = $esGastoServicio ? [] : $this->repository->listarDetalles($compraId, $empresaId);
        if (!$esGastoServicio && empty($detalles)) {
            return ['ok' => false, 'message' => 'La compra no tiene líneas de detalle para confirmar.', 'data' => []];
        }

        $permitidos = $this->obtenerAlmacenesPermitidos($usuarioId, $empresaId);
        $almMap = [];
        foreach ($permitidos as $a) {
            $almMap[(int) $a['id']] = $a;
        }

        if ($almacenDestinoId !== null && $almacenDestinoId > 0 && !isset($almMap[$almacenDestinoId])) {
            return [
                'ok'      => false,
                'message' => 'No tienes autorización operativa sobre el almacén destino seleccionado.',
                'data'    => [],
            ];
        }

        $almHeaderFallback = ($almacenDestinoId !== null && $almacenDestinoId > 0)
            ? $almacenDestinoId
            : ($compra['almacen_destino_id'] !== null ? (int) $compra['almacen_destino_id'] : null);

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
        $almacenPorDetalle = [];
        $almacenesUsados = [];

        foreach ($detalles as $d) {
            $detalleId = (int) $d['id'];
            $cantTotal = round((float) $d['cantidad'], 4);
            $controlaStock = (bool) $d['controla_stock'];

            if (!$controlaStock) {
                $almacenPorDetalle[$detalleId] = null;
                continue;
            }

            $asigs = $asignacionesPorDetalle[$detalleId] ?? [];
            if (empty($asigs)) {
                if ($almHeaderFallback === null || $almHeaderFallback <= 0) {
                    return [
                        'ok'      => false,
                        'message' => sprintf('Selecciona un almacén destino para el ítem %s.', (string) $d['item_nombre']),
                        'data'    => ['requiere_almacen' => true],
                    ];
                }
                $asigs = [['almacen_id' => $almHeaderFallback, 'cantidad' => $cantTotal]];
            }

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
                    : (count($asigs) === 1 ? $cantTotal : 0.0);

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
                ];
            }

            if (abs($sumaAsignada - $cantTotal) > 0.0001) {
                return [
                    'ok'      => false,
                    'message' => sprintf(
                        'La suma asignada (%s) para %s no coincide con la cantidad de la compra (%s).',
                        rtrim(rtrim(number_format($sumaAsignada, 4, '.', ''), '0'), '.'),
                        (string) $d['item_nombre'],
                        rtrim(rtrim(number_format($cantTotal, 4, '.', ''), '0'), '.')
                    ),
                    'data'    => [],
                ];
            }

            $almacenPorDetalle[$detalleId] = $splitsNormalizados[0]['almacen_id'];
            foreach ($splitsNormalizados as $sp) {
                $almLineaId = $sp['almacen_id'];
                $almacenesUsados[$almLineaId] = true;
                $gruposKardex[$almLineaId][] = [
                    'item_id'           => (int) $d['item_id'],
                    'unidad_id'         => (int) $d['unidad_id'],
                    'item_unidad_id'    => $d['item_unidad_id'] !== null ? (int) $d['item_unidad_id'] : null,
                    'cantidad'          => $sp['cantidad'],
                    // Kardex recibe siempre el costo neto (sin IGV) por unidad base
                    'costo_unitario'    => (float) $d['costo_unitario_base'],
                    'lote_codigo'       => $d['lote_codigo'] !== null && $d['lote_codigo'] !== '' ? (string) $d['lote_codigo'] : null,
                    'fecha_vencimiento' => $d['fecha_vencimiento'] !== null && $d['fecha_vencimiento'] !== '' ? (string) $d['fecha_vencimiento'] : null,
                ];
            }
        }

        $almacenesIdsUsados = array_keys($almacenesUsados);
        $almPrincipalId = !empty($almacenesIdsUsados) ? (int) $almacenesIdsUsados[0] : $almHeaderFallback;

        $esContado = strtoupper((string) ($compra['condicion_pago'] ?? 'CONTADO')) === 'CONTADO';
        $pagarAhora = !$esBonificacion && $esContado && !empty($pagoInmediato['registrar_pago']);
        $cuentaPagoId = isset($pagoInmediato['cuenta_id']) ? (int) $pagoInmediato['cuenta_id'] : 0;
        if ($pagarAhora && $cuentaPagoId <= 0) {
            return [
                'ok'      => false,
                'message' => 'Selecciona una cuenta origen activa para registrar el pago inmediato.',
                'data'    => [],
            ];
        }

        $kardexDocIdPrincipal = null;
        $kardexCodigos = [];
        $kardexDocsCreados = [];
        $pagoRegistrado = null;

        $this->pdo->beginTransaction();
        try {
            $locked = $this->repository->buscarPorId($compraId, $empresaId, true);
            if ($locked === null || (string) $locked['estado'] !== 'BORRADOR') {
                throw new DomainException('La compra ya fue procesada por otro usuario.');
            }

            foreach ($almacenPorDetalle as $detId => $almIdDet) {
                $this->repository->actualizarAlmacenDetalle($detId, $compraId, $empresaId, $almIdDet);
            }

            if ($almPrincipalId !== null && (int) ($locked['almacen_destino_id'] ?? 0) !== $almPrincipalId) {
                $stmtUpdAlm = $this->pdo->prepare(
                    'UPDATE compras SET almacen_destino_id = :almacen_id, updated_by = :updated_by WHERE id = :id AND empresa_id = :empresa_id'
                );
                $stmtUpdAlm->execute([
                    'almacen_id' => $almPrincipalId,
                    'updated_by' => $usuarioId,
                    'id'         => $compraId,
                    'empresa_id' => $empresaId,
                ]);
            }

            if (!empty($gruposKardex)) {
                $serieNum = trim(implode('-', array_filter([
                    (string) ($compra['serie_comprobante'] ?? ''),
                    (string) ($compra['numero_comprobante'] ?? ''),
                ])));
                $docRef = $serieNum !== '' ? $serieNum : (string) $compra['codigo_compra'];
                $fechaMov = $fechaRecEfectiva . ' ' . date('H:i:s');

                foreach ($gruposKardex as $almId => $lineasGrupo) {
                    $almNombre = (string) ($almMap[$almId]['nombre'] ?? '');
                    $resKx = $this->kardexService->registrarMovimiento($empresaId, $usuarioId, [
                        'tipo_operacion'       => 'ENTRADA',
                        'subtipo'              => 'COMPRA',
                        'fecha_movimiento'     => $fechaMov,
                        'almacen_origen_id'    => null,
                        'almacen_destino_id'   => (int) $almId,
                        'tercero_id'           => (int) $compra['tercero_id'],
                        'documento_referencia' => $docRef,
                        'referencia_tipo'      => 'COMPRA',
                        'referencia_id'        => $compraId,
                        'motivo'               => sprintf('Ingreso por Compra %s (%s)%s', (string) $compra['codigo_compra'], (string) $compra['proveedor_nombre'], count($gruposKardex) > 1 && $almNombre !== '' ? ' — ' . $almNombre : ''),
                        'observaciones'        => $compra['observaciones'],
                        'origen'               => (string) ($compra['origen'] ?? 'MANUAL'),
                        'lineas'               => $lineasGrupo,
                    ]);

                    if (!$resKx['ok']) {
                        throw new DomainException($resKx['message'] ?? 'No se pudo generar el ingreso en Kardex.');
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

            $estadoPagoFinal = $esBonificacion ? 'NO_APLICA' : 'PENDIENTE';
            $this->repository->marcarConfirmada($compraId, $empresaId, $kardexDocIdPrincipal, $usuarioId, $fechaRecEfectiva, $estadoPagoFinal);

            if ($pagarAhora) {
                $sucursalCompraId = $almPrincipalId !== null && isset($almMap[$almPrincipalId]['sucursal_id'])
                    ? (int) $almMap[$almPrincipalId]['sucursal_id']
                    : (int) ($compra['sucursal_id'] ?? 1);
                $monedaCompra = strtoupper(trim((string) ($compra['moneda'] ?? 'PEN')));
                if (!in_array($monedaCompra, ['PEN', 'USD'], true)) {
                    $monedaCompra = 'PEN';
                }

                $tesoreriaService = new TesoreriaService($this->pdo, $this->auditLogger);
                $pagoRegistrado = $tesoreriaService->registrarPagoRapidoDesdeDocumento(
                    $empresaId,
                    $sucursalCompraId,
                    $usuarioId,
                    'COMPRA',
                    $compraId,
                    $monedaCompra,
                    (float) $compra['total'],
                    (int) $compra['tercero_id'],
                    (string) $compra['codigo_compra'],
                    $cuentaPagoId,
                    (string) ($pagoInmediato['metodo_pago'] ?? 'EFECTIVO'),
                    $pagoInmediato['numero_operacion'] ?? null,
                    $pagoInmediato['voucher_path'] ?? null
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
        $this->auditLogger->registrar(
            'CONFIRMAR_COMPRA',
            'compras',
            $compraId,
            ['estado' => 'BORRADOR'],
            [
                'estado'              => 'CONFIRMADO',
                'codigo_compra'       => $compra['codigo_compra'],
                'fecha_recepcion'     => $fechaRecEfectiva,
                'almacenes_ids'       => $almacenesIdsUsados,
                'kardex_documento_id' => $kardexDocIdPrincipal,
                'kardex_codigo'       => $kardexCodigoTxt,
                'kardex_documentos'   => $kardexDocsCreados,
                'total'               => (float) $compra['total'],
                'es_bonificacion'     => $esBonificacion,
                'motivo_bonificacion' => $esBonificacion ? $motivoBonif : null,
                'estado_pago'         => $esBonificacion ? 'NO_APLICA' : ($pagoRegistrado !== null ? 'PAGADO' : 'PENDIENTE'),
                'pago_movimiento'     => $pagoRegistrado['codigo_movimiento'] ?? null,
            ],
            $usuarioId,
            $empresaId
        );

        if ($pagoRegistrado !== null) {
            $this->auditLogger->registrar(
                'PAGAR_COMPRA_TESORERIA',
                'tesoreria_movimientos',
                (int) $pagoRegistrado['id'],
                null,
                [
                    'codigo_movimiento' => $pagoRegistrado['codigo_movimiento'],
                    'cuenta_id'         => $pagoRegistrado['cuenta_id'],
                    'metodo_pago'       => $pagoRegistrado['metodo_pago'],
                    'moneda'            => $pagoRegistrado['moneda'],
                    'monto'             => $pagoRegistrado['monto'],
                    'documentos'        => 1,
                    'codigo_compra'     => (string) $compra['codigo_compra'],
                ],
                $usuarioId,
                $empresaId
            );
        }

        $msg = $kardexCodigoTxt !== ''
            ? sprintf(
                'Compra %s confirmada. %s: %s.',
                (string) $compra['codigo_compra'],
                count($kardexCodigos) > 1 ? 'Ingresos generados en Kardex' : 'Ingreso generado en Kardex',
                $kardexCodigoTxt
            )
            : ($esGastoServicio
                ? sprintf('Gasto/servicio %s confirmado correctamente.', (string) $compra['codigo_compra'])
                : sprintf('Compra %s (solo servicios) confirmada correctamente.', (string) $compra['codigo_compra']));

        if ($pagoRegistrado !== null) {
            $msg .= sprintf(
                ' Pago registrado en %s (%s).',
                (string) $pagoRegistrado['cuenta_nombre'],
                (string) $pagoRegistrado['codigo_movimiento']
            );
        }

        return [
            'ok'      => true,
            'message' => $msg,
            'data'    => [
                'id'                => $compraId,
                'fecha_recepcion'   => $fechaRecEfectiva,
                'kardex_codigo'     => $kardexCodigoTxt,
                'kardex_documentos' => $kardexDocsCreados,
                'pago'              => $pagoRegistrado,
            ],
        ];
    }

    /**
     * Anula una compra CONFIRMADA y revierte automáticamente todos sus documentos en Kardex
     * dentro de una única transacción ACID con bloqueo pesimista.
     *
     * @return array{ok: bool, message: string, data: array<string, mixed>}
     */
    public function anular(int $empresaId, int $usuarioId, int $compraId, string $motivo): array
    {
        $compra = $this->repository->buscarPorId($compraId, $empresaId);
        if ($compra === null) {
            return ['ok' => false, 'message' => 'La compra solicitada no existe.', 'data' => []];
        }
        if ((string) $compra['estado'] !== 'CONFIRMADO') {
            return ['ok' => false, 'message' => 'Solo se pueden anular compras en estado CONFIRMADO.', 'data' => []];
        }
        if ((float) ($compra['monto_pagado'] ?? 0) > 0) {
            return [
                'ok'      => false,
                'message' => sprintf(
                    'La compra %s tiene pagos activos registrados (%s %s). Anula primero el pago en Tesorería antes de anular la compra.',
                    (string) $compra['codigo_compra'],
                    (string) ($compra['moneda'] ?? 'PEN'),
                    number_format((float) $compra['monto_pagado'], 2)
                ),
                'data'    => [],
            ];
        }

        $kardexDocIdHeader = $compra['kardex_documento_id'] !== null ? (int) $compra['kardex_documento_id'] : null;
        $contraCodigos = [];

        $this->pdo->beginTransaction();
        try {
            $locked = $this->repository->buscarPorId($compraId, $empresaId, true);
            if ($locked === null || (string) $locked['estado'] !== 'CONFIRMADO') {
                throw new DomainException('La compra ya fue anulada o modificada por otro usuario.');
            }
            if ((float) ($locked['monto_pagado'] ?? 0) > 0) {
                throw new DomainException('La compra tiene pagos activos registrados en Tesorería.');
            }

            $docsKardex = $this->kardexService->listarDocumentosPorReferencia($empresaId, 'COMPRA', $compraId, 'CONFIRMADO', true);
            $docIdsARevertir = array_map(static fn (array $kd): int => (int) $kd['id'], $docsKardex);
            if ($kardexDocIdHeader !== null && !in_array($kardexDocIdHeader, $docIdsARevertir, true)) {
                $docIdsARevertir[] = $kardexDocIdHeader;
            }

            foreach ($docIdsARevertir as $docIdKx) {
                $resAnu = $this->kardexService->anularDocumento(
                    $empresaId,
                    $usuarioId,
                    $docIdKx,
                    sprintf('Anulación de Compra %s: %s', (string) $compra['codigo_compra'], $motivo)
                );
                if (!$resAnu['ok']) {
                    throw new DomainException($resAnu['message'] ?? 'No se pudo revertir el ingreso en Kardex.');
                }
                $codContra = (string) ($resAnu['data']['contra_codigo'] ?? '');
                if ($codContra !== '') {
                    $contraCodigos[] = $codContra;
                }
            }

            $this->repository->marcarAnulada($compraId, $empresaId, $usuarioId, $motivo);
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
            'ANULAR_COMPRA',
            'compras',
            $compraId,
            ['estado' => 'CONFIRMADO', 'codigo_compra' => $compra['codigo_compra']],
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
            ? sprintf('Compra %s anulada y revertida en Kardex (%s).', (string) $compra['codigo_compra'], $contraCodigo)
            : sprintf('Compra %s anulada correctamente.', (string) $compra['codigo_compra']);

        return ['ok' => true, 'message' => $msg, 'data' => ['id' => $compraId, 'contra_kardex' => $contraCodigo]];
    }

    /**
     * Borrado lógico exclusivo para borradores (`estado = BORRADOR`).
     *
     * @return array{ok: bool, message: string, data: array<string, mixed>}
     */
    public function eliminarBorrador(int $empresaId, int $usuarioId, int $compraId): array
    {
        $codOrig = '';
        $codArch = '';
        $totalOrig = 0.0;

        $this->pdo->beginTransaction();
        try {
            $compra = $this->repository->buscarPorId($compraId, $empresaId, true);
            if ($compra === null) {
                throw new DomainException('La compra no existe o ya fue eliminada.');
            }
            if ((string) $compra['estado'] !== 'BORRADOR') {
                throw new DomainException('Solo se pueden eliminar borradores. Una compra confirmada debe anularse.');
            }

            $codOrig = (string) $compra['codigo_compra'];
            $totalOrig = (float) $compra['total'];
            $sufijo = '__D' . $compraId;
            $codArch = substr($codOrig, 0, max(1, 30 - strlen($sufijo))) . $sufijo;

            $this->repository->eliminarBorradorLogico($compraId, $empresaId, $codArch, $usuarioId);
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
            'ELIMINAR_COMPRA',
            'compras',
            $compraId,
            ['codigo_compra' => $codOrig, 'estado' => 'BORRADOR', 'total' => $totalOrig],
            ['eliminado_logico' => true, 'codigo_archivado' => $codArch],
            $usuarioId,
            $empresaId
        );

        return [
            'ok'      => true,
            'message' => sprintf('Borrador %s eliminado correctamente.', $codOrig),
            'data'    => ['id' => $compraId],
        ];
    }

    /**
     * Genera comprobante PDF individual de la compra con Dompdf.
     *
     * @return array{ok: bool, message?: string, filename?: string, content?: string}
     */
    public function generarPdfCompra(int $compraId, int $empresaId, int $usuarioId): array
    {
        $res = $this->obtenerDetalle($compraId, $empresaId, $usuarioId);
        if (!$res['ok']) {
            return ['ok' => false, 'message' => $res['message']];
        }

        $c = $res['data']['compra'];
        $detalles = $res['data']['detalles'];
        $compTexto = trim(implode('-', array_filter([$c['serie_comprobante'], $c['numero_comprobante']])));
        $monCod = strtoupper(trim((string) ($c['moneda'] ?? 'PEN')));
        $sym = $monCod === 'USD' ? 'US$ ' : 'S/ ';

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
                    <td class="num mono">%s%s</td>
                    <td class="num mono">%s%s</td>
                    <td class="num mono">%s%s</td>
                </tr>',
                $idx + 1,
                $this->esc($d['sku']),
                $this->esc($d['item_nombre']),
                $d['lote_codigo'] !== '' ? '<br><span class="muted">Lote: ' . $this->esc($d['lote_codigo']) . '</span>' : '',
                $this->esc($undTxt),
                number_format($d['cantidad'], 2),
                $sym,
                number_format($d['precio_unitario_ingresado'], 4),
                $sym,
                number_format($d['costo_unitario_base'], 4),
                $sym,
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
            .totales { width: 260px; margin-left: auto; margin-top: 12px; border-collapse: collapse; }
            .totales td { padding: 4px 6px; border: 1px solid #cbd5e1; }
            .totales tr.grand td { background: #e7f1fa; font-weight: bold; color: #0f4c81; font-size: 10.5px; }
        </style></head><body>
            <div class="hdr">
                <h1>Documento de Compra — ' . $this->esc($c['codigo_compra']) . ' (' . $this->esc($c['estado']) . ')</h1>
                <div class="muted">ERP Embotelladora · Emitido el ' . date('d/m/Y H:i') . '</div>
            </div>
            <table class="meta">
                <tr>
                    <td class="lbl">Proveedor</td><td>' . $this->esc($c['proveedor_nombre']) . ' (' . $this->esc($c['proveedor_documento']) . ')</td>
                    <td class="lbl">Comprobante</td><td class="mono">' . $this->esc($c['tipo_etiqueta']) . ($compTexto !== '' ? ' · ' . $this->esc($compTexto) : '') . '</td>
                </tr>
                <tr>
                    <td class="lbl">Almacén Destino</td><td>' . ($c['almacen_nombre'] !== '' ? $this->esc($c['almacen_codigo'] . ' — ' . $c['almacen_nombre']) : 'Solo servicios') . '</td>
                    <td class="lbl">Fecha Emisión</td><td class="mono">' . $this->esc(date('d/m/Y', strtotime($c['fecha_emision']))) . '</td>
                </tr>
                <tr>
                    <td class="lbl">Condición / IGV</td><td>' . $this->esc($c['condicion_pago']) . ' · ' . $this->esc($c['modo_igv_etiqueta']) . '</td>
                    <td class="lbl">Kardex Vinculado</td><td class="mono">' . $this->esc($c['kardex_codigo'] !== '' ? $c['kardex_codigo'] : '—') . '</td>
                </tr>
            </table>
            <table class="det">
                <thead>
                    <tr>
                        <th class="center">#</th><th>SKU</th><th>Ítem</th><th>Presentación</th>
                        <th class="num">Cant.</th><th class="num">Precio Unit.</th>
                        <th class="num">Costo Base (s/IGV)</th><th class="num">Total Línea</th>
                    </tr>
                </thead>
                <tbody>' . $filasHtml . '</tbody>
            </table>
            <table class="totales">
                <tr><td>Subtotal Neto</td><td class="num mono">' . $sym . number_format($c['subtotal_neto'], 2) . '</td></tr>
                <tr><td>IGV (18%)</td><td class="num mono">' . $sym . number_format($c['igv_monto'], 2) . '</td></tr>
                <tr class="grand"><td>Total (' . $this->esc($monCod) . ')</td><td class="num mono">' . $sym . number_format($c['total'], 2) . '</td></tr>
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
            'filename' => sprintf('compra_%s.pdf', preg_replace('/[^A-Za-z0-9_-]/', '_', $c['codigo_compra'])),
            'content'  => $dompdf->output(),
        ];
    }

    /**
     * Genera reporte Excel (.xlsx sanitizado) de compras según filtros activos.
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
            'Código Compra', 'Fecha Emisión', 'Proveedor', 'Doc. Proveedor',
            'Comprobante', 'Serie-Número', 'Almacén Destino', 'Condición',
            'Moneda', 'Modo IGV', 'Subtotal Neto', 'IGV', 'Total',
            'Total (PEN)', 'Kardex', 'Estado',
        ];

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Compras');

        $sheet->setCellValue('A1', 'ERP Embotelladora — Registro de Compras a Proveedores');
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
                (string) $r['codigo_compra'],
                date('d/m/Y', strtotime((string) $r['fecha_emision'])),
                (string) $r['proveedor_nombre'],
                trim((string) ($r['proveedor_tipo_doc'] ?? '') . ' ' . (string) ($r['proveedor_documento'] ?? '')),
                self::TIPO_COMPROBANTE_META[(string) $r['tipo_comprobante']] ?? (string) $r['tipo_comprobante'],
                $serieNum !== '' ? $serieNum : '—',
                $r['almacen_codigo'] ? ((string) $r['almacen_codigo'] . ' - ' . (string) $r['almacen_nombre']) : 'Solo servicios',
                (string) $r['condicion_pago'],
                (string) ($r['moneda'] ?? 'PEN'),
                (string) $r['modo_igv'],
                (float) $r['subtotal_neto'],
                (float) $r['igv_monto'],
                (float) $r['total'],
                (float) ($r['total_pen'] ?? $r['total']),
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

        $tmpFile = tempnam(sys_get_temp_dir(), 'erp_cmp_');
        if ($tmpFile === false) {
            throw new \RuntimeException('No se pudo crear archivo temporal para Excel.');
        }
        (new Xlsx($spreadsheet))->save($tmpFile);
        $content = (string) file_get_contents($tmpFile);
        @unlink($tmpFile);

        $this->auditLogger->registrar(
            'EXPORTAR_COMPRAS',
            'compras',
            null,
            null,
            ['filas' => count($filas), 'filtros' => $filtros],
            $usuarioId,
            $empresaId
        );

        return [
            'filename' => sprintf('compras_%s.xlsx', date('Ymd_His')),
            'content'  => $content,
        ];
    }

    /**
     * Valida ítems, conversiones y calcula montos netos + IGV + totales de cabecera/líneas.
     *
     * @param array<int, array<string, mixed>> $lineasInput
     * @return array{subtotal_neto: float, igv_monto: float, total: float, lineas: array<int, array<string, mixed>>}
     */
    private function prepararLineasYTotales(
        int $empresaId,
        array $lineasInput,
        string $modoIgv,
        ?int $almacenDestinoId
    ): array {
        $lineasPreparadas = [];
        $subtotalDoc = 0.0;
        $igvDoc = 0.0;
        $totalDoc = 0.0;
        $tieneStock = false;

        foreach ($lineasInput as $idx => $ln) {
            $nLinea = $idx + 1;
            $itemId = (int) $ln['item_id'];
            $item = $this->itemRepo->buscarPorId($itemId, $empresaId);

            if ($item === null || ($item['estado'] ?? '') !== 'ACTIVO') {
                throw new DomainException(sprintf('Línea %d: el ítem seleccionado no existe o está inactivo.', $nLinea));
            }
            if (!(bool) ($item['es_comprable'] ?? false)) {
                throw new DomainException(sprintf('Línea %d (%s): este ítem no está habilitado como comprable en el catálogo.', $nLinea, (string) $item['sku']));
            }

            $controlaStock = (bool) $item['controla_stock'];
            if ($controlaStock) {
                $tieneStock = true;
            }
            if ((bool) $item['controla_lote'] && ($ln['lote_codigo'] === null || trim((string) $ln['lote_codigo']) === '')) {
                throw new DomainException(sprintf('Línea %d (%s): este ítem controla lote; indica el código de lote.', $nLinea, (string) $item['sku']));
            }

            $conv = $this->resolverConversionLinea(
                $item,
                (int) $ln['unidad_id'],
                $ln['item_unidad_id'] !== null ? (int) $ln['item_unidad_id'] : null,
                $empresaId,
                $nLinea
            );

            $cant = (float) $ln['cantidad'];
            $factor = max(0.0001, (float) $conv['factor']);
            $cantBase = round($cant * $factor, 4);
            $precioIngresado = (float) $ln['precio_unitario'];

            // Calcular importes SIEMPRE desde cantidad * precio_unitario_ingresado (por presentación seleccionada)
            // para evitar descuadres de céntimos en presentaciones de factor grande (ej. CAJA × 5,200).
            if ($modoIgv === 'INCLUYE_IGV') {
                $totalLinea = round($cant * $precioIngresado, 2);
                $subtotalLinea = round($totalLinea / (1 + self::IGV_TASA), 2);
                $igvLinea = round($totalLinea - $subtotalLinea, 2);
                $precioNetoPres = $precioIngresado / (1 + self::IGV_TASA);
                $costoNetoBase = round($precioNetoPres / $factor, 4);
            } elseif ($modoIgv === 'MAS_IGV') {
                $subtotalLinea = round($cant * $precioIngresado, 2);
                $igvLinea = round($subtotalLinea * self::IGV_TASA, 2);
                $totalLinea = round($subtotalLinea + $igvLinea, 2);
                $costoNetoBase = round($precioIngresado / $factor, 4);
            } else {
                $subtotalLinea = round($cant * $precioIngresado, 2);
                $igvLinea = 0.0;
                $totalLinea = $subtotalLinea;
                $costoNetoBase = round($precioIngresado / $factor, 4);
            }

            $subtotalDoc += $subtotalLinea;
            $igvDoc += $igvLinea;
            $totalDoc += $totalLinea;

            $lineasPreparadas[] = [
                'item_id'                   => $itemId,
                'unidad_id'                 => $conv['unidad_id'],
                'item_unidad_id'            => $conv['item_unidad_id'],
                'factor_conversion'         => number_format($conv['factor'], 4, '.', ''),
                'cantidad'                  => number_format($cant, 4, '.', ''),
                'cantidad_base'             => number_format($cantBase, 4, '.', ''),
                'precio_unitario_ingresado' => number_format($precioIngresado, 4, '.', ''),
                'costo_unitario_base'       => number_format($costoNetoBase, 4, '.', ''),
                'subtotal_neto'             => number_format($subtotalLinea, 2, '.', ''),
                'igv_monto'                 => number_format($igvLinea, 2, '.', ''),
                'total_linea'               => number_format($totalLinea, 2, '.', ''),
                'lote_codigo'               => $ln['lote_codigo'],
                'fecha_vencimiento'         => $ln['fecha_vencimiento'],
                'controla_stock'            => $controlaStock,
            ];
        }

        if ($tieneStock && $almacenDestinoId === null) {
            throw new DomainException('Selecciona un almacén destino porque la compra incluye ítems con control de stock.');
        }

        return [
            'subtotal_neto' => round($subtotalDoc, 2),
            'igv_monto'     => round($igvDoc, 2),
            'total'         => round($totalDoc, 2),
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

    private function sanitizarCeldaExcel(string $valor): string
    {
        $v = ltrim($valor);
        if ($v !== '' && in_array($v[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $valor;
        }
        return $valor;
    }

    /**
     * Completa o actualiza datos documentales (tipo, serie, número, guía) sin alterar montos ni Kardex.
     *
     * @param array<string, mixed> $data
     * @return array{ok: bool, message: string, errors?: array<string, string>, data: array<string, mixed>}
     */
    public function completarComprobante(int $empresaId, int $usuarioId, array $data): array
    {
        $id = (int) $data['id'];
        $actual = $this->repository->buscarPorId($id, $empresaId);
        if ($actual === null) {
            return ['ok' => false, 'message' => 'La compra solicitada no existe.', 'data' => []];
        }
        if ((string) $actual['estado'] === 'ANULADO') {
            return ['ok' => false, 'message' => 'No se puede modificar el comprobante de una compra anulada.', 'data' => []];
        }

        $estadoDoc = $this->resolverEstadoDocumental(
            $data['tipo_comprobante'] ?? null,
            $data['serie_comprobante'] ?? null,
            $data['numero_comprobante'] ?? null
        );

        $this->repository->actualizarComprobante($id, $empresaId, [
            'tipo_comprobante'    => $data['tipo_comprobante'],
            'serie_comprobante'   => $data['serie_comprobante'],
            'numero_comprobante'  => $data['numero_comprobante'],
            'nro_guia_referencia' => $data['nro_guia_referencia'],
            'estado_documental'   => $estadoDoc,
            'updated_by'          => $usuarioId,
        ]);

        $this->auditLogger->registrar(
            'COMPLETAR_COMPROBANTE_COMPRA',
            'compras',
            $id,
            [
                'tipo_comprobante'    => $actual['tipo_comprobante'],
                'serie_comprobante'   => $actual['serie_comprobante'],
                'numero_comprobante'  => $actual['numero_comprobante'],
                'nro_guia_referencia' => $actual['nro_guia_referencia'] ?? null,
                'estado_documental'   => $actual['estado_documental'] ?? 'COMPLETO',
            ],
            [
                'tipo_comprobante'    => $data['tipo_comprobante'],
                'serie_comprobante'   => $data['serie_comprobante'],
                'numero_comprobante'  => $data['numero_comprobante'],
                'nro_guia_referencia' => $data['nro_guia_referencia'],
                'estado_documental'   => $estadoDoc,
            ],
            $usuarioId,
            $empresaId
        );

        return [
            'ok'      => true,
            'message' => sprintf('Datos documentales de %s actualizados.', (string) $actual['codigo_compra']),
            'data'    => ['id' => $id, 'estado_documental' => $estadoDoc],
        ];
    }

    private function resolverEstadoDocumental(?string $tipo, ?string $serie, ?string $numero): string
    {
        $tieneTipo = $tipo !== null && trim($tipo) !== '';
        $tieneNum = $numero !== null && trim($numero) !== '';
        return ($tieneTipo && $tieneNum) ? 'COMPLETO' : 'PENDIENTE_COMPROBANTE';
    }

    private function esc(string $valor): string
    {
        return htmlspecialchars($valor, ENT_QUOTES, 'UTF-8');
    }
}
