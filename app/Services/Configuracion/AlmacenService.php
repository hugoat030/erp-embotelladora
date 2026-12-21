<?php

declare(strict_types=1);

namespace App\Services\Configuracion;

use App\Core\Database;
use App\Repositories\Configuracion\AlmacenRepository;
use App\Repositories\Configuracion\SucursalRepository;
use App\Services\Seguridad\AuditLogger;
use PDO;
use Throwable;

class AlmacenService
{
    public const TIPO_INDUSTRIAL_META = [
        'MATERIA_PRIMA'      => ['etiqueta' => 'Materia Prima / Preformas', 'badge' => 'info'],
        'SEMIELABORADO'      => ['etiqueta' => 'Semielaborados / Soplado', 'badge' => 'warning'],
        'PRODUCTO_TERMINADO' => ['etiqueta' => 'Producto Terminado', 'badge' => 'success'],
        'ENVASE_RETORNABLE'  => ['etiqueta' => 'Envases Retornables / Bidones', 'badge' => 'info'],
        'INSUMOS_GENERALES'  => ['etiqueta' => 'Insumos y Repuestos', 'badge' => 'info'],
        'MERMA_CUARENTENA'   => ['etiqueta' => 'Merma y Cuarentena', 'badge' => 'danger'],
    ];

    private PDO $pdo;
    private AlmacenRepository $repository;
    private SucursalRepository $sucursalRepository;
    private AuditLogger $auditLogger;

    public function __construct(
        ?AlmacenRepository $repository = null,
        ?SucursalRepository $sucursalRepository = null,
        ?AuditLogger $auditLogger = null,
        ?PDO $pdo = null
    ) {
        $this->pdo = $pdo ?? Database::getConnection();
        $this->repository = $repository ?? new AlmacenRepository($this->pdo);
        $this->sucursalRepository = $sucursalRepository ?? new SucursalRepository($this->pdo);
        $this->auditLogger = $auditLogger ?? new AuditLogger();
    }

