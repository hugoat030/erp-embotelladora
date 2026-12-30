<?php

declare(strict_types=1);

namespace App\Services\Almacen;

use App\Core\Database;
use App\Repositories\Almacen\EnvaseRetornableRepository;
use App\Repositories\Almacen\ItemRepository;
use App\Repositories\Configuracion\AlmacenRepository;
use App\Repositories\Terceros\TerceroRepository;
use App\Services\Seguridad\AuditLogger;
use DomainException;
use PDO;
use Throwable;

class EnvaseRetornableService
{
    public const EVENTO_META = [
        'INGRESO_NUEVOS'     => ['etiqueta' => 'Ingreso de envases nuevos', 'badge' => 'success'],
        'LLENADO'            => ['etiqueta' => 'Llenado en planta (Vacío → Lleno)', 'badge' => 'success'],
        'REVERSION_LLENADO'  => ['etiqueta' => 'Reversión de llenado (Lleno → Vacío)', 'badge' => 'warning'],
        'ENTREGA_TERCERO'    => ['etiqueta' => 'Entrega a cliente / distribuidor', 'badge' => 'info'],
        'DEVOLUCION_TERCERO' => ['etiqueta' => 'Devolución desde cliente / distribuidor', 'badge' => 'info'],
        'LAVADO'             => ['etiqueta' => 'Lavado y sanitizado (Por lavar → Disp.)', 'badge' => 'success'],
        'MARCAR_DANADO'      => ['etiqueta' => 'Marcar envases dañados', 'badge' => 'warning'],
        'BAJA_DANADOS'       => ['etiqueta' => 'Baja definitiva de dañados', 'badge' => 'danger'],
    ];

    public const ESTADO_ETIQUETAS = [
        'EXTERNO'          => 'Externo / Baja',
        'TERCERO'          => 'En tercero',
        'LLENO'            => 'Lleno',
        'VACIO_DISPONIBLE' => 'Vacío disponible',
        'VACIO_POR_LAVAR'  => 'Vacío por lavar',
        'DANADO'           => 'Dañado',
    ];

    private PDO $pdo;
    private EnvaseRetornableRepository $repository;
    private AlmacenRepository $almacenRepo;
    private ItemRepository $itemRepo;
    private TerceroRepository $terceroRepo;
    private AuditLogger $auditLogger;

