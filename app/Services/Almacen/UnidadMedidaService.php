<?php

declare(strict_types=1);

namespace App\Services\Almacen;

use App\Core\Database;
use App\Repositories\Almacen\UnidadMedidaRepository;
use App\Services\Seguridad\AuditLogger;
use PDO;
use Throwable;

class UnidadMedidaService
{
    public const SUNAT_SUGERIDOS = [
        'NIU' => 'NIU — Unidad (Bienes)',
        'KGM' => 'KGM — Kilogramo',
        'GRM' => 'GRM — Gramo',
        'LTR' => 'LTR — Litro',
        'MLT' => 'MLT — Mililitro',
        'BX'  => 'BX — Caja',
        'PK'  => 'PK — Paquete',
        'DZN' => 'DZN — Docena',
        'MLL' => 'MLL — Millar',
        'BG'  => 'BG — Bolsa',
        'BO'  => 'BO — Botella',
        'ZZ'  => 'ZZ — Servicio',
    ];

    private PDO $pdo;
    private UnidadMedidaRepository $repository;
    private AuditLogger $auditLogger;

    public function __construct(
        ?UnidadMedidaRepository $repository = null,
        ?AuditLogger $auditLogger = null,
        ?PDO $pdo = null
    ) {
        $this->pdo = $pdo ?? Database::getConnection();
        $this->repository = $repository ?? new UnidadMedidaRepository($this->pdo);
        $this->auditLogger = $auditLogger ?? new AuditLogger();
    }

    /**
     * @param array{q?: string, estado?: string} $filtros
     * @return array<string, mixed>
     */
    public function listarPaginado(int $empresaId, array $filtros, int $page, int $perPage): array
    {
        $res = $this->repository->paginar($empresaId, $filtros, $page, $perPage);
        $items = [];

        foreach ($res['items'] as $row) {
            $itemsCount = (int) ($row['items_base_count'] ?? 0);
            $convCount = (int) ($row['conversiones_count'] ?? 0);
            $movsCount = (int) ($row['movimientos_count'] ?? 0);

            $items[] = [
                'id'                 => (int) $row['id'],
                'codigo'             => (string) $row['codigo'],
                'codigo_sunat'       => (string) $row['codigo_sunat'],
                'nombre'             => (string) $row['nombre'],
                'abreviatura'        => (string) $row['abreviatura'],
                'permite_decimales'  => (bool) $row['permite_decimales'],
                'es_sistema'         => (bool) $row['es_sistema'],
                'estado'             => (string) $row['estado'],
                'items_base_count'   => $itemsCount,
                'conversiones_count' => $convCount,
                'movimientos_count'  => $movsCount,
                'referencias_total'  => $itemsCount + $convCount + $movsCount,
            ];
        }

        return [
            'items'   => $items,
            'meta'    => $res['meta'],
            'resumen' => $res['resumen'],
        ];
    }