    /**
     * @param array{q?: string, sucursal_id?: int, tipo_industrial?: string, estado?: string} $filtros
     * @return array<string, mixed>
     */
    public function listarPaginado(int $empresaId, array $filtros, int $page, int $perPage): array
    {
        $res = $this->repository->paginar($empresaId, $filtros, $page, $perPage);
        $items = [];

        foreach ($res['items'] as $row) {
            $tipo = (string) $row['tipo_industrial'];
            $metaTipo = self::TIPO_INDUSTRIAL_META[$tipo] ?? ['etiqueta' => $tipo, 'badge' => 'info'];

            $items[] = [
                'id'                 => (int) $row['id'],
                'sucursal_id'        => (int) $row['sucursal_id'],
                'sucursal_codigo'    => (string) $row['sucursal_codigo'],
                'sucursal_nombre'    => (string) $row['sucursal_nombre'],
                'codigo'             => (string) $row['codigo'],
                'nombre'             => (string) $row['nombre'],
                'tipo_industrial'    => $tipo,
                'tipo_etiqueta'      => $metaTipo['etiqueta'],
                'tipo_badge'         => $metaTipo['badge'],
                'responsable'        => (string) ($row['responsable'] ?? ''),
                'ubicacion'          => (string) ($row['ubicacion'] ?? ''),
                'permite_despacho'   => (bool) $row['permite_despacho'],
                'estado'             => (string) $row['estado'],
                'usuarios_asignados' => (int) $row['usuarios_asignados'],
                'referencias_total'  => (int) ($row['referencias_total'] ?? $row['usuarios_asignados'] ?? 0),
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
        $errors = [];

        $sucursal = $this->sucursalRepository->buscarPorId((int) $data['sucursal_id'], $empresaId);
        if ($sucursal === null || ($sucursal['estado'] ?? '') !== 'ACTIVO') {
            $errors['sucursal_id'] = 'La sucursal seleccionada no existe o está inactiva.';
        }

        if ($this->repository->existeCodigo($empresaId, (string) $data['codigo'])) {
            $errors['codigo'] = 'Este código de almacén ya está registrado.';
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
            'CREAR_ALMACEN',
            'almacenes',
            $nuevoId,
            null,
            [
                'codigo'           => $data['codigo'],
                'nombre'           => $data['nombre'],
                'sucursal_id'      => $data['sucursal_id'],
                'tipo_industrial'  => $data['tipo_industrial'],
                'permite_despacho' => $data['permite_despacho'],
            ],
            $actorId,
            $empresaId
        );

        return [
            'ok'      => true,
            'message' => sprintf('Almacén "%s" creado correctamente.', (string) $data['nombre']),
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
                'message' => 'El almacén solicitado no existe.',
                'errors'  => ['id' => 'Almacén no encontrado.'],
                'data'    => [],
            ];
        }

        $errors = [];

        // Inmutabilidad condicional de código: solo editable mientras tenga 0 referencias/uso operativo
        $refs = $this->repository->contarReferenciasTotales($id);
        $codigoBloqueado = $refs['total'] > 0;
        $codigoActual = (string) $actual['codigo'];

        if ($codigoBloqueado && (string) $data['codigo'] !== $codigoActual) {
            $errors['codigo'] = sprintf(
                'No puedes modificar el código porque este almacén ya tiene %d usuario(s) o registro(s) operativo(s) vinculado(s).',
                $refs['total']
            );
        } else {
            $data['codigo'] = $codigoBloqueado ? $codigoActual : (string) $data['codigo'];
        }

        $sucursal = $this->sucursalRepository->buscarPorId((int) $data['sucursal_id'], $empresaId);
        if ($sucursal === null || ($sucursal['estado'] ?? '') !== 'ACTIVO') {
            $errors['sucursal_id'] = 'La sucursal seleccionada no existe o está inactiva.';
        }

        if ($this->repository->existeCodigo($empresaId, (string) $data['codigo'], $id)) {
            $errors['codigo'] = 'Este código de almacén ya está en uso.';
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
            'EDITAR_ALMACEN',
            'almacenes',
            $id,
            [
                'codigo'           => $actual['codigo'],
                'nombre'           => $actual['nombre'],
                'sucursal_id'      => (int) $actual['sucursal_id'],
                'tipo_industrial'  => $actual['tipo_industrial'],
                'permite_despacho' => (bool) $actual['permite_despacho'],
            ],
            [
                'codigo'           => $data['codigo'],
                'nombre'           => $data['nombre'],
                'sucursal_id'      => $data['sucursal_id'],
                'tipo_industrial'  => $data['tipo_industrial'],
                'permite_despacho' => $data['permite_despacho'],
            ],
            $actorId,
            $empresaId
        );

        return [
            'ok'      => true,
            'message' => 'Almacén actualizado correctamente.',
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
            return [
                'ok'      => false,
                'message' => 'El almacén solicitado no existe.',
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
            'CAMBIAR_ESTADO_ALMACEN',
            'almacenes',
            $id,
            ['estado' => $actual['estado']],
            ['estado' => $nuevoEstado, 'codigo' => $actual['codigo']],
            $actorId,
            $empresaId
        );

        return [
            'ok'      => true,
            'message' => sprintf('Almacén "%s" %s correctamente.', (string) $actual['nombre'], $nuevoEstado === 'ACTIVO' ? 'activado' : 'desactivado'),
            'data'    => ['id' => $id, 'estado' => $nuevoEstado],
        ];
    }

    /**
     * Elimina lógicamente (`deleted_at`) un almacén sin usuarios asignados ni historial operativo,
     * liberando su código único para reutilización y dejando rastro en Auditoría Forense.
     *
     * @return array{ok: bool, message: string, data: array<string, mixed>}
     */
    public function eliminar(int $empresaId, int $id, int $actorId): array
    {
        $actual = $this->repository->buscarPorId($id, $empresaId);
        if ($actual === null) {
            return [
                'ok'      => false,
                'message' => 'El almacén solicitado no existe o ya fue eliminado.',
                'data'    => [],
            ];
        }

        $refs = $this->repository->contarReferenciasTotales($id);
        if ($refs['total'] > 0) {
            return [
                'ok'      => false,
                'message' => sprintf(
                    'No se puede eliminar este almacén porque tiene %d usuario(s) o registro(s) operativo(s) vinculado(s). Desactívalo o reasigna sus usuarios primero.',
                    $refs['total']
                ),
                'data'    => [],
            ];
        }

        $codigoOriginal = (string) $actual['codigo'];
        $sufijo = '__D' . $id;
        $codigoArchivado = substr($codigoOriginal, 0, max(1, 30 - strlen($sufijo))) . $sufijo;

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
            'ELIMINAR_ALMACEN',
            'almacenes',
            $id,
            [
                'codigo'          => $codigoOriginal,
                'nombre'          => (string) $actual['nombre'],
                'sucursal_id'     => (int) $actual['sucursal_id'],
                'tipo_industrial' => (string) $actual['tipo_industrial'],
                'estado'          => (string) $actual['estado'],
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
            'message' => sprintf('Almacén "%s" (%s) eliminado correctamente.', (string) $actual['nombre'], $codigoOriginal),
            'data'    => ['id' => $id],
        ];
    }
}
