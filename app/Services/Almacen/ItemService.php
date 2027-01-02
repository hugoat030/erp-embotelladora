<?php

declare(strict_types=1);

namespace App\Services\Almacen;

use App\Core\Database;
use App\Repositories\Almacen\ItemCategoriaRepository;
use App\Repositories\Almacen\ItemRepository;
use App\Repositories\Almacen\UnidadMedidaRepository;
use App\Repositories\Terceros\TerceroRepository;
use App\Services\Seguridad\AuditLogger;
use PDO;
use Throwable;

class ItemService
{
    public const TIPO_ITEM_META = [
        'MATERIA_PRIMA'      => ['etiqueta' => 'Materia Prima', 'badge' => 'info'],
        'MATERIAL_EMPAQUE'   => ['etiqueta' => 'Material de Empaque', 'badge' => 'warning'],
        'SEMIELABORADO'      => ['etiqueta' => 'Semielaborado / Soplado', 'badge' => 'warning'],
        'PRODUCTO_TERMINADO' => ['etiqueta' => 'Producto Terminado', 'badge' => 'success'],
        'ENVASE_RETORNABLE'  => ['etiqueta' => 'Envase Retornable', 'badge' => 'info'],
        'INSUMO_GENERAL'     => ['etiqueta' => 'Insumo / Consumible', 'badge' => 'secondary'],
        'MERCADERIA'         => ['etiqueta' => 'Mercadería Comercial', 'badge' => 'info'],
        'SERVICIO'           => ['etiqueta' => 'Servicio / Maquila', 'badge' => 'secondary'],
    ];

    private PDO $pdo;
    private ItemRepository $repository;
    private UnidadMedidaRepository $unidadRepo;
    private ItemCategoriaRepository $categoriaRepo;
    private TerceroRepository $terceroRepo;
    private AuditLogger $auditLogger;

    public function __construct(
        ?ItemRepository $repository = null,
        ?UnidadMedidaRepository $unidadRepo = null,
        ?ItemCategoriaRepository $categoriaRepo = null,
        ?AuditLogger $auditLogger = null,
        ?PDO $pdo = null,
        ?TerceroRepository $terceroRepo = null
    ) {
        $this->pdo = $pdo ?? Database::getConnection();
        $this->repository = $repository ?? new ItemRepository($this->pdo);
        $this->unidadRepo = $unidadRepo ?? new UnidadMedidaRepository($this->pdo);
        $this->categoriaRepo = $categoriaRepo ?? new ItemCategoriaRepository($this->pdo);
        $this->terceroRepo = $terceroRepo ?? new TerceroRepository($this->pdo);
        $this->auditLogger = $auditLogger ?? new AuditLogger();
    }