    /**
     * @param array<string, mixed> $data
     * @return array{ok: bool, message: string, errors: array<string, string>, data: array<string, mixed>}
     */
    public function crear(int $empresaId, array $data, int $actorId): array
    {
        if ($this->repository->existeCodigo($empresaId, (string) $data['codigo'])) {
            return [
                'ok'      => false,
                'message' => 'Este código de unidad de medida ya está registrado.',
                'errors'  => ['codigo' => 'Código duplicado.'],
                'data'    => [],
            ];
        }

        $this->pdo->beginTransaction();
        try {
            $nuevoId = $this->repository->crear(array_merge($data, [
                'empresa_id' => $empresaId,
                'created_by' => $actorId,
            ]));
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $this->auditLogger->registrar(
            'CREAR_UNIDAD',
            'unidades_medida',
            $nuevoId,
            null,
            [
                'codigo'            => $data['codigo'],
                'codigo_sunat'      => $data['codigo_sunat'],
                'nombre'            => $data['nombre'],
                'abreviatura'       => $data['abreviatura'],
                'permite_decimales' => $data['permite_decimales'],
            ],
            $actorId,
            $empresaId
        );

        return [
            'ok'      => true,
            'message' => sprintf('Unidad de medida "%s" (%s) creada correctamente.', (string) $data['nombre'], (string) $data['codigo']),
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
            return [
                'ok'      => false,
                'message' => 'La unidad de medida solicitada no existe.',
                'errors'  => ['id' => 'Registro no encontrado.'],
                'data'    => [],
            ];
        }

        $errors = [];
        $esSistema = (bool) $actual['es_sistema'];
        $refs = $this->repository->contarReferenciasTotales($id, $empresaId);
        $codigoBloqueado = $esSistema || $refs['total'] > 0;
        $codigoActual = (string) $actual['codigo'];

        if ($codigoBloqueado && (string) $data['codigo'] !== $codigoActual) {
            $errors['codigo'] = $esSistema
                ? 'El código de una unidad de sistema no puede modificarse.'
                : sprintf('No puedes modificar el código porque esta unidad ya tiene %d referencia(s) activa(s).', $refs['total']);
        } else {
            $data['codigo'] = $codigoBloqueado ? $codigoActual : (string) $data['codigo'];
        }

        if ($this->repository->existeCodigo($empresaId, (string) $data['codigo'], $id)) {
            $errors['codigo'] = 'Este código de unidad ya está en uso.';
        }

        if (!empty($errors)) {
            return [
                'ok'      => false,
                'message' => reset($errors) ?: 'Revisa los datos ingresados.',
                'errors'  => $errors,
                'data'    => [],
            ];
        }

        $this->pdo->beginTransaction();
        try {
            $this->repository->actualizar($id, $empresaId, array_merge($data, ['updated_by' => $actorId]));
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $this->auditLogger->registrar(
            'EDITAR_UNIDAD',
            'unidades_medida',
            $id,
            [
                'codigo'            => $actual['codigo'],
                'codigo_sunat'      => $actual['codigo_sunat'],
                'nombre'            => $actual['nombre'],
                'abreviatura'       => $actual['abreviatura'],
                'permite_decimales' => (bool) $actual['permite_decimales'],
            ],
            [
                'codigo'            => $data['codigo'],
                'codigo_sunat'      => $data['codigo_sunat'],
                'nombre'            => $data['nombre'],
                'abreviatura'       => $data['abreviatura'],
                'permite_decimales' => $data['permite_decimales'],
            ],
            $actorId,
            $empresaId
        );

        return [
            'ok'      => true,
            'message' => 'Unidad de medida actualizada correctamente.',
            'errors'  => [],
            'data'    => ['id' => $id],
        ];
    }

    /**
     * @return array{ok: bool, message: string, data: array<string, mixed>}
     */
    public function cambiarEstado(int $empresaId, int $id, string $nuevoEstado, int $actorId): array
    {
        $actual = $this->repository->buscarPorId($id, $empresaId);
        if ($actual === null) {
            return ['ok' => false, 'message' => 'La unidad de medida no existe.', 'data' => []];
        }

        if ((bool) $actual['es_sistema'] && $nuevoEstado === 'INACTIVO') {
            return [
                'ok'      => false,
                'message' => 'Las unidades base de sistema no pueden desactivarse.',
                'data'    => [],
            ];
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
            'CAMBIAR_ESTADO_UNIDAD',
            'unidades_medida',
            $id,
            ['estado' => $actual['estado']],
            ['estado' => $nuevoEstado, 'codigo' => $actual['codigo']],
            $actorId,
            $empresaId
        );

        return [
            'ok'      => true,
            'message' => sprintf('Unidad "%s" %s correctamente.', (string) $actual['nombre'], $nuevoEstado === 'ACTIVO' ? 'activada' : 'desactivada'),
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
            return ['ok' => false, 'message' => 'La unidad de medida no existe o ya fue eliminada.', 'data' => []];
        }

        if ((bool) $actual['es_sistema']) {
            return ['ok' => false, 'message' => 'No se pueden eliminar unidades protegidas de sistema.', 'data' => []];
        }

        $refs = $this->repository->contarReferenciasTotales($id, $empresaId);
        if ($refs['total'] > 0) {
            return [
                'ok'      => false,
                'message' => sprintf(
                    'No se puede eliminar esta unidad porque tiene %d referencia(s) en ítems, conversiones o Kardex. Desactívala en su lugar.',
                    $refs['total']
                ),
                'data'    => [],
            ];
        }

        $codigoOriginal = (string) $actual['codigo'];
        $sufijo = '__D' . $id;
        $codigoArchivado = substr($codigoOriginal, 0, max(1, 20 - strlen($sufijo))) . $sufijo;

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
            'ELIMINAR_UNIDAD',
            'unidades_medida',
            $id,
            [
                'codigo'       => $codigoOriginal,
                'codigo_sunat' => $actual['codigo_sunat'],
                'nombre'       => $actual['nombre'],
            ],
            [
                'eliminado_logico' => true,
                'codigo_archivado' => $codigoArchivado,
            ],
            $actorId,
            $empresaId
        );

        return [
            'ok'      => true,
            'message' => sprintf('Unidad "%s" (%s) eliminada correctamente.', (string) $actual['nombre'], $codigoOriginal),
            'data'    => ['id' => $id],
        ];
    }
}
