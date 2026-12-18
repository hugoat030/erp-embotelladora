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
     * @param array{q?: string, tipo_item?: string, categoria_id?: int, estado?: string, solo_retornables?: bool} $filtros
     * @return array<string, mixed>
     */
    public function listarPaginado(int $empresaId, array $filtros, int $page, int $perPage): array
    {
        $res = $this->repository->paginar($empresaId, $filtros, $page, $perPage);
        $items = [];

        foreach ($res['items'] as $row) {
            $tipo = (string) $row['tipo_item'];
            $metaTipo = self::TIPO_ITEM_META[$tipo] ?? ['etiqueta' => $tipo, 'badge' => 'info'];
            $movs = (int) ($row['movimientos_count'] ?? 0) + (int) ($row['envases_movs_count'] ?? 0);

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
                    'id'                 => (int) $c['id'],
                    'unidad_id'          => (int) $c['unidad_id'],
                    'unidad_codigo'      => (string) $c['unidad_codigo'],
                    'unidad_nombre'      => (string) $c['unidad_nombre'],
                    'unidad_abrev'       => (string) $c['unidad_abrev'],
                    'factor_conversion'  => (float) $c['factor_conversion'],
                    'es_factor_variable' => (bool) ($c['es_factor_variable'] ?? false),
                    'codigo_barras'      => (string) ($c['codigo_barras'] ?? ''),
                    'es_compra'          => (bool) $c['es_compra'],
                    'es_venta'           => (bool) $c['es_venta'],
                    'permite_decimales'  => (bool) $c['permite_decimales'],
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
     * Endpoint ligero para `createRemoteSelect` (Tom Select remoto, LIMIT 20).
     * Incluye las unidades permitidas (base + conversiones) para uso inmediato en Kardex.
     *
     * @return array<int, array<string, mixed>>
     */
    public function buscarParaSelector(
        int $empresaId,
        string $q = '',
        int $limit = 20,
        bool $soloControlaStock = false,
        bool $soloRetornables = false,
        int $terceroId = 0
    ): array {
        $filas = $this->repository->buscarParaSelector($empresaId, $q, $limit, $soloControlaStock, $soloRetornables);
        $itemIds = array_map(static fn (array $r): int => (int) $r['id'], $filas);
        $convBatch = $this->repository->listarConversionesBatch($itemIds, $empresaId);
        $convProvBatch = $this->repository->listarConversionesProveedorBatch($itemIds, $empresaId, $terceroId > 0 ? $terceroId : null);
        $items = [];

        foreach ($filas as $row) {
            $tipo = (string) $row['tipo_item'];
            $metaTipo = self::TIPO_ITEM_META[$tipo] ?? ['etiqueta' => $tipo];
            $itemId = (int) $row['id'];

            $unidadesMap = [
                (int) $row['unidad_base_id'] => [
                    'unidad_id'                => (int) $row['unidad_base_id'],
                    'codigo'                   => (string) $row['unidad_codigo'],
                    'nombre'                   => (string) $row['unidad_nombre'],
                    'abreviatura'              => (string) $row['unidad_abrev'],
                    'factor_conversion'        => 1.0,
                    'es_base'                  => true,
                    'es_factor_variable'       => false,
                    'origen'                   => 'BASE',
                    'costo_referencial_unidad' => null,
                ],
            ];

            foreach ($convBatch[$itemId] ?? [] as $conv) {
                $uId = (int) $conv['unidad_id'];
                $unidadesMap[$uId] = [
                    'unidad_id'                => $uId,
                    'codigo'                   => (string) $conv['unidad_codigo'],
                    'nombre'                   => (string) $conv['unidad_nombre'],
                    'abreviatura'              => (string) $conv['unidad_abrev'],
                    'factor_conversion'        => (float) $conv['factor_conversion'],
                    'es_base'                  => false,
                    'es_factor_variable'       => (bool) ($conv['es_factor_variable'] ?? false),
                    'origen'                   => 'ITEM',
                    'costo_referencial_unidad' => null,
                ];
            }

            $convProvList = [];
            foreach ($convProvBatch[$itemId] ?? [] as $cp) {
                $uId = (int) $cp['unidad_id'];
                $entry = [
                    'tercero_id'               => (int) $cp['tercero_id'],
                    'tercero_nombre'           => (string) $cp['tercero_nombre'],
                    'unidad_id'                => $uId,
                    'codigo'                   => (string) $cp['unidad_codigo'],
                    'nombre'                   => (string) $cp['unidad_nombre'],
                    'abreviatura'              => (string) $cp['unidad_abrev'],
                    'factor_conversion'        => (float) $cp['factor_conversion'],
                    'es_base'                  => false,
                    'es_factor_variable'       => (bool) ($cp['es_factor_variable'] ?? false),
                    'origen'                   => 'PROVEEDOR',
                    'costo_referencial_unidad' => $cp['costo_referencial'] !== null ? (float) $cp['costo_referencial'] : null,
                ];
                $convProvList[] = $entry;

                // Si se consultó filtrado por un proveedor específico, aplicar precedencia directa
                if ($terceroId > 0 && (int) $cp['tercero_id'] === $terceroId) {
                    $unidadesMap[$uId] = $entry;
                }
            }

            $items[] = [
                'value'                  => (string) $itemId,
                'label'                  => sprintf('%s — %s', (string) $row['sku'], (string) $row['nombre']),
                'sublabel'               => sprintf('%s · Base: %s', $metaTipo['etiqueta'], (string) $row['unidad_nombre']),
                'sku'                    => (string) $row['sku'],
                'nombre'                 => (string) $row['nombre'],
                'unidad_base_id'         => (int) $row['unidad_base_id'],
                'unidad_abrev'           => (string) $row['unidad_abrev'],
                'controla_lote'          => (bool) $row['controla_lote'],
                'es_envase_retornable'   => (bool) $row['es_envase_retornable'],
                'costo_referencial'      => (float) $row['costo_referencial'],
                'unidades'               => array_values($unidadesMap),
                'conversiones_proveedor' => $convProvList,
            ];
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
            $this->repository->sincronizarConversionesProveedor($nuevoId, $empresaId, $data['conversiones_proveedor'] ?? [], $actorId);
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
            $this->repository->sincronizarConversiones($id, $empresaId, $data['conversiones'], $actorId);
            $this->repository->sincronizarConversionesProveedor($id, $empresaId, $data['conversiones_proveedor'] ?? [], $actorId);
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
                'sku'            => $data['sku'],
                'nombre'         => $data['nombre'],
                'tipo_item'      => $data['tipo_item'],
                'unidad_base_id' => $data['unidad_base_id'],
                'stock_minimo'           => $data['stock_minimo'],
                'peso_unitario_kg'       => $data['peso_unitario_kg'],
                'conversiones'           => count($data['conversiones']),
                'conversiones_proveedor' => count($data['conversiones_proveedor'] ?? []),
            ],
            $actorId,
            $empresaId
        );

        return ['ok' => true, 'message' => 'Ítem actualizado correctamente.', 'errors' => [], 'data' => ['id' => $id]];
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
                $errors['conversiones'] = 'Una de las unidades de conversión seleccionadas no existe o está inactiva.';
                break;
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
