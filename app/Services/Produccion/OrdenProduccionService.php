<?php

declare(strict_types=1);

namespace App\Services\Produccion;

use App\Core\Database;
use App\Repositories\Almacen\ItemRepository;
use App\Repositories\Almacen\StockLoteRepository;
use App\Repositories\Configuracion\AlmacenRepository;
use App\Repositories\Configuracion\EmpresaRepository;
use App\Repositories\Produccion\OrdenProduccionRepository;
use App\Repositories\Produccion\RecetaRepository;
use App\Services\Almacen\EnvaseRetornableService;
use App\Services\Almacen\KardexService;
use App\Services\Configuracion\BrandingService;
use App\Services\Documentos\PdfService;
use App\Services\Seguridad\AuditLogger;
use DomainException;
use PDO;
use RuntimeException;
use Throwable;

class OrdenProduccionService
{
    private PDO $pdo;
    private OrdenProduccionRepository $repository;
    private RecetaRepository $recetaRepo;
    private ItemRepository $itemRepo;
    private AlmacenRepository $almacenRepo;
    private StockLoteRepository $stockLoteRepo;
    private KardexService $kardexService;
    private EnvaseRetornableService $envaseService;
    private AuditLogger $auditLogger;

    public function __construct(
        ?OrdenProduccionRepository $repository = null,
        ?RecetaRepository $recetaRepo = null,
        ?ItemRepository $itemRepo = null,
        ?AlmacenRepository $almacenRepo = null,
        ?StockLoteRepository $stockLoteRepo = null,
        ?KardexService $kardexService = null,
        ?EnvaseRetornableService $envaseService = null,
        ?AuditLogger $auditLogger = null,
        ?PDO $pdo = null
    ) {
        $this->pdo = $pdo ?? Database::getConnection();
        $this->repository = $repository ?? new OrdenProduccionRepository($this->pdo);
        $this->recetaRepo = $recetaRepo ?? new RecetaRepository($this->pdo);
        $this->itemRepo = $itemRepo ?? new ItemRepository($this->pdo);
        $this->almacenRepo = $almacenRepo ?? new AlmacenRepository($this->pdo);
        $this->stockLoteRepo = $stockLoteRepo ?? new StockLoteRepository($this->pdo);
        $this->kardexService = $kardexService ?? new KardexService(null, null, $this->itemRepo, $this->almacenRepo, null, null, $this->pdo, $this->stockLoteRepo);
        $this->envaseService = $envaseService ?? new EnvaseRetornableService(null, $this->almacenRepo, $this->itemRepo, null, null, $this->pdo);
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
     * Resuelve el almacén general/principal por defecto a partir de los almacenes autorizados.
     * Prioriza aquellos cuyo nombre o código contenga "GENERAL" o "PRINCIPAL" (ej. "Almacen General 1").
     *
     * @param array<int, array<string, mixed>> $almacenes
     */
    public static function resolverAlmacenDefaultId(array $almacenes): int
    {
        if (empty($almacenes)) {
            return 0;
        }
        foreach ($almacenes as $a) {
            $nombre = strtoupper((string) ($a['nombre'] ?? ''));
            $codigo = strtoupper((string) ($a['codigo'] ?? ''));
            if (str_contains($nombre, 'GENERAL') || str_contains($nombre, 'PRINCIPAL') || $codigo === 'ALM1') {
                return (int) $a['id'];
            }
        }
        return (int) $almacenes[0]['id'];
    }

    /**
     * @param array<string, mixed> $filtros
     * @return array<string, mixed>
     */
    public function listarPaginado(int $empresaId, int $usuarioId, array $filtros, int $page, int $perPage): array
    {
        $ids = array_map(static fn (array $a): int => (int) $a['id'], $this->obtenerAlmacenesPermitidos($usuarioId, $empresaId));
        $res = $this->repository->paginar($empresaId, $ids, $filtros, $page, $perPage);

        $items = array_map(static fn (array $r): array => [
            'id'                        => (int) $r['id'],
            'codigo_orden'              => (string) $r['codigo_orden'],
            'receta_codigo'             => (string) $r['receta_codigo'],
            'receta_version'            => (int) $r['receta_version'],
            'item_sku'                  => (string) $r['item_sku'],
            'item_nombre'               => (string) $r['item_nombre'],
            'unidad_base_abrev'         => (string) $r['unidad_base_abrev'],
            'almacen_origen_nombre'     => (string) $r['almacen_origen_nombre'],
            'almacen_destino_nombre'    => (string) $r['almacen_destino_nombre'],
            'fecha_produccion'          => (string) $r['fecha_produccion'],
            'hora_inicio'               => $r['hora_inicio'] !== null ? substr((string) $r['hora_inicio'], 0, 5) : '',
            'hora_fin'                  => $r['hora_fin'] !== null ? substr((string) $r['hora_fin'], 0, 5) : '',
            'cantidad_lotes'            => (float) $r['cantidad_lotes'],
            'cantidad_planificada_base' => (float) $r['cantidad_planificada_base'],
            'cantidad_producida_base'   => $r['cantidad_producida_base'] !== null ? (float) $r['cantidad_producida_base'] : null,
            'lote_codigo_pt'            => (string) ($r['lote_codigo_pt'] ?? ''),
            'costo_total_insumos'       => (float) $r['costo_total_insumos'],
            'costo_unitario_pt'         => (float) $r['costo_unitario_pt'],
            'estado'                    => (string) $r['estado'],
            'lineas_count'              => (int) ($r['lineas_count'] ?? 0),
            'envases_count'             => (int) ($r['envases_count'] ?? 0),
        ], $res['items']);

        return ['items' => $items, 'meta' => $res['meta'], 'resumen' => $res['resumen']];
    }

    /**
     * @return array{ok: bool, message: string, data: array<string, mixed>}
     */
    public function obtenerDetalle(int $ordenId, int $empresaId, int $usuarioId): array
    {
        $orden = $this->repository->buscarPorId($ordenId, $empresaId);
        if ($orden === null) {
            return ['ok' => false, 'message' => 'La orden de producción no existe.', 'data' => []];
        }

        $consumosRaw = $this->repository->listarConsumos($ordenId, $empresaId);
        $itemIds = array_map(static fn (array $c): int => (int) $c['item_id'], $consumosRaw);
        $convBatch = $this->itemRepo->listarConversionesBatch($itemIds, $empresaId);

        $consumos = array_map(function (array $c) use ($convBatch): array {
            $itemId = (int) $c['item_id'];
            $unidades = [
                [
                    'item_unidad_id'    => null,
                    'unidad_id'         => (int) $c['item_unidad_base_id'],
                    'abreviatura'       => (string) $c['unidad_base_abrev'],
                    'etiqueta'          => '',
                    'factor_conversion' => 1.0,
                    'es_base'           => true,
                ],
            ];
            foreach ($convBatch[$itemId] ?? [] as $cv) {
                $unidades[] = [
                    'item_unidad_id'    => (int) $cv['id'],
                    'unidad_id'         => (int) $cv['unidad_id'],
                    'abreviatura'       => (string) $cv['unidad_abrev'],
                    'etiqueta'          => (string) ($cv['etiqueta'] ?? ''),
                    'factor_conversion' => (float) $cv['factor_conversion'],
                    'es_base'           => false,
                ];
            }

            return [
                'id'                      => (int) $c['id'],
                'receta_item_id'          => $c['receta_item_id'] !== null ? (int) $c['receta_item_id'] : null,
                'item_id'                 => $itemId,
                'item_sku'                => (string) $c['item_sku'],
                'item_nombre'             => (string) $c['item_nombre'],
                'almacen_id'              => (int) $c['almacen_id'],
                'almacen_codigo'          => (string) $c['almacen_codigo'],
                'almacen_nombre'          => (string) $c['almacen_nombre'],
                'unidad_id'               => (int) $c['unidad_id'],
                'item_unidad_id'          => $c['item_unidad_id'] !== null ? (int) $c['item_unidad_id'] : null,
                'unidad_abrev'            => (string) $c['unidad_abrev'],
                'unidad_base_abrev'       => (string) $c['unidad_base_abrev'],
                'factor_conversion'       => (float) $c['factor_conversion'],
                'es_envase_retornable'    => (bool) $c['es_envase_retornable'],
                'controla_lote'           => (bool) $c['item_controla_lote'],
                'porcentaje_merma_ref'    => (float) $c['porcentaje_merma_ref'],
                'cantidad_teorica_base'   => (float) $c['cantidad_teorica_base'],
                'cantidad_real_ingresada' => (float) $c['cantidad_real_ingresada'],
                'cantidad_real_base'      => (float) $c['cantidad_real_base'],
                'lote_codigo'             => (string) ($c['lote_codigo'] ?? ''),
                'fecha_vencimiento'       => (string) ($c['fecha_vencimiento'] ?? ''),
                'costo_unitario_base'     => (float) $c['costo_unitario_base'],
                'costo_total'             => (float) $c['costo_total'],
                'notas'                   => (string) ($c['notas'] ?? ''),
                'unidades'                => $unidades,
            ];
        }, $consumosRaw);

        $docsKardex = $this->kardexService->listarDocumentosPorReferencia($empresaId, 'ORDEN_PRODUCCION', $ordenId, null, false);

        return [
            'ok'      => true,
            'message' => 'Detalle de orden obtenido.',
            'data'    => [
                'orden' => [
                    'id'                        => (int) $orden['id'],
                    'codigo_orden'              => (string) $orden['codigo_orden'],
                    'receta_id'                 => (int) $orden['receta_id'],
                    'receta_codigo'             => (string) $orden['receta_codigo'],
                    'receta_nombre'             => (string) $orden['receta_nombre'],
                    'receta_version'            => (int) $orden['receta_version'],
                    'item_id'                   => (int) $orden['item_id'],
                    'item_sku'                  => (string) $orden['item_sku'],
                    'item_nombre'               => (string) $orden['item_nombre'],
                    'item_controla_lote'        => (bool) $orden['item_controla_lote'],
                    'unidad_base_abrev'         => (string) $orden['unidad_base_abrev'],
                    'almacen_origen_id'         => (int) $orden['almacen_origen_id'],
                    'almacen_origen_nombre'     => (string) $orden['almacen_origen_nombre'],
                    'almacen_destino_id'        => (int) $orden['almacen_destino_id'],
                    'almacen_destino_nombre'    => (string) $orden['almacen_destino_nombre'],
                    'fecha_produccion'          => (string) $orden['fecha_produccion'],
                    'hora_inicio'               => $orden['hora_inicio'] !== null ? substr((string) $orden['hora_inicio'], 0, 5) : '',
                    'hora_fin'                  => $orden['hora_fin'] !== null ? substr((string) $orden['hora_fin'], 0, 5) : '',
                    'cantidad_lotes'            => (float) $orden['cantidad_lotes'],
                    'cantidad_planificada_base' => (float) $orden['cantidad_planificada_base'],
                    'cantidad_producida_base'   => $orden['cantidad_producida_base'] !== null ? (float) $orden['cantidad_producida_base'] : (float) $orden['cantidad_planificada_base'],
                    'lote_codigo_pt'            => (string) ($orden['lote_codigo_pt'] ?? ''),
                    'fecha_vencimiento_pt'      => (string) ($orden['fecha_vencimiento_pt'] ?? ''),
                    'costo_total_insumos'       => (float) $orden['costo_total_insumos'],
                    'costo_unitario_pt'         => (float) $orden['costo_unitario_pt'],
                    'kardex_salida_codigo'      => (string) ($orden['kardex_salida_codigo'] ?? ''),
                    'kardex_entrada_codigo'     => (string) ($orden['kardex_entrada_codigo'] ?? ''),
                    'kardex_documentos'         => array_map(static fn (array $kd): array => [
                        'codigo_documento' => (string) ($kd['codigo_documento'] ?? ''),
                        'tipo_operacion'   => (string) ($kd['tipo_operacion'] ?? ''),
                        'subtipo'          => (string) ($kd['subtipo'] ?? ''),
                        'estado'           => (string) ($kd['estado'] ?? ''),
                    ], $docsKardex),
                    'observaciones'             => (string) ($orden['observaciones'] ?? ''),
                    'estado'                    => (string) $orden['estado'],
                    'creado_usuario'            => (string) ($orden['creado_usuario'] ?? ''),
                    'confirmado_usuario'        => (string) ($orden['confirmado_usuario'] ?? ''),
                    'confirmado_at'             => $orden['confirmado_at'] !== null ? (string) $orden['confirmado_at'] : null,
                    'anulado_usuario'           => (string) ($orden['anulado_usuario'] ?? ''),
                    'anulado_at'                => $orden['anulado_at'] !== null ? (string) $orden['anulado_at'] : null,
                    'motivo_anulacion'          => (string) ($orden['motivo_anulacion'] ?? ''),
                ],
                'consumos' => $consumos,
            ],
        ];
    }

    /**
     * @param array<string, mixed> $data
     * @return array{ok: bool, message: string, errors: array<string, string>, data: array<string, mixed>}
     */
    public function guardarBorrador(int $empresaId, int $usuarioId, array $data, bool $esEdicion): array
    {
        $permitidos = $this->obtenerAlmacenesPermitidos($usuarioId, $empresaId);
        $almMap = [];
        foreach ($permitidos as $a) {
            $almMap[(int) $a['id']] = $a;
        }
        if (!isset($almMap[(int) $data['almacen_origen_id']]) || !isset($almMap[(int) $data['almacen_destino_id']])) {
            return ['ok' => false, 'message' => 'No tienes acceso a los almacenes seleccionados.', 'errors' => [], 'data' => []];
        }

        $receta = $this->recetaRepo->buscarPorId((int) $data['receta_id'], $empresaId);
        if ($receta === null || (string) $receta['estado'] !== 'ACTIVO') {
            return ['ok' => false, 'message' => 'La receta seleccionada no existe o está inactiva.', 'errors' => ['receta_id' => 'Receta inválida.'], 'data' => []];
        }

        try {
            $consumos = $this->prepararConsumos($empresaId, $almMap, $data['lineas']);
        } catch (DomainException $e) {
            return ['ok' => false, 'message' => $e->getMessage(), 'errors' => ['lineas' => $e->getMessage()], 'data' => []];
        }

        $sucursalId = (int) $almMap[(int) $data['almacen_destino_id']]['sucursal_id'];
        $cantPlanBase = round((float) $receta['rendimiento_cantidad_base'] * (float) $data['cantidad_lotes'], 4);

        $this->pdo->beginTransaction();
        try {
            if ($esEdicion) {
                $id = (int) $data['id'];
                $actual = $this->repository->buscarPorId($id, $empresaId, true);
                if ($actual === null || (string) $actual['estado'] !== 'BORRADOR') {
                    throw new DomainException('Solo se pueden editar órdenes en estado BORRADOR.');
                }
                $this->repository->actualizarBorrador($id, $empresaId, [
                    'sucursal_id'               => $sucursalId,
                    'receta_id'                 => (int) $receta['id'],
                    'item_id'                   => (int) $receta['item_id'],
                    'almacen_origen_id'         => (int) $data['almacen_origen_id'],
                    'almacen_destino_id'        => (int) $data['almacen_destino_id'],
                    'fecha_produccion'          => $data['fecha_produccion'],
                    'hora_inicio'               => $data['hora_inicio'],
                    'hora_fin'                  => $data['hora_fin'],
                    'cantidad_lotes'            => number_format((float) $data['cantidad_lotes'], 4, '.', ''),
                    'cantidad_planificada_base' => number_format($cantPlanBase, 4, '.', ''),
                    'lote_codigo_pt'            => $data['lote_codigo_pt'],
                    'fecha_vencimiento_pt'      => $data['fecha_vencimiento_pt'],
                    'observaciones'             => $data['observaciones'],
                    'updated_by'                => $usuarioId,
                ]);
                $this->repository->sincronizarConsumos($id, $empresaId, $consumos);
                $codigoOrden = (string) $actual['codigo_orden'];
                $accionAudit = 'EDITAR_ORDEN_PRODUCCION';
            } else {
                $anio = substr((string) $data['fecha_produccion'], 0, 4);
                $codigoOrden = $this->repository->generarSiguienteCodigo($empresaId, $anio);
                $id = $this->repository->crear([
                    'empresa_id'                => $empresaId,
                    'sucursal_id'               => $sucursalId,
                    'codigo_orden'              => $codigoOrden,
                    'receta_id'                 => (int) $receta['id'],
                    'item_id'                   => (int) $receta['item_id'],
                    'almacen_origen_id'         => (int) $data['almacen_origen_id'],
                    'almacen_destino_id'        => (int) $data['almacen_destino_id'],
                    'fecha_produccion'          => $data['fecha_produccion'],
                    'hora_inicio'               => $data['hora_inicio'],
                    'hora_fin'                  => $data['hora_fin'],
                    'cantidad_lotes'            => number_format((float) $data['cantidad_lotes'], 4, '.', ''),
                    'cantidad_planificada_base' => number_format($cantPlanBase, 4, '.', ''),
                    'lote_codigo_pt'            => $data['lote_codigo_pt'],
                    'fecha_vencimiento_pt'      => $data['fecha_vencimiento_pt'],
                    'observaciones'             => $data['observaciones'],
                    'origen'                    => $data['origen'] ?? 'MANUAL',
                    'created_by'                => $usuarioId,
                ]);
                $this->repository->sincronizarConsumos($id, $empresaId, $consumos);
                $accionAudit = 'CREAR_ORDEN_PRODUCCION';
            }
            $this->pdo->commit();
        } catch (DomainException $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            return ['ok' => false, 'message' => $e->getMessage(), 'errors' => [], 'data' => []];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $this->auditLogger->registrar(
            $accionAudit,
            'ordenes_produccion',
            $id,
            null,
            ['codigo_orden' => $codigoOrden, 'receta_id' => (int) $receta['id'], 'cantidad_lotes' => (float) $data['cantidad_lotes'], 'origen' => $data['origen'] ?? 'MANUAL'],
            $usuarioId,
            $empresaId
        );

        return [
            'ok'      => true,
            'message' => sprintf('Orden de producción %s guardada en borrador.', $codigoOrden),
            'errors'  => [],
            'data'    => ['id' => $id, 'codigo_orden' => $codigoOrden],
        ];
    }

    /**
     * Confirma y cierra atómicamente la Orden de Producción:
     * 1. Bloquea orden con FOR UPDATE (evita doble confirmación).
     * 2. Descuenta insumos consumibles agrupados por almacén (Kardex SALIDA / CONSUMO_PLANTA).
     * 3. Registra envases retornables con EnvaseRetornableService LLENADO (VACIO_DISPONIBLE -> LLENO).
     * 4. Excluye el valor patrimonial del envase del costo unitario PT.
     * 5. Ingresa el producto terminado a Stock/StockLotes (Kardex ENTRADA / PRODUCCION).
     *
     * @param array<string, mixed> $data
     * @return array{ok: bool, message: string, data: array<string, mixed>}
     */
    public function confirmar(int $empresaId, int $usuarioId, array $data): array
    {
        $ordenId = (int) $data['id'];
        $permitidos = $this->obtenerAlmacenesPermitidos($usuarioId, $empresaId);
        $almMap = [];
        foreach ($permitidos as $a) {
            $almMap[(int) $a['id']] = $a;
        }

        $almDestId = (int) $data['almacen_destino_id'];
        if (!isset($almMap[$almDestId])) {
            return ['ok' => false, 'message' => 'No tienes autorización sobre el almacén destino.', 'data' => []];
        }

        $ahora = date('Y-m-d H:i:s');
        $this->pdo->beginTransaction();
        try {
            $orden = $this->repository->buscarPorId($ordenId, $empresaId, true);
            if ($orden === null) {
                throw new DomainException('La orden de producción no existe.');
            }
            if ((string) $orden['estado'] !== 'BORRADOR') {
                throw new DomainException('Esta orden ya fue confirmada o anulada. No se permite doble confirmación.');
            }

            $itemPt = $this->itemRepo->buscarPorId((int) $orden['item_id'], $empresaId);
            if ($itemPt === null || ($itemPt['estado'] ?? '') !== 'ACTIVO') {
                throw new DomainException('El producto terminado no existe o está inactivo.');
            }

            $lotePt = $data['lote_codigo_pt'] ?? ($orden['lote_codigo_pt'] ?: null);
            if ((bool) ($itemPt['controla_lote'] ?? false) && empty($lotePt)) {
                throw new DomainException('Este producto terminado controla lotes; indica el código de lote de producción.');
            }

            $consumos = $this->repository->listarConsumos($ordenId, $empresaId);
            if (empty($consumos)) {
                throw new DomainException('La orden no tiene líneas de consumo registradas.');
            }

            // Aplicar overrides enviados desde el modal de confirmación (lote, vencimiento, almacén, cantidad)
            $overrides = [];
            foreach ($data['lineas'] as $lnOv) {
                if (is_array($lnOv) && isset($lnOv['id'])) {
                    $overrides[(int) $lnOv['id']] = $lnOv;
                }
            }

            $consumiblesPorAlmacen = [];
            $envasesParaLlenar = [];

            foreach ($consumos as $c) {
                $cid = (int) $c['id'];
                $ov = $overrides[$cid] ?? [];
                $almId = isset($ov['almacen_id']) && (int) $ov['almacen_id'] > 0 ? (int) $ov['almacen_id'] : (int) $c['almacen_id'];
                if (!isset($almMap[$almId])) {
                    throw new DomainException(sprintf('No tienes acceso al almacén de la línea %s.', (string) $c['item_sku']));
                }

                $cantIng = isset($ov['cantidad_real_ingresada']) && is_numeric($ov['cantidad_real_ingresada'])
                    ? (float) $ov['cantidad_real_ingresada']
                    : (float) $c['cantidad_real_ingresada'];
                if ($cantIng <= 0) {
                    throw new DomainException(sprintf('La cantidad real de %s debe ser mayor a 0.', (string) $c['item_sku']));
                }
                $cantBase = round($cantIng * (float) $c['factor_conversion'], 4);
                $loteLinea = array_key_exists('lote_codigo', $ov)
                    ? (trim((string) $ov['lote_codigo']) !== '' ? strtoupper(trim((string) $ov['lote_codigo'])) : null)
                    : ($c['lote_codigo'] !== null ? (string) $c['lote_codigo'] : null);
                $fVencLinea = array_key_exists('fecha_vencimiento', $ov)
                    ? (trim((string) $ov['fecha_vencimiento']) !== '' ? trim((string) $ov['fecha_vencimiento']) : null)
                    : ($c['fecha_vencimiento'] !== null ? (string) $c['fecha_vencimiento'] : null);

                // Validar pertenencia y saldo del lote en el almacén de esa línea
                if (!(bool) $c['es_envase_retornable'] && (bool) $c['item_controla_lote']) {
                    if ($loteLinea === null) {
                        throw new DomainException(sprintf('El insumo %s requiere código de lote.', (string) $c['item_sku']));
                    }
                    $loteRow = $this->stockLoteRepo->bloquearOInicializarLote(
                        $empresaId,
                        (int) $almMap[$almId]['sucursal_id'],
                        $almId,
                        (int) $c['item_id'],
                        $loteLinea,
                        null,
                        $usuarioId
                    );
                    if ($loteRow['stock_actual'] - $cantBase < -0.00001) {
                        throw new DomainException(sprintf(
                            'El lote %s de %s no tiene saldo suficiente en %s (disponible: %s, solicitado: %s).',
                            $loteLinea,
                            (string) $c['item_sku'],
                            (string) $almMap[$almId]['nombre'],
                            number_format($loteRow['stock_actual'], 2, '.', ''),
                            number_format($cantBase, 2, '.', '')
                        ));
                    }
                }

                $c['almacen_id'] = $almId;
                $c['cantidad_real_ingresada'] = $cantIng;
                $c['cantidad_real_base'] = $cantBase;
                $c['lote_codigo'] = $loteLinea;
                $c['fecha_vencimiento'] = $fVencLinea;

                if ((bool) $c['es_envase_retornable']) {
                    $envasesParaLlenar[] = $c;
                } else {
                    $consumiblesPorAlmacen[$almId][] = $c;
                }
            }

            // 1. Registrar salidas de insumos consumibles agrupadas por almacén en Kardex
            $costoTotalInsumos = 0.0;
            $primerKardexSalidaId = null;

            foreach ($consumiblesPorAlmacen as $almOrigenId => $grupo) {
                $lineasKardex = array_map(static fn (array $c): array => [
                    'item_id'           => (int) $c['item_id'],
                    'unidad_id'         => (int) $c['unidad_id'],
                    'item_unidad_id'    => $c['item_unidad_id'] !== null ? (int) $c['item_unidad_id'] : null,
                    'cantidad'          => (float) $c['cantidad_real_ingresada'],
                    'lote_codigo'       => $c['lote_codigo'],
                    'fecha_vencimiento' => $c['fecha_vencimiento'],
                ], $grupo);

                $resSal = $this->kardexService->registrarMovimiento($empresaId, $usuarioId, [
                    'tipo_operacion'       => 'SALIDA',
                    'subtipo'              => 'CONSUMO_PLANTA',
                    'fecha_movimiento'     => $ahora,
                    'almacen_origen_id'    => (int) $almOrigenId,
                    'almacen_destino_id'   => null,
                    'tercero_id'           => null,
                    'documento_referencia' => (string) $orden['codigo_orden'],
                    'referencia_tipo'      => 'ORDEN_PRODUCCION',
                    'referencia_id'        => $ordenId,
                    'motivo'               => sprintf('Consumo en planta — Orden %s', (string) $orden['codigo_orden']),
                    'observaciones'        => null,
                    'origen'               => 'SISTEMA',
                    'lineas'               => $lineasKardex,
                ]);

                if (!$resSal['ok']) {
                    $nomAlmErr = (string) ($almMap[(int) $almOrigenId]['nombre'] ?? ('#' . $almOrigenId));
                    throw new DomainException(sprintf('[%s] %s', $nomAlmErr, $resSal['message']));
                }

                $docSalId = (int) $resSal['data']['id'];
                if ($primerKardexSalidaId === null) {
                    $primerKardexSalidaId = $docSalId;
                }

                // Leer costos reales desde las líneas generadas en kardex_movimientos
                $stmtCost = $this->pdo->prepare(
                    'SELECT item_id, costo_unitario, costo_total FROM kardex_movimientos WHERE documento_id = :doc_id'
                );
                $stmtCost->execute(['doc_id' => $docSalId]);
                $costosPorItem = [];
                foreach ($stmtCost->fetchAll(PDO::FETCH_ASSOC) as $km) {
                    $costosPorItem[(int) $km['item_id']] = [
                        'cu' => (float) $km['costo_unitario'],
                        'ct' => (float) $km['costo_total'],
                    ];
                }

                foreach ($grupo as $c) {
                    $cost = $costosPorItem[(int) $c['item_id']] ?? ['cu' => (float) $c['item_costo_referencial'], 'ct' => round((float) $c['cantidad_real_base'] * (float) $c['item_costo_referencial'], 2)];
                    $costoTotalInsumos += $cost['ct'];
                    $this->repository->actualizarConsumoConfirmado(
                        (int) $c['id'],
                        $cost['cu'],
                        $cost['ct'],
                        null,
                        (int) $c['almacen_id'],
                        (float) $c['cantidad_real_ingresada'],
                        (float) $c['cantidad_real_base'],
                        $c['lote_codigo'],
                        $c['fecha_vencimiento']
                    );
                }
            }

            // 2. Registrar envases retornables con evento LLENADO (NO suman al costo unitario PT)
            foreach ($envasesParaLlenar as $env) {
                $resEnv = $this->envaseService->registrarEvento($empresaId, $usuarioId, [
                    'tipo_evento'          => 'LLENADO',
                    'almacen_id'           => (int) $env['almacen_id'],
                    'item_id'              => (int) $env['item_id'],
                    'tercero_id'           => null,
                    'estado_origen_manual' => '',
                    'cantidad'             => (float) $env['cantidad_real_base'],
                    'documento_referencia' => (string) $orden['codigo_orden'],
                    'motivo'               => sprintf('Llenado en planta — Orden %s', (string) $orden['codigo_orden']),
                ]);
                if (!$resEnv['ok']) {
                    $nomAlmEnv = (string) ($almMap[(int) $env['almacen_id']]['nombre'] ?? ('#' . $env['almacen_id']));
                    throw new DomainException(sprintf('[%s] %s', $nomAlmEnv, $resEnv['message']));
                }
                $this->repository->actualizarConsumoConfirmado(
                    (int) $env['id'],
                    0.0,
                    0.0,
                    (int) $resEnv['data']['id'],
                    (int) $env['almacen_id'],
                    (float) $env['cantidad_real_ingresada'],
                    (float) $env['cantidad_real_base'],
                    $env['lote_codigo'],
                    $env['fecha_vencimiento']
                );
            }

            // 3. Ingresar producto terminado a Stock/StockLotes (Kardex ENTRADA / PRODUCCION)
            $cantProdBase = (float) $data['cantidad_producida_base'];
            $costoUnitPt = $cantProdBase > 0 ? round($costoTotalInsumos / $cantProdBase, 4) : 0.0;

            $resEnt = $this->kardexService->registrarMovimiento($empresaId, $usuarioId, [
                'tipo_operacion'       => 'ENTRADA',
                'subtipo'              => 'PRODUCCION',
                'fecha_movimiento'     => $ahora,
                'almacen_origen_id'    => null,
                'almacen_destino_id'   => $almDestId,
                'tercero_id'           => null,
                'documento_referencia' => (string) $orden['codigo_orden'],
                'referencia_tipo'      => 'ORDEN_PRODUCCION',
                'referencia_id'        => $ordenId,
                'motivo'               => sprintf('Ingreso de producción — Orden %s', (string) $orden['codigo_orden']),
                'observaciones'        => null,
                'origen'               => 'SISTEMA',
                'lineas'               => [
                    [
                        'item_id'           => (int) $orden['item_id'],
                        'unidad_id'         => (int) $orden['item_unidad_base_id'],
                        'item_unidad_id'    => null,
                        'cantidad'          => $cantProdBase,
                        'costo_unitario'    => $costoUnitPt,
                        'lote_codigo'       => $lotePt,
                        'fecha_vencimiento' => $data['fecha_vencimiento_pt'],
                    ],
                ],
            ]);

            if (!$resEnt['ok']) {
                throw new DomainException($resEnt['message']);
            }

            $this->repository->marcarConfirmada(
                $ordenId,
                $empresaId,
                $almDestId,
                $cantProdBase,
                $lotePt,
                $data['fecha_vencimiento_pt'],
                round($costoTotalInsumos, 2),
                $costoUnitPt,
                $primerKardexSalidaId,
                (int) $resEnt['data']['id'],
                $usuarioId,
                $ahora
            );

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
            'CONFIRMAR_ORDEN_PRODUCCION',
            'ordenes_produccion',
            $ordenId,
            ['estado' => 'BORRADOR'],
            [
                'estado'                  => 'CONFIRMADA',
                'codigo_orden'            => $orden['codigo_orden'],
                'cantidad_producida_base' => (float) $data['cantidad_producida_base'],
                'costo_total_insumos'     => round($costoTotalInsumos, 2),
                'costo_unitario_pt'       => $costoUnitPt,
            ],
            $usuarioId,
            $empresaId
        );

        return [
            'ok'      => true,
            'message' => sprintf('Orden %s confirmada. Movimientos de Kardex y envases registrados.', (string) $orden['codigo_orden']),
            'data'    => ['id' => $ordenId],
        ];
    }

    /**
     * Anula una orden confirmada revirtiendo envases (si no fueron despachados) y documentos Kardex.
     *
     * @return array{ok: bool, message: string, data: array<string, mixed>}
     */
    public function anular(int $empresaId, int $usuarioId, int $ordenId, string $motivo): array
    {
        $ahora = date('Y-m-d H:i:s');
        $this->pdo->beginTransaction();
        try {
            $orden = $this->repository->buscarPorId($ordenId, $empresaId, true);
            if ($orden === null) {
                throw new DomainException('La orden de producción no existe.');
            }
            if ((string) $orden['estado'] !== 'CONFIRMADA') {
                throw new DomainException('Solo se pueden anular órdenes en estado CONFIRMADA.');
            }

            // 1. Revertir envases retornables (bloquea si ya fueron despachados o si no hay saldo lleno suficiente)
            $consumos = $this->repository->listarConsumos($ordenId, $empresaId);
            foreach ($consumos as $c) {
                if ((bool) $c['es_envase_retornable'] && !empty($c['envase_movimiento_id'])) {
                    $resRev = $this->envaseService->revertirLlenado(
                        $empresaId,
                        $usuarioId,
                        (int) $c['almacen_id'],
                        (int) $c['item_id'],
                        (float) $c['cantidad_real_base'],
                        (string) $orden['codigo_orden'],
                        sprintf('Anulación orden %s: %s', (string) $orden['codigo_orden'], $motivo),
                        $orden['confirmado_at'] !== null ? (string) $orden['confirmado_at'] : null
                    );
                    if (!$resRev['ok']) {
                        throw new DomainException($resRev['message']);
                    }
                    $this->repository->registrarReversionEnvaseConsumo((int) $c['id'], (int) $resRev['data']['id']);
                }
            }

            // 2. Revertir documentos Kardex en orden inverso (primero ENTRADA PT, luego SALIDA insumos)
            $docsKardex = $this->kardexService->listarDocumentosPorReferencia($empresaId, 'ORDEN_PRODUCCION', $ordenId, 'CONFIRMADO', true);
            usort($docsKardex, static fn (array $a, array $b): int => ((string) $a['tipo_operacion'] === 'ENTRADA' ? -1 : 1) <=> ((string) $b['tipo_operacion'] === 'ENTRADA' ? -1 : 1));
            foreach ($docsKardex as $doc) {
                $resAnu = $this->kardexService->anularDocumento(
                    $empresaId,
                    $usuarioId,
                    (int) $doc['id'],
                    sprintf('Anulación orden %s: %s', (string) $orden['codigo_orden'], $motivo)
                );
                if (!$resAnu['ok']) {
                    throw new DomainException($resAnu['message']);
                }
            }

            $this->repository->marcarAnulada($ordenId, $empresaId, $usuarioId, $motivo, $ahora);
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
            'ANULAR_ORDEN_PRODUCCION',
            'ordenes_produccion',
            $ordenId,
            ['estado' => 'CONFIRMADA', 'codigo_orden' => $orden['codigo_orden']],
            ['estado' => 'ANULADA', 'motivo_anulacion' => $motivo],
            $usuarioId,
            $empresaId
        );

        return ['ok' => true, 'message' => sprintf('Orden %s anulada correctamente.', (string) $orden['codigo_orden']), 'data' => ['id' => $ordenId]];
    }

    /**
     * @return array{ok: bool, message: string, data: array<string, mixed>}
     */
    public function eliminarBorrador(int $empresaId, int $usuarioId, int $ordenId): array
    {
        $orden = $this->repository->buscarPorId($ordenId, $empresaId);
        if ($orden === null) {
            return ['ok' => false, 'message' => 'La orden no existe o ya fue eliminada.', 'data' => []];
        }
        if ((string) $orden['estado'] !== 'BORRADOR') {
            return ['ok' => false, 'message' => 'Solo se pueden eliminar órdenes en estado BORRADOR.', 'data' => []];
        }

        $codigoOrig = (string) $orden['codigo_orden'];
        $sufijo = '__D' . $ordenId;
        $codigoArch = substr($codigoOrig, 0, max(1, 40 - strlen($sufijo))) . $sufijo;

        $this->pdo->beginTransaction();
        try {
            $this->repository->eliminarLogico($ordenId, $empresaId, $codigoArch, $usuarioId);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $this->auditLogger->registrar(
            'ELIMINAR_ORDEN_PRODUCCION',
            'ordenes_produccion',
            $ordenId,
            ['codigo_orden' => $codigoOrig, 'estado' => 'BORRADOR'],
            ['eliminado_logico' => true, 'codigo_archivado' => $codigoArch],
            $usuarioId,
            $empresaId
        );

        return ['ok' => true, 'message' => sprintf('Borrador %s eliminado correctamente.', $codigoOrig), 'data' => ['id' => $ordenId]];
    }

    /**
     * @return array{filename: string, content: string}
     */
    public function exportarPdf(int $empresaId, int $usuarioId, int $ordenId): array
    {
        $det = $this->obtenerDetalle($ordenId, $empresaId, $usuarioId);
        if (!$det['ok']) {
            throw new RuntimeException($det['message']);
        }
        $orden = $det['data']['orden'];
        $consumos = $det['data']['consumos'];

        $empresaRepo = new EmpresaRepository($this->pdo);
        $empresa = $empresaRepo->buscarPorId($empresaId) ?? $empresaRepo->buscarPrincipal() ?? [];
        $brandingService = new BrandingService(null, null, null, $this->pdo, $empresaRepo);
        $branding = $brandingService->obtenerConfiguracion($empresaId);
        $rutaLogo = $brandingService->obtenerRutaFisicaLogo($empresaId);
        if ($rutaLogo !== null) {
            $branding['logo_fisico_path'] = $rutaLogo;
            $branding['logo_url'] = PdfService::fileToBase64($rutaLogo);
        } elseif (!empty($branding['logo_url'])) {
            $branding['logo_url'] = PdfService::logoToBase64((string) $branding['logo_url']);
        }
        $modoPdf = true;
        $es80mm = false;

        $viewFile = dirname(__DIR__, 2) . '/Views/produccion/imprimir.php';
        if (!is_file($viewFile)) {
            throw new RuntimeException('Plantilla de impresión de orden no encontrada.');
        }
        ob_start();
        require $viewFile;
        $html = (string) ob_get_clean();

        $binary = (new PdfService())->renderPdfBinary($html, 'a4', 'portrait');
        $filename = PdfService::construirNombreArchivo('ORDEN_PROD', (string) $orden['codigo_orden'], (string) $orden['item_nombre']);

        return ['filename' => $filename, 'content' => $binary];
    }

    /**
     * @param array<int, array<string, mixed>> $almMap
     * @param array<int, array<string, mixed>> $lineas
     * @return array<int, array<string, mixed>>
     */
    private function prepararConsumos(int $empresaId, array $almMap, array $lineas): array
    {
        $res = [];
        foreach ($lineas as $idx => $ln) {
            $n = $idx + 1;
            $almId = (int) $ln['almacen_id'];
            if (!isset($almMap[$almId])) {
                throw new DomainException(sprintf('Línea %d: almacén no autorizado.', $n));
            }
            $item = $this->itemRepo->buscarPorId((int) $ln['item_id'], $empresaId);
            if ($item === null || ($item['estado'] ?? '') !== 'ACTIVO') {
                throw new DomainException(sprintf('Línea %d: el insumo no existe o está inactivo.', $n));
            }
            $conv = $this->kardexService->resolverConversion($item, (int) $ln['unidad_id'], $ln['item_unidad_id'], $empresaId, $n);
            $cantReal = (float) $ln['cantidad_real_ingresada'];
            $cantBase = round($cantReal * $conv['factor'], 4);
            if ($cantBase <= 0) {
                throw new DomainException(sprintf('Línea %d (%s): la cantidad convertida debe ser mayor a 0.', $n, (string) $item['sku']));
            }

            $res[] = [
                'receta_item_id'          => $ln['receta_item_id'],
                'item_id'                 => (int) $item['id'],
                'almacen_id'              => $almId,
                'unidad_id'               => $conv['unidad_id'],
                'item_unidad_id'          => $conv['origen'] === 'ITEM' ? $ln['item_unidad_id'] : null,
                'factor_conversion'       => $conv['factor'],
                'es_envase_retornable'    => (bool) ($item['es_envase_retornable'] ?? false),
                'porcentaje_merma_ref'    => (float) ($ln['porcentaje_merma_ref'] ?? 0),
                'cantidad_teorica_base'   => (float) ($ln['cantidad_teorica_base'] ?? 0),
                'cantidad_real_ingresada' => $cantReal,
                'cantidad_real_base'      => $cantBase,
                'lote_codigo'             => $ln['lote_codigo'],
                'fecha_vencimiento'       => $ln['fecha_vencimiento'],
                'notas'                   => $ln['notas'],
            ];
        }

        return $res;
    }
}
