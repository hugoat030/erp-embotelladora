<?php

declare(strict_types=1);

namespace App\Services\Configuracion;

use App\Core\Database;
use App\Repositories\Configuracion\EmpresaRepository;
use App\Services\Seguridad\AuditLogger;
use PDO;
use Throwable;

class EmpresaService
{
    private PDO $pdo;
    private EmpresaRepository $repository;
    private AuditLogger $auditLogger;

    public function __construct(
        ?EmpresaRepository $repository = null,
        ?AuditLogger $auditLogger = null,
        ?PDO $pdo = null
    ) {
        $this->pdo = $pdo ?? Database::getConnection();
        $this->repository = $repository ?? new EmpresaRepository($this->pdo);
        $this->auditLogger = $auditLogger ?? new AuditLogger();
    }

    /**
     * @param array{q?: string, estado?: string} $filtros
     * @return array<string, mixed>
     */
    public function listarPaginado(array $filtros, int $page, int $perPage): array
    {
        $res = $this->repository->paginar($filtros, $page, $perPage);
        $items = [];

        foreach ($res['items'] as $row) {
            $sucTot = (int) $row['sucursales_total'];
            $almTot = (int) $row['almacenes_total'];
            $usrTot = (int) ($row['usuarios_total'] ?? 0);
            $carTot = (int) ($row['cargos_total'] ?? 0);
            $refTot = $sucTot + $almTot + $usrTot + $carTot;

            $items[] = [
                'id'                => (int) $row['id'],
                'ruc'               => (string) $row['ruc'],
                'razon_social'      => (string) $row['razon_social'],
                'nombre_comercial'  => (string) $row['nombre_comercial'],
                'direccion_fiscal'  => (string) ($row['direccion_fiscal'] ?? ''),
                'telefono'          => (string) ($row['telefono'] ?? ''),
                'correo'            => (string) ($row['correo'] ?? ''),
                'moneda_base'       => (string) $row['moneda_base'],
                'es_principal'      => (bool) $row['es_principal'],
                'estado'            => (string) $row['estado'],
                'sucursales_total'  => $sucTot,
                'almacenes_total'   => $almTot,
                'usuarios_total'    => $usrTot,
                'cargos_total'      => $carTot,
                'referencias_total' => $refTot,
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
    public function crear(array $data, int $actorId, int $empresaContextoId): array
    {
        if ($this->repository->existeRuc((string) $data['ruc'])) {
            return [
                'ok'      => false,
                'message' => 'Ya existe una empresa registrada con ese RUC.',
                'errors'  => ['ruc' => 'Este RUC ya se encuentra registrado.'],
                'data'    => [],
            ];
        }

        $this->pdo->beginTransaction();
        try {
            $nuevoId = $this->repository->crear(array_merge($data, ['created_by' => $actorId]));
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $this->auditLogger->registrar(
            'CREAR_EMPRESA',
            'empresas',
            $nuevoId,
            null,
            [
                'ruc'              => $data['ruc'],
                'razon_social'     => $data['razon_social'],
                'nombre_comercial' => $data['nombre_comercial'],
                'moneda_base'      => $data['moneda_base'],
            ],
            $actorId,
            $empresaContextoId
        );

        return [
            'ok'      => true,
            'message' => sprintf('Empresa "%s" registrada correctamente.', (string) $data['nombre_comercial']),
            'errors'  => [],
            'data'    => ['id' => $nuevoId],
        ];
    }

    /**
     * @param array<string, mixed> $data
     * @return array{ok: bool, message: string, errors: array<string, string>, data: array<string, mixed>}
     */
    public function editar(array $data, int $actorId, int $empresaContextoId): array
    {
        $id = (int) $data['id'];
        $actual = $this->repository->buscarPorId($id);
        if ($actual === null) {
            return [
                'ok'      => false,
                'message' => 'La empresa solicitada no existe.',
                'errors'  => ['id' => 'Empresa no encontrada.'],
                'data'    => [],
            ];
        }

        // Inmutabilidad condicional del RUC: solo editable si no es principal y tiene 0 referencias
        $refs = $this->repository->contarReferenciasTotales($id);
        $rucBloqueado = !empty($actual['es_principal']) || $refs['total'] > 0;
        $rucActual = (string) $actual['ruc'];

        if ($rucBloqueado && (string) $data['ruc'] !== $rucActual) {
            $motivo = !empty($actual['es_principal'])
                ? 'El RUC de la empresa principal del ERP no puede modificarse.'
                : sprintf(
                    'No puedes modificar el RUC porque esta empresa ya tiene %d registro(s) vinculado(s) (sucursales, almacenes, usuarios o cargos).',
                    $refs['total']
                );

            return [
                'ok'      => false,
                'message' => $motivo,
                'errors'  => ['ruc' => $motivo],
                'data'    => [],
            ];
        }

        $data['ruc'] = $rucBloqueado ? $rucActual : (string) $data['ruc'];

        if ($this->repository->existeRuc((string) $data['ruc'], $id)) {
            return [
                'ok'      => false,
                'message' => 'Ya existe otra empresa con ese RUC.',
                'errors'  => ['ruc' => 'Este RUC ya está en uso.'],
                'data'    => [],
            ];
        }

        $this->pdo->beginTransaction();
        try {
            $this->repository->actualizar($id, array_merge($data, ['updated_by' => $actorId]));
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $this->auditLogger->registrar(
            'EDITAR_EMPRESA',
            'empresas',
            $id,
            [
                'ruc'              => $actual['ruc'],
                'razon_social'     => $actual['razon_social'],
                'nombre_comercial' => $actual['nombre_comercial'],
                'direccion_fiscal' => $actual['direccion_fiscal'],
                'moneda_base'      => $actual['moneda_base'],
            ],
            [
                'ruc'              => $data['ruc'],
                'razon_social'     => $data['razon_social'],
                'nombre_comercial' => $data['nombre_comercial'],
                'direccion_fiscal' => $data['direccion_fiscal'],
                'moneda_base'      => $data['moneda_base'],
            ],
            $actorId,
            $empresaContextoId
        );

        return [
            'ok'      => true,
            'message' => 'Datos de la empresa actualizados correctamente.',
            'errors'  => [],
            'data'    => ['id' => $id],
        ];
    }

    /**
     * @return array{ok: bool, message: string, data: array<string, mixed>}
     */
    public function cambiarEstado(int $id, string $nuevoEstado, int $actorId, int $empresaContextoId): array
    {
        $actual = $this->repository->buscarPorId($id);
        if ($actual === null) {
            return [
                'ok'      => false,
                'message' => 'La empresa solicitada no existe.',
                'data'    => [],
            ];
        }

        if ($nuevoEstado === 'INACTIVO') {
            if (!empty($actual['es_principal'])) {
                return [
                    'ok'      => false,
                    'message' => 'No se puede desactivar la empresa principal del ERP.',
                    'data'    => [],
                ];
            }

            $sucursalesActivas = $this->repository->contarSucursalesActivas($id);
            if ($sucursalesActivas > 0) {
                return [
                    'ok'      => false,
                    'message' => sprintf('Esta empresa tiene %d sucursal(es) activa(s). Desactívalas primero.', $sucursalesActivas),
                    'data'    => [],
                ];
            }
        }

        $this->pdo->beginTransaction();
        try {
            $this->repository->cambiarEstado($id, $nuevoEstado, $actorId);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $this->auditLogger->registrar(
            'CAMBIAR_ESTADO_EMPRESA',
            'empresas',
            $id,
            ['estado' => $actual['estado']],
            ['estado' => $nuevoEstado, 'ruc' => $actual['ruc']],
            $actorId,
            $empresaContextoId
        );

        return [
            'ok'      => true,
            'message' => sprintf('Empresa "%s" %s correctamente.', (string) $actual['nombre_comercial'], $nuevoEstado === 'ACTIVO' ? 'activada' : 'desactivada'),
            'data'    => ['id' => $id, 'estado' => $nuevoEstado],
        ];
    }

    /**
     * Elimina lógicamente (`deleted_at`) una empresa no principal con 0 referencias operativas,
     * liberando el RUC único para reutilización y dejando rastro en Auditoría Forense.
     *
     * @return array{ok: bool, message: string, data: array<string, mixed>}
     */
    public function eliminar(int $id, int $actorId, int $empresaContextoId): array
    {
        $actual = $this->repository->buscarPorId($id);
        if ($actual === null) {
            return [
                'ok'      => false,
                'message' => 'La empresa solicitada no existe o ya fue eliminada.',
                'data'    => [],
            ];
        }

        if (!empty($actual['es_principal'])) {
            return [
                'ok'      => false,
                'message' => 'No se puede eliminar la empresa principal del ERP.',
                'data'    => [],
            ];
        }

        $refs = $this->repository->contarReferenciasTotales($id);
        if ($refs['total'] > 0) {
            return [
                'ok'      => false,
                'message' => sprintf(
                    'No se puede eliminar esta empresa porque tiene %d registro(s) vinculado(s) (sucursales: %d, almacenes: %d, usuarios: %d, cargos: %d). Desactívala primero.',
                    $refs['total'],
                    $refs['sucursales'],
                    $refs['almacenes'],
                    $refs['usuarios'],
                    $refs['cargos']
                ),
                'data'    => [],
            ];
        }

        $rucOriginal = (string) $actual['ruc'];
        // El campo `ruc` es VARCHAR(11): archivar con prefijo `X<id>` (<= 11 chars, nunca colisiona con RUC numérico)
        $rucArchivado = 'X' . $id;

        $this->pdo->beginTransaction();
        try {
            $this->repository->eliminarLogico($id, $rucArchivado, $actorId);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $this->auditLogger->registrar(
            'ELIMINAR_EMPRESA',
            'empresas',
            $id,
            [
                'ruc'              => $rucOriginal,
                'razon_social'     => (string) $actual['razon_social'],
                'nombre_comercial' => (string) $actual['nombre_comercial'],
                'estado'           => (string) $actual['estado'],
            ],
            [
                'eliminado_logico' => true,
                'ruc_archivado'    => $rucArchivado,
            ],
            $actorId,
            $empresaContextoId
        );

        return [
            'ok'      => true,
            'message' => sprintf('Empresa "%s" (%s) eliminada correctamente.', (string) $actual['nombre_comercial'], $rucOriginal),
            'data'    => ['id' => $id],
        ];
    }
}
