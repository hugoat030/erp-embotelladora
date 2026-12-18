<?php

declare(strict_types=1);

namespace App\Services\Almacen;

use App\Core\Database;
use App\Repositories\Almacen\ItemRepository;
use App\Repositories\Almacen\KardexRepository;
use App\Repositories\Almacen\StockLoteRepository;
use App\Repositories\Almacen\StockRepository;
use App\Repositories\Configuracion\AlmacenRepository;
use App\Repositories\Terceros\TerceroRepository;
use App\Services\Seguridad\AuditLogger;
use DateTimeImmutable;
use DomainException;
use PDO;
use Throwable;

class KardexService
{
    public const TIPO_OPERACION_META = [
        'ENTRADA'         => ['etiqueta' => 'Entrada', 'badge' => 'success', 'prefijo' => 'ING', 'icono' => 'entrada'],
        'SALIDA'          => ['etiqueta' => 'Salida', 'badge' => 'danger', 'prefijo' => 'SAL', 'icono' => 'salida'],
        'TRANSFERENCIA'   => ['etiqueta' => 'Transferencia', 'badge' => 'info', 'prefijo' => 'TRF', 'icono' => 'transferencia'],
        'AJUSTE_POSITIVO' => ['etiqueta' => 'Ajuste (+)', 'badge' => 'warning', 'prefijo' => 'AJU', 'icono' => 'ajuste'],
        'AJUSTE_NEGATIVO' => ['etiqueta' => 'Ajuste (-)', 'badge' => 'warning', 'prefijo' => 'AJU', 'icono' => 'ajuste'],
        'ANULACION'       => ['etiqueta' => 'Anulación', 'badge' => 'danger', 'prefijo' => 'ANU', 'icono' => 'anular'],
    ];

    public const SUBTIPOS_SUGERIDOS = [
        'COMPRA'               => 'Compra a proveedor',
        'PRODUCCION'           => 'Ingreso de producción / envasado',
        'SOPLADO_MAQUILA'      => 'Servicio de soplado / maquila',
        'INVENTARIO_INICIAL'   => 'Carga de inventario inicial',
        'VENTA_DESPACHO'       => 'Despacho / Venta',
        'CONSUMO_PLANTA'       => 'Consumo de materia prima en planta',
        'DIFERENCIA_RECEPCION' => 'Diferencia de recepción / conteo',
        'CONTEO_FISICO'        => 'Regularización por conteo físico',
        'MERMA_ROTURA'         => 'Merma / Rotura definitiva',
        'CUARENTENA_DEFECTO'   => 'Traslado a cuarentena por defecto',
        'DEVOLUCION_PROVEEDOR' => 'Devolución a proveedor',
        'TRASLADO_INTERNO'     => 'Traslado entre almacenes / sedes',
        'ENVASES_MOVIMIENTO'   => 'Movimiento de envases retornables',
    ];

    private PDO $pdo;
    private KardexRepository $kardexRepo;
    private StockRepository $stockRepo;
    private StockLoteRepository $stockLoteRepo;
    private ItemRepository $itemRepo;
    private AlmacenRepository $almacenRepo;
    private TerceroRepository $terceroRepo;
    private AuditLogger $auditLogger;

