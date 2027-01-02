<?php

declare(strict_types=1);

namespace App\Services\Tesoreria;

use App\Core\Database;
use App\Repositories\Tesoreria\ConceptoRepository;
use App\Services\Seguridad\AuditLogger;
use DomainException;
use PDO;
use Throwable;

class ConceptoService
{
    private PDO $pdo;
    private ConceptoRepository $repository;
    private AuditLogger $auditLogger;

    public function __construct(
        ?PDO $pdo = null,
        ?ConceptoRepository $repository = null,
        ?AuditLogger $auditLogger = null
    ) {
        $this->pdo = $pdo ?? Database::getConnection();
        $this->repository = $repository ?? new ConceptoRepository($this->pdo);
        $this->auditLogger = $auditLogger ?? new AuditLogger();
    }

    /**
     * @param array<string, mixed> $filtros
     * @return array{rows: array<int, array<string, mixed>>, meta: array<string, int>}
     */
    public function listarPaginado(int $empresaId, array $filtros, int $page, int $perPage): array
    {
        $res = $this->repository->listarPaginado($empresaId, $filtros, $page, $perPage);
        $rows = [];
        foreach ($res['rows'] as $r) {
            $refs = (int) ($r['movimientos_count'] ?? 0) + (int) ($r['compras_count'] ?? 0);
            $esSistema = (bool) ($r['es_sistema'] ?? false);
            $rows[] = [
                'id'                => (int) $r['id'],
                'codigo'            => (string) $r['codigo'],
                'nombre'            => (string) $r['nombre'],
                'tipo_flujo'        => (string) $r['tipo_flujo'],
                'es_sistema'        => $esSistema,
                'estado'            => (string) $r['estado'],
                'movimientos_count' => (int) ($r['movimientos_count'] ?? 0),
                'compras_count'     => (int) ($r['compras_count'] ?? 0),
                'total_referencias' => $refs,
                'codigo_editable'   => !$esSistema && $refs === 0,
                'puede_eliminar'    => !$esSistema && $refs === 0,
            ];
        }

        return [
            'rows' => $rows,
            'meta' => $res['meta'],
        ];
    }

    /**
     * @return array{ok: bool, message: string, data: array<string, mixed>}
     */
    public function obtener(int $id, int $empresaId): array
    {
        $row = $this->repository->buscarPorId($id, $empresaId, false);
        if ($row === null) {
            return ['ok' => false, 'message' => 'El concepto solicitado no existe.', 'data' => []];
        }

        $refs = $this->repository->contarReferencias($id, $empresaId);
        $esSistema = (bool) ($row['es_sistema'] ?? false);

        return [
            'ok'      => true,
            'message' => 'Concepto obtenido.',
            'data'    => [
                'id'                => (int) $row['id'],
                'codigo'            => (string) $row['codigo'],
                'nombre'            => (string) $row['nombre'],
                'tipo_flujo'        => (string) $row['tipo_flujo'],
                'es_sistema'        => $esSistema,
                'estado'            => (string) $row['estado'],
                'total_referencias' => $refs,
                'codigo_editable'   => !$esSistema && $refs === 0,
            ],
        ];
    }

