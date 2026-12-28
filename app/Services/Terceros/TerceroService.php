<?php

declare(strict_types=1);

namespace App\Services\Terceros;

use App\Core\Database;
use App\Repositories\Configuracion\SucursalRepository;
use App\Repositories\Terceros\EmpleadoPerfilRepository;
use App\Repositories\Terceros\TerceroRepository;
use App\Services\Seguridad\AuditLogger;
use PDO;
use Throwable;

class TerceroService
{
    private PDO $pdo;
    private TerceroRepository $repository;
    private SucursalRepository $sucursalRepository;
    private AuditLogger $auditLogger;

    public function __construct(
        ?TerceroRepository $repository = null,
        ?SucursalRepository $sucursalRepository = null,
        ?AuditLogger $auditLogger = null,
        ?PDO $pdo = null
    ) {
        $this->pdo = $pdo ?? Database::getConnection();
        $this->repository = $repository ?? new TerceroRepository($this->pdo);
        $this->sucursalRepository = $sucursalRepository ?? new SucursalRepository($this->pdo);
        $this->auditLogger = $auditLogger ?? new AuditLogger();
    }

    /**
     * Lista terceros paginados con sus roles y resumen KPI de la empresa.
     *
     * @param array{q?: string, rol?: string, tipo_persona?: string, estado?: string} $filtros
     * @return array<string, mixed>
     */
    public function listarPaginado(int $empresaId, array $filtros, int $page, int $perPage): array
    {
        $res = $this->repository->paginar($empresaId, $filtros, $page, $perPage);
        $items = [];

        foreach ($res['items'] as $row) {
            $items[] = $this->formatearFilaTercero($row);
        }

        return [
            'items'   => $items,
            'meta'    => $res['meta'],
            'resumen' => $res['resumen'],
        ];
    }

    /**
     * Obtiene la ficha completa de un tercero para edición o visualización.
     *
     * @return array{ok: bool, message: string, data: array<string, mixed>}
     */
    public function obtenerDetalle(int $id, int $empresaId): array
    {
        $row = $this->repository->buscarPorId($id, $empresaId);
        if ($row === null) {
            return [
                'ok'      => false,
                'message' => 'El tercero solicitado no existe o fue eliminado.',
                'data'    => [],
            ];
        }

        return [
            'ok'      => true,
            'message' => 'Tercero obtenido correctamente.',
            'data'    => $this->formatearFilaTercero($row),
        ];
    }

    /**
     * Búsqueda remota acotada para `createRemoteSelect` (Tom Select), filtrable por rol activo.
     *
     * @return array<int, array{value: string, label: string, sublabel: string}>
     */
    public function buscarParaSelector(int $empresaId, string $q = '', string $rol = '', int $limit = 20): array
    {
        $filas = $this->repository->buscarParaSelector($empresaId, $q, $rol, $limit);
        $items = [];

        foreach ($filas as $row) {
            $tipoDoc = (string) $row['tipo_documento'];
            $esSinDoc = $tipoDoc === 'SIN_DOC';
            $codInt = trim((string) ($row['codigo_interno'] ?? ''));
            $numDoc = trim((string) ($row['numero_documento'] ?? ''));
            $tel = trim((string) ($row['telefono'] ?? ''));
            $dir = trim((string) ($row['direccion'] ?? ''));
            $comercial = trim((string) ($row['nombre_comercial'] ?? ''));
            $nombreCompleto = (string) $row['nombre_completo'];

            if ($esSinDoc) {
                $partes = ['Sin RUC/DNI' . ($codInt !== '' ? ' · ' . $codInt : '')];
                if ($tel !== '') {
                    $partes[] = 'Tel: ' . $tel;
                }
                if ($dir !== '') {
                    $partes[] = mb_substr($dir, 0, 50, 'UTF-8');
                }
                $sublabel = implode(' · ', $partes);
                $label = $comercial !== '' && strcasecmp($comercial, $nombreCompleto) !== 0
                    ? $comercial . ' (' . $nombreCompleto . ')'
                    : $nombreCompleto;
            } else {
                $doc = trim($tipoDoc . ' ' . $numDoc);
                $partes = [$doc];
                if ($comercial !== '' && strcasecmp($comercial, $nombreCompleto) !== 0) {
                    $partes[] = $comercial;
                }
                if ($tel !== '') {
                    $partes[] = 'Tel: ' . $tel;
                }
                $sublabel = implode(' · ', $partes);
                $label = $nombreCompleto;
            }

            $items[] = [
                'value'    => (string) (int) $row['id'],
                'label'    => $label,
                'sublabel' => $sublabel,
            ];
        }

        return $items;
    }