    public function __construct(
        ?KardexRepository $kardexRepo = null,
        ?StockRepository $stockRepo = null,
        ?ItemRepository $itemRepo = null,
        ?AlmacenRepository $almacenRepo = null,
        ?TerceroRepository $terceroRepo = null,
        ?AuditLogger $auditLogger = null,
        ?PDO $pdo = null,
        ?StockLoteRepository $stockLoteRepo = null
    ) {
        $this->pdo = $pdo ?? Database::getConnection();
        $this->kardexRepo = $kardexRepo ?? new KardexRepository($this->pdo);
        $this->stockRepo = $stockRepo ?? new StockRepository($this->pdo);
        $this->stockLoteRepo = $stockLoteRepo ?? new StockLoteRepository($this->pdo);
        $this->itemRepo = $itemRepo ?? new ItemRepository($this->pdo);
        $this->almacenRepo = $almacenRepo ?? new AlmacenRepository($this->pdo);
        $this->terceroRepo = $terceroRepo ?? new TerceroRepository($this->pdo);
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

        $ahora = new DateTimeImmutable('now');
        $inicioHoy = $ahora->format('Y-m-d') . ' 00:00:00';
        $inicioMes = $ahora->format('Y-m-01') . ' 00:00:00';

        $res = $this->kardexRepo->paginarDocumentos($empresaId, $idsPermitidos, $filtros, $page, $perPage, $inicioHoy, $inicioMes);
        $items = [];

        foreach ($res['items'] as $row) {
            $tipo = (string) $row['tipo_operacion'];
            $metaTipo = self::TIPO_OPERACION_META[$tipo] ?? ['etiqueta' => $tipo, 'badge' => 'info', 'icono' => 'kardex'];
            $estado = (string) $row['estado'];

            $items[] = [
                'id'                       => (int) $row['id'],
                'codigo_documento'         => (string) $row['codigo_documento'],
                'tipo_operacion'           => $tipo,
                'tipo_etiqueta'            => $metaTipo['etiqueta'],
                'tipo_badge'               => $metaTipo['badge'],
                'tipo_icono'               => $metaTipo['icono'],
                'subtipo'                  => (string) ($row['subtipo'] ?? ''),
                'fecha_movimiento'         => (string) $row['fecha_movimiento'],
                'almacen_origen_codigo'    => (string) ($row['almacen_origen_codigo'] ?? ''),
                'almacen_origen_nombre'    => (string) ($row['almacen_origen_nombre'] ?? ''),
                'almacen_destino_codigo'   => (string) ($row['almacen_destino_codigo'] ?? ''),
                'almacen_destino_nombre'   => (string) ($row['almacen_destino_nombre'] ?? ''),
                'tercero_nombre'           => (string) ($row['tercero_nombre'] ?? ''),
                'tercero_documento'        => (string) ($row['tercero_documento'] ?? ''),
                'documento_referencia'     => (string) ($row['documento_referencia'] ?? ''),
                'motivo'                   => (string) $row['motivo'],
                'origen'                   => (string) $row['origen'],
                'estado'                   => $estado,
                'total_items'              => (int) $row['total_items'],
                'costo_total'              => (float) $row['costo_total'],
                'actor_usuario'            => (string) ($row['actor_usuario'] ?? ''),
                'actor_nombre'             => trim((string) ($row['actor_nombre'] ?? '')),
                'documento_anulado_codigo' => (string) ($row['documento_anulado_codigo'] ?? ''),
                'puede_anular'             => $estado === 'CONFIRMADO' && $tipo !== 'ANULACION',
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
    public function obtenerDetalle(int $documentoId, int $empresaId, int $usuarioId): array
    {
        $doc = $this->kardexRepo->buscarDocumentoPorId($documentoId, $empresaId);
        if ($doc === null) {
            return ['ok' => false, 'message' => 'El documento de Kardex no existe.', 'data' => []];
        }

        $permitidos = $this->obtenerAlmacenesPermitidos($usuarioId, $empresaId);
        $idsPermitidos = array_map(static fn (array $a): int => (int) $a['id'], $permitidos);
        $almO = $doc['almacen_origen_id'] !== null ? (int) $doc['almacen_origen_id'] : null;
        $almD = $doc['almacen_destino_id'] !== null ? (int) $doc['almacen_destino_id'] : null;

        $tieneAcceso = ($almO !== null && in_array($almO, $idsPermitidos, true))
            || ($almD !== null && in_array($almD, $idsPermitidos, true));
        if (!$tieneAcceso) {
            return ['ok' => false, 'message' => 'No tienes acceso a los almacenes de este documento.', 'data' => []];
        }

        $lineas = $this->kardexRepo->listarLineasDocumento($documentoId, $empresaId);
        $tipo = (string) $doc['tipo_operacion'];
        $metaTipo = self::TIPO_OPERACION_META[$tipo] ?? ['etiqueta' => $tipo, 'badge' => 'info', 'icono' => 'kardex'];

        return [
            'ok'      => true,
            'message' => 'Detalle de documento obtenido.',
            'data'    => [
                'documento' => [
                    'id'                       => (int) $doc['id'],
                    'codigo_documento'         => (string) $doc['codigo_documento'],
                    'tipo_operacion'           => $tipo,
                    'tipo_etiqueta'            => $metaTipo['etiqueta'],
                    'tipo_badge'               => $metaTipo['badge'],
                    'subtipo'                  => (string) ($doc['subtipo'] ?? ''),
                    'fecha_movimiento'         => (string) $doc['fecha_movimiento'],
                    'almacen_origen_nombre'    => (string) ($doc['almacen_origen_nombre'] ?? ''),
                    'almacen_destino_nombre'   => (string) ($doc['almacen_destino_nombre'] ?? ''),
                    'tercero_nombre'           => (string) ($doc['tercero_nombre'] ?? ''),
                    'tercero_documento'        => (string) ($doc['tercero_documento'] ?? ''),
                    'documento_referencia'     => (string) ($doc['documento_referencia'] ?? ''),
                    'motivo'                   => (string) $doc['motivo'],
                    'observaciones'            => (string) ($doc['observaciones'] ?? ''),
                    'origen'                   => (string) $doc['origen'],
                    'estado'                   => (string) $doc['estado'],
                    'costo_total'              => (float) $doc['costo_total'],
                    'actor_nombre'             => trim((string) ($doc['actor_nombre'] ?? '')),
                    'actor_usuario'            => (string) ($doc['actor_usuario'] ?? ''),
                    'anulado_at'               => $doc['anulado_at'] !== null ? (string) $doc['anulado_at'] : null,
                    'anulado_usuario'          => (string) ($doc['anulado_usuario'] ?? ''),
                    'motivo_anulacion'         => (string) ($doc['motivo_anulacion'] ?? ''),
                    'documento_anulado_codigo' => (string) ($doc['documento_anulado_codigo'] ?? ''),
                ],
                'lineas' => array_map(static fn (array $l): array => [
                    'id'                 => (int) $l['id'],
                    'almacen_codigo'     => (string) $l['almacen_codigo'],
                    'almacen_nombre'     => (string) $l['almacen_nombre'],
                    'sku'                => (string) $l['sku'],
                    'item_nombre'        => (string) $l['item_nombre'],
                    'sentido'            => (string) $l['sentido'],
                    'cantidad_ingresada' => (float) $l['cantidad_ingresada'],
                    'unidad_abrev'       => (string) $l['unidad_abrev'],
                    'factor_conversion'  => (float) $l['factor_conversion'],
                    'factor_teorico'     => $l['factor_teorico'] !== null ? (float) $l['factor_teorico'] : null,
                    'conversion_origen'  => (string) ($l['conversion_origen'] ?? 'BASE'),
                    'cantidad_base'      => (float) $l['cantidad_base'],
                    'unidad_base_abrev'  => (string) $l['unidad_base_abrev'],
                    'stock_anterior'     => (float) $l['stock_anterior'],
                    'stock_posterior'    => (float) $l['stock_posterior'],
                    'costo_unitario'     => (float) $l['costo_unitario'],
                    'costo_total'        => (float) $l['costo_total'],
                    'lote_codigo'        => (string) ($l['lote_codigo'] ?? ''),
                    'fecha_vencimiento'  => (string) ($l['fecha_vencimiento'] ?? ''),
                ], $lineas),
            ],
        ];
    }

    /**
     * Registra y confirma atómicamente un documento multi-ítem de Kardex (ENTRADA, SALIDA, TRANSFERENCIA o AJUSTE).
     * Aplica bloqueo pesimista `SELECT ... FOR UPDATE`, prohíbe stock negativo y recalcula costo promedio ponderado.
     *
     * @param array<string, mixed> $data
     * @return array{ok: bool, message: string, errors: array<string, string>, data: array<string, mixed>}
     */
    public function registrarMovimiento(int $empresaId, int $usuarioId, array $data): array
    {
        $permitidos = $this->obtenerAlmacenesPermitidos($usuarioId, $empresaId);
        $mapaPermitidos = [];
        foreach ($permitidos as $a) {
            $mapaPermitidos[(int) $a['id']] = $a;
        }

        $tipo = (string) $data['tipo_operacion'];
        $almOrigenId = $data['almacen_origen_id'] !== null ? (int) $data['almacen_origen_id'] : null;
        $almDestinoId = $data['almacen_destino_id'] !== null ? (int) $data['almacen_destino_id'] : null;

        if ($almOrigenId !== null && !isset($mapaPermitidos[$almOrigenId])) {
            return [
                'ok'      => false,
                'message' => 'No tienes autorización operativa sobre el almacén origen seleccionado.',
                'errors'  => ['almacen_origen_id' => 'Almacén origen no autorizado o inactivo.'],
                'data'    => [],
            ];
        }
        if ($almDestinoId !== null && !isset($mapaPermitidos[$almDestinoId])) {
            return [
                'ok'      => false,
                'message' => 'No tienes autorización operativa sobre el almacén destino seleccionado.',
                'errors'  => ['almacen_destino_id' => 'Almacén destino no autorizado o inactivo.'],
                'data'    => [],
            ];
        }

        if ($tipo === 'SALIDA' && (string) ($data['subtipo'] ?? '') === 'VENTA_DESPACHO' && $almOrigenId !== null) {
            $almOrigenFull = $this->almacenRepo->buscarPorId($almOrigenId, $empresaId);
            if ($almOrigenFull === null || !(bool) ($almOrigenFull['permite_despacho'] ?? false)) {
                return [
                    'ok'      => false,
                    'message' => sprintf(
                        'El almacén origen "%s" no está habilitado para despacho comercial. Traslada primero a un almacén de despacho o activa "Permite despacho" en Configuración.',
                        (string) ($mapaPermitidos[$almOrigenId]['nombre'] ?? '')
                    ),
                    'errors'  => ['almacen_origen_id' => 'Este almacén no tiene habilitado el despacho comercial.'],
                    'data'    => [],
                ];
            }
        }

        if ($data['tercero_id'] !== null) {
            $tercero = $this->terceroRepo->buscarPorId((int) $data['tercero_id'], $empresaId);
            if ($tercero === null || ($tercero['estado'] ?? '') !== 'ACTIVO') {
                return [
                    'ok'      => false,
                    'message' => 'El tercero seleccionado no existe o está inactivo.',
                    'errors'  => ['tercero_id' => 'Tercero inválido.'],
                    'data'    => [],
                ];
            }
        }

        $sucursalDocId = $almDestinoId !== null
            ? (int) $mapaPermitidos[$almDestinoId]['sucursal_id']
            : (int) $mapaPermitidos[$almOrigenId]['sucursal_id'];

        $prefijo = self::TIPO_OPERACION_META[$tipo]['prefijo'] ?? 'MOV';
        $anio = substr((string) $data['fecha_movimiento'], 0, 4);

        $this->pdo->beginTransaction();
        try {
            $codigoDoc = $this->kardexRepo->generarSiguienteCodigo($empresaId, $prefijo, $anio);

            $docId = $this->kardexRepo->crearDocumento([
                'empresa_id'           => $empresaId,
                'sucursal_id'          => $sucursalDocId,
                'codigo_documento'     => $codigoDoc,
                'tipo_operacion'       => $tipo,
                'subtipo'              => $data['subtipo'] ?? null,
                'fecha_movimiento'     => $data['fecha_movimiento'],
                'almacen_origen_id'    => $almOrigenId,
                'almacen_destino_id'   => $almDestinoId,
                'tercero_id'           => $data['tercero_id'],
                'documento_referencia' => $data['documento_referencia'],
                'referencia_tipo'      => $data['referencia_tipo'] ?? null,
                'referencia_id'        => $data['referencia_id'] ?? null,
                'motivo'               => $data['motivo'],
                'observaciones'        => $data['observaciones'] ?? null,
                'origen'               => $data['origen'] ?? 'MANUAL',
                'estado'               => 'CONFIRMADO',
                'total_items'          => count($data['lineas']),
                'costo_total'          => '0.00',
                'confirmado_by'        => $usuarioId,
                'confirmado_at'        => $data['fecha_movimiento'],
                'created_by'           => $usuarioId,
            ]);

            $costoTotalDocumento = 0.0;
            $variacionesConversion = [];

            foreach ($data['lineas'] as $idx => $ln) {
                $nLinea = $idx + 1;
                $itemId = (int) $ln['item_id'];
                $unidadId = (int) $ln['unidad_id'];
                $cantIngresada = (float) $ln['cantidad'];

                $item = $this->itemRepo->buscarPorId($itemId, $empresaId);
                if ($item === null || ($item['estado'] ?? '') !== 'ACTIVO') {
                    throw new DomainException(sprintf('Línea %d: el ítem seleccionado no existe o está inactivo.', $nLinea));
                }
                if (!(bool) $item['controla_stock']) {
                    throw new DomainException(sprintf('Línea %d (%s): los ítems de tipo servicio o sin control de stock no se mueven en Kardex.', $nLinea, (string) $item['sku']));
                }
                if ($tipo === 'SALIDA' && (string) ($data['subtipo'] ?? '') === 'VENTA_DESPACHO' && !(bool) ($item['es_vendible'] ?? false)) {
                    throw new DomainException(sprintf(
                        'Línea %d (%s): este ítem no está marcado como vendible. Activa "Es vendible a clientes" en el catálogo si se despacha a venta.',
                        $nLinea,
                        (string) $item['sku']
                    ));
                }

                // Validar lote obligatorio en todo movimiento cuando el ítem controla lote / vencimiento
                $loteLinea = isset($ln['lote_codigo']) && trim((string) $ln['lote_codigo']) !== ''
                    ? strtoupper(trim((string) $ln['lote_codigo']))
                    : null;
                if ((bool) $item['controla_lote'] && $loteLinea === null) {
                    throw new DomainException(sprintf(
                        'Línea %d (%s): este ítem controla lote / vencimiento; debes indicar el código de lote.',
                        $nLinea,
                        (string) $item['sku']
                    ));
                }

                // Resolver factor de conversión válido (precedencia: Base -> Proveedor -> Ítem)
                $terceroDocId = $data['tercero_id'] !== null ? (int) $data['tercero_id'] : null;
                $conv = $this->resolverConversion($item, $unidadId, $empresaId, $terceroDocId, $nLinea);
                $factorTeorico = $conv['factor'];
                $factor = $factorTeorico;
                $conversionOrigen = $conv['origen'];
                $factorTeoricoSnapshot = $conversionOrigen === 'BASE' ? null : $factorTeorico;

                $cantidadBaseTeorica = round($cantIngresada * $factorTeorico, 4);
                $cantidadBase = $cantidadBaseTeorica;

                // En entradas con unidad alterna se permite registrar cantidad base real contada (factor variable/lote)
                $cantBaseReal = $ln['cantidad_base_real'] ?? null;
                if ($cantBaseReal !== null) {
                    if ($unidadId === (int) $item['unidad_base_id']) {
                        if (abs((float) $cantBaseReal - $cantIngresada) > 0.0001) {
                            throw new DomainException(sprintf(
                                'Línea %d (%s): la cantidad base real solo aplica cuando se usa una unidad alterna.',
                                $nLinea,
                                (string) $item['sku']
                            ));
                        }
                    } elseif (in_array($tipo, ['ENTRADA', 'AJUSTE_POSITIVO'], true)) {
                        $cantBaseRealVal = round((float) $cantBaseReal, 4);
                        if ($cantBaseRealVal <= 0) {
                            throw new DomainException(sprintf('Línea %d (%s): la cantidad base real debe ser mayor a 0.', $nLinea, (string) $item['sku']));
                        }
                        if (abs($cantBaseRealVal - $cantidadBaseTeorica) > 0.0001) {
                            $cantidadBase = $cantBaseRealVal;
                            $factor = round($cantidadBase / $cantIngresada, 4);
                            if ($factor <= 0) {
                                throw new DomainException(sprintf('Línea %d (%s): el factor real resultante debe ser mayor a 0.', $nLinea, (string) $item['sku']));
                            }
                            $conversionOrigen = 'MANUAL_VARIABLE';
                            $variacionesConversion[] = [
                                'sku'            => (string) $item['sku'],
                                'factor_teorico' => $factorTeorico,
                                'factor_real'    => $factor,
                                'base_teorica'   => $cantidadBaseTeorica,
                                'base_real'      => $cantidadBase,
                            ];
                        }
                    }
                }

                if ($cantidadBase <= 0) {
                    throw new DomainException(sprintf('Línea %d (%s): la cantidad convertida debe ser mayor a 0.', $nLinea, (string) $item['sku']));
                }

                $costoIngresadoUnidad = (float) ($ln['costo_unitario'] ?? 0);
                if ($costoIngresadoUnidad > 0) {
                    $costoUnitarioBaseEntrada = round(($cantIngresada * $costoIngresadoUnidad) / $cantidadBase, 4);
                } elseif ($tipo === 'AJUSTE_POSITIVO') {
                    // En ajuste positivo sin costo manual: heredar costo promedio vigente del almacén (evita distorsión)
                    $costoUnitarioBaseEntrada = -1.0;
                } else {
                    $costoUnitarioBaseEntrada = (float) $item['costo_referencial'];
                }

                $bloquearVencido = $tipo === 'SALIDA' && (string) ($data['subtipo'] ?? '') === 'VENTA_DESPACHO';

                if (in_array($tipo, ['ENTRADA', 'AJUSTE_POSITIVO'], true)) {
                    $sucDestino = (int) $mapaPermitidos[$almDestinoId]['sucursal_id'];
                    $costoLinea = $this->aplicarMovimientoAtomico(
                        $empresaId,
                        $sucDestino,
                        $docId,
                        (int) $almDestinoId,
                        $item,
                        $unidadId,
                        $factor,
                        $cantIngresada,
                        $cantidadBase,
                        'ENTRADA',
                        $costoUnitarioBaseEntrada,
                        $loteLinea,
                        $ln['fecha_vencimiento'] ?? null,
                        $data['tercero_id'],
                        (string) $data['fecha_movimiento'],
                        false,
                        $usuarioId,
                        $factorTeoricoSnapshot,
                        $conversionOrigen,
                        false
                    );
                    $costoTotalDocumento += $costoLinea;
                } elseif (in_array($tipo, ['SALIDA', 'AJUSTE_NEGATIVO'], true)) {
                    $sucOrigen = (int) $mapaPermitidos[$almOrigenId]['sucursal_id'];
                    $costoLinea = $this->aplicarMovimientoAtomico(
                        $empresaId,
                        $sucOrigen,
                        $docId,
                        (int) $almOrigenId,
                        $item,
                        $unidadId,
                        $factor,
                        $cantIngresada,
                        $cantidadBase,
                        'SALIDA',
                        0.0,
                        $loteLinea,
                        $ln['fecha_vencimiento'] ?? null,
                        $data['tercero_id'],
                        (string) $data['fecha_movimiento'],
                        false,
                        $usuarioId,
                        $factorTeoricoSnapshot,
                        $conversionOrigen,
                        $bloquearVencido
                    );
                    $costoTotalDocumento += $costoLinea;
                } elseif ($tipo === 'TRANSFERENCIA') {
                    // 1) Salida atómica del almacén origen (determina costo promedio vigente y fecha de vencimiento del lote)
                    $sucOrigen = (int) $mapaPermitidos[$almOrigenId]['sucursal_id'];
                    $resultadoSalida = $this->aplicarMovimientoAtomicoConCosto(
                        $empresaId,
                        $sucOrigen,
                        $docId,
                        (int) $almOrigenId,
                        $item,
                        $unidadId,
                        $factor,
                        $cantIngresada,
                        $cantidadBase,
                        'SALIDA',
                        0.0,
                        $loteLinea,
                        $ln['fecha_vencimiento'] ?? null,
                        $data['tercero_id'],
                        (string) $data['fecha_movimiento'],
                        false,
                        $usuarioId,
                        $factorTeoricoSnapshot,
                        $conversionOrigen,
                        false
                    );

                    // 2) Entrada atómica al almacén destino conservando costo unitario y vencimiento del lote
                    $sucDestino = (int) $mapaPermitidos[$almDestinoId]['sucursal_id'];
                    $this->aplicarMovimientoAtomico(
                        $empresaId,
                        $sucDestino,
                        $docId,
                        (int) $almDestinoId,
                        $item,
                        $unidadId,
                        $factor,
                        $cantIngresada,
                        $cantidadBase,
                        'ENTRADA',
                        $resultadoSalida['costo_unitario'],
                        $loteLinea,
                        $resultadoSalida['fecha_vencimiento'] ?? ($ln['fecha_vencimiento'] ?? null),
                        $data['tercero_id'],
                        (string) $data['fecha_movimiento'],
                        false,
                        $usuarioId,
                        $factorTeoricoSnapshot,
                        $conversionOrigen,
                        false
                    );

                    $costoTotalDocumento += $resultadoSalida['costo_total'];
                }
            }

            $this->kardexRepo->actualizarTotalesDocumento($docId, count($data['lineas']), round($costoTotalDocumento, 2));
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

        $auditPayload = [
            'codigo_documento'     => $codigoDoc,
            'tipo_operacion'       => $tipo,
            'subtipo'              => $data['subtipo'],
            'documento_referencia' => $data['documento_referencia'],
            'almacen_origen_id'    => $almOrigenId,
            'almacen_destino_id'   => $almDestinoId,
            'total_items'          => count($data['lineas']),
            'costo_total'          => round($costoTotalDocumento, 2),
            'motivo'               => $data['motivo'],
        ];
        if (!empty($variacionesConversion)) {
            $auditPayload['variaciones_conversion'] = $variacionesConversion;
        }

        $accionAudit = in_array($tipo, ['AJUSTE_POSITIVO', 'AJUSTE_NEGATIVO'], true)
            ? 'AJUSTAR_KARDEX'
            : 'REGISTRAR_KARDEX';

        $this->auditLogger->registrar(
            $accionAudit,
            'kardex',
            $docId,
            null,
            $auditPayload,
            $usuarioId,
            $empresaId
        );

        return [
            'ok'      => true,
            'message' => sprintf('Documento de Kardex %s confirmado correctamente.', $codigoDoc),
            'errors'  => [],
            'data'    => [
                'id'               => $docId,
                'codigo_documento' => $codigoDoc,
            ],
        ];
    }

    /**
     * Anula un documento confirmado generando un contra-movimiento atómico que revierte saldos
     * y valida que ningún almacén quede en stock negativo.
     *
     * @return array{ok: bool, message: string, data: array<string, mixed>}
     */
    public function anularDocumento(int $empresaId, int $usuarioId, int $documentoId, string $motivo): array
    {
        $permitidos = $this->obtenerAlmacenesPermitidos($usuarioId, $empresaId);
        $idsPermitidos = array_map(static fn (array $a): int => (int) $a['id'], $permitidos);

        $this->pdo->beginTransaction();
        try {
            $doc = $this->kardexRepo->buscarDocumentoPorId($documentoId, $empresaId, true);
            if ($doc === null) {
                throw new DomainException('El documento de Kardex no existe.');
            }
            if ((string) $doc['estado'] !== 'CONFIRMADO') {
                throw new DomainException('Solo se pueden anular documentos en estado CONFIRMADO.');
            }
            if ((string) $doc['tipo_operacion'] === 'ANULACION') {
                throw new DomainException('Un contra-movimiento de anulación no puede volver a anularse.');
            }

            $almO = $doc['almacen_origen_id'] !== null ? (int) $doc['almacen_origen_id'] : null;
            $almD = $doc['almacen_destino_id'] !== null ? (int) $doc['almacen_destino_id'] : null;
            if (($almO !== null && !in_array($almO, $idsPermitidos, true))
                || ($almD !== null && !in_array($almD, $idsPermitidos, true))
            ) {
                throw new DomainException('No tienes autorización en todos los almacenes afectados para anular este documento.');
            }

            $lineasOriginales = $this->kardexRepo->listarLineasDocumento($documentoId, $empresaId);
            if (empty($lineasOriginales)) {
                throw new DomainException('El documento no contiene líneas para revertir.');
            }

            $ahora = date('Y-m-d H:i:s');
            $codigoAnu = $this->kardexRepo->generarSiguienteCodigo($empresaId, 'ANU', date('Y'));

            $docAnuId = $this->kardexRepo->crearDocumento([
                'empresa_id'           => $empresaId,
                'sucursal_id'          => (int) $doc['sucursal_id'],
                'codigo_documento'     => $codigoAnu,
                'tipo_operacion'       => 'ANULACION',
                'subtipo'              => 'CONTRA_MOVIMIENTO',
                'fecha_movimiento'     => $ahora,
                'almacen_origen_id'    => $almD,
                'almacen_destino_id'   => $almO,
                'tercero_id'           => $doc['tercero_id'] !== null ? (int) $doc['tercero_id'] : null,
                'documento_referencia' => (string) $doc['codigo_documento'],
                'referencia_tipo'      => 'ANULACION_KARDEX',
                'referencia_id'        => $documentoId,
                'motivo'               => sprintf('Anulación de %s: %s', (string) $doc['codigo_documento'], $motivo),
                'observaciones'        => null,
                'origen'               => 'SISTEMA',
                'estado'               => 'CONFIRMADO',
                'total_items'          => count($lineasOriginales),
                'costo_total'          => (string) $doc['costo_total'],
                'documento_anulado_id' => $documentoId,
                'confirmado_by'        => $usuarioId,
                'confirmado_at'        => $ahora,
                'created_by'           => $usuarioId,
            ]);

            $costoTotalReversion = 0.0;

            // Revertir en orden inverso para que transferencias devuelvan stock al origen y retiren del destino limpiamente
            foreach (array_reverse($lineasOriginales) as $ln) {
                $item = $this->itemRepo->buscarPorId((int) $ln['item_id'], $empresaId);
                if ($item === null) {
                    throw new DomainException('Uno de los ítems del documento ya no existe.');
                }
                $sentidoInverso = (string) $ln['sentido'] === 'ENTRADA' ? 'SALIDA' : 'ENTRADA';

                $costoLinea = $this->aplicarMovimientoAtomico(
                    $empresaId,
                    (int) $ln['almacen_sucursal_id'],
                    $docAnuId,
                    (int) $ln['almacen_id'],
                    $item,
                    (int) $ln['unidad_id'],
                    (float) $ln['factor_conversion'],
                    (float) $ln['cantidad_ingresada'],
                    (float) $ln['cantidad_base'],
                    $sentidoInverso,
                    (float) $ln['costo_unitario'],
                    $ln['lote_codigo'] !== null ? (string) $ln['lote_codigo'] : null,
                    $ln['fecha_vencimiento'] !== null ? (string) $ln['fecha_vencimiento'] : null,
                    $ln['tercero_id'] !== null ? (int) $ln['tercero_id'] : null,
                    $ahora,
                    true,
                    $usuarioId,
                    $ln['factor_teorico'] !== null ? (float) $ln['factor_teorico'] : null,
                    (string) ($ln['conversion_origen'] ?? 'BASE')
                );
                $costoTotalReversion += $costoLinea;
            }

            $this->kardexRepo->actualizarTotalesDocumento($docAnuId, count($lineasOriginales), round($costoTotalReversion, 2));
            $this->kardexRepo->marcarDocumentoAnulado($documentoId, $usuarioId, $motivo);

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
            'ANULAR_KARDEX',
            'kardex',
            $documentoId,
            [
                'codigo_documento' => $doc['codigo_documento'],
                'estado'           => 'CONFIRMADO',
            ],
            [
                'estado'                => 'ANULADO',
                'motivo_anulacion'      => $motivo,
                'contra_documento_id'   => $docAnuId,
                'contra_documento_cod'  => $codigoAnu,
            ],
            $usuarioId,
            $empresaId
        );

        return [
            'ok'      => true,
            'message' => sprintf('Documento %s anulado correctamente. Se generó contra-movimiento %s.', (string) $doc['codigo_documento'], $codigoAnu),
            'data'    => [
                'documento_anulado_id' => $documentoId,
                'contra_documento_id'  => $docAnuId,
                'contra_codigo'        => $codigoAnu,
            ],
        ];
    }

    /**
     * Resuelve el factor de conversión activo con precedencia: Base -> Proveedor -> Ítem general.
     *
     * @param array<string, mixed> $item
     * @return array{factor: float, origen: string, es_variable: bool}
     */
    private function resolverConversion(array $item, int $unidadId, int $empresaId, ?int $terceroId, int $nLinea): array
    {
        if ($unidadId === (int) $item['unidad_base_id']) {
            return ['factor' => 1.0, 'origen' => 'BASE', 'es_variable' => false];
        }

        if ($terceroId !== null && $terceroId > 0) {
            $convProv = $this->itemRepo->buscarConversionProveedorActiva((int) $item['id'], $terceroId, $unidadId, $empresaId);
            if ($convProv !== null) {
                $factorProv = (float) $convProv['factor_conversion'];
                if ($factorProv > 0) {
                    return [
                        'factor'      => $factorProv,
                        'origen'      => 'PROVEEDOR',
                        'es_variable' => (bool) ($convProv['es_factor_variable'] ?? false),
                    ];
                }
            }
        }

        $conversiones = $this->itemRepo->listarConversiones((int) $item['id'], $empresaId);
        foreach ($conversiones as $conv) {
            if ((int) $conv['unidad_id'] === $unidadId && (string) $conv['estado'] === 'ACTIVO') {
                $factor = (float) $conv['factor_conversion'];
                if ($factor > 0) {
                    return [
                        'factor'      => $factor,
                        'origen'      => 'ITEM',
                        'es_variable' => (bool) ($conv['es_factor_variable'] ?? false),
                    ];
                }
            }
        }

        throw new DomainException(sprintf(
            'Línea %d (%s): la unidad seleccionada no corresponde a la unidad base ni a una conversión activa del ítem o proveedor.',
            $nLinea,
            (string) $item['sku']
        ));
    }

    /**
     * @param array<string, mixed> $item
     */
    private function aplicarMovimientoAtomico(
        int $empresaId,
        int $sucursalId,
        int $documentoId,
        int $almacenId,
        array $item,
        int $unidadId,
        float $factor,
        float $cantidadIngresada,
        float $cantidadBase,
        string $sentido,
        float $costoUnitarioPropuesto,
        ?string $loteCodigo,
        ?string $fechaVencimiento,
        ?int $terceroId,
        string $fechaMovimiento,
        bool $esContraMovimiento,
        int $actorId,
        ?float $factorTeorico = null,
        string $conversionOrigen = 'BASE',
        bool $bloquearLoteVencido = false
    ): float {
        $res = $this->aplicarMovimientoAtomicoConCosto(
            $empresaId,
            $sucursalId,
            $documentoId,
            $almacenId,
            $item,
            $unidadId,
            $factor,
            $cantidadIngresada,
            $cantidadBase,
            $sentido,
            $costoUnitarioPropuesto,
            $loteCodigo,
            $fechaVencimiento,
            $terceroId,
            $fechaMovimiento,
            $esContraMovimiento,
            $actorId,
            $factorTeorico,
            $conversionOrigen,
            $bloquearLoteVencido
        );

        return $res['costo_total'];
    }

    /**
     * Ejecuta el bloqueo pesimista `FOR UPDATE`, valida no-negatividad (almacén y lote),
     * bloquea despacho comercial de lotes vencidos, calcula costo promedio ponderado e inserta la línea inmutable.
     *
     * @param array<string, mixed> $item
     * @return array{costo_unitario: float, costo_total: float, fecha_vencimiento: ?string}
     */
    private function aplicarMovimientoAtomicoConCosto(
        int $empresaId,
        int $sucursalId,
        int $documentoId,
        int $almacenId,
        array $item,
        int $unidadId,
        float $factor,
        float $cantidadIngresada,
        float $cantidadBase,
        string $sentido,
        float $costoUnitarioPropuesto,
        ?string $loteCodigo,
        ?string $fechaVencimiento,
        ?int $terceroId,
        string $fechaMovimiento,
        bool $esContraMovimiento,
        int $actorId,
        ?float $factorTeorico = null,
        string $conversionOrigen = 'BASE',
        bool $bloquearLoteVencido = false
    ): array {
        $saldo = $this->stockRepo->bloquearOInicializarSaldo($empresaId, $sucursalId, $almacenId, (int) $item['id'], $actorId);
        $stockAnterior = $saldo['stock_actual'];
        $costoPromAnterior = $saldo['costo_promedio'];

        $loteNorm = $loteCodigo !== null && trim($loteCodigo) !== '' ? strtoupper(trim($loteCodigo)) : null;
        $fechaVencEfectiva = $fechaVencimiento;

        // Control atómico de saldo por lote y bloqueo FEFO de vencidos en venta/despacho
        if ((bool) ($item['controla_lote'] ?? false) && $loteNorm !== null) {
            $loteSaldo = $this->stockLoteRepo->bloquearOInicializarLote(
                $empresaId,
                $sucursalId,
                $almacenId,
                (int) $item['id'],
                $loteNorm,
                $sentido === 'ENTRADA' ? $fechaVencimiento : null,
                $actorId
            );
            $fechaVencEfectiva = $fechaVencimiento ?? $loteSaldo['fecha_vencimiento'];

            if ($sentido === 'SALIDA') {
                $nuevoStockLote = round($loteSaldo['stock_actual'] - $cantidadBase, 4);
                if ($nuevoStockLote < -0.00001) {
                    throw new DomainException(sprintf(
                        'Stock insuficiente en el lote %s de %s: disponible %s %s, solicitado %s %s.',
                        $loteNorm,
                        (string) $item['sku'],
                        number_format($loteSaldo['stock_actual'], 2, '.', ''),
                        (string) ($item['unidad_abrev'] ?? 'und'),
                        number_format($cantidadBase, 2, '.', ''),
                        (string) ($item['unidad_abrev'] ?? 'und')
                    ));
                }
                if ($nuevoStockLote < 0) {
                    $nuevoStockLote = 0.0;
                }

                if ($bloquearLoteVencido && $fechaVencEfectiva !== null && $fechaVencEfectiva < date('Y-m-d')) {
                    throw new DomainException(sprintf(
                        'El lote %s (%s) venció el %s y está bloqueado para despacho comercial. Trasládalo a Merma/Cuarentena o registra una baja por Merma/Rotura.',
                        $loteNorm,
                        (string) $item['sku'],
                        date('d/m/Y', strtotime($fechaVencEfectiva))
                    ));
                }
            } else {
                $nuevoStockLote = round($loteSaldo['stock_actual'] + $cantidadBase, 4);
            }

            $this->stockLoteRepo->actualizarSaldoLoteBloqueado(
                $loteSaldo['id'],
                $nuevoStockLote,
                $fechaVencEfectiva,
                $fechaMovimiento,
                $actorId
            );
        }

        if ($sentido === 'SALIDA') {
            $nuevoStock = round($stockAnterior - $cantidadBase, 4);
            if ($nuevoStock < -0.00001) {
                throw new DomainException(sprintf(
                    'Stock insuficiente para %s (%s): disponible %s %s, solicitado %s %s. No se permite stock negativo.',
                    (string) $item['sku'],
                    (string) $item['nombre'],
                    number_format($stockAnterior, 2, '.', ''),
                    (string) ($item['unidad_abrev'] ?? 'und'),
                    number_format($cantidadBase, 2, '.', ''),
                    (string) ($item['unidad_abrev'] ?? 'und')
                ));
            }
            if ($nuevoStock < 0) {
                $nuevoStock = 0.0;
            }

            $costoUnit = $costoUnitarioPropuesto > 0
                ? $costoUnitarioPropuesto
                : ($costoPromAnterior > 0 ? $costoPromAnterior : (float) $item['costo_referencial']);
            $costoTotal = round($cantidadBase * $costoUnit, 2);
            $nuevoCostoProm = $nuevoStock > 0 ? $costoPromAnterior : 0.0;
        } else {
            $nuevoStock = round($stockAnterior + $cantidadBase, 4);
            $costoUnit = $costoUnitarioPropuesto >= 0
                ? $costoUnitarioPropuesto
                : ($costoPromAnterior > 0 ? $costoPromAnterior : (float) $item['costo_referencial']);
            $costoTotal = round($cantidadBase * $costoUnit, 2);

            if ($nuevoStock > 0) {
                $valorPrevio = $stockAnterior * $costoPromAnterior;
                $valorIngreso = $cantidadBase * $costoUnit;
                $nuevoCostoProm = round(($valorPrevio + $valorIngreso) / $nuevoStock, 4);
            } else {
                $nuevoCostoProm = $costoUnit;
            }
        }

        $this->stockRepo->actualizarSaldoBloqueado(
            $saldo['id'],
            $nuevoStock,
            $nuevoCostoProm,
            $fechaMovimiento,
            $actorId
        );

        $this->kardexRepo->insertarMovimiento([
            'empresa_id'                => $empresaId,
            'sucursal_id'               => $sucursalId,
            'documento_id'              => $documentoId,
            'almacen_id'                => $almacenId,
            'item_id'                   => (int) $item['id'],
            'unidad_id'                 => $unidadId,
            'factor_conversion'         => $factor,
            'factor_teorico'            => $factorTeorico,
            'conversion_origen'         => $conversionOrigen,
            'cantidad_ingresada'        => $cantidadIngresada,
            'cantidad_base'             => $cantidadBase,
            'sentido'                   => $sentido,
            'stock_anterior'            => $stockAnterior,
            'stock_posterior'           => $nuevoStock,
            'costo_unitario'            => $costoUnit,
            'costo_total'               => $costoTotal,
            'costo_promedio_resultante' => $nuevoCostoProm,
            'lote_codigo'               => $loteNorm,
            'fecha_vencimiento'         => $fechaVencEfectiva,
            'tercero_id'                => $terceroId,
            'fecha_movimiento'          => $fechaMovimiento,
            'es_contra_movimiento'      => $esContraMovimiento,
            'created_by'                => $actorId,
        ]);

        return [
            'costo_unitario'    => $costoUnit,
            'costo_total'       => $costoTotal,
            'fecha_vencimiento' => $fechaVencEfectiva,
        ];
    }
}