    public function __construct(
        ?EnvaseRetornableRepository $repository = null,
        ?AlmacenRepository $almacenRepo = null,
        ?ItemRepository $itemRepo = null,
        ?TerceroRepository $terceroRepo = null,
        ?AuditLogger $auditLogger = null,
        ?PDO $pdo = null
    ) {
        $this->pdo = $pdo ?? Database::getConnection();
        $this->repository = $repository ?? new EnvaseRetornableRepository($this->pdo);
        $this->almacenRepo = $almacenRepo ?? new AlmacenRepository($this->pdo);
        $this->itemRepo = $itemRepo ?? new ItemRepository($this->pdo);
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
    public function listarSaldosAlmacen(int $empresaId, int $usuarioId, array $filtros, int $page, int $perPage): array
    {
        $ids = array_map(static fn (array $a): int => (int) $a['id'], $this->obtenerAlmacenesPermitidos($usuarioId, $empresaId));
        $res = $this->repository->paginarSaldosAlmacen($empresaId, $ids, $filtros, $page, $perPage);

        $items = array_map(static function (array $r): array {
            $llenos = (float) $r['cantidad_llenos'];
            $vDisp = (float) $r['cantidad_vacios_disponibles'];
            $vLav = (float) $r['cantidad_vacios_por_lavar'];
            $dan = (float) $r['cantidad_danados'];

            return [
                'id'                          => (int) $r['id'],
                'almacen_id'                  => (int) $r['almacen_id'],
                'almacen_codigo'              => (string) $r['almacen_codigo'],
                'almacen_nombre'              => (string) $r['almacen_nombre'],
                'item_id'                     => (int) $r['item_id'],
                'sku'                         => (string) $r['sku'],
                'item_nombre'                 => (string) $r['item_nombre'],
                'unidad_abrev'                => (string) $r['unidad_abrev'],
                'cantidad_llenos'             => $llenos,
                'cantidad_vacios_disponibles' => $vDisp,
                'cantidad_vacios_por_lavar'   => $vLav,
                'cantidad_danados'            => $dan,
                'total_almacen'               => $llenos + $vDisp + $vLav + $dan,
            ];
        }, $res['items']);

        return ['items' => $items, 'meta' => $res['meta'], 'resumen' => $res['resumen']];
    }

    /**
     * @param array<string, mixed> $filtros
     * @return array<string, mixed>
     */
    public function listarSaldosTerceros(int $empresaId, array $filtros, int $page, int $perPage): array
    {
        $res = $this->repository->paginarSaldosTerceros($empresaId, $filtros, $page, $perPage);
        $items = array_map(static fn (array $r): array => [
            'id'                   => (int) $r['id'],
            'tercero_id'           => (int) $r['tercero_id'],
            'tipo_documento'       => (string) $r['tipo_documento'],
            'numero_documento'     => (string) $r['numero_documento'],
            'tercero_nombre'       => (string) $r['tercero_nombre'],
            'tercero_telefono'     => (string) ($r['tercero_telefono'] ?? ''),
            'item_id'              => (int) $r['item_id'],
            'sku'                  => (string) $r['sku'],
            'item_nombre'          => (string) $r['item_nombre'],
            'unidad_abrev'         => (string) $r['unidad_abrev'],
            'cantidad_en_poder'    => (float) $r['cantidad_en_poder'],
            'ultimo_movimiento_at' => $r['ultimo_movimiento_at'] !== null ? (string) $r['ultimo_movimiento_at'] : null,
        ], $res['items']);

        return ['items' => $items, 'meta' => $res['meta']];
    }

    /**
     * @param array<string, mixed> $filtros
     * @return array<string, mixed>
     */
    public function listarMovimientos(int $empresaId, int $usuarioId, array $filtros, int $page, int $perPage): array
    {
        $ids = array_map(static fn (array $a): int => (int) $a['id'], $this->obtenerAlmacenesPermitidos($usuarioId, $empresaId));
        $res = $this->repository->paginarMovimientos($empresaId, $ids, $filtros, $page, $perPage);

        $items = array_map(static function (array $r): array {
            $ev = (string) $r['tipo_evento'];
            $meta = self::EVENTO_META[$ev] ?? ['etiqueta' => $ev, 'badge' => 'info'];
            $orig = (string) $r['estado_origen'];
            $dest = (string) $r['estado_destino'];

            return [
                'id'                   => (int) $r['id'],
                'fecha_movimiento'     => (string) $r['fecha_movimiento'],
                'almacen_codigo'       => (string) $r['almacen_codigo'],
                'almacen_nombre'       => (string) $r['almacen_nombre'],
                'sku'                  => (string) $r['sku'],
                'item_nombre'          => (string) $r['item_nombre'],
                'unidad_abrev'         => (string) $r['unidad_abrev'],
                'tercero_nombre'       => (string) ($r['tercero_nombre'] ?? ''),
                'tipo_evento'          => $ev,
                'evento_etiqueta'      => $meta['etiqueta'],
                'evento_badge'         => $meta['badge'],
                'estado_origen_label'  => self::ESTADO_ETIQUETAS[$orig] ?? $orig,
                'estado_destino_label' => self::ESTADO_ETIQUETAS[$dest] ?? $dest,
                'cantidad'             => (float) $r['cantidad'],
                'documento_referencia' => (string) ($r['documento_referencia'] ?? ''),
                'motivo'               => (string) $r['motivo'],
                'actor_usuario'        => (string) ($r['actor_usuario'] ?? ''),
            ];
        }, $res['items']);

        return ['items' => $items, 'meta' => $res['meta']];
    }

    /**
     * Ejecuta atómicamente una transición de estado de envases retornables (con bloqueo `FOR UPDATE`
     * y validación estricta de saldos suficientes en almacén y/o tercero).
     *
     * @param array<string, mixed> $data
     * @return array{ok: bool, message: string, errors: array<string, string>, data: array<string, mixed>}
     */
    public function registrarEvento(int $empresaId, int $usuarioId, array $data): array
    {
        $permitidos = $this->obtenerAlmacenesPermitidos($usuarioId, $empresaId);
        $idsPermitidos = array_map(static fn (array $a): int => (int) $a['id'], $permitidos);
        $almacenId = (int) $data['almacen_id'];
        if (!in_array($almacenId, $idsPermitidos, true)) {
            return [
                'ok'      => false,
                'message' => 'No tienes autorización sobre el almacén seleccionado.',
                'errors'  => ['almacen_id' => 'Almacén no autorizado.'],
                'data'    => [],
            ];
        }

        $item = $this->itemRepo->buscarPorId((int) $data['item_id'], $empresaId);
        if ($item === null || ($item['estado'] ?? '') !== 'ACTIVO') {
            return ['ok' => false, 'message' => 'El ítem no existe o está inactivo.', 'errors' => ['item_id' => 'Ítem inválido.'], 'data' => []];
        }
        if (!(bool) $item['es_envase_retornable']) {
            return [
                'ok'      => false,
                'message' => sprintf('El ítem %s no está marcado como envase retornable.', (string) $item['sku']),
                'errors'  => ['item_id' => 'Debe ser un envase retornable.'],
                'data'    => [],
            ];
        }

        $terceroId = $data['tercero_id'] !== null ? (int) $data['tercero_id'] : null;
        if ($terceroId !== null) {
            $ter = $this->terceroRepo->buscarPorId($terceroId, $empresaId);
            if ($ter === null || ($ter['estado'] ?? '') !== 'ACTIVO') {
                return ['ok' => false, 'message' => 'El cliente o distribuidor seleccionado no existe o está inactivo.', 'errors' => ['tercero_id' => 'Tercero inválido.'], 'data' => []];
            }
        }

        $evento = (string) $data['tipo_evento'];
        $cantidad = (float) $data['cantidad'];
        $ahora = date('Y-m-d H:i:s');

        $manejaTx = !$this->pdo->inTransaction();
        if ($manejaTx) {
            $this->pdo->beginTransaction();
        }
        try {
            $saldoAlm = $this->repository->bloquearOInicializarSaldoAlmacen($empresaId, $almacenId, (int) $item['id'], $usuarioId);
            $estadoOrigen = 'EXTERNO';
            $estadoDestino = 'VACIO_DISPONIBLE';

            switch ($evento) {
                case 'INGRESO_NUEVOS':
                    $estadoOrigen = 'EXTERNO';
                    $estadoDestino = 'VACIO_DISPONIBLE';
                    $saldoAlm['cantidad_vacios_disponibles'] = round($saldoAlm['cantidad_vacios_disponibles'] + $cantidad, 4);
                    break;

                case 'LLENADO':
                    $estadoOrigen = 'VACIO_DISPONIBLE';
                    $estadoDestino = 'LLENO';
                    $this->validarDisponible($saldoAlm['cantidad_vacios_disponibles'], $cantidad, 'vacíos disponibles');
                    $saldoAlm['cantidad_vacios_disponibles'] = round($saldoAlm['cantidad_vacios_disponibles'] - $cantidad, 4);
                    $saldoAlm['cantidad_llenos'] = round($saldoAlm['cantidad_llenos'] + $cantidad, 4);
                    break;

                case 'ENTREGA_TERCERO':
                    $estadoOrigen = 'LLENO';
                    $estadoDestino = 'TERCERO';
                    $this->validarDisponible($saldoAlm['cantidad_llenos'], $cantidad, 'envases llenos');
                    $saldoAlm['cantidad_llenos'] = round($saldoAlm['cantidad_llenos'] - $cantidad, 4);

                    $saldoTer = $this->repository->bloquearOInicializarSaldoTercero($empresaId, (int) $terceroId, (int) $item['id'], $usuarioId);
                    $this->repository->actualizarSaldoTercero($saldoTer['id'], round($saldoTer['cantidad_en_poder'] + $cantidad, 4), $ahora, $usuarioId);
                    break;

                case 'DEVOLUCION_TERCERO':
                    $estadoOrigen = 'TERCERO';
                    $estadoDestino = 'VACIO_POR_LAVAR';
                    $saldoTer = $this->repository->bloquearOInicializarSaldoTercero($empresaId, (int) $terceroId, (int) $item['id'], $usuarioId);
                    $this->validarDisponible($saldoTer['cantidad_en_poder'], $cantidad, 'envases en poder del tercero');
                    $this->repository->actualizarSaldoTercero($saldoTer['id'], round($saldoTer['cantidad_en_poder'] - $cantidad, 4), $ahora, $usuarioId);
                    $saldoAlm['cantidad_vacios_por_lavar'] = round($saldoAlm['cantidad_vacios_por_lavar'] + $cantidad, 4);
                    break;

                case 'LAVADO':
                    $estadoOrigen = 'VACIO_POR_LAVAR';
                    $estadoDestino = 'VACIO_DISPONIBLE';
                    $this->validarDisponible($saldoAlm['cantidad_vacios_por_lavar'], $cantidad, 'vacíos por lavar');
                    $saldoAlm['cantidad_vacios_por_lavar'] = round($saldoAlm['cantidad_vacios_por_lavar'] - $cantidad, 4);
                    $saldoAlm['cantidad_vacios_disponibles'] = round($saldoAlm['cantidad_vacios_disponibles'] + $cantidad, 4);
                    break;

                case 'MARCAR_DANADO':
                    $estadoOrigen = (string) $data['estado_origen_manual'];
                    $estadoDestino = 'DANADO';
                    $colMap = [
                        'LLENO'            => ['campo' => 'cantidad_llenos', 'label' => 'envases llenos'],
                        'VACIO_DISPONIBLE' => ['campo' => 'cantidad_vacios_disponibles', 'label' => 'vacíos disponibles'],
                        'VACIO_POR_LAVAR'  => ['campo' => 'cantidad_vacios_por_lavar', 'label' => 'vacíos por lavar'],
                    ];
                    $cfg = $colMap[$estadoOrigen];
                    $this->validarDisponible($saldoAlm[$cfg['campo']], $cantidad, $cfg['label']);
                    $saldoAlm[$cfg['campo']] = round($saldoAlm[$cfg['campo']] - $cantidad, 4);
                    $saldoAlm['cantidad_danados'] = round($saldoAlm['cantidad_danados'] + $cantidad, 4);
                    break;

                case 'BAJA_DANADOS':
                    $estadoOrigen = 'DANADO';
                    $estadoDestino = 'EXTERNO';
                    $this->validarDisponible($saldoAlm['cantidad_danados'], $cantidad, 'envases dañados');
                    $saldoAlm['cantidad_danados'] = round($saldoAlm['cantidad_danados'] - $cantidad, 4);
                    break;
            }

            $this->repository->actualizarSaldoAlmacen($saldoAlm['id'], $saldoAlm, $usuarioId);

            $movId = $this->repository->registrarMovimiento([
                'empresa_id'           => $empresaId,
                'almacen_id'           => $almacenId,
                'item_id'              => (int) $item['id'],
                'tercero_id'           => $terceroId,
                'tipo_evento'          => $evento,
                'estado_origen'        => $estadoOrigen,
                'estado_destino'       => $estadoDestino,
                'cantidad'             => $cantidad,
                'documento_referencia' => $data['documento_referencia'],
                'motivo'               => $data['motivo'],
                'fecha_movimiento'     => $ahora,
                'created_by'           => $usuarioId,
            ]);

            if ($manejaTx) {
                $this->pdo->commit();
            }
        } catch (DomainException $e) {
            if ($manejaTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            return [
                'ok'      => false,
                'message' => $e->getMessage(),
                'errors'  => ['cantidad' => $e->getMessage()],
                'data'    => [],
            ];
        } catch (Throwable $e) {
            if ($manejaTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $this->auditLogger->registrar(
            'MOVIMIENTO_ENVASE_RETORNABLE',
            'envases_retornables',
            $movId,
            null,
            [
                'tipo_evento'    => $evento,
                'sku'            => $item['sku'],
                'almacen_id'     => $almacenId,
                'tercero_id'     => $terceroId,
                'estado_origen'  => $estadoOrigen,
                'estado_destino' => $estadoDestino,
                'cantidad'       => $cantidad,
                'motivo'         => $data['motivo'],
            ],
            $usuarioId,
            $empresaId
        );

        return [
            'ok'      => true,
            'message' => sprintf('Movimiento de envases (%s) registrado correctamente.', self::EVENTO_META[$evento]['etiqueta'] ?? $evento),
            'errors'  => [],
            'data'    => ['id' => $movId],
        ];
    }

    /**
     * Reversión controlada de llenado (LLENO -> VACIO_DISPONIBLE) usada exclusivamente
     * al anular una Orden de Producción confirmada.
     * Bloquea la operación si hubo despachos posteriores (ENTREGA_TERCERO) o si el saldo
     * actual de envases llenos es menor a la cantidad a revertir.
     *
     * @return array{ok: bool, message: string, data: array<string, mixed>}
     */
    public function revertirLlenado(
        int $empresaId,
        int $usuarioId,
        int $almacenId,
        int $itemId,
        float $cantidad,
        string $documentoReferencia,
        string $motivo,
        ?string $fechaDesde = null
    ): array {
        $item = $this->itemRepo->buscarPorId($itemId, $empresaId);
        if ($item === null || !(bool) ($item['es_envase_retornable'] ?? false)) {
            return ['ok' => false, 'message' => 'El ítem indicado no es un envase retornable válido.', 'data' => []];
        }

        $ahora = date('Y-m-d H:i:s');
        $manejaTx = !$this->pdo->inTransaction();
        if ($manejaTx) {
            $this->pdo->beginTransaction();
        }
        try {
            // Bloquear si existen entregas/despachos posteriores a la confirmación de la orden
            if ($fechaDesde !== null && trim($fechaDesde) !== '') {
                $stmtEnt = $this->pdo->prepare(
                    "SELECT COUNT(*)
                     FROM envases_retornables_movimientos
                     WHERE empresa_id = :empresa_id
                       AND almacen_id = :almacen_id
                       AND item_id = :item_id
                       AND tipo_evento = 'ENTREGA_TERCERO'
                       AND fecha_movimiento >= :fecha_desde"
                );
                $stmtEnt->execute([
                    'empresa_id'  => $empresaId,
                    'almacen_id'  => $almacenId,
                    'item_id'     => $itemId,
                    'fecha_desde' => $fechaDesde,
                ]);
                if ((int) $stmtEnt->fetchColumn() > 0) {
                    throw new DomainException(sprintf(
                        'No se puede anular automáticamente la orden porque el envase %s ya tuvo despachos/entregas posteriores en ese almacén.',
                        (string) $item['sku']
                    ));
                }
            }

            $saldoAlm = $this->repository->bloquearOInicializarSaldoAlmacen($empresaId, $almacenId, $itemId, $usuarioId);
            if ($saldoAlm['cantidad_llenos'] - $cantidad < -0.00001) {
                throw new DomainException(sprintf(
                    'No se puede revertir el llenado de %s: solo hay %s envases llenos disponibles en almacén (se requiere revertir %s).',
                    (string) $item['sku'],
                    number_format($saldoAlm['cantidad_llenos'], 2, '.', ''),
                    number_format($cantidad, 2, '.', '')
                ));
            }

            $saldoAlm['cantidad_llenos'] = round($saldoAlm['cantidad_llenos'] - $cantidad, 4);
            $saldoAlm['cantidad_vacios_disponibles'] = round($saldoAlm['cantidad_vacios_disponibles'] + $cantidad, 4);
            $this->repository->actualizarSaldoAlmacen($saldoAlm['id'], $saldoAlm, $usuarioId);

            $movId = $this->repository->registrarMovimiento([
                'empresa_id'           => $empresaId,
                'almacen_id'           => $almacenId,
                'item_id'              => $itemId,
                'tercero_id'           => null,
                'tipo_evento'          => 'REVERSION_LLENADO',
                'estado_origen'        => 'LLENO',
                'estado_destino'       => 'VACIO_DISPONIBLE',
                'cantidad'             => $cantidad,
                'documento_referencia' => $documentoReferencia,
                'motivo'               => $motivo,
                'fecha_movimiento'     => $ahora,
                'created_by'           => $usuarioId,
            ]);

            if ($manejaTx) {
                $this->pdo->commit();
            }
        } catch (DomainException $e) {
            if ($manejaTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            return ['ok' => false, 'message' => $e->getMessage(), 'data' => []];
        } catch (Throwable $e) {
            if ($manejaTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $this->auditLogger->registrar(
            'REVERSION_ENVASE_RETORNABLE',
            'envases_retornables',
            $movId,
            null,
            [
                'tipo_evento'          => 'REVERSION_LLENADO',
                'sku'                  => $item['sku'],
                'almacen_id'           => $almacenId,
                'cantidad'             => $cantidad,
                'documento_referencia' => $documentoReferencia,
                'motivo'               => $motivo,
            ],
            $usuarioId,
            $empresaId
        );

        return [
            'ok'      => true,
            'message' => 'Llenado de envases revertido a vacío disponible.',
            'data'    => ['id' => $movId],
        ];
    }

    private function validarDisponible(float $disponible, float $solicitado, string $etiqueta): void
    {
        if ($disponible - $solicitado < -0.00001) {
            throw new DomainException(sprintf(
                'Saldo insuficiente en %s: disponible %s, solicitado %s.',
                $etiqueta,
                number_format($disponible, 2, '.', ''),
                number_format($solicitado, 2, '.', '')
            ));
        }
    }
}