    /**
     * @param array<string, mixed> $data
     * @return array{ok: bool, message: string, errors: array<string, string>, data: array<string, mixed>}
     */
    public function crear(int $empresaId, int $usuarioId, array $data): array
    {
        $codigo = (string) $data['codigo'];
        if ($this->repository->existeCodigo($empresaId, $codigo)) {
            return [
                'ok'      => false,
                'message' => 'Ya existe un concepto con el código ' . $codigo . '.',
                'errors'  => ['codigo' => 'Este código ya está registrado.'],
                'data'    => [],
            ];
        }

        $this->pdo->beginTransaction();
        try {
            $id = $this->repository->crear([
                'empresa_id' => $empresaId,
                'codigo'     => $codigo,
                'nombre'     => (string) $data['nombre'],
                'tipo_flujo' => (string) $data['tipo_flujo'],
                'created_by' => $usuarioId,
            ]);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $this->auditLogger->registrar(
            'CREAR_CONCEPTO_TESORERIA',
            'tesoreria_conceptos',
            $id,
            null,
            [
                'codigo'     => $codigo,
                'nombre'     => (string) $data['nombre'],
                'tipo_flujo' => (string) $data['tipo_flujo'],
            ],
            $usuarioId,
            $empresaId
        );

        return [
            'ok'      => true,
            'message' => sprintf('Concepto %s creado correctamente.', $codigo),
            'errors'  => [],
            'data'    => ['id' => $id, 'codigo' => $codigo],
        ];
    }

    /**
     * @param array<string, mixed> $data
     * @return array{ok: bool, message: string, errors: array<string, string>, data: array<string, mixed>}
     */
    public function editar(int $empresaId, int $usuarioId, array $data): array
    {
        $id = (int) $data['id'];
        $actual = $this->repository->buscarPorId($id, $empresaId, false);
        if ($actual === null) {
            return [
                'ok'      => false,
                'message' => 'El concepto solicitado no existe.',
                'errors'  => [],
                'data'    => [],
            ];
        }

        $esSistema = (bool) ($actual['es_sistema'] ?? false);
        $refs = $this->repository->contarReferencias($id, $empresaId);
        $codigoActual = (string) $actual['codigo'];
        $codigoNuevo = (string) $data['codigo'];
        $flujoActual = (string) $actual['tipo_flujo'];
        $flujoNuevo = (string) $data['tipo_flujo'];

        if (($esSistema || $refs > 0) && $codigoNuevo !== $codigoActual) {
            $motivo = $esSistema
                ? 'El código de un concepto de sistema no se puede modificar.'
                : 'El código no se puede modificar porque el concepto ya tiene movimientos o compras registradas.';
            return [
                'ok'      => false,
                'message' => $motivo,
                'errors'  => ['codigo' => $motivo],
                'data'    => [],
            ];
        }

        if ($esSistema && $flujoNuevo !== $flujoActual) {
            return [
                'ok'      => false,
                'message' => 'El tipo de flujo de un concepto de sistema no se puede modificar.',
                'errors'  => ['tipo_flujo' => 'No editable para conceptos de sistema.'],
                'data'    => [],
            ];
        }

        if ($codigoNuevo !== $codigoActual && $this->repository->existeCodigo($empresaId, $codigoNuevo, $id)) {
            return [
                'ok'      => false,
                'message' => 'Ya existe otro concepto con el código ' . $codigoNuevo . '.',
                'errors'  => ['codigo' => 'Este código ya está en uso.'],
                'data'    => [],
            ];
        }

        $this->pdo->beginTransaction();
        try {
            $this->repository->actualizar($id, $empresaId, [
                'codigo'     => $codigoNuevo,
                'nombre'     => (string) $data['nombre'],
                'tipo_flujo' => $flujoNuevo,
                'updated_by' => $usuarioId,
            ]);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $this->auditLogger->registrar(
            'EDITAR_CONCEPTO_TESORERIA',
            'tesoreria_conceptos',
            $id,
            [
                'codigo'     => $codigoActual,
                'nombre'     => (string) $actual['nombre'],
                'tipo_flujo' => $flujoActual,
            ],
            [
                'codigo'     => $codigoNuevo,
                'nombre'     => (string) $data['nombre'],
                'tipo_flujo' => $flujoNuevo,
            ],
            $usuarioId,
            $empresaId
        );

        return [
            'ok'      => true,
            'message' => 'Concepto actualizado correctamente.',
            'errors'  => [],
            'data'    => ['id' => $id],
        ];
    }

    /**
     * @return array{ok: bool, message: string, data: array<string, mixed>}
     */
    public function cambiarEstado(int $id, int $empresaId, string $estado, int $usuarioId): array
    {
        $estadoNorm = strtoupper(trim($estado));
        if (!in_array($estadoNorm, ['ACTIVO', 'INACTIVO'], true)) {
            return ['ok' => false, 'message' => 'Estado inválido.', 'data' => []];
        }

        $actual = $this->repository->buscarPorId($id, $empresaId, false);
        if ($actual === null) {
            return ['ok' => false, 'message' => 'El concepto solicitado no existe.', 'data' => []];
        }
        if ((bool) ($actual['es_sistema'] ?? false) && $estadoNorm === 'INACTIVO') {
            return ['ok' => false, 'message' => 'Los conceptos de sistema no se pueden desactivar.', 'data' => []];
        }

        $this->repository->cambiarEstado($id, $empresaId, $estadoNorm, $usuarioId);

        $this->auditLogger->registrar(
            'CAMBIAR_ESTADO_CONCEPTO_TESORERIA',
            'tesoreria_conceptos',
            $id,
            ['estado' => (string) $actual['estado']],
            ['estado' => $estadoNorm, 'codigo' => (string) $actual['codigo']],
            $usuarioId,
            $empresaId
        );

        return [
            'ok'      => true,
            'message' => $estadoNorm === 'ACTIVO'
                ? 'Concepto activado correctamente.'
                : 'Concepto desactivado correctamente.',
            'data'    => ['id' => $id, 'estado' => $estadoNorm],
        ];
    }

    /**
     * Borrado lógico exclusivo para conceptos no-sistema y con 0 referencias (Regla 3.2).
     *
     * @return array{ok: bool, message: string, data: array<string, mixed>}
     */
    public function eliminar(int $id, int $empresaId, int $usuarioId): array
    {
        $this->pdo->beginTransaction();
        try {
            $actual = $this->repository->buscarPorId($id, $empresaId, false, true);
            if ($actual === null) {
                throw new DomainException('El concepto no existe o ya fue eliminado.');
            }
            if ((bool) ($actual['es_sistema'] ?? false)) {
                throw new DomainException('Los conceptos de sistema no se pueden eliminar.');
            }

            $refs = $this->repository->contarReferencias($id, $empresaId);
            if ($refs > 0) {
                throw new DomainException('No se puede eliminar porque tiene movimientos o compras asociadas. Desactívalo en su lugar.');
            }

            $codOrig = (string) $actual['codigo'];
            $sufijo = '__D' . $id;
            $codArch = substr($codOrig, 0, max(1, 40 - strlen($sufijo))) . $sufijo;

            $this->repository->eliminarLogico($id, $empresaId, $codArch, $usuarioId);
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
            'ELIMINAR_CONCEPTO_TESORERIA',
            'tesoreria_conceptos',
            $id,
            ['codigo' => $codOrig, 'nombre' => (string) $actual['nombre'], 'tipo_flujo' => (string) $actual['tipo_flujo']],
            ['eliminado_logico' => true, 'codigo_archivado' => $codArch],
            $usuarioId,
            $empresaId
        );

        return [
            'ok'      => true,
            'message' => sprintf('Concepto %s eliminado correctamente.', $codOrig),
            'data'    => ['id' => $id],
        ];
    }
}