    /**
     * Registra un nuevo tercero y sus roles múltiples dentro de una transacción ACID.
     *
     * @param array<string, mixed> $data
     * @return array{ok: bool, message: string, errors: array<string, string>, data: array<string, mixed>}
     */
    public function crear(array $data, int $actorId, int $empresaId): array
    {
        if ($data['sucursal_id'] !== null) {
            $sucursal = $this->sucursalRepository->buscarPorId((int) $data['sucursal_id'], $empresaId);
            if ($sucursal === null) {
                return [
                    'ok'      => false,
                    'message' => 'La sucursal de referencia seleccionada no pertenece a la empresa actual.',
                    'errors'  => ['sucursal_id' => 'Sucursal no válida para esta empresa.'],
                    'data'    => [],
                ];
            }
        }

        $esSinDoc = (string) $data['tipo_documento'] === 'SIN_DOC';
        $duplicado = null;
        $relacionado = null;
        $posiblesDuplicadosSinDoc = [];

        if ($esSinDoc) {
            $posiblesDuplicadosSinDoc = $this->repository->buscarPosiblesDuplicadosSinDoc(
                $empresaId,
                $data['nombre_completo'] ?? null,
                $data['nombre_comercial'] ?? null,
                $data['telefono'] ?? null,
                $data['direccion'] ?? null
            );
            if (!empty($posiblesDuplicadosSinDoc) && empty($data['confirmar_duplicado_sin_doc'])) {
                return [
                    'ok'      => false,
                    'message' => 'Se encontraron terceros similares (alias, teléfono o dirección). Revisa si ya existe antes de crear un registro nuevo.',
                    'errors'  => [],
                    'data'    => [
                        'requiere_confirmacion_duplicado' => true,
                        'posibles_duplicados'             => $posiblesDuplicadosSinDoc,
                    ],
                ];
            }
        } else {
            $duplicado = $this->repository->buscarPorDocumento(
                $empresaId,
                (string) $data['tipo_documento'],
                $data['numero_documento'] !== null ? (string) $data['numero_documento'] : null
            );
            if ($duplicado !== null) {
                $msgDuplicado = 'Este DNI/RUC ya está registrado. Edita la ficha existente si deseas agregarle otro rol.';
                return [
                    'ok'      => false,
                    'message' => $msgDuplicado,
                    'errors'  => ['numero_documento' => $msgDuplicado],
                    'data'    => ['existente_id' => (int) $duplicado['id']],
                ];
            }

            $relacionado = $this->repository->buscarPosibleRelacionadoDniRuc10(
                $empresaId,
                (string) $data['tipo_documento'],
                (string) $data['numero_documento']
            );
        }

        $ultimaConsulta = !$esSinDoc && str_starts_with((string) $data['origen_datos'], 'API_')
            ? date('Y-m-d H:i:s')
            : null;

        $codigoInterno = null;
        $this->pdo->beginTransaction();
        try {
            if ($esSinDoc) {
                $codigoInterno = $this->repository->generarSiguienteCodigoInterno($empresaId);
            }
            $payload = array_merge($data, [
                'empresa_id'             => $empresaId,
                'codigo_interno'         => $codigoInterno,
                'ultima_consulta_doc_at' => $ultimaConsulta,
                'created_by'             => $actorId,
            ]);
            $nuevoId = $this->repository->crear($payload);
            $this->repository->sincronizarRoles($nuevoId, $empresaId, $data['roles'], $actorId);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $this->auditLogger->registrar(
            'CREAR_TERCERO',
            'terceros',
            $nuevoId,
            null,
            [
                'tipo_persona'                   => $data['tipo_persona'],
                'tipo_documento'                 => $data['tipo_documento'],
                'numero_documento'               => $data['numero_documento'],
                'codigo_interno'                 => $codigoInterno,
                'requiere_regularizacion_fiscal' => (int) ($data['requiere_regularizacion_fiscal'] ?? 0),
                'nombre_completo'                => $data['nombre_completo'],
                'nombre_comercial'               => $data['nombre_comercial'],
                'roles'                          => $data['roles'],
                'origen_datos'                   => $data['origen_datos'],
                'duplicado_confirmado'           => !empty($posiblesDuplicadosSinDoc),
            ],
            $actorId,
            $empresaId
        );

        return [
            'ok'      => true,
            'message' => $esSinDoc
                ? sprintf('Cliente sin documento "%s" (%s) registrado correctamente.', (string) $data['nombre_completo'], (string) $codigoInterno)
                : sprintf('Tercero "%s" registrado correctamente.', (string) $data['nombre_completo']),
            'errors'  => [],
            'data'    => [
                'id'                  => $nuevoId,
                'posible_relacionado' => $relacionado !== null ? $this->resumirRelacionado($relacionado) : null,
                'tercero'             => [
                    'id'                             => $nuevoId,
                    'tipo_persona'                   => (string) $data['tipo_persona'],
                    'tipo_documento'                 => (string) $data['tipo_documento'],
                    'numero_documento'               => (string) ($data['numero_documento'] ?? ''),
                    'codigo_interno'                 => (string) ($codigoInterno ?? ''),
                    'requiere_regularizacion_fiscal' => $esSinDoc,
                    'nombres'                        => (string) ($data['nombres'] ?? ''),
                    'apellido_paterno' => (string) ($data['apellido_paterno'] ?? ''),
                    'apellido_materno' => (string) ($data['apellido_materno'] ?? ''),
                    'nombre_completo'  => (string) $data['nombre_completo'],
                    'correo'           => (string) ($data['correo'] ?? ''),
                    'telefono'         => (string) ($data['telefono'] ?? ''),
                    'origen_datos'     => (string) $data['origen_datos'],
                    'roles'            => $data['roles'],
                    'estado'           => 'ACTIVO',
                ],
            ],
        ];
    }

    /**
     * Actualiza la ficha base de un tercero y sincroniza sus roles múltiples sin borrar historial.
     *
     * @param array<string, mixed> $data
     * @return array{ok: bool, message: string, errors: array<string, string>, data: array<string, mixed>}
     */
    public function editar(array $data, int $actorId, int $empresaId, bool $puedeRegularizarDoc = true): array
    {
        $id = (int) $data['id'];
        $actual = $this->repository->buscarPorId($id, $empresaId);
        if ($actual === null) {
            return [
                'ok'      => false,
                'message' => 'El tercero solicitado no existe o fue eliminado.',
                'errors'  => ['id' => 'Tercero no encontrado.'],
                'data'    => [],
            ];
        }

        // Inmutabilidad condicional de clave de negocio (Regla 3.7 de GEMINI.md)
        // EXCEPCIÓN: un tercero SIN_DOC SÍ puede regularizarse asignándole DNI/RUC/CE/PASAPORTE conservando su historial.
        $refs = $this->repository->contarReferenciasTotales($id);
        $tipoDocActual = (string) $actual['tipo_documento'];
        $numDocActual = (string) ($actual['numero_documento'] ?? '');
        $codInternoActual = $actual['codigo_interno'] !== null ? (string) $actual['codigo_interno'] : null;
        $esActualSinDoc = $tipoDocActual === 'SIN_DOC';
        $esNuevoSinDoc = (string) $data['tipo_documento'] === 'SIN_DOC';
        $esRegularizacion = $esActualSinDoc && !$esNuevoSinDoc;

        if ($esRegularizacion && !$puedeRegularizarDoc) {
            $this->auditLogger->registrar(
                'ACCESO_DENEGADO',
                'terceros',
                $id,
                ['tipo_documento' => $tipoDocActual, 'codigo_interno' => $codInternoActual],
                ['intento_regularizacion' => (string) $data['tipo_documento'], 'permiso_requerido' => 'directorio.terceros.regularizar_doc'],
                $actorId,
                $empresaId
            );
            $motivoPermiso = 'No cuentas con permiso para regularizar el documento fiscal de un tercero SIN_DOC.';
            return [
                'ok'      => false,
                'message' => $motivoPermiso,
                'errors'  => ['tipo_documento' => $motivoPermiso],
                'data'    => ['forbidden' => true],
            ];
        }

        $docBloqueado = !$esActualSinDoc && $refs['total'] > 0;

        if ($docBloqueado && ((string) $data['tipo_documento'] !== $tipoDocActual || (string) ($data['numero_documento'] ?? '') !== $numDocActual)) {
            $motivo = sprintf(
                'No puedes modificar el documento porque este tercero ya tiene %d referencia(s) operativa(s) registrada(s).',
                $refs['total']
            );
            return [
                'ok'      => false,
                'message' => $motivo,
                'errors'  => ['numero_documento' => $motivo],
                'data'    => [],
            ];
        }

        if ($docBloqueado) {
            $data['tipo_documento'] = $tipoDocActual;
            $data['numero_documento'] = $numDocActual;
            $data['codigo_doc_sunat'] = (string) $actual['codigo_doc_sunat'];
            $data['tipo_persona'] = (string) $actual['tipo_persona'];
            $data['requiere_regularizacion_fiscal'] = 0;
        }

        // Conservar código interno si ya existe; si cambia a SIN_DOC sin código previo, generarlo en la transacción
        $data['codigo_interno'] = $codInternoActual;

        if ($data['sucursal_id'] !== null) {
            $sucursal = $this->sucursalRepository->buscarPorId((int) $data['sucursal_id'], $empresaId);
            if ($sucursal === null) {
                return [
                    'ok'      => false,
                    'message' => 'La sucursal de referencia seleccionada no pertenece a la empresa actual.',
                    'errors'  => ['sucursal_id' => 'Sucursal no válida para esta empresa.'],
                    'data'    => [],
                ];
            }
        }

        // Proteger coherencia con Seguridad -> Usuarios: no retirar el rol EMPLEADO mientras tenga usuario ACTIVO
        $rolesAnteriores = $this->extraerRolesActivos($actual['roles_detalle'] ?? []);
        if (in_array('EMPLEADO', $rolesAnteriores, true) && !in_array('EMPLEADO', $data['roles'], true)) {
            $usuarioActivo = $this->repository->buscarUsuarioActivoVinculado($id, $empresaId);
            if ($usuarioActivo !== null) {
                $msg = sprintf(
                    'No puedes desactivar el rol Empleado porque este tercero tiene la cuenta de usuario "%s" activa. Desactívala primero en Seguridad → Usuarios.',
                    $usuarioActivo['usuario']
                );
                return [
                    'ok'      => false,
                    'message' => $msg,
                    'errors'  => ['roles' => $msg],
                    'data'    => [],
                ];
            }
        }

        $duplicado = null;
        if (!$esNuevoSinDoc) {
            $duplicado = $this->repository->buscarPorDocumento(
                $empresaId,
                (string) $data['tipo_documento'],
                $data['numero_documento'] !== null ? (string) $data['numero_documento'] : null,
                $id
            );
        }
        if ($duplicado !== null) {
            $msgDuplicado = 'Este DNI/RUC ya está registrado. Edita la ficha existente si deseas agregarle otro rol.';
            return [
                'ok'      => false,
                'message' => $msgDuplicado,
                'errors'  => ['numero_documento' => $msgDuplicado],
                'data'    => [],
            ];
        }

        $ultimaConsulta = $actual['ultima_consulta_doc_at'] !== null
            ? (string) $actual['ultima_consulta_doc_at']
            : null;
        if (!$esNuevoSinDoc && str_starts_with((string) $data['origen_datos'], 'API_') && $data['origen_datos'] !== (string) $actual['origen_datos']) {
            $ultimaConsulta = date('Y-m-d H:i:s');
        }

        $this->pdo->beginTransaction();
        try {
            if ($esNuevoSinDoc && empty($data['codigo_interno'])) {
                $data['codigo_interno'] = $this->repository->generarSiguienteCodigoInterno($empresaId);
            }
            $payload = array_merge($data, [
                'ultima_consulta_doc_at' => $ultimaConsulta,
                'updated_by'             => $actorId,
            ]);
            $this->repository->actualizar($id, $empresaId, $payload);
            $cambioRoles = $this->repository->sincronizarRoles($id, $empresaId, $data['roles'], $actorId);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $snapshotAnterior = $this->extraerSnapshotAuditoria($actual);
        $snapshotNuevo = $this->extraerSnapshotAuditoria($payload);

        if ($esRegularizacion) {
            $this->auditLogger->registrar(
                'REGULARIZAR_DOC_TERCERO',
                'terceros',
                $id,
                [
                    'tipo_documento'                 => $tipoDocActual,
                    'codigo_interno'                 => $codInternoActual,
                    'requiere_regularizacion_fiscal' => 1,
                    'nombre_completo'                => (string) $actual['nombre_completo'],
                ],
                [
                    'tipo_documento'                 => (string) $data['tipo_documento'],
                    'numero_documento'               => (string) ($data['numero_documento'] ?? ''),
                    'codigo_interno'                 => $data['codigo_interno'],
                    'requiere_regularizacion_fiscal' => 0,
                    'nombre_completo'                => (string) $data['nombre_completo'],
                    'referencias_conservadas'        => $refs['total'],
                ],
                $actorId,
                $empresaId
            );
        } elseif ($snapshotAnterior !== $snapshotNuevo) {
            $this->auditLogger->registrar(
                'EDITAR_TERCERO',
                'terceros',
                $id,
                $snapshotAnterior,
                $snapshotNuevo,
                $actorId,
                $empresaId
            );
        }

        if (!empty($cambioRoles['activados']) || !empty($cambioRoles['desactivados'])) {
            $this->auditLogger->registrar(
                'ACTUALIZAR_ROLES_TERCERO',
                'terceros',
                $id,
                [
                    'documento' => $tipoDocActual . ' ' . $numDocActual,
                    'roles'     => $cambioRoles['anteriores_activos'],
                ],
                [
                    'documento'    => (string) $data['tipo_documento'] . ' ' . (string) $data['numero_documento'],
                    'roles'        => $cambioRoles['nuevos_activos'],
                    'activados'    => $cambioRoles['activados'],
                    'desactivados' => $cambioRoles['desactivados'],
                ],
                $actorId,
                $empresaId
            );
        }

        return [
            'ok'      => true,
            'message' => 'Datos del tercero actualizados correctamente.',
            'errors'  => [],
            'data'    => [
                'id'      => $id,
                'tercero' => [
                    'id'                => $id,
                    'tipo_persona'                   => (string) $data['tipo_persona'],
                    'tipo_documento'                 => (string) $data['tipo_documento'],
                    'numero_documento'               => (string) ($data['numero_documento'] ?? ''),
                    'codigo_interno'                 => (string) ($data['codigo_interno'] ?? ''),
                    'requiere_regularizacion_fiscal' => (bool) ($data['requiere_regularizacion_fiscal'] ?? false),
                    'nombres'                        => (string) ($data['nombres'] ?? ''),
                    'apellido_paterno'  => (string) ($data['apellido_paterno'] ?? ''),
                    'apellido_materno'  => (string) ($data['apellido_materno'] ?? ''),
                    'nombre_completo'   => (string) $data['nombre_completo'],
                    'correo'            => (string) ($data['correo'] ?? ''),
                    'telefono'          => (string) ($data['telefono'] ?? ''),
                    'origen_datos'      => (string) $data['origen_datos'],
                    'roles'             => $data['roles'],
                    'estado'            => (string) $actual['estado'],
                    'referencias_total' => $refs['total'],
                ],
            ],
        ];
    }

    /**
     * Activa o desactiva un tercero conservando todo su historial y roles.
     *
     * @return array{ok: bool, message: string, data: array<string, mixed>}
     */
    public function cambiarEstado(int $id, string $nuevoEstado, int $actorId, int $empresaId): array
    {
        $actual = $this->repository->buscarPorId($id, $empresaId);
        if ($actual === null) {
            return [
                'ok'      => false,
                'message' => 'El tercero solicitado no existe o fue eliminado.',
                'data'    => [],
            ];
        }

        if ((string) $actual['estado'] === $nuevoEstado) {
            return [
                'ok'      => true,
                'message' => 'El estado del tercero ya se encontraba actualizado.',
                'data'    => ['id' => $id, 'estado' => $nuevoEstado],
            ];
        }

        if ($nuevoEstado === 'INACTIVO') {
            $usuarioActivo = $this->repository->buscarUsuarioActivoVinculado($id, $empresaId);
            if ($usuarioActivo !== null) {
                return [
                    'ok'      => false,
                    'message' => sprintf(
                        'No puedes desactivar este tercero mientras tenga la cuenta de usuario "%s" activa. Desactiva primero su acceso en Seguridad → Usuarios.',
                        $usuarioActivo['usuario']
                    ),
                    'data'    => [],
                ];
            }
        }

        if ($nuevoEstado === 'ACTIVO') {
            $rolesActivos = $this->extraerRolesActivos($actual['roles_detalle'] ?? []);
            if (empty($rolesActivos)) {
                return [
                    'ok'      => false,
                    'message' => 'No se puede activar este tercero porque no tiene ningún rol activo. Edita su ficha y asigna al menos un rol.',
                    'data'    => [],
                ];
            }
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
            'CAMBIAR_ESTADO_TERCERO',
            'terceros',
            $id,
            ['estado' => $actual['estado']],
            [
                'estado'          => $nuevoEstado,
                'documento'       => (string) $actual['tipo_documento'] . ' ' . (string) $actual['numero_documento'],
                'nombre_completo' => (string) $actual['nombre_completo'],
            ],
            $actorId,
            $empresaId
        );

        return [
            'ok'      => true,
            'message' => sprintf(
                'Tercero "%s" %s correctamente.',
                (string) $actual['nombre_completo'],
                $nuevoEstado === 'ACTIVO' ? 'activado' : 'desactivado'
            ),
            'data'    => ['id' => $id, 'estado' => $nuevoEstado],
        ];
    }

    /**
     * Elimina lógicamente (`deleted_at`) un tercero con 0 referencias operativas,
     * liberando el documento único y dejando rastro en Auditoría Forense.
     *
     * @return array{ok: bool, message: string, data: array<string, mixed>}
     */
    public function eliminar(int $id, int $actorId, int $empresaId): array
    {
        $actual = $this->repository->buscarPorId($id, $empresaId);
        if ($actual === null) {
            return [
                'ok'      => false,
                'message' => 'El tercero solicitado no existe o ya fue eliminado.',
                'data'    => [],
            ];
        }

        $refs = $this->repository->contarReferenciasTotales($id);
        if ($refs['total'] > 0) {
            return [
                'ok'      => false,
                'message' => sprintf(
                    'No se puede eliminar este tercero porque tiene %d referencia(s) operativa(s) vinculada(s). Desactívalo en su lugar.',
                    $refs['total']
                ),
                'data'    => [],
            ];
        }

        $docOriginal = $actual['numero_documento'] !== null ? (string) $actual['numero_documento'] : null;
        $codOriginal = $actual['codigo_interno'] !== null ? (string) $actual['codigo_interno'] : null;
        $docArchivado = $docOriginal !== null ? ('X' . $id) : null;
        $codArchivado = $codOriginal !== null ? ('X' . $id) : null;
        $rolesActivos = $this->extraerRolesActivos($actual['roles_detalle'] ?? []);

        $this->pdo->beginTransaction();
        try {
            $this->repository->eliminarLogico($id, $empresaId, $docArchivado, $actorId, $codArchivado);
            (new EmpleadoPerfilRepository($this->pdo))->archivarPorTercero($id, $empresaId, $actorId);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $docDisplay = $docOriginal !== null && $docOriginal !== ''
            ? $docOriginal
            : ($codOriginal ?? ('ID-' . $id));

        $this->auditLogger->registrar(
            'ELIMINAR_TERCERO',
            'terceros',
            $id,
            [
                'tipo_documento'   => (string) $actual['tipo_documento'],
                'numero_documento' => $docOriginal,
                'codigo_interno'   => $codOriginal,
                'nombre_completo'  => (string) $actual['nombre_completo'],
                'roles'            => $rolesActivos,
                'estado'           => (string) $actual['estado'],
            ],
            [
                'eliminado_logico'    => true,
                'documento_archivado' => $docArchivado,
                'codigo_archivado'    => $codArchivado,
            ],
            $actorId,
            $empresaId
        );

        return [
            'ok'      => true,
            'message' => sprintf(
                'Tercero "%s" (%s %s) eliminado correctamente.',
                (string) $actual['nombre_completo'],
                (string) $actual['tipo_documento'],
                $docDisplay
            ),
            'data'    => ['id' => $id],
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function formatearFilaTercero(array $row): array
    {
        $id = (int) $row['id'];
        $rolesDetalle = is_array($row['roles_detalle'] ?? null) ? $row['roles_detalle'] : [];
        $rolesActivos = [];
        $rolesInactivos = [];

        foreach ($rolesDetalle as $rd) {
            $rol = (string) ($rd['rol'] ?? '');
            if ($rol === '') {
                continue;
            }
            if (($rd['estado'] ?? '') === 'ACTIVO') {
                $rolesActivos[] = $rol;
            } else {
                $rolesInactivos[] = $rol;
            }
        }

        $referenciasTotal = array_key_exists('referencias_total', $row)
            ? (int) $row['referencias_total']
            : $this->repository->contarReferenciasTotales($id)['total'];

        return [
            'id'                     => $id,
            'sucursal_id'            => $row['sucursal_id'] !== null ? (int) $row['sucursal_id'] : null,
            'sucursal_nombre'        => (string) ($row['sucursal_nombre'] ?? ''),
            'lista_precio_id'        => isset($row['lista_precio_id']) ? (int) $row['lista_precio_id'] : null,
            'tipo_persona'           => (string) $row['tipo_persona'],
            'tipo_documento'                 => (string) $row['tipo_documento'],
            'codigo_doc_sunat'               => (string) $row['codigo_doc_sunat'],
            'numero_documento'               => (string) ($row['numero_documento'] ?? ''),
            'codigo_interno'                 => (string) ($row['codigo_interno'] ?? ''),
            'requiere_regularizacion_fiscal' => (bool) ($row['requiere_regularizacion_fiscal'] ?? ((string) $row['tipo_documento'] === 'SIN_DOC')),
            'nombres'                        => (string) ($row['nombres'] ?? ''),
            'apellido_paterno'       => (string) ($row['apellido_paterno'] ?? ''),
            'apellido_materno'       => (string) ($row['apellido_materno'] ?? ''),
            'razon_social'           => (string) ($row['razon_social'] ?? ''),
            'nombre_comercial'       => (string) ($row['nombre_comercial'] ?? ''),
            'nombre_completo'        => (string) $row['nombre_completo'],
            'direccion'              => (string) ($row['direccion'] ?? ''),
            'ubigeo'                 => (string) ($row['ubigeo'] ?? ''),
            'departamento'           => (string) ($row['departamento'] ?? ''),
            'provincia'              => (string) ($row['provincia'] ?? ''),
            'distrito'               => (string) ($row['distrito'] ?? ''),
            'telefono'               => (string) ($row['telefono'] ?? ''),
            'correo'                 => (string) ($row['correo'] ?? ''),
            'observaciones'          => (string) ($row['observaciones'] ?? ''),
            'origen_datos'           => (string) ($row['origen_datos'] ?? 'MANUAL'),
            'estado_sunat'           => (string) ($row['estado_sunat'] ?? ''),
            'condicion_sunat'        => (string) ($row['condicion_sunat'] ?? ''),
            'ultima_consulta_doc_at' => $row['ultima_consulta_doc_at'] !== null ? (string) $row['ultima_consulta_doc_at'] : null,
            'estado'                 => (string) $row['estado'],
            'roles'                  => $rolesActivos,
            'roles_inactivos'        => $rolesInactivos,
            'referencias_total'      => $referenciasTotal,
        ];
    }

    /**
     * @param array<int, array<string, mixed>> $rolesDetalle
     * @return array<int, string>
     */
    private function extraerRolesActivos(array $rolesDetalle): array
    {
        $activos = [];
        foreach ($rolesDetalle as $rd) {
            if (($rd['estado'] ?? '') === 'ACTIVO' && !empty($rd['rol'])) {
                $activos[] = (string) $rd['rol'];
            }
        }
        sort($activos);
        return $activos;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function extraerSnapshotAuditoria(array $row): array
    {
        return [
            'tipo_persona'                   => (string) ($row['tipo_persona'] ?? ''),
            'tipo_documento'                 => (string) ($row['tipo_documento'] ?? ''),
            'numero_documento'               => $row['numero_documento'] !== null ? (string) $row['numero_documento'] : null,
            'codigo_interno'                 => $row['codigo_interno'] ?? null,
            'requiere_regularizacion_fiscal' => (int) ($row['requiere_regularizacion_fiscal'] ?? 0),
            'nombre_completo'                => (string) ($row['nombre_completo'] ?? ''),
            'nombre_comercial' => $row['nombre_comercial'] ?? null,
            'direccion'        => $row['direccion'] ?? null,
            'ubigeo'           => $row['ubigeo'] ?? null,
            'telefono'         => $row['telefono'] ?? null,
            'correo'           => $row['correo'] ?? null,
            'sucursal_id'      => $row['sucursal_id'] !== null ? (int) $row['sucursal_id'] : null,
            'origen_datos'     => (string) ($row['origen_datos'] ?? 'MANUAL'),
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function resumirRelacionado(array $row): array
    {
        return [
            'id'               => (int) $row['id'],
            'tipo_documento'   => (string) $row['tipo_documento'],
            'numero_documento' => (string) $row['numero_documento'],
            'nombre_completo'  => (string) $row['nombre_completo'],
            'estado'           => (string) $row['estado'],
            'roles'            => $this->extraerRolesActivos($row['roles_detalle'] ?? []),
        ];
    }
}
