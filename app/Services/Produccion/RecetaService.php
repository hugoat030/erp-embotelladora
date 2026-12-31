<?php

declare(strict_types=1);

namespace App\Services\Produccion;

use App\Core\Database;
use App\Repositories\Almacen\ItemRepository;
use App\Repositories\Configuracion\AlmacenRepository;
use App\Repositories\Produccion\RecetaRepository;
use App\Services\Almacen\KardexService;
use App\Services\Seguridad\AuditLogger;
use DomainException;
use PDO;
use Throwable;

class RecetaService
{
    private PDO $pdo;
    private RecetaRepository $repository;
    private ItemRepository $itemRepo;
    private AlmacenRepository $almacenRepo;
    private KardexService $kardexService;
    private AuditLogger $auditLogger;

    public function __construct(
        ?RecetaRepository $repository = null,
        ?ItemRepository $itemRepo = null,
        ?AlmacenRepository $almacenRepo = null,
        ?KardexService $kardexService = null,
        ?AuditLogger $auditLogger = null,
        ?PDO $pdo = null
    ) {
        $this->pdo = $pdo ?? Database::getConnection();
        $this->repository = $repository ?? new RecetaRepository($this->pdo);
        $this->itemRepo = $itemRepo ?? new ItemRepository($this->pdo);
        $this->almacenRepo = $almacenRepo ?? new AlmacenRepository($this->pdo);
        $this->kardexService = $kardexService ?? new KardexService(null, null, $this->itemRepo, $this->almacenRepo, null, null, $this->pdo);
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
    public function listarPaginado(int $empresaId, array $filtros, int $page, int $perPage): array
    {
        $res = $this->repository->paginar($empresaId, $filtros, $page, $perPage);
        $items = array_map(static fn (array $r): array => [
            'id'                        => (int) $r['id'],
            'codigo'                    => (string) $r['codigo'],
            'nombre'                    => (string) $r['nombre'],
            'item_id'                   => (int) $r['item_id'],
            'item_sku'                  => (string) $r['item_sku'],
            'item_nombre'               => (string) $r['item_nombre'],
            'item_tipo'                 => (string) $r['item_tipo'],
            'version'                   => (int) $r['version'],
            'es_vigente'                => (bool) $r['es_vigente'],
            'rendimiento_cantidad'      => (float) $r['rendimiento_cantidad'],
            'rendimiento_unidad_abrev'  => (string) $r['rendimiento_unidad_abrev'],
            'rendimiento_cantidad_base' => (float) $r['rendimiento_cantidad_base'],
            'tiempo_estimado_minutos'   => $r['tiempo_estimado_minutos'] !== null ? (int) $r['tiempo_estimado_minutos'] : null,
            'tiempo_estimado_base'      => (string) ($r['tiempo_estimado_base'] ?? 'LOTE'),
            'item_controla_lote'        => (bool) ($r['item_controla_lote'] ?? false),
            'item_unidad_base_abrev'    => (string) $r['item_unidad_base_abrev'],
            'insumos_count'             => (int) ($r['insumos_count'] ?? 0),
            'envases_count'             => (int) ($r['envases_count'] ?? 0),
            'clones_count'              => (int) ($r['clones_count'] ?? 0),
            'referencias_total'         => (int) ($r['clones_count'] ?? 0),
            'estado'                    => (string) $r['estado'],
            'updated_at'                => $r['updated_at'] !== null ? (string) $r['updated_at'] : (string) $r['created_at'],
        ], $res['items']);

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
        $receta = $this->repository->buscarPorId($id, $empresaId);
        if ($receta === null) {
            return ['ok' => false, 'message' => 'La receta solicitada no existe.', 'data' => []];
        }

        $lineasRaw = $this->repository->listarItems($id, $empresaId);
        $refs = $this->repository->contarReferencias($id, $empresaId);

        // Cargar unidades/conversiones en batch (cero N+1) para hidratar Tom Select localmente
        $todosItemIds = [(int) $receta['item_id']];
        foreach ($lineasRaw as $lr) {
            $todosItemIds[] = (int) $lr['item_id'];
        }
        $convBatch = $this->itemRepo->listarConversionesBatch($todosItemIds, $empresaId);

        $itemPt = $this->itemRepo->buscarPorId((int) $receta['item_id'], $empresaId);
        $unidadesPt = $this->construirOpcionesUnidades($itemPt ?? [
            'id'             => (int) $receta['item_id'],
            'unidad_base_id' => (int) $receta['item_unidad_base_id'],
            'unidad_codigo'  => '',
            'unidad_nombre'  => (string) $receta['item_unidad_base_nombre'],
            'unidad_abrev'   => (string) $receta['item_unidad_base_abrev'],
        ], $convBatch[(int) $receta['item_id']] ?? []);

        $lineas = array_map(function (array $l) use ($convBatch): array {
            $itemId = (int) $l['item_id'];
            $unidades = $this->construirOpcionesUnidades([
                'id'             => $itemId,
                'unidad_base_id' => (int) $l['item_unidad_base_id'],
                'unidad_codigo'  => '',
                'unidad_nombre'  => (string) $l['unidad_nombre'],
                'unidad_abrev'   => (string) $l['unidad_base_abrev'],
            ], $convBatch[$itemId] ?? []);

            return [
                'id'                   => (int) $l['id'],
                'item_id'              => $itemId,
                'item_sku'             => (string) $l['item_sku'],
                'item_nombre'          => (string) $l['item_nombre'],
                'item_tipo'            => (string) $l['item_tipo'],
                'unidad_id'            => (int) $l['unidad_id'],
                'item_unidad_id'       => $l['item_unidad_id'] !== null ? (int) $l['item_unidad_id'] : null,
                'unidad_nombre'        => (string) $l['unidad_nombre'],
                'unidad_abrev'         => (string) $l['unidad_abrev'],
                'unidad_base_abrev'    => (string) $l['unidad_base_abrev'],
                'factor_conversion'    => (float) $l['factor_conversion'],
                'cantidad_requerida'   => (float) $l['cantidad_requerida'],
                'cantidad_base'        => (float) $l['cantidad_base'],
                'porcentaje_merma'     => (float) $l['porcentaje_merma'],
                'es_envase_retornable' => (bool) $l['es_envase_retornable'],
                'controla_lote'        => (bool) ($l['item_controla_lote'] ?? false),
                'costo_referencial'    => (float) $l['item_costo_referencial'],
                'notas'                => (string) ($l['notas'] ?? ''),
                'unidades'             => $unidades,
            ];
        }, $lineasRaw);

        return [
            'ok'      => true,
            'message' => 'Detalle de receta obtenido.',
            'data'    => [
                'receta' => [
                    'id'                         => (int) $receta['id'],
                    'codigo'                     => (string) $receta['codigo'],
                    'nombre'                     => (string) $receta['nombre'],
                    'item_id'                    => (int) $receta['item_id'],
                    'item_sku'                   => (string) $receta['item_sku'],
                    'item_nombre'                => (string) $receta['item_nombre'],
                    'item_tipo'                  => (string) $receta['item_tipo'],
                    'item_controla_lote'         => (bool) ($receta['item_controla_lote'] ?? false),
                    'item_unidades'              => $unidadesPt,
                    'version'                    => (int) $receta['version'],
                    'es_vigente'                 => (bool) $receta['es_vigente'],
                    'rendimiento_cantidad'       => (float) $receta['rendimiento_cantidad'],
                    'rendimiento_unidad_id'      => (int) $receta['rendimiento_unidad_id'],
                    'rendimiento_item_unidad_id' => $receta['rendimiento_item_unidad_id'] !== null ? (int) $receta['rendimiento_item_unidad_id'] : null,
                    'rendimiento_unidad_abrev'   => (string) $receta['rendimiento_unidad_abrev'],
                    'rendimiento_cantidad_base'  => (float) $receta['rendimiento_cantidad_base'],
                    'tiempo_estimado_minutos'    => $receta['tiempo_estimado_minutos'] !== null ? (int) $receta['tiempo_estimado_minutos'] : null,
                    'tiempo_estimado_base'       => (string) ($receta['tiempo_estimado_base'] ?? 'LOTE'),
                    'item_unidad_base_abrev'     => (string) $receta['item_unidad_base_abrev'],
                    'receta_origen_id'           => $receta['receta_origen_id'] !== null ? (int) $receta['receta_origen_id'] : null,
                    'receta_origen_codigo'       => (string) ($receta['receta_origen_codigo'] ?? ''),
                    'descripcion'                => (string) ($receta['descripcion'] ?? ''),
                    'estado'                     => (string) $receta['estado'],
                    'referencias_total'          => $refs['total'],
                ],
                'lineas' => $lineas,
            ],
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function buscarParaSelector(int $empresaId, string $q = '', int $limit = 20, bool $soloVigentes = false): array
    {
        $filas = $this->repository->buscarParaSelector($empresaId, $q, $limit, $soloVigentes);

        return array_map(static fn (array $r): array => [
            'value'                     => (string) $r['id'],
            'label'                     => sprintf('%s — %s (v%d)', (string) $r['codigo'], (string) $r['item_nombre'], (int) $r['version']),
            'sublabel'                  => sprintf(
                '%s · Rinde %s %s%s',
                (string) $r['nombre'],
                rtrim(rtrim(number_format((float) $r['rendimiento_cantidad'], 2, '.', ''), '0'), '.'),
                (string) $r['rendimiento_unidad_abrev'],
                !empty($r['es_vigente']) ? ' · Vigente' : ''
            ),
            'item_id'                   => (int) $r['item_id'],
            'version'                   => (int) $r['version'],
            'es_vigente'                => (bool) $r['es_vigente'],
            'rendimiento_cantidad'      => (float) $r['rendimiento_cantidad'],
            'rendimiento_unidad_abrev'  => (string) $r['rendimiento_unidad_abrev'],
            'rendimiento_cantidad_base' => (float) $r['rendimiento_cantidad_base'],
            'tiempo_estimado_minutos'   => $r['tiempo_estimado_minutos'] !== null ? (int) $r['tiempo_estimado_minutos'] : null,
            'tiempo_estimado_base'      => (string) ($r['tiempo_estimado_base'] ?? 'LOTE'),
            'item_controla_lote'        => (bool) ($r['item_controla_lote'] ?? false),
            'item_unidad_base_abrev'    => (string) $r['item_unidad_base_abrev'],
            'insumos_count'             => (int) ($r['insumos_count'] ?? 0),
        ], $filas);
    }

    /**
     * @param array<string, mixed> $data
     * @return array{ok: bool, message: string, errors: array<string, string>, data: array<string, mixed>}
     */
    public function crear(int $empresaId, array $data, int $actorId): array
    {
        if ((string) $data['codigo'] !== '' && $this->repository->existeCodigo($empresaId, (string) $data['codigo'])) {
            return [
                'ok'      => false,
                'message' => 'Ya existe una receta con este código.',
                'errors'  => ['codigo' => 'Código duplicado.'],
                'data'    => [],
            ];
        }

        try {
            $preparado = $this->prepararYValidarReceta($empresaId, $data);
        } catch (DomainException $e) {
            return ['ok' => false, 'message' => $e->getMessage(), 'errors' => ['lineas' => $e->getMessage()], 'data' => []];
        }

        $this->pdo->beginTransaction();
        try {
            $version = $this->repository->obtenerSiguienteVersion($empresaId, (int) $preparado['item_id']);
            if ($preparado['codigo'] === '') {
                $baseSku = preg_replace('/[^A-Z0-9._-]+/', '', strtoupper((string) $preparado['item_sku'])) ?: ('IT' . $preparado['item_id']);
                $sufijo = $version > 1 ? '-V' . $version : '';
                $codigoAuto = substr('REC-' . $baseSku, 0, max(1, 40 - strlen($sufijo))) . $sufijo;
                $intento = 1;
                while ($this->repository->existeCodigo($empresaId, $codigoAuto) && $intento < 50) {
                    $suf = '-V' . ($version + $intento);
                    $codigoAuto = substr('REC-' . $baseSku, 0, max(1, 40 - strlen($suf))) . $suf;
                    $intento++;
                }
                $preparado['codigo'] = $codigoAuto;
            }
            if ($preparado['nombre'] === '') {
                $preparado['nombre'] = mb_strtoupper(trim((string) $preparado['item_nombre']), 'UTF-8');
            }
            if ($preparado['es_vigente'] && $preparado['estado'] === 'ACTIVO') {
                $this->repository->desmarcarVigentePorItem($empresaId, (int) $preparado['item_id']);
            }

            $nuevoId = $this->repository->crear([
                'empresa_id'                 => $empresaId,
                'item_id'                    => $preparado['item_id'],
                'codigo'                     => $preparado['codigo'],
                'nombre'                     => $preparado['nombre'],
                'version'                    => $version,
                'es_vigente'                 => $preparado['es_vigente'],
                'rendimiento_cantidad'       => number_format((float) $preparado['rendimiento_cantidad'], 4, '.', ''),
                'rendimiento_unidad_id'      => $preparado['rendimiento_unidad_id'],
                'rendimiento_item_unidad_id' => $preparado['rendimiento_item_unidad_id'],
                'rendimiento_cantidad_base'  => number_format((float) $preparado['rendimiento_cantidad_base'], 4, '.', ''),
                'tiempo_estimado_minutos'    => $preparado['tiempo_estimado_minutos'],
                'tiempo_estimado_base'       => $preparado['tiempo_estimado_base'],
                'descripcion'                => $preparado['descripcion'],
                'estado'                     => $preparado['estado'],
                'created_by'                 => $actorId,
            ]);

            $this->repository->sincronizarItems($nuevoId, $empresaId, $preparado['lineas']);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $this->auditLogger->registrar(
            'CREAR_RECETA',
            'recetas',
            $nuevoId,
            null,
            [
                'codigo'     => $preparado['codigo'],
                'nombre'     => $preparado['nombre'],
                'item_id'    => $preparado['item_id'],
                'version'    => $version,
                'es_vigente' => $preparado['es_vigente'],
                'insumos'    => count($preparado['lineas']),
            ],
            $actorId,
            $empresaId
        );

        return [
            'ok'      => true,
            'message' => sprintf('Receta %s (v%d) registrada correctamente.', (string) $preparado['codigo'], $version),
            'errors'  => [],
            'data'    => ['id' => $nuevoId, 'version' => $version],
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
            return ['ok' => false, 'message' => 'La receta solicitada no existe.', 'errors' => ['id' => 'No encontrada.'], 'data' => []];
        }

        $refs = $this->repository->contarReferencias($id, $empresaId);
        $codigoActual = (string) $actual['codigo'];
        $codigoSolicitado = (string) $data['codigo'] !== '' ? (string) $data['codigo'] : $codigoActual;
        if ($refs['total'] > 0 && $codigoSolicitado !== $codigoActual) {
            return [
                'ok'      => false,
                'message' => 'El código está bloqueado porque esta receta ya tiene versiones derivadas u órdenes vinculadas.',
                'errors'  => ['codigo' => 'Código bloqueado por uso operativo.'],
                'data'    => [],
            ];
        }
        if ($this->repository->existeCodigo($empresaId, $codigoSolicitado, $id)) {
            return ['ok' => false, 'message' => 'Este código de receta ya está en uso.', 'errors' => ['codigo' => 'Código duplicado.'], 'data' => []];
        }
        $data['codigo'] = $codigoSolicitado;

        try {
            $preparado = $this->prepararYValidarReceta($empresaId, $data);
        } catch (DomainException $e) {
            return ['ok' => false, 'message' => $e->getMessage(), 'errors' => ['lineas' => $e->getMessage()], 'data' => []];
        }
        if ($preparado['nombre'] === '') {
            $preparado['nombre'] = mb_strtoupper(trim((string) $preparado['item_nombre']), 'UTF-8');
        }

        $this->pdo->beginTransaction();
        try {
            if ($preparado['es_vigente'] && (string) $actual['estado'] === 'ACTIVO') {
                $this->repository->desmarcarVigentePorItem($empresaId, (int) $preparado['item_id'], $id);
            }

            $this->repository->actualizar($id, $empresaId, [
                'item_id'                    => $preparado['item_id'],
                'codigo'                     => $refs['total'] > 0 ? $codigoActual : $preparado['codigo'],
                'nombre'                     => $preparado['nombre'],
                'es_vigente'                 => $preparado['es_vigente'],
                'rendimiento_cantidad'       => number_format((float) $preparado['rendimiento_cantidad'], 4, '.', ''),
                'rendimiento_unidad_id'      => $preparado['rendimiento_unidad_id'],
                'rendimiento_item_unidad_id' => $preparado['rendimiento_item_unidad_id'],
                'rendimiento_cantidad_base'  => number_format((float) $preparado['rendimiento_cantidad_base'], 4, '.', ''),
                'tiempo_estimado_minutos'    => $preparado['tiempo_estimado_minutos'],
                'tiempo_estimado_base'       => $preparado['tiempo_estimado_base'],
                'descripcion'                => $preparado['descripcion'],
                'updated_by'                 => $actorId,
            ]);

            $this->repository->sincronizarItems($id, $empresaId, $preparado['lineas']);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $this->auditLogger->registrar(
            'EDITAR_RECETA',
            'recetas',
            $id,
            ['codigo' => $actual['codigo'], 'nombre' => $actual['nombre'], 'es_vigente' => (bool) $actual['es_vigente']],
            ['codigo' => $preparado['codigo'], 'nombre' => $preparado['nombre'], 'es_vigente' => $preparado['es_vigente'], 'insumos' => count($preparado['lineas'])],
            $actorId,
            $empresaId
        );

        return ['ok' => true, 'message' => 'Receta actualizada correctamente.', 'errors' => [], 'data' => ['id' => $id]];
    }

    /**
     * Clona una receta existente generando una nueva versión correlativa para el mismo producto.
     *
     * @param array<string, mixed> $data
     * @return array{ok: bool, message: string, errors: array<string, string>, data: array<string, mixed>}
     */
    public function clonar(int $empresaId, array $data, int $actorId): array
    {
        $origenId = (int) $data['receta_origen_id'];
        $origen = $this->repository->buscarPorId($origenId, $empresaId);
        if ($origen === null) {
            return ['ok' => false, 'message' => 'La receta base a clonar no existe.', 'errors' => ['id' => 'No encontrada.'], 'data' => []];
        }

        $lineasOrigen = $this->repository->listarItems($origenId, $empresaId);
        $marcarVigente = !empty($data['marcar_vigente']);
        if ($marcarVigente && (empty($lineasOrigen) || (float) $origen['rendimiento_cantidad'] <= 0)) {
            return [
                'ok'      => false,
                'message' => 'No se puede marcar vigente una receta sin insumos o con rendimiento menor o igual a 0.',
                'errors'  => ['marcar_vigente' => 'Receta incompleta.'],
                'data'    => [],
            ];
        }

        $itemId = (int) $origen['item_id'];
        $nuevaVersion = $this->repository->obtenerSiguienteVersion($empresaId, $itemId);

        $codigoNuevo = (string) ($data['codigo'] ?? '');
        if ($codigoNuevo === '') {
            $baseCod = preg_replace('/-V\d+$/', '', (string) $origen['codigo']) ?? (string) $origen['codigo'];
            $sufijo = '-V' . $nuevaVersion;
            $codigoNuevo = substr($baseCod, 0, max(1, 40 - strlen($sufijo))) . $sufijo;
            // Garantizar unicidad si el código ya existe
            $intento = 1;
            while ($this->repository->existeCodigo($empresaId, $codigoNuevo) && $intento < 20) {
                $sufijo = '-V' . $nuevaVersion . '-' . $intento;
                $codigoNuevo = substr($baseCod, 0, max(1, 40 - strlen($sufijo))) . $sufijo;
                $intento++;
            }
        } elseif ($this->repository->existeCodigo($empresaId, $codigoNuevo)) {
            return ['ok' => false, 'message' => 'Ya existe una receta con el código indicado.', 'errors' => ['codigo' => 'Código duplicado.'], 'data' => []];
        }

        $nombreNuevo = (string) ($data['nombre'] ?? '');
        if ($nombreNuevo === '') {
            $nombreNuevo = (string) $origen['nombre'];
        }

        $this->pdo->beginTransaction();
        try {
            if ($marcarVigente) {
                $this->repository->desmarcarVigentePorItem($empresaId, $itemId);
            }

            $nuevoId = $this->repository->crear([
                'empresa_id'                 => $empresaId,
                'item_id'                    => $itemId,
                'codigo'                     => $codigoNuevo,
                'nombre'                     => $nombreNuevo,
                'version'                    => $nuevaVersion,
                'es_vigente'                 => $marcarVigente,
                'rendimiento_cantidad'       => (string) $origen['rendimiento_cantidad'],
                'rendimiento_unidad_id'      => (int) $origen['rendimiento_unidad_id'],
                'rendimiento_item_unidad_id' => $origen['rendimiento_item_unidad_id'] !== null ? (int) $origen['rendimiento_item_unidad_id'] : null,
                'rendimiento_cantidad_base'  => (string) $origen['rendimiento_cantidad_base'],
                'tiempo_estimado_minutos'    => $origen['tiempo_estimado_minutos'] !== null ? (int) $origen['tiempo_estimado_minutos'] : null,
                'tiempo_estimado_base'       => (string) ($origen['tiempo_estimado_base'] ?? 'LOTE'),
                'receta_origen_id'           => $origenId,
                'descripcion'                => $origen['descripcion'],
                'estado'                     => empty($lineasOrigen) ? 'INACTIVO' : 'ACTIVO',
                'created_by'                 => $actorId,
            ]);

            $lineasClon = array_map(static fn (array $l): array => [
                'item_id'              => (int) $l['item_id'],
                'unidad_id'            => (int) $l['unidad_id'],
                'item_unidad_id'       => $l['item_unidad_id'] !== null ? (int) $l['item_unidad_id'] : null,
                'factor_conversion'    => (float) $l['factor_conversion'],
                'cantidad_requerida'   => (float) $l['cantidad_requerida'],
                'cantidad_base'        => (float) $l['cantidad_base'],
                'porcentaje_merma'     => (float) $l['porcentaje_merma'],
                'es_envase_retornable' => (bool) $l['es_envase_retornable'],
                'notas'                => (string) ($l['notas'] ?? ''),
            ], $lineasOrigen);

            $this->repository->sincronizarItems($nuevoId, $empresaId, $lineasClon);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $this->auditLogger->registrar(
            'CLONAR_RECETA',
            'recetas',
            $nuevoId,
            ['receta_origen_id' => $origenId, 'origen_codigo' => $origen['codigo']],
            ['codigo' => $codigoNuevo, 'version' => $nuevaVersion, 'es_vigente' => $marcarVigente],
            $actorId,
            $empresaId
        );

        return [
            'ok'      => true,
            'message' => sprintf('Receta clonada como %s (v%d).', $codigoNuevo, $nuevaVersion),
            'errors'  => [],
            'data'    => ['id' => $nuevoId, 'codigo' => $codigoNuevo, 'version' => $nuevaVersion],
        ];
    }

    /**
     * Activa, desactiva o marca vigente una receta validando que tenga insumos y rendimiento > 0.
     *
     * @return array{ok: bool, message: string, data: array<string, mixed>}
     */
    public function cambiarEstado(int $empresaId, int $id, string $nuevoEstado, ?bool $marcarVigente, int $actorId): array
    {
        $actual = $this->repository->buscarPorId($id, $empresaId);
        if ($actual === null) {
            return ['ok' => false, 'message' => 'La receta no existe.', 'data' => []];
        }

        $estado = strtoupper(trim($nuevoEstado)) === 'INACTIVO' ? 'INACTIVO' : 'ACTIVO';
        $esVigente = $marcarVigente ?? ($estado === 'ACTIVO' ? (bool) $actual['es_vigente'] : false);
        if ($estado === 'INACTIVO') {
            $esVigente = false;
        }

        // Regla estricta: bloquear activar o marcar vigente sin insumos o con rendimiento <= 0
        if ($estado === 'ACTIVO' || $esVigente) {
            $insumos = $this->repository->listarItems($id, $empresaId);
            if (empty($insumos)) {
                return [
                    'ok'      => false,
                    'message' => 'No se puede activar ni marcar vigente una receta sin insumos configurados.',
                    'data'    => [],
                ];
            }
            if ((float) $actual['rendimiento_cantidad'] <= 0 || (float) $actual['rendimiento_cantidad_base'] <= 0) {
                return [
                    'ok'      => false,
                    'message' => 'No se puede activar ni marcar vigente una receta con rendimiento menor o igual a 0.',
                    'data'    => [],
                ];
            }
        }

        $this->pdo->beginTransaction();
        try {
            if ($esVigente) {
                $this->repository->desmarcarVigentePorItem($empresaId, (int) $actual['item_id'], $id);
            }
            $this->repository->cambiarEstado($id, $empresaId, $estado, $esVigente, $actorId);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $this->auditLogger->registrar(
            'CAMBIAR_ESTADO_RECETA',
            'recetas',
            $id,
            ['estado' => $actual['estado'], 'es_vigente' => (bool) $actual['es_vigente']],
            ['estado' => $estado, 'es_vigente' => $esVigente, 'codigo' => $actual['codigo']],
            $actorId,
            $empresaId
        );

        return [
            'ok'      => true,
            'message' => sprintf('Receta %s actualizada correctamente.', (string) $actual['codigo']),
            'data'    => ['id' => $id, 'estado' => $estado, 'es_vigente' => $esVigente],
        ];
    }

    /**
     * @return array{ok: bool, message: string, data: array<string, mixed>}
     */
    public function eliminar(int $empresaId, int $id, int $actorId): array
    {
        $actual = $this->repository->buscarPorId($id, $empresaId);
        if ($actual === null) {
            return ['ok' => false, 'message' => 'La receta no existe o ya fue eliminada.', 'data' => []];
        }

        $refs = $this->repository->contarReferencias($id, $empresaId);
        if ($refs['total'] > 0) {
            return [
                'ok'      => false,
                'message' => sprintf(
                    'No se puede eliminar esta receta porque tiene %d referencia(s) vinculada(s). Desactívala en su lugar.',
                    $refs['total']
                ),
                'data'    => [],
            ];
        }

        $codigoOriginal = (string) $actual['codigo'];
        $sufijo = '__D' . $id;
        $codigoArchivado = substr($codigoOriginal, 0, max(1, 40 - strlen($sufijo))) . $sufijo;

        $this->pdo->beginTransaction();
        try {
            $this->repository->eliminarLogico($id, $empresaId, $codigoArchivado, $actorId);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $this->auditLogger->registrar(
            'ELIMINAR_RECETA',
            'recetas',
            $id,
            ['codigo' => $codigoOriginal, 'nombre' => $actual['nombre'], 'version' => (int) $actual['version']],
            ['eliminado_logico' => true, 'codigo_archivado' => $codigoArchivado],
            $actorId,
            $empresaId
        );

        return [
            'ok'      => true,
            'message' => sprintf('Receta %s eliminada correctamente.', $codigoOriginal),
            'data'    => ['id' => $id],
        ];
    }

    /**
     * Simulador de explosión de materiales por cantidad de lotes (NO modifica stock ni Kardex).
     * Separa insumos consumibles de envases retornables y excluye el valor patrimonial del envase del costo PT.
     *
     * @return array{ok: bool, message: string, data: array<string, mixed>}
     */
    public function simularExplosion(
        int $empresaId,
        int $usuarioId,
        int $recetaId,
        float $cantidadLotes,
        int $almacenId = 0
    ): array {
        $receta = $this->repository->buscarPorId($recetaId, $empresaId);
        if ($receta === null) {
            return ['ok' => false, 'message' => 'La receta seleccionada no existe.', 'data' => []];
        }

        $lineasRaw = $this->repository->listarItems($recetaId, $empresaId);
        if (empty($lineasRaw)) {
            return ['ok' => false, 'message' => 'La receta no tiene insumos configurados para simular.', 'data' => []];
        }

        $permitidos = $this->obtenerAlmacenesPermitidos($usuarioId, $empresaId);
        $idsPermitidos = array_map(static fn (array $a): int => (int) $a['id'], $permitidos);
        if ($almacenId > 0 && !in_array($almacenId, $idsPermitidos, true)) {
            return ['ok' => false, 'message' => 'No tienes acceso al almacén seleccionado.', 'data' => []];
        }

        $consumibleIds = [];
        $envaseIds = [];
        foreach ($lineasRaw as $l) {
            if (!empty($l['es_envase_retornable']) || !empty($l['item_es_envase_retornable'])) {
                $envaseIds[] = (int) $l['item_id'];
            } else {
                $consumibleIds[] = (int) $l['item_id'];
            }
        }

        $stockBatch = $this->repository->obtenerStockBatchParaSimulacion($empresaId, $consumibleIds, $idsPermitidos, $almacenId);
        $envasesBatch = $this->repository->obtenerEnvasesBatchParaSimulacion($empresaId, $envaseIds, $idsPermitidos, $almacenId);

        $produccionTotalBase = round((float) $receta['rendimiento_cantidad_base'] * $cantidadLotes, 4);
        $insumosConsumibles = [];
        $envasesRetornables = [];
        $costoNetoTotal = 0.0;
        $costoMermaTotal = 0.0;
        $tieneFaltantes = false;

        foreach ($lineasRaw as $l) {
            $itemId = (int) $l['item_id'];
            $esEnvase = !empty($l['es_envase_retornable']) || !empty($l['item_es_envase_retornable']);
            $cantNeta = round((float) $l['cantidad_base'] * $cantidadLotes, 4);
            $mermaPct = (float) $l['porcentaje_merma'];
            $cantMerma = $esEnvase ? 0.0 : round($cantNeta * ($mermaPct / 100), 4);
            $cantTotal = round($cantNeta + $cantMerma, 4);

            if ($esEnvase) {
                $env = $envasesBatch[$itemId] ?? ['vacios_disponibles' => 0.0, 'llenos' => 0.0, 'vacios_por_lavar' => 0.0];
                $disp = (float) $env['vacios_disponibles'];
                $faltante = max(0.0, round($cantTotal - $disp, 4));
                if ($faltante > 0.00001) {
                    $tieneFaltantes = true;
                }

                $envasesRetornables[] = [
                    'item_id'            => $itemId,
                    'sku'                => (string) $l['item_sku'],
                    'nombre'             => (string) $l['item_nombre'],
                    'unidad_abrev'       => (string) $l['unidad_base_abrev'],
                    'cantidad_requerida' => $cantTotal,
                    'vacios_disponibles' => $disp,
                    'vacios_por_lavar'   => (float) $env['vacios_por_lavar'],
                    'faltante'           => $faltante,
                    'suficiente'         => $faltante <= 0.00001,
                ];
                continue;
            }

            $st = $stockBatch[$itemId] ?? ['stock' => 0.0, 'valor_total' => 0.0];
            $disp = (float) $st['stock'];
            $costoProm = $disp > 0 ? ((float) $st['valor_total'] / $disp) : 0.0;
            $costoUnitRef = $costoProm > 0 ? round($costoProm, 4) : (float) $l['item_costo_referencial'];
            $costoNeto = round($cantNeta * $costoUnitRef, 2);
            $costoMerma = round($cantMerma * $costoUnitRef, 2);
            $costoLinea = round($costoNeto + $costoMerma, 2);
            $faltante = !empty($l['item_controla_stock']) ? max(0.0, round($cantTotal - $disp, 4)) : 0.0;
            if ($faltante > 0.00001) {
                $tieneFaltantes = true;
            }

            $costoNetoTotal += $costoNeto;
            $costoMermaTotal += $costoMerma;

            $insumosConsumibles[] = [
                'item_id'              => $itemId,
                'sku'                  => (string) $l['item_sku'],
                'nombre'               => (string) $l['item_nombre'],
                'unidad_abrev'         => (string) $l['unidad_base_abrev'],
                'controla_stock'       => (bool) $l['item_controla_stock'],
                'cantidad_neta'        => $cantNeta,
                'porcentaje_merma'     => $mermaPct,
                'cantidad_merma'       => $cantMerma,
                'cantidad_total'       => $cantTotal,
                'stock_disponible'     => $disp,
                'faltante'             => $faltante,
                'suficiente'           => $faltante <= 0.00001,
                'costo_unitario_ref'   => $costoUnitRef,
                'costo_estimado_neto'  => $costoNeto,
                'costo_estimado_merma' => $costoMerma,
                'costo_estimado_total' => $costoLinea,
            ];
        }

        $costoTotalEstimado = round($costoNetoTotal + $costoMermaTotal, 2);
        $costoUnitarioPtEstimado = $produccionTotalBase > 0
            ? round($costoTotalEstimado / $produccionTotalBase, 4)
            : 0.0;

        return [
            'ok'      => true,
            'message' => 'Simulación de explosión de materiales calculada.',
            'data'    => [
                'receta' => [
                    'id'                       => (int) $receta['id'],
                    'codigo'                   => (string) $receta['codigo'],
                    'nombre'                   => (string) $receta['nombre'],
                    'version'                  => (int) $receta['version'],
                    'item_nombre'              => (string) $receta['item_nombre'],
                    'item_unidad_base_abrev'   => (string) $receta['item_unidad_base_abrev'],
                    'rendimiento_cantidad'     => (float) $receta['rendimiento_cantidad'],
                    'rendimiento_unidad_abrev' => (string) $receta['rendimiento_unidad_abrev'],
                    'rendimiento_base'         => (float) $receta['rendimiento_cantidad_base'],
                ],
                'parametros' => [
                    'cantidad_lotes'        => $cantidadLotes,
                    'almacen_id'            => $almacenId,
                    'produccion_total_base' => $produccionTotalBase,
                ],
                'resumen' => [
                    'tiene_faltantes'            => $tieneFaltantes,
                    'costo_neto_insumos'         => round($costoNetoTotal, 2),
                    'costo_merma_estimada'       => round($costoMermaTotal, 2),
                    'costo_total_estimado'       => $costoTotalEstimado,
                    'costo_unitario_pt_estimado' => $costoUnitarioPtEstimado,
                ],
                'insumos_consumibles' => $insumosConsumibles,
                'envases_retornables' => $envasesRetornables,
            ],
        ];
    }

    /**
     * Valida producto terminado, unidades/conversiones (reutilizando KardexService::resolverConversion)
     * e insumos de la receta.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function prepararYValidarReceta(int $empresaId, array $data): array
    {
        $itemPt = $this->itemRepo->buscarPorId((int) $data['item_id'], $empresaId);
        if ($itemPt === null || ($itemPt['estado'] ?? '') !== 'ACTIVO') {
            throw new DomainException('El producto terminado seleccionado no existe o está inactivo.');
        }

        $convRend = $this->kardexService->resolverConversion(
            $itemPt,
            (int) $data['rendimiento_unidad_id'],
            $data['rendimiento_item_unidad_id'],
            $empresaId,
            0
        );
        $rendCant = (float) $data['rendimiento_cantidad'];
        $rendBase = round($rendCant * $convRend['factor'], 4);
        if ($rendBase <= 0) {
            throw new DomainException('El rendimiento convertido a unidad base debe ser mayor a 0.');
        }

        $lineasProcesadas = [];
        foreach ($data['lineas'] as $idx => $ln) {
            $nLinea = $idx + 1;
            $itemIns = $this->itemRepo->buscarPorId((int) $ln['item_id'], $empresaId);
            if ($itemIns === null || ($itemIns['estado'] ?? '') !== 'ACTIVO') {
                throw new DomainException(sprintf('Línea %d: el insumo seleccionado no existe o está inactivo.', $nLinea));
            }

            $convIns = $this->kardexService->resolverConversion(
                $itemIns,
                (int) $ln['unidad_id'],
                $ln['item_unidad_id'],
                $empresaId,
                $nLinea
            );

            $cantReq = (float) $ln['cantidad_requerida'];
            $cantBase = round($cantReq * $convIns['factor'], 4);
            if ($cantBase <= 0) {
                throw new DomainException(sprintf('Línea %d (%s): la cantidad convertida debe ser mayor a 0.', $nLinea, (string) $itemIns['sku']));
            }

            $esEnvase = (bool) ($itemIns['es_envase_retornable'] ?? false);

            $lineasProcesadas[] = [
                'item_id'              => (int) $itemIns['id'],
                'unidad_id'            => $convIns['unidad_id'],
                'item_unidad_id'       => $convIns['origen'] === 'ITEM' ? $ln['item_unidad_id'] : null,
                'factor_conversion'    => $convIns['factor'],
                'cantidad_requerida'   => $cantReq,
                'cantidad_base'        => $cantBase,
                'porcentaje_merma'     => $esEnvase ? 0.0 : (float) $ln['porcentaje_merma'],
                'es_envase_retornable' => $esEnvase,
                'notas'                => (string) ($ln['notas'] ?? ''),
            ];
        }

        $estado = (string) ($data['estado'] ?? 'ACTIVO');
        $esVigente = !empty($data['es_vigente']);
        if (empty($lineasProcesadas) && ($estado === 'ACTIVO' || $esVigente)) {
            throw new DomainException('Una receta sin insumos no puede activarse ni marcarse como vigente.');
        }

        return [
            'codigo'                     => (string) $data['codigo'],
            'nombre'                     => (string) $data['nombre'],
            'item_id'                    => (int) $itemPt['id'],
            'item_sku'                   => (string) $itemPt['sku'],
            'item_nombre'                => (string) $itemPt['nombre'],
            'rendimiento_cantidad'       => $rendCant,
            'rendimiento_unidad_id'      => $convRend['unidad_id'],
            'rendimiento_item_unidad_id' => $convRend['origen'] === 'ITEM' ? $data['rendimiento_item_unidad_id'] : null,
            'rendimiento_cantidad_base'  => $rendBase,
            'tiempo_estimado_minutos'    => $data['tiempo_estimado_minutos'] ?? null,
            'tiempo_estimado_base'       => (string) ($data['tiempo_estimado_base'] ?? 'LOTE'),
            'es_vigente'                 => $esVigente,
            'estado'                     => $estado,
            'descripcion'                => $data['descripcion'],
            'lineas'                     => $lineasProcesadas,
        ];
    }

    /**
     * @param array<string, mixed> $item
     * @param array<int, array<string, mixed>> $conversiones
     * @return array<int, array<string, mixed>>
     */
    private function construirOpcionesUnidades(array $item, array $conversiones): array
    {
        $lista = [
            [
                'item_unidad_id'    => null,
                'unidad_id'         => (int) $item['unidad_base_id'],
                'codigo'            => (string) ($item['unidad_codigo'] ?? ''),
                'nombre'            => (string) ($item['unidad_nombre'] ?? ''),
                'etiqueta'          => '',
                'abreviatura'       => (string) ($item['unidad_abrev'] ?? ''),
                'factor_conversion' => 1.0,
                'es_base'           => true,
            ],
        ];

        foreach ($conversiones as $c) {
            $lista[] = [
                'item_unidad_id'    => (int) $c['id'],
                'unidad_id'         => (int) $c['unidad_id'],
                'codigo'            => (string) ($c['unidad_codigo'] ?? ''),
                'nombre'            => (string) ($c['unidad_nombre'] ?? ''),
                'etiqueta'          => (string) ($c['etiqueta'] ?? ''),
                'abreviatura'       => (string) ($c['unidad_abrev'] ?? ''),
                'factor_conversion' => (float) $c['factor_conversion'],
                'es_base'           => false,
            ];
        }

        return $lista;
    }
}