    /**
     * @param array{q?: string, tipo_item?: string, categoria_id?: int, comportamiento?: string, estado?: string, solo_retornables?: bool} $filtros
     * @return array<string, mixed>
     */
    public function listarPaginado(int $empresaId, array $filtros, int $page, int $perPage): array
    {
        $res = $this->repository->paginar($empresaId, $filtros, $page, $perPage);
        $items = [];

        foreach ($res['items'] as $row) {
            $tipo = (string) $row['tipo_item'];
            $metaTipo = self::TIPO_ITEM_META[$tipo] ?? ['etiqueta' => $tipo, 'badge' => 'info'];
            $movs = (int) ($row['movimientos_count'] ?? 0)
                + (int) ($row['envases_movs_count'] ?? 0)
                + (int) ($row['compras_det_count'] ?? 0);

            $items[] = [
                'id'                   => (int) $row['id'],
                'sku'                  => (string) $row['sku'],
                'codigo_barras'        => (string) ($row['codigo_barras'] ?? ''),
                'nombre'               => (string) $row['nombre'],
                'descripcion'          => (string) ($row['descripcion'] ?? ''),
                'tipo_item'            => $tipo,
                'tipo_etiqueta'        => $metaTipo['etiqueta'],
                'tipo_badge'           => $metaTipo['badge'],
                'categoria_id'         => $row['categoria_id'] !== null ? (int) $row['categoria_id'] : null,
                'categoria_nombre'     => (string) ($row['categoria_nombre'] ?? ''),
                'unidad_base_id'       => (int) $row['unidad_base_id'],
                'unidad_codigo'        => (string) $row['unidad_codigo'],
                'unidad_abrev'         => (string) $row['unidad_abrev'],
                'unidad_nombre'        => (string) $row['unidad_nombre'],
                'controla_stock'       => (bool) $row['controla_stock'],
                'controla_lote'        => (bool) $row['controla_lote'],
                'es_envase_retornable' => (bool) $row['es_envase_retornable'],
                'es_producido'         => (bool) $row['es_producido'],
                'es_comprable'         => (bool) $row['es_comprable'],
                'es_vendible'          => (bool) $row['es_vendible'],
                'stock_minimo'         => (float) $row['stock_minimo'],
                'stock_maximo'         => $row['stock_maximo'] !== null ? (float) $row['stock_maximo'] : null,
                'stock_total'          => (float) ($row['stock_total'] ?? 0),
                'costo_referencial'            => (float) $row['costo_referencial'],
                'precio_referencial'           => (float) $row['precio_referencial'],
                'peso_unitario_kg'             => isset($row['peso_unitario_kg']) && $row['peso_unitario_kg'] !== null ? (float) $row['peso_unitario_kg'] : null,
                'conversiones_count'           => (int) ($row['conversiones_count'] ?? 0),
                'conversiones_proveedor_count' => (int) ($row['conversiones_proveedor_count'] ?? 0),
                'referencias_total'            => $movs,
                'estado'               => (string) $row['estado'],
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
    public function obtenerDetalle(int $id, int $empresaId): array
    {
        $row = $this->repository->buscarPorId($id, $empresaId);
        if ($row === null) {
            return ['ok' => false, 'message' => 'El ítem solicitado no existe.', 'data' => []];
        }

        $conversiones = $this->repository->listarConversiones($id, $empresaId);
        $conversionesProveedor = $this->repository->listarConversionesProveedor($id, $empresaId);
        $refs = $this->repository->contarReferenciasTotales($id, $empresaId);

        return [
            'ok'      => true,
            'message' => 'Detalle de ítem obtenido.',
            'data'    => [
                'item' => [
                    'id'                   => (int) $row['id'],
                    'sku'                  => (string) $row['sku'],
                    'codigo_barras'        => (string) ($row['codigo_barras'] ?? ''),
                    'nombre'               => (string) $row['nombre'],
                    'descripcion'          => (string) ($row['descripcion'] ?? ''),
                    'tipo_item'            => (string) $row['tipo_item'],
                    'categoria_id'         => $row['categoria_id'] !== null ? (int) $row['categoria_id'] : null,
                    'unidad_base_id'       => (int) $row['unidad_base_id'],
                    'unidad_abrev'         => (string) $row['unidad_abrev'],
                    'unidad_nombre'        => (string) $row['unidad_nombre'],
                    'permite_decimales'    => (bool) $row['permite_decimales'],
                    'controla_stock'       => (bool) $row['controla_stock'],
                    'controla_lote'        => (bool) $row['controla_lote'],
                    'es_envase_retornable' => (bool) $row['es_envase_retornable'],
                    'es_producido'         => (bool) $row['es_producido'],
                    'es_comprable'         => (bool) $row['es_comprable'],
                    'es_vendible'          => (bool) $row['es_vendible'],
                    'stock_minimo'         => (string) $row['stock_minimo'],
                    'stock_maximo'         => $row['stock_maximo'] !== null ? (string) $row['stock_maximo'] : '',
                    'costo_referencial'    => (string) $row['costo_referencial'],
                    'precio_referencial'   => (string) $row['precio_referencial'],
                    'peso_unitario_kg'     => isset($row['peso_unitario_kg']) && $row['peso_unitario_kg'] !== null ? (string) $row['peso_unitario_kg'] : '',
                    'estado'               => (string) $row['estado'],
                    'referencias_total'    => $refs['total'],
                ],
                'conversiones' => array_map(static fn (array $c): array => [
                    'id'                => (int) $c['id'],
                    'tercero_id'        => $c['tercero_id'] !== null ? (int) $c['tercero_id'] : null,
                    'tercero_nombre'    => (string) ($c['tercero_nombre'] ?? ''),
                    'tercero_documento' => trim((string) ($c['tercero_tipo_doc'] ?? '') . ' ' . (string) ($c['tercero_documento'] ?? '')),
                    'unidad_id'         => (int) $c['unidad_id'],
                    'etiqueta'          => (string) ($c['etiqueta'] ?? ''),
                    'unidad_codigo'     => (string) $c['unidad_codigo'],
                    'unidad_nombre'     => (string) $c['unidad_nombre'],
                    'unidad_abrev'      => (string) $c['unidad_abrev'],
                    'factor_conversion' => (float) $c['factor_conversion'],
                    'codigo_barras'     => (string) ($c['codigo_barras'] ?? ''),
                    'permite_decimales' => (bool) $c['permite_decimales'],
                    'referencias_count' => (int) ($c['referencias_count'] ?? 0),
                    'en_uso'            => (int) ($c['referencias_count'] ?? 0) > 0,
                ], $conversiones),
                'conversiones_proveedor' => array_map(static fn (array $cp): array => [
                    'id'                 => (int) $cp['id'],
                    'tercero_id'         => (int) $cp['tercero_id'],
                    'tercero_nombre'     => (string) $cp['tercero_nombre'],
                    'tercero_documento'  => trim((string) ($cp['tercero_tipo_doc'] ?? '') . ' ' . (string) ($cp['tercero_documento'] ?? '')),
                    'unidad_id'          => (int) $cp['unidad_id'],
                    'unidad_codigo'      => (string) $cp['unidad_codigo'],
                    'unidad_nombre'      => (string) $cp['unidad_nombre'],
                    'unidad_abrev'       => (string) $cp['unidad_abrev'],
                    'factor_conversion'  => (float) $cp['factor_conversion'],
                    'es_factor_variable' => (bool) ($cp['es_factor_variable'] ?? false),
                    'costo_referencial'  => $cp['costo_referencial'] !== null ? (string) $cp['costo_referencial'] : '',
                    'codigo_proveedor'   => (string) ($cp['codigo_proveedor'] ?? ''),
                    'observaciones'      => (string) ($cp['observaciones'] ?? ''),
                ], $conversionesProveedor),
            ],
        ];
    }

    /**
     * Obtiene el historial y comparativo de costos por proveedor para un ítem comprable.
     *
     * @return array{ok: bool, message: string, data: array<string, mixed>}
     */
    public function obtenerHistorialCompras(int $itemId, int $empresaId): array
    {
        $item = $this->repository->buscarPorId($itemId, $empresaId);
        if ($item === null) {
            return ['ok' => false, 'message' => 'El ítem solicitado no existe.', 'data' => []];
        }

        $unidadCodigo = strtoupper(trim((string) ($item['unidad_codigo'] ?? '')));
        $unidadAbrev = strtoupper(trim((string) ($item['unidad_abrev'] ?? '')));
        $esUnidadBaseUnd = in_array($unidadCodigo, ['UND', 'NIU', 'U', 'UNIDAD'], true)
            || in_array($unidadAbrev, ['UND', 'NIU', 'U', 'UNID'], true);

        $rows = $this->repository->listarHistorialComprasItem($itemId, $empresaId, 120);
        $historial = [];
        $mostrarColumnaMillar = false;
        $mejorCostoPen = null;
        $mejorProveedor = null;

        foreach ($rows as $r) {
            $factor = max(0.0001, (float) $r['factor_conversion']);
            $cant = (float) $r['cantidad'];
            $cantBase = (float) $r['cantidad_base'];
            $modoIgv = (string) $r['modo_igv'];
            $igvPct = (float) ($r['igv_porcentaje'] ?? 18.0);
            $tasaIgv = $modoIgv === 'EXONERADO' ? 0.0 : ($igvPct > 0 ? $igvPct / 100.0 : 0.18);
            $moneda = strtoupper(trim((string) ($r['moneda'] ?? 'PEN')));
            $tc = $moneda === 'USD' ? max(0.0001, (float) ($r['tipo_cambio_snapshot'] ?? 1.0)) : 1.0;

            $precioRaw = (float) $r['precio_unitario_ingresado'];
            $totalLinea = (float) $r['total_linea'];
            $precioPresentacion = self::normalizarPrecioPresentacion($precioRaw, $cant, $cantBase, $factor, $totalLinea, $modoIgv, $tasaIgv);

            $costoUnitBase = (float) $r['costo_unitario_base'];
            if ($costoUnitBase <= 0 && $precioPresentacion > 0 && empty($r['es_bonificacion'])) {
                $precioNetoPres = $modoIgv === 'INCLUYE_IGV' ? ($precioPresentacion / (1.0 + $tasaIgv)) : $precioPresentacion;
                $costoUnitBase = round($precioNetoPres / $factor, 4);
            }

            $costoUnitBasePen = round($costoUnitBase * $tc, 4);
            $aplicaMillar = $esUnidadBaseUnd && $costoUnitBase > 0 && $costoUnitBase < 1.0;
            $costoMillar = $aplicaMillar ? round($costoUnitBase * 1000.0, 2) : null;
            if ($aplicaMillar) {
                $mostrarColumnaMillar = true;
            }

            if (empty($r['es_bonificacion']) && $costoUnitBasePen > 0) {
                if ($mejorCostoPen === null || $costoUnitBasePen < $mejorCostoPen) {
                    $mejorCostoPen = $costoUnitBasePen;
                    $mejorProveedor = (string) $r['proveedor_nombre'];
                }
            }

            $serieNum = trim(implode('-', array_filter([
                (string) ($r['serie_comprobante'] ?? ''),
                (string) ($r['numero_comprobante'] ?? ''),
            ])));

            $etqPres = trim((string) ($r['presentacion_etiqueta'] ?? ''));
            $presentacionTxt = $etqPres !== ''
                ? sprintf('%s — %s', (string) $r['unidad_nombre'], $etqPres)
                : (string) $r['unidad_nombre'];

            $modoIgvCorto = match ($modoIgv) {
                'INCLUYE_IGV' => 'c/IGV',
                'MAS_IGV'     => '+IGV',
                default       => 'Exon.',
            };

            $historial[] = [
                'compra_id'            => (int) $r['compra_id'],
                'codigo_compra'        => (string) $r['codigo_compra'],
                'comprobante'          => $serieNum !== '' ? $serieNum : (string) $r['codigo_compra'],
                'fecha_emision'        => (string) $r['fecha_emision'],
                'tercero_id'           => (int) $r['tercero_id'],
                'proveedor_nombre'     => (string) $r['proveedor_nombre'],
                'proveedor_documento'  => trim((string) ($r['proveedor_tipo_doc'] ?? '') . ' ' . (string) ($r['proveedor_documento'] ?? '')),
                'presentacion'         => $presentacionTxt,
                'unidad_abrev'         => (string) $r['unidad_abrev'],
                'factor_conversion'    => $factor,
                'cantidad'             => $cant,
                'cantidad_base'        => $cantBase,
                'moneda'               => $moneda,
                'tipo_cambio_snapshot' => $tc,
                'modo_igv'             => $modoIgv,
                'modo_igv_corto'       => $modoIgvCorto,
                'es_bonificacion'      => !empty($r['es_bonificacion']),
                'precio_pagado'        => $precioPresentacion,
                'costo_unitario_base'  => $costoUnitBase,
                'costo_base_pen'       => $costoUnitBasePen,
                'costo_millar'         => $costoMillar,
            ];
        }

        return [
            'ok'      => true,
            'message' => 'Historial comparativo obtenido.',
            'data'    => [
                'item' => [
                    'id'              => (int) $item['id'],
                    'sku'             => (string) $item['sku'],
                    'nombre'          => (string) $item['nombre'],
                    'unidad_abrev'    => (string) $item['unidad_abrev'],
                    'unidad_nombre'   => (string) $item['unidad_nombre'],
                    'es_unidad_und'   => $esUnidadBaseUnd,
                ],
                'mostrar_millar' => $mostrarColumnaMillar,
                'resumen'        => [
                    'total_compras'    => count($historial),
                    'ultimo_costo_pen' => $historial[0]['costo_base_pen'] ?? null,
                    'mejor_costo_pen'  => $mejorCostoPen,
                    'mejor_proveedor'  => $mejorProveedor,
                ],
                'items' => $historial,
            ],
        ];
    }

    /**
     * Normaliza el precio unitario ingresado a la unidad/presentación comprada, manteniendo
     * compatibilidad exacta si algún registro histórico anterior guardó el precio por unidad base.
     */
    public static function normalizarPrecioPresentacion(
        float $precioGuardado,
        float $cantidad,
        float $cantidadBase,
        float $factor,
        float $totalLinea,
        string $modoIgv,
        float $tasaIgv = 0.18
    ): float {
        if ($factor <= 1.0001 || $cantidad <= 0 || $precioGuardado <= 0 || $totalLinea <= 0) {
            return round($precioGuardado, 4);
        }

        $multIgv = $modoIgv === 'MAS_IGV' ? (1.0 + $tasaIgv) : 1.0;
        $esperadoPorPresentacion = round($cantidad * $precioGuardado * $multIgv, 2);
        $esperadoPorBase = round($cantidadBase * $precioGuardado * $multIgv, 2);

        if (abs($totalLinea - $esperadoPorPresentacion) > 0.05 && abs($totalLinea - $esperadoPorBase) <= 0.05) {
            return round($precioGuardado * $factor, 4);
        }

        return round($precioGuardado, 4);
    }

    /**
     * Endpoint ligero para `createRemoteSelect` (Tom Select remoto, LIMIT 20).
     * Incluye las unidades permitidas (base + conversiones) para uso inmediato en Kardex, Ventas y Compras.
     *
     * @return array<int, array<string, mixed>>
     */
    public function buscarParaSelector(
        int $empresaId,
        string $q = '',
        int $limit = 20,
        bool $soloControlaStock = false,
        bool $soloRetornables = false,
        int $terceroId = 0,
        bool $soloComprables = false,
        bool $soloVendibles = false
    ): array {
        $terceroProvId = ($soloComprables && $terceroId > 0) ? $terceroId : 0;
        $filas = $this->repository->buscarParaSelector(
            $empresaId,
            $q,
            $limit,
            $soloControlaStock,
            $soloRetornables,
            $soloComprables,
            $soloVendibles,
            $terceroProvId
        );
        $itemIds = array_map(static fn (array $r): int => (int) $r['id'], $filas);
        $excluirDeProveedor = $soloVendibles && !$soloComprables;
        $convBatch = $this->repository->listarConversionesBatch(
            $itemIds,
            $empresaId,
            $terceroProvId > 0 ? $terceroProvId : null,
            $excluirDeProveedor
        );
        $preciosCliente = [];
        if ($terceroId > 0 && !$soloComprables && !empty($itemIds)) {
            try {
                $preciosCliente = (new \App\Repositories\Terceros\TerceroPrecioRepository())->obtenerMapaPorItems($empresaId, $terceroId, $itemIds);
            } catch (Throwable) {
                $preciosCliente = [];
            }
        }
        $items = [];

        foreach ($filas as $row) {
            $tipo = (string) $row['tipo_item'];
            $metaTipo = self::TIPO_ITEM_META[$tipo] ?? ['etiqueta' => $tipo];
            $itemId = (int) $row['id'];
            $esHabitual = !empty($row['es_habitual_proveedor']);

            $unidadesList = [
                [
                    'item_unidad_id'    => null,
                    'tercero_id'        => null,
                    'unidad_id'         => (int) $row['unidad_base_id'],
                    'codigo'            => (string) $row['unidad_codigo'],
                    'nombre'            => (string) $row['unidad_nombre'],
                    'etiqueta'          => '',
                    'abreviatura'       => (string) $row['unidad_abrev'],
                    'factor_conversion' => 1.0,
                    'es_base'           => true,
                ],
            ];

            foreach ($convBatch[$itemId] ?? [] as $conv) {
                $etq = (string) ($conv['etiqueta'] ?? '');
                if ($etq === '' && !empty($conv['tercero_nombre']) && $terceroProvId === 0) {
                    $etq = (string) $conv['tercero_nombre'];
                }
                $unidadesList[] = [
                    'item_unidad_id'    => (int) $conv['id'],
                    'tercero_id'        => $conv['tercero_id'] !== null ? (int) $conv['tercero_id'] : null,
                    'unidad_id'         => (int) $conv['unidad_id'],
                    'codigo'            => (string) $conv['unidad_codigo'],
                    'nombre'            => (string) $conv['unidad_nombre'],
                    'etiqueta'          => $etq,
                    'abreviatura'       => (string) $conv['unidad_abrev'],
                    'factor_conversion' => (float) $conv['factor_conversion'],
                    'es_base'           => false,
                ];
            }

            $precioBase = (float) ($row['precio_referencial'] ?? 0);
            $precioPactado = $preciosCliente[$itemId] ?? null;
            $tieneTarifaCliente = $precioPactado !== null && $precioPactado > 0;
            $stockTotal = (float) ($row['stock_total'] ?? 0);
            $stockTxt = !empty($row['controla_stock'])
                ? sprintf(' · Stock: %s %s', rtrim(rtrim(number_format($stockTotal, 2, '.', ''), '0'), '.'), (string) $row['unidad_abrev'])
                : '';

            $itemPayload = [
                'value'                 => (string) $itemId,
                'label'                 => (string) $row['nombre'],
                'sublabel'              => sprintf('%s · Base: %s%s', $metaTipo['etiqueta'], (string) $row['unidad_nombre'], $stockTxt),
                'es_habitual_proveedor' => $esHabitual,
                'stock_total'           => $stockTotal,
                'controla_stock'        => (bool) $row['controla_stock'],
                'sku'                   => (string) $row['sku'],
                'nombre'                => (string) $row['nombre'],
                'unidad_base_id'        => (int) $row['unidad_base_id'],
                'unidad_abrev'          => (string) $row['unidad_abrev'],
                'controla_lote'         => (bool) $row['controla_lote'],
                'es_envase_retornable'  => (bool) $row['es_envase_retornable'],
                'costo_referencial'     => (float) $row['costo_referencial'],
                'precio_referencial'    => $precioBase,
                'precio_pactado'        => $tieneTarifaCliente ? (float) $precioPactado : null,
                'precio_aplicado'       => $tieneTarifaCliente ? (float) $precioPactado : $precioBase,
                'origen_precio'         => $tieneTarifaCliente ? 'CLIENTE' : 'CATALOGO',
                'peso_unitario_kg'      => $row['peso_unitario_kg'] !== null ? (float) $row['peso_unitario_kg'] : 0.0,
                'unidades'              => $unidadesList,
            ];
            if ($terceroProvId > 0) {
                $itemPayload['optgroup'] = $esHabitual ? 'habituales' : 'otros';
            }

            $items[] = $itemPayload;
        }

        return $items;
    }

    /**
     * @param array<string, mixed> $data
     * @return array{ok: bool, message: string, errors: array<string, string>, data: array<string, mixed>}
     */
    public function crear(int $empresaId, array $data, int $actorId): array
    {
        $errors = $this->validarRelaciones($empresaId, $data);
        if ($this->repository->existeSku($empresaId, (string) $data['sku'])) {
            $errors['sku'] = 'Este SKU ya está registrado en el catálogo.';
        }

        if (!empty($errors)) {
            return ['ok' => false, 'message' => reset($errors) ?: 'Revisa los datos ingresados.', 'errors' => $errors, 'data' => []];
        }

        $this->pdo->beginTransaction();
        try {
            $nuevoId = $this->repository->crear(array_merge($data, [
                'empresa_id' => $empresaId,
                'created_by' => $actorId,
            ]));
            $this->repository->sincronizarConversiones($nuevoId, $empresaId, $data['conversiones'], $actorId);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $this->auditLogger->registrar(
            'CREAR_ITEM',
            'items',
            $nuevoId,
            null,
            [
                'sku'                  => $data['sku'],
                'nombre'               => $data['nombre'],
                'tipo_item'            => $data['tipo_item'],
                'unidad_base_id'       => $data['unidad_base_id'],
                'controla_stock'       => $data['controla_stock'],
                'controla_lote'        => $data['controla_lote'],
                'es_envase_retornable'   => $data['es_envase_retornable'],
                'peso_unitario_kg'       => $data['peso_unitario_kg'],
                'conversiones'           => count($data['conversiones']),
                'conversiones_proveedor' => count($data['conversiones_proveedor'] ?? []),
            ],
            $actorId,
            $empresaId
        );

        return [
            'ok'      => true,
            'message' => sprintf('Ítem "%s" (%s) registrado correctamente.', (string) $data['nombre'], (string) $data['sku']),
            'errors'  => [],
            'data'    => ['id' => $nuevoId],
        ];
    }

    /**
     * @param array<string, mixed> $data
     * @return array{ok: bool, message: string, errors: array<string, string>, data: array<string, mixed>}
     */
    public function editar(int $empresaId, array $data, int $actorId): array
    {
        $id = (int) $data['id'];
        $actual = $this->repository->buscarPorId($id, $empresaId);
        if ($actual === null) {
            return ['ok' => false, 'message' => 'El ítem solicitado no existe.', 'errors' => ['id' => 'No encontrado.'], 'data' => []];
        }

        $errors = $this->validarRelaciones($empresaId, $data);
        $refs = $this->repository->contarReferenciasTotales($id, $empresaId);
        $tieneUso = $refs['total'] > 0;
        $skuActual = (string) $actual['sku'];

        if ($tieneUso && (string) $data['sku'] !== $skuActual) {
            $errors['sku'] = sprintf('El SKU está bloqueado porque el ítem ya tiene %d registro(s) operativo(s) en inventario.', $refs['total']);
        } else {
            $data['sku'] = $tieneUso ? $skuActual : (string) $data['sku'];
        }

        if ($tieneUso && (int) $data['unidad_base_id'] !== (int) $actual['unidad_base_id']) {
            $errors['unidad_base_id'] = 'No puedes cambiar la unidad base de un ítem con movimientos históricos; usa conversiones de unidad.';
        }

        if ($this->repository->existeSku($empresaId, (string) $data['sku'], $id)) {
            $errors['sku'] = 'Este SKU ya está en uso por otro ítem.';
        }

        if (!empty($errors)) {
            return ['ok' => false, 'message' => reset($errors) ?: 'Revisa los datos ingresados.', 'errors' => $errors, 'data' => []];
        }

        $this->pdo->beginTransaction();
        try {
            $this->repository->actualizar($id, $empresaId, array_merge($data, ['updated_by' => $actorId]));
            $syncRes = $this->repository->sincronizarConversiones($id, $empresaId, $data['conversiones'], $actorId);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $this->auditLogger->registrar(
            'EDITAR_ITEM',
            'items',
            $id,
            [
                'sku'            => $actual['sku'],
                'nombre'         => $actual['nombre'],
                'tipo_item'      => $actual['tipo_item'],
                'unidad_base_id' => (int) $actual['unidad_base_id'],
                'stock_minimo'   => (string) $actual['stock_minimo'],
            ],
            [
                'sku'                      => $data['sku'],
                'nombre'                   => $data['nombre'],
                'tipo_item'                => $data['tipo_item'],
                'unidad_base_id'           => $data['unidad_base_id'],
                'stock_minimo'             => $data['stock_minimo'],
                'peso_unitario_kg'         => $data['peso_unitario_kg'],
                'conversiones'             => count($data['conversiones']),
                'desactivadas_por_uso'     => $syncRes['desactivadas_por_uso'],
            ],
            $actorId,
            $empresaId
        );

        $msg = 'Ítem actualizado correctamente.';
        if ($syncRes['desactivadas_por_uso'] > 0) {
            $msg .= sprintf(
                ' %d presentación(es) con historial en compras o recetas se desactivaron en lugar de eliminarse para conservar la trazabilidad.',
                $syncRes['desactivadas_por_uso']
            );
        }

        return ['ok' => true, 'message' => $msg, 'errors' => [], 'data' => ['id' => $id]];
    }

    /**
     * @return array{ok: bool, message: string, data: array<string, mixed>}
     */
    public function cambiarEstado(int $empresaId, int $id, string $nuevoEstado, int $actorId): array
    {
        $actual = $this->repository->buscarPorId($id, $empresaId);
        if ($actual === null) {
            return ['ok' => false, 'message' => 'El ítem no existe.', 'data' => []];
        }

        $this->pdo->beginTransaction();
        try {
            $this->repository->cambiarEstado($id, $empresaId, $nuevoEstado, $actorId);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $this->auditLogger->registrar(
            'CAMBIAR_ESTADO_ITEM',
            'items',
            $id,
            ['estado' => $actual['estado']],
            ['estado' => $nuevoEstado, 'sku' => $actual['sku']],
            $actorId,
            $empresaId
        );

        return [
            'ok'      => true,
            'message' => sprintf('Ítem "%s" %s correctamente.', (string) $actual['nombre'], $nuevoEstado === 'ACTIVO' ? 'activado' : 'desactivado'),
            'data'    => ['id' => $id, 'estado' => $nuevoEstado],
        ];
    }

    /**
     * @return array{ok: bool, message: string, data: array<string, mixed>}
     */
    public function eliminar(int $empresaId, int $id, int $actorId): array
    {
        $actual = $this->repository->buscarPorId($id, $empresaId);
        if ($actual === null) {
            return ['ok' => false, 'message' => 'El ítem no existe o ya fue eliminado.', 'data' => []];
        }

        $refs = $this->repository->contarReferenciasTotales($id, $empresaId);
        if ($refs['total'] > 0) {
            return [
                'ok'      => false,
                'message' => sprintf(
                    'No se puede eliminar este ítem porque tiene %d registro(s) en stock, Kardex o envases retornables. Desactívalo en su lugar.',
                    $refs['total']
                ),
                'data'    => [],
            ];
        }

        $skuOriginal = (string) $actual['sku'];
        $sufijo = '__D' . $id;
        $skuArchivado = substr($skuOriginal, 0, max(1, 40 - strlen($sufijo))) . $sufijo;

        $this->pdo->beginTransaction();
        try {
            $this->repository->eliminarLogico($id, $empresaId, $skuArchivado, $actorId);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $this->auditLogger->registrar(
            'ELIMINAR_ITEM',
            'items',
            $id,
            ['sku' => $skuOriginal, 'nombre' => $actual['nombre'], 'tipo_item' => $actual['tipo_item']],
            ['eliminado_logico' => true, 'sku_archivado' => $skuArchivado],
            $actorId,
            $empresaId
        );

        return [
            'ok'      => true,
            'message' => sprintf('Ítem "%s" (%s) eliminado correctamente.', (string) $actual['nombre'], $skuOriginal),
            'data'    => ['id' => $id],
        ];
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, string>
     */
    private function validarRelaciones(int $empresaId, array $data): array
    {
        $errors = [];

        $unidad = $this->unidadRepo->buscarPorId((int) $data['unidad_base_id'], $empresaId);
        if ($unidad === null || ($unidad['estado'] ?? '') !== 'ACTIVO') {
            $errors['unidad_base_id'] = 'La unidad de medida base no existe o está inactiva.';
        }

        if ($data['categoria_id'] !== null) {
            $cat = $this->categoriaRepo->buscarPorId((int) $data['categoria_id'], $empresaId);
            if ($cat === null || ($cat['estado'] ?? '') !== 'ACTIVO') {
                $errors['categoria_id'] = 'La categoría seleccionada no existe o está inactiva.';
            }
        }

        foreach ($data['conversiones'] as $conv) {
            $uConv = $this->unidadRepo->buscarPorId((int) $conv['unidad_id'], $empresaId);
            if ($uConv === null || ($uConv['estado'] ?? '') !== 'ACTIVO') {
                $errors['conversiones'] = 'Una de las unidades de presentación seleccionadas no existe o está inactiva.';
                break;
            }
            $provId = isset($conv['tercero_id']) ? (int) $conv['tercero_id'] : 0;
            if ($provId > 0) {
                $tercero = $this->terceroRepo->buscarPorId($provId, $empresaId);
                if ($tercero === null || ($tercero['estado'] ?? '') !== 'ACTIVO') {
                    $errors['conversiones'] = 'Uno de los proveedores asociados a las presentaciones no existe o está inactivo.';
                    break;
                }
                $esProveedor = false;
                foreach ($tercero['roles_detalle'] ?? [] as $rolRow) {
                    if (($rolRow['rol'] ?? '') === 'PROVEEDOR' && ($rolRow['estado'] ?? '') === 'ACTIVO') {
                        $esProveedor = true;
                        break;
                    }
                }
                if (!$esProveedor) {
                    $errors['conversiones'] = sprintf(
                        'El tercero "%s" no tiene el rol activo de Proveedor.',
                        (string) ($tercero['nombre_completo'] ?? '')
                    );
                    break;
                }
            }
        }

        foreach ($data['conversiones_proveedor'] ?? [] as $cp) {
            $uConv = $this->unidadRepo->buscarPorId((int) $cp['unidad_id'], $empresaId);
            if ($uConv === null || ($uConv['estado'] ?? '') !== 'ACTIVO') {
                $errors['conversiones_proveedor'] = 'Una de las unidades en conversiones por proveedor no existe o está inactiva.';
                break;
            }
            $tercero = $this->terceroRepo->buscarPorId((int) $cp['tercero_id'], $empresaId);
            if ($tercero === null || ($tercero['estado'] ?? '') !== 'ACTIVO') {
                $errors['conversiones_proveedor'] = 'Uno de los proveedores seleccionados no existe o está inactivo.';
                break;
            }
            $esProveedor = false;
            foreach ($tercero['roles_detalle'] ?? [] as $rolRow) {
                if (($rolRow['rol'] ?? '') === 'PROVEEDOR' && ($rolRow['estado'] ?? '') === 'ACTIVO') {
                    $esProveedor = true;
                    break;
                }
            }
            if (!$esProveedor) {
                $errors['conversiones_proveedor'] = sprintf(
                    'El tercero "%s" no tiene el rol activo de Proveedor.',
                    (string) ($tercero['nombre_completo'] ?? '')
                );
                break;
            }
        }

        return $errors;
    }
}
