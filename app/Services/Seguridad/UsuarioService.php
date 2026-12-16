<?php

declare(strict_types=1);

namespace App\Services\Seguridad;

use App\Core\Database;
use App\Repositories\Configuracion\AlmacenRepository;
use App\Repositories\Seguridad\ActivationTokenRepository;
use App\Repositories\Seguridad\CargoRepository;
use App\Repositories\Seguridad\PermisoRepository;
use App\Repositories\Seguridad\SessionRepository;
use App\Repositories\Seguridad\UsuarioRepository;
use App\Repositories\Seguridad\UsuarioRolPermisoRepository;
use App\Services\Configuracion\BrandingService;
use DateTimeImmutable;
use PDO;
use Throwable;

class UsuarioService
{
    private PDO $pdo;
    private UsuarioRepository $usuarioRepository;
    private CargoRepository $cargoRepository;
    private PermisoRepository $permisoRepository;
    private UsuarioRolPermisoRepository $rolPermisoRepository;
    private PermisoResolverService $permisoResolver;
    private AlmacenRepository $almacenRepository;
    private SessionRepository $sessionRepository;
    private SessionManager $sessionManager;
    private ActivationTokenRepository $activationTokenRepository;
    private ActivacionService $activacionService;
    private BrandingService $brandingService;
    private AuditLogger $auditLogger;

    public function __construct(
        ?UsuarioRepository $usuarioRepository = null,
        ?CargoRepository $cargoRepository = null,
        ?SessionRepository $sessionRepository = null,
        ?SessionManager $sessionManager = null,
        ?AuditLogger $auditLogger = null,
        ?PDO $pdo = null,
        ?AlmacenRepository $almacenRepository = null,
        ?UsuarioRolPermisoRepository $rolPermisoRepository = null,
        ?PermisoRepository $permisoRepository = null,
        ?PermisoResolverService $permisoResolver = null,
        ?ActivationTokenRepository $activationTokenRepository = null,
        ?ActivacionService $activacionService = null,
        ?BrandingService $brandingService = null
    ) {
        $this->pdo = $pdo ?? Database::getConnection();
        $this->usuarioRepository = $usuarioRepository ?? new UsuarioRepository($this->pdo);
        $this->cargoRepository = $cargoRepository ?? new CargoRepository($this->pdo);
        $this->permisoRepository = $permisoRepository ?? new PermisoRepository($this->pdo);
        $this->rolPermisoRepository = $rolPermisoRepository ?? new UsuarioRolPermisoRepository($this->pdo);
        $this->permisoResolver = $permisoResolver ?? new PermisoResolverService($this->permisoRepository, $this->rolPermisoRepository, $this->pdo);
        $this->almacenRepository = $almacenRepository ?? new AlmacenRepository($this->pdo);
        $this->sessionRepository = $sessionRepository ?? new SessionRepository($this->pdo);
        $this->auditLogger = $auditLogger ?? new AuditLogger();
        $this->sessionManager = $sessionManager ?? new SessionManager($this->sessionRepository, $this->auditLogger, $this->permisoResolver, $this->almacenRepository);
        $this->activationTokenRepository = $activationTokenRepository ?? new ActivationTokenRepository($this->pdo);
        $this->activacionService = $activacionService ?? new ActivacionService(
            $this->activationTokenRepository,
            $this->usuarioRepository,
            $this->sessionRepository,
            $this->permisoResolver,
            $this->auditLogger,
            $this->pdo
        );
        $this->brandingService = $brandingService ?? new BrandingService(null, null, $this->auditLogger, $this->pdo);
    }

    /**
     * @param array{q?: string, cargo_id?: int, estado?: string} $filtros
     * @return array<string, mixed>
     */
    public function listarPaginado(
        int $empresaId,
        array $filtros,
        int $page,
        int $perPage,
        int $timeoutMinutes
    ): array {
        $fechaLimite = (new DateTimeImmutable('now'))
            ->modify(sprintf('-%d minutes', max(1, $timeoutMinutes)))
            ->format('Y-m-d H:i:s');

        $resultado = $this->usuarioRepository->paginar($empresaId, $filtros, $page, $perPage, $fechaLimite);
        $ahora = new DateTimeImmutable('now');

        $userIds = array_map(static fn (array $r): int => (int) $r['id'], $resultado['items']);
        $cargosPorUsuario = $this->rolPermisoRepository->obtenerCargosPorUsuarios($userIds);
        $excPorUsuario = $this->rolPermisoRepository->obtenerResumenExcepcionesPorUsuarios($userIds);
        $tokensPorUsuario = $this->activationTokenRepository->obtenerUltimoPendientePorUsuarios($userIds);

        $items = [];
        foreach ($resultado['items'] as $row) {
            $uid = (int) $row['id'];
            $bloqueado = false;
            if (!empty($row['bloqueado_hasta'])) {
                try {
                    $bloqueado = (new DateTimeImmutable((string) $row['bloqueado_hasta'])) > $ahora;
                } catch (Throwable) {
                    $bloqueado = false;
                }
            }

            $almacenIds = [];
            if (!empty($row['almacen_ids_csv'])) {
                foreach (explode(',', (string) $row['almacen_ids_csv']) as $aid) {
                    $num = (int) trim($aid);
                    if ($num > 0) {
                        $almacenIds[] = $num;
                    }
                }
            }

            $cargosUsuario = $cargosPorUsuario[$uid] ?? [];
            if (empty($cargosUsuario) && !empty($row['cargo_id'])) {
                $cargosUsuario = [[
                    'id'           => (int) $row['cargo_id'],
                    'codigo'       => (string) ($row['cargo_codigo'] ?? ''),
                    'nombre'       => (string) ($row['cargo_nombre'] ?? ''),
                    'estado'       => (string) ($row['cargo_estado'] ?? 'ACTIVO'),
                    'es_sistema'   => (bool) ($row['cargo_es_sistema'] ?? false),
                    'es_principal' => true,
                ]];
            }

            $cargoIds = [];
            $nombresCargos = [];
            $esSistema = false;
            $principal = $cargosUsuario[0] ?? null;
            foreach ($cargosUsuario as $c) {
                $cargoIds[] = (int) $c['id'];
                $nombresCargos[] = (string) $c['nombre'];
                if (!empty($c['es_sistema']) && ($c['estado'] ?? '') === 'ACTIVO') {
                    $esSistema = true;
                }
                if (!empty($c['es_principal'])) {
                    $principal = $c;
                }
            }

            $exc = $excPorUsuario[$uid] ?? ['permitir' => 0, 'denegar' => 0, 'temporales' => 0, 'total' => 0];
            $tokPend = $tokensPorUsuario[$uid] ?? null;
            $activacionEstado = 'NINGUNA';
            $activacionTipo = '';
            $activacionExpiraUi = '';
            if ($tokPend !== null) {
                $activacionTipo = (string) ($tokPend['tipo'] ?? 'ALTA');
                $activacionExpiraUi = self::formatearFechaUi((string) $tokPend['expira_at']);
                try {
                    $dtExp = new DateTimeImmutable((string) $tokPend['expira_at']);
                    $activacionEstado = $dtExp > $ahora ? 'PENDIENTE' : 'VENCIDA';
                } catch (Throwable) {
                    $activacionEstado = 'VENCIDA';
                }
            }

            $items[] = [
                'id'                     => $uid,
                'usuario'                => (string) $row['usuario'],
                'nombres'                => (string) $row['nombres'],
                'apellidos'              => (string) $row['apellidos'],
                'nombre_completo'        => trim((string) $row['nombres'] . ' ' . (string) $row['apellidos']),
                'documento_tipo'         => $row['documento_tipo'] !== null ? (string) $row['documento_tipo'] : '',
                'documento_numero'       => $row['documento_numero'] !== null ? (string) $row['documento_numero'] : '',
                'correo'                 => $row['correo'] !== null ? (string) $row['correo'] : '',
                'celular'                => $row['celular'] !== null ? (string) $row['celular'] : '',
                'cargo_id'               => $principal !== null ? (int) $principal['id'] : (int) $row['cargo_id'],
                'cargo_codigo'           => $principal !== null ? (string) $principal['codigo'] : (string) ($row['cargo_codigo'] ?? ''),
                'cargo_nombre'           => $principal !== null ? (string) $principal['nombre'] : (string) ($row['cargo_nombre'] ?? ''),
                'cargo_es_sistema'       => $esSistema,
                'cargos'                 => $cargosUsuario,
                'cargo_ids'              => $cargoIds,
                'roles_resumen'          => $this->permisoResolver->formatearResumenRoles($nombresCargos),
                'roles_detalle'          => implode(', ', $nombresCargos),
                'excepciones_permitir'   => $exc['permitir'],
                'excepciones_denegar'    => $exc['denegar'],
                'excepciones_temporales' => $exc['temporales'],
                'excepciones_total'      => $exc['total'],
                'activacion_estado'      => $activacionEstado,
                'activacion_tipo'        => $activacionTipo,
                'activacion_expira_ui'   => $activacionExpiraUi,
                'estado'                 => (string) $row['estado'],
                'acceso_todos_almacenes' => (bool) ($row['acceso_todos_almacenes'] ?? true),
                'almacen_ids'            => $almacenIds,
                'debe_cambiar_clave'     => (bool) $row['debe_cambiar_clave'],
                'bloqueado'              => $bloqueado,
                'sesiones_activas'       => (int) $row['sesiones_activas'],
                'ultimo_acceso_ui'       => !empty($row['ultimo_acceso_at'])
                    ? self::formatearFechaUi((string) $row['ultimo_acceso_at'])
                    : 'Sin ingresos',
            ];
        }

        return [
            'items'   => $items,
            'meta'    => $resultado['meta'],
            'resumen' => $resultado['resumen'],
        ];
    }

    /**
     * Busca usuarios homónimos (mismos nombres y apellidos) para advertencia preventiva no bloqueante en UI.
     *
     * @return array<int, array<string, mixed>>
     */
    public function verificarHomonimos(
        int $empresaId,
        string $nombres,
        string $apellidos,
        ?int $excluirId = null
    ): array {
        $n = trim($nombres);
        $a = trim($apellidos);
        if (mb_strlen($n, 'UTF-8') < 2 || mb_strlen($a, 'UTF-8') < 2) {
            return [];
        }

        $rows = $this->usuarioRepository->buscarHomonimos($empresaId, $n, $a, $excluirId);
        $coincidencias = [];
        foreach ($rows as $row) {
            $coincidencias[] = [
                'id'               => (int) $row['id'],
                'usuario'          => (string) $row['usuario'],
                'nombre_completo'  => trim((string) $row['nombres'] . ' ' . (string) $row['apellidos']),
                'documento_tipo'   => $row['documento_tipo'] !== null ? (string) $row['documento_tipo'] : '',
                'documento_numero' => $row['documento_numero'] !== null ? (string) $row['documento_numero'] : '',
                'estado'           => (string) $row['estado'],
            ];
        }

        return $coincidencias;
    }

    /**
     * Crea un usuario interno con contraseña temporal y asignación multi-rol RBAC.
     *
     * @param array<string, mixed> $data
     * @return array{ok: bool, message: string, errors: array<string, string>, data: array<string, mixed>}
     */
    public function crear(int $empresaId, array $data, int $actorId): array
    {
        $errors = [];

        if ($this->usuarioRepository->existeUsuario((string) $data['usuario'])) {
            $errors['usuario'] = 'Este nombre de usuario ya está registrado.';
        }

        if (!empty($data['correo']) && $this->usuarioRepository->existeCorreo((string) $data['correo'])) {
            $errors['correo'] = 'Este correo electrónico ya pertenece a otro usuario.';
        }

        $docTipo = $data['documento_tipo'] ?? null;
        $docNum = $data['documento_numero'] ?? null;
        if ($docTipo !== null && $docNum !== null && $this->usuarioRepository->existeDocumento($empresaId, (string) $docTipo, (string) $docNum)) {
            $errors['documento_numero'] = 'Este número de documento ya está registrado en otro usuario.';
        }

        $cargoIdsSolicitados = array_values(array_unique(array_filter(
            array_map('intval', (array) ($data['cargo_ids'] ?? [])),
            static fn (int $cid): bool => $cid > 0
        )));
        $cargosValidos = $this->cargoRepository->buscarActivosPorIds($empresaId, $cargoIdsSolicitados);
        $cargoIdsValidos = array_map(static fn (array $c): int => (int) $c['id'], $cargosValidos);

        if (empty($cargoIdsSolicitados) || count($cargoIdsValidos) !== count($cargoIdsSolicitados)) {
            $errors['cargo_ids'] = 'Uno o más cargos seleccionados no existen o se encuentran inactivos.';
        }

        $cargoPrincipalId = (int) ($data['cargo_principal_id'] ?? 0);
        if (!in_array($cargoPrincipalId, $cargoIdsValidos, true) && !empty($cargoIdsValidos)) {
            $cargoPrincipalId = $cargoIdsValidos[0];
        }

        $accesoTodos = !empty($data['acceso_todos_almacenes']);
        $almacenIdsValidos = $accesoTodos
            ? []
            : $this->almacenRepository->filtrarIdsValidosEmpresa($empresaId, (array) ($data['almacen_ids'] ?? []));

        if (!$accesoTodos && empty($almacenIdsValidos)) {
            $errors['almacen_ids'] = 'Selecciona al menos un almacén válido.';
        }

        if (!empty($errors)) {
            return [
                'ok'      => false,
                'message' => reset($errors) ?: 'Revisa los datos ingresados.',
                'errors'  => $errors,
                'data'    => [],
            ];
        }

        $vigenciaHoras = (int) ($data['vigencia_horas'] ?? ActivacionService::VIGENCIA_DEFECTO);
        // Hash aleatorio inusable hasta que el usuario configure su clave personal vía enlace de un solo uso
        $passwordHash = password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT);

        $this->pdo->beginTransaction();
        try {
            $nuevoId = $this->usuarioRepository->crear([
                'empresa_id'             => $empresaId,
                'cargo_id'               => $cargoPrincipalId,
                'usuario'                => (string) $data['usuario'],
                'password_hash'          => $passwordHash,
                'nombres'                => (string) $data['nombres'],
                'apellidos'              => (string) $data['apellidos'],
                'documento_tipo'         => $docTipo,
                'documento_numero'       => $docNum,
                'correo'                 => $data['correo'],
                'celular'                => $data['celular'],
                'acceso_todos_almacenes' => $accesoTodos,
                'debe_cambiar_clave'     => true,
                'created_by'             => $actorId,
            ]);
            $this->rolPermisoRepository->sincronizarCargosUsuario($nuevoId, $cargoIdsValidos, $cargoPrincipalId, $actorId);
            if (!$accesoTodos) {
                $this->almacenRepository->sincronizarAlmacenesUsuario($nuevoId, $almacenIdsValidos, $actorId);
            }
            $enlace = $this->activacionService->emitirEnlace($empresaId, $nuevoId, 'ALTA', $vigenciaHoras, $actorId);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $cargoCodigos = array_map(static fn (array $c): string => (string) $c['codigo'], $cargosValidos);
        $cargoNombres = array_map(static fn (array $c): string => (string) $c['nombre'], $cargosValidos);
        $nombreCompleto = trim((string) $data['nombres'] . ' ' . (string) $data['apellidos']);

        $this->auditLogger->registrar(
            'CREAR_USUARIO',
            'usuarios',
            $nuevoId,
            null,
            [
                'usuario'                => (string) $data['usuario'],
                'nombre_completo'        => $nombreCompleto,
                'documento_tipo'         => $docTipo,
                'documento_numero'       => $docNum,
                'cargo_principal_id'     => $cargoPrincipalId,
                'cargo_ids'              => $cargoIdsValidos,
                'cargo_codigos'          => $cargoCodigos,
                'acceso_todos_almacenes' => $accesoTodos,
                'almacen_ids'            => $almacenIdsValidos,
                'activacion_metodo'      => 'ENLACE_UNICO',
                'vigencia_horas'         => $enlace['vigencia_horas'],
                'activacion_expira_at'   => $enlace['expira_at_db'],
            ],
            $actorId,
            $empresaId
        );

        $branding = $this->brandingService->obtenerConfiguracion($empresaId);

        return [
            'ok'      => true,
            'message' => sprintf('Usuario "@%s" creado. Entrega el enlace de activación (vigente %dh).', (string) $data['usuario'], $enlace['vigencia_horas']),
            'errors'  => [],
            'data'    => [
                'id'             => $nuevoId,
                'entrega_enlace' => [
                    'tipo'             => 'ALTA',
                    'empresa_nombre'   => (string) ($branding['nombre_comercial'] ?? 'ERP Embotelladora'),
                    'nombre_completo'  => $nombreCompleto,
                    'usuario'          => (string) $data['usuario'],
                    'correo'           => $data['correo'] !== null ? (string) $data['correo'] : '',
                    'celular'          => $data['celular'] !== null ? (string) $data['celular'] : '',
                    'roles_detalle'    => implode(', ', $cargoNombres),
                    'url_activacion'   => $enlace['url_activacion'],
                    'url_login'        => $enlace['url_login'],
                    'vigencia_horas'   => $enlace['vigencia_horas'],
                    'expira_at_ui'     => $enlace['expira_at_ui'],
                    'soporte_nombre'   => (string) ($branding['soporte_nombre'] ?? ''),
                    'soporte_telefono' => (string) ($branding['soporte_telefono'] ?? ''),
                    'soporte_correo'   => (string) ($branding['soporte_correo'] ?? ''),
                ],
            ],
        ];
    }

    /**
     * Edita datos de perfil y roles múltiples RBAC de un usuario con protección Anti-Lockout
     * y propagación en vivo vía `usuarios.permisos_version`.
     *
     * @param array<string, mixed> $data
     * @return array{ok: bool, message: string, errors: array<string, string>, data: array<string, mixed>}
     */
    public function editar(int $empresaId, array $data, int $actorId): array
    {
        $usuarioId = (int) $data['id'];
        $actual = $this->usuarioRepository->buscarPorIdEmpresa($usuarioId, $empresaId);
        if ($actual === null) {
            return [
                'ok'      => false,
                'message' => 'El usuario solicitado no existe.',
                'errors'  => ['id' => 'Usuario no encontrado.'],
                'data'    => [],
            ];
        }

        $errors = [];

        if ($this->usuarioRepository->existeUsuario((string) $data['usuario'], $usuarioId)) {
            $errors['usuario'] = 'Este nombre de usuario ya está en uso.';
        }

        if (!empty($data['correo']) && $this->usuarioRepository->existeCorreo((string) $data['correo'], $usuarioId)) {
            $errors['correo'] = 'Este correo electrónico ya está en uso por otro usuario.';
        }

        $docTipo = $data['documento_tipo'] ?? null;
        $docNum = $data['documento_numero'] ?? null;
        if ($docTipo !== null && $docNum !== null && $this->usuarioRepository->existeDocumento($empresaId, (string) $docTipo, (string) $docNum, $usuarioId)) {
            $errors['documento_numero'] = 'Este número de documento ya está registrado en otro usuario.';
        }

        $cargoIdsSolicitados = array_values(array_unique(array_filter(
            array_map('intval', (array) ($data['cargo_ids'] ?? [])),
            static fn (int $cid): bool => $cid > 0
        )));
        $cargosValidos = $this->cargoRepository->buscarActivosPorIds($empresaId, $cargoIdsSolicitados);
        $cargoIdsValidos = array_map(static fn (array $c): int => (int) $c['id'], $cargosValidos);

        if (empty($cargoIdsSolicitados) || count($cargoIdsValidos) !== count($cargoIdsSolicitados)) {
            $errors['cargo_ids'] = 'Uno o más cargos seleccionados no existen o se encuentran inactivos.';
        }

        $cargoPrincipalId = (int) ($data['cargo_principal_id'] ?? 0);
        if (!in_array($cargoPrincipalId, $cargoIdsValidos, true) && !empty($cargoIdsValidos)) {
            $cargoPrincipalId = $cargoIdsValidos[0];
        }

        // Protección Anti-Lockout: impedir quitar el rol de sistema (ADMIN) al último administrador activo
        $eraSistema = $this->rolPermisoRepository->usuarioTieneCargoSistemaActivo($usuarioId);
        $seraSistema = false;
        foreach ($cargosValidos as $c) {
            if (!empty($c['es_sistema'])) {
                $seraSistema = true;
                break;
            }
        }
        if ($eraSistema && !$seraSistema) {
            $otrosAdmins = $this->usuarioRepository->contarAdminsActivos($empresaId, $usuarioId);
            if ($otrosAdmins <= 0) {
                $errors['cargo_ids'] = 'No puedes retirar el rol de Administrador al último administrador activo del sistema.';
            }
        }

        $accesoTodos = !empty($data['acceso_todos_almacenes']);
        $almacenIdsValidos = $accesoTodos
            ? []
            : $this->almacenRepository->filtrarIdsValidosEmpresa($empresaId, (array) ($data['almacen_ids'] ?? []));

        if (!$accesoTodos && empty($almacenIdsValidos)) {
            $errors['almacen_ids'] = 'Selecciona al menos un almacén válido.';
        }

        if (!empty($errors)) {
            return [
                'ok'      => false,
                'message' => reset($errors) ?: 'Revisa los datos ingresados.',
                'errors'  => $errors,
                'data'    => [],
            ];
        }

        $cargosAnteriores = $this->rolPermisoRepository->obtenerCargosDeUsuario($usuarioId, false);
        $cargoIdsAnteriores = array_map(static fn (array $c): int => (int) $c['id'], $cargosAnteriores);
        $cargoCodigosAnteriores = array_map(static fn (array $c): string => (string) $c['codigo'], $cargosAnteriores);
        $almacenIdsAnteriores = $this->almacenRepository->obtenerIdsAsignadosUsuario($usuarioId);

        $antSorted = $cargoIdsAnteriores;
        $nvoSorted = $cargoIdsValidos;
        sort($antSorted);
        sort($nvoSorted);
        $rolesCambiaron = $antSorted !== $nvoSorted || (int) $actual['cargo_id'] !== $cargoPrincipalId;

        $almAntSorted = $almacenIdsAnteriores;
        $almNvoSorted = $accesoTodos ? [] : $almacenIdsValidos;
        sort($almAntSorted);
        sort($almNvoSorted);
        $almacenesCambiaron = ((bool) ($actual['acceso_todos_almacenes'] ?? true)) !== $accesoTodos
            || $almAntSorted !== $almNvoSorted;

        $permisosOAlcanceCambiaron = $rolesCambiaron || $almacenesCambiaron;
        $nuevaVersion = max(1, (int) ($actual['permisos_version'] ?? 1));

        $this->pdo->beginTransaction();
        try {
            $this->usuarioRepository->actualizar($usuarioId, $empresaId, [
                'cargo_id'               => $cargoPrincipalId,
                'usuario'                => (string) $data['usuario'],
                'nombres'                => (string) $data['nombres'],
                'apellidos'              => (string) $data['apellidos'],
                'documento_tipo'         => $docTipo,
                'documento_numero'       => $docNum,
                'correo'                 => $data['correo'],
                'celular'                => $data['celular'],
                'acceso_todos_almacenes' => $accesoTodos,
                'updated_by'             => $actorId,
            ]);
            $this->rolPermisoRepository->sincronizarCargosUsuario($usuarioId, $cargoIdsValidos, $cargoPrincipalId, $actorId);
            $this->almacenRepository->sincronizarAlmacenesUsuario(
                $usuarioId,
                $accesoTodos ? [] : $almacenIdsValidos,
                $actorId
            );
            if ($permisosOAlcanceCambiaron) {
                $nuevaVersion = $this->rolPermisoRepository->incrementarVersionPermisosUsuario($usuarioId, $actorId);
            }
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        // Si el usuario se editó a sí mismo, actualizar datos básicos, permisos y alcance de almacenes al instante
        if ($usuarioId === $actorId) {
            $_SESSION['user_usuario'] = (string) $data['usuario'];
            $_SESSION['user_name'] = trim((string) $data['nombres'] . ' ' . (string) $data['apellidos']);
            $this->sessionManager->refrescarContextoPermisosEnSesion($usuarioId, $nuevaVersion, $accesoTodos);
        }

        $cargoCodigosNuevos = array_map(static fn (array $c): string => (string) $c['codigo'], $cargosValidos);

        $this->auditLogger->registrar(
            'EDITAR_USUARIO',
            'usuarios',
            $usuarioId,
            [
                'usuario'                => $actual['usuario'],
                'nombres'                => $actual['nombres'],
                'apellidos'              => $actual['apellidos'],
                'documento_tipo'         => $actual['documento_tipo'] ?? null,
                'documento_numero'       => $actual['documento_numero'] ?? null,
                'correo'                 => $actual['correo'],
                'celular'                => $actual['celular'],
                'cargo_principal_id'     => (int) $actual['cargo_id'],
                'cargo_ids'              => $cargoIdsAnteriores,
                'cargo_codigos'          => $cargoCodigosAnteriores,
                'acceso_todos_almacenes' => (bool) ($actual['acceso_todos_almacenes'] ?? true),
                'almacen_ids'            => $almacenIdsAnteriores,
            ],
            [
                'usuario'                => (string) $data['usuario'],
                'nombres'                => (string) $data['nombres'],
                'apellidos'              => (string) $data['apellidos'],
                'documento_tipo'         => $docTipo,
                'documento_numero'       => $docNum,
                'correo'                 => $data['correo'],
                'celular'                => $data['celular'],
                'cargo_principal_id'     => $cargoPrincipalId,
                'cargo_ids'              => $cargoIdsValidos,
                'cargo_codigos'          => $cargoCodigosNuevos,
                'acceso_todos_almacenes' => $accesoTodos,
                'almacen_ids'            => $almacenIdsValidos,
                'permisos_version'       => $nuevaVersion,
            ],
            $actorId,
            $empresaId
        );

        return [
            'ok'      => true,
            'message' => $permisosOAlcanceCambiaron
                ? 'Usuario, roles y alcance actualizados. Los cambios aplican de inmediato.'
                : 'Datos del usuario actualizados correctamente.',
            'errors'  => [],
            'data'    => ['id' => $usuarioId, 'permisos_version' => $nuevaVersion],
        ];
    }

    /**
     * Obtiene la matriz tri-estado (Heredado / Permitir / Denegar) de excepciones individuales de un usuario.
     *
     * @return array{ok: bool, message: string, data: array<string, mixed>}
     */
    public function obtenerMatrizExcepciones(int $empresaId, int $usuarioId, int $actorId): array
    {
        $usuario = $this->usuarioRepository->buscarPorIdEmpresa($usuarioId, $empresaId);
        if ($usuario === null) {
            return [
                'ok'      => false,
                'message' => 'El usuario solicitado no existe.',
                'data'    => [],
            ];
        }

        $cargos = $this->rolPermisoRepository->obtenerCargosDeUsuario($usuarioId, false);
        $esAdmin = $this->rolPermisoRepository->usuarioTieneCargoSistemaActivo($usuarioId);
        $protegerAdminCore = $esAdmin && (
            $usuarioId === $actorId
            || $this->usuarioRepository->contarAdminsActivos($empresaId, $usuarioId) <= 0
        );

        $matriz = $this->permisoResolver->construirMatrizExcepcionesUsuario($usuarioId, $protegerAdminCore);

        return [
            'ok'      => true,
            'message' => 'Excepciones de permisos cargadas correctamente.',
            'data'    => [
                'usuario' => [
                    'id'               => (int) $usuario['id'],
                    'usuario'          => (string) $usuario['usuario'],
                    'nombre_completo'  => trim((string) $usuario['nombres'] . ' ' . (string) $usuario['apellidos']),
                    'documento_tipo'   => $usuario['documento_tipo'] !== null ? (string) $usuario['documento_tipo'] : '',
                    'documento_numero' => $usuario['documento_numero'] !== null ? (string) $usuario['documento_numero'] : '',
                    'estado'           => (string) $usuario['estado'],
                    'permisos_version' => (int) ($usuario['permisos_version'] ?? 1),
                    'es_admin'         => $esAdmin,
                    'cargos'           => array_map(static fn (array $c): array => [
                        'id'           => (int) $c['id'],
                        'codigo'       => (string) $c['codigo'],
                        'nombre'       => (string) $c['nombre'],
                        'estado'       => (string) $c['estado'],
                        'es_principal' => (bool) $c['es_principal'],
                    ], $cargos),
                ],
                'proteger_admin_core'         => $protegerAdminCore,
                'modulos'                     => $matriz['modulos'],
                'resumen'                     => $matriz['resumen'],
                'permisos_protegidos_denegar' => $matriz['permisos_protegidos_denegar'],
            ],
        ];
    }

    /**
     * Guarda las excepciones individuales (`PERMITIR` / `DENEGAR`) de un usuario de forma atómica,
     * incrementando `usuarios.permisos_version` y registrando el delta forense en Auditoría.
     *
     * @param array<int, array{permiso_id: int, tipo: string, motivo: ?string}> $excepcionesSolicitadas
     * @return array{ok: bool, message: string, errors: array<string, string>, data: array<string, mixed>}
     */
    public function guardarExcepciones(
        int $empresaId,
        int $usuarioId,
        array $excepcionesSolicitadas,
        ?string $motivoGlobal,
        int $actorId
    ): array {
        $usuario = $this->usuarioRepository->buscarPorIdEmpresa($usuarioId, $empresaId);
        if ($usuario === null) {
            return [
                'ok'      => false,
                'message' => 'El usuario solicitado no existe.',
                'errors'  => ['usuario_id' => 'Usuario no encontrado.'],
                'data'    => [],
            ];
        }

        $catalogo = $this->permisoRepository->listarTodos();
        $porId = [];
        $verPorRecurso = [];
        foreach ($catalogo as $p) {
            $pid = (int) $p['id'];
            $recursoKey = (string) $p['modulo'] . '.' . (string) $p['recurso'];
            $porId[$pid] = $p;
            if ((string) $p['accion'] === 'ver') {
                $verPorRecurso[$recursoKey] = $pid;
            }
        }

        $heredadosRaw = $this->rolPermisoRepository->obtenerPermisosHeredadosDetallado($usuarioId);
        $heredadosIds = [];
        foreach ($heredadosRaw as $row) {
            $heredadosIds[(int) $row['permiso_id']] = true;
        }

        $esAdmin = $this->rolPermisoRepository->usuarioTieneCargoSistemaActivo($usuarioId);
        $protegerAdminCore = $esAdmin && (
            $usuarioId === $actorId
            || $this->usuarioRepository->contarAdminsActivos($empresaId, $usuarioId) <= 0
        );

        // Normalizar excepciones solicitadas válidas
        $mapaFinal = [];
        foreach ($excepcionesSolicitadas as $item) {
            $pid = (int) ($item['permiso_id'] ?? 0);
            $tipo = strtoupper(trim((string) ($item['tipo'] ?? '')));
            if (!isset($porId[$pid]) || !in_array($tipo, ['PERMITIR', 'DENEGAR'], true)) {
                continue;
            }

            $codigo = (string) $porId[$pid]['codigo'];
            if (
                $protegerAdminCore
                && $tipo === 'DENEGAR'
                && in_array($codigo, PermisoResolverService::PERMISOS_PROTEGIDOS_ADMIN, true)
            ) {
                return [
                    'ok'      => false,
                    'message' => sprintf(
                        'No puedes denegar el permiso crítico "%s" en esta cuenta administradora (protección Anti-Lockout).',
                        $codigo
                    ),
                    'errors'  => ['excepciones' => 'Permiso crítico protegido contra bloqueo.'],
                    'data'    => [],
                ];
            }

            $motivoItem = isset($item['motivo']) && trim((string) $item['motivo']) !== ''
                ? mb_substr(trim((string) $item['motivo']), 0, 200, 'UTF-8')
                : ($motivoGlobal !== null && trim($motivoGlobal) !== '' ? mb_substr(trim($motivoGlobal), 0, 200, 'UTF-8') : null);

            $expiraAt = isset($item['expira_at']) && is_string($item['expira_at']) && trim($item['expira_at']) !== ''
                ? trim($item['expira_at'])
                : null;

            $mapaFinal[$pid] = [
                'permiso_id' => $pid,
                'tipo'       => $tipo,
                'motivo'     => $motivoItem,
                'expira_at'  => $expiraAt,
            ];
        }

        // Coherencia entre `.ver` y acciones hijas del mismo recurso
        foreach ($mapaFinal as $pid => $exc) {
            if ($exc['tipo'] !== 'PERMITIR') {
                continue;
            }
            $recursoKey = (string) $porId[$pid]['modulo'] . '.' . (string) $porId[$pid]['recurso'];
            $verId = $verPorRecurso[$recursoKey] ?? null;
            if ($verId === null || $verId === $pid) {
                continue;
            }
            if (isset($mapaFinal[$verId]) && $mapaFinal[$verId]['tipo'] === 'DENEGAR') {
                return [
                    'ok'      => false,
                    'message' => sprintf(
                        'Conflicto de permisos en "%s": no puedes permitir "%s" mientras "Ver módulo" está denegado.',
                        (string) $porId[$pid]['recurso_nombre'],
                        (string) $porId[$pid]['accion_nombre']
                    ),
                    'errors'  => ['excepciones' => 'Conflicto entre permiso de acción y permiso Ver módulo.'],
                    'data'    => [],
                ];
            }
            // Si no hereda `.ver` ni lo tiene en PERMITIR, habilitar `.ver` automáticamente con la misma vigencia
            if (!isset($heredadosIds[$verId]) && !isset($mapaFinal[$verId])) {
                $mapaFinal[$verId] = [
                    'permiso_id' => $verId,
                    'tipo'       => 'PERMITIR',
                    'motivo'     => $exc['motivo'],
                    'expira_at'  => $exc['expira_at'],
                ];
            }
        }

        // Snapshot ANTES para Auditoría Forense
        $excepcionesAntesRaw = $this->rolPermisoRepository->obtenerExcepcionesUsuario($usuarioId, true);
        $contextoAntes = $this->permisoResolver->resolverContextoUsuario($usuarioId);
        $permitirAntes = [];
        $denegarAntes = [];
        foreach ($excepcionesAntesRaw as $e) {
            if (strtoupper((string) $e['tipo']) === 'PERMITIR') {
                $permitirAntes[] = (string) $e['codigo'];
            } else {
                $denegarAntes[] = (string) $e['codigo'];
            }
        }
        sort($permitirAntes);
        sort($denegarAntes);

        $listaGuardar = array_values($mapaFinal);
        usort($listaGuardar, static fn (array $a, array $b): int => $a['permiso_id'] <=> $b['permiso_id']);

        $this->pdo->beginTransaction();
        try {
            $this->rolPermisoRepository->sincronizarExcepcionesUsuario($usuarioId, $listaGuardar, $actorId);
            $nuevaVersion = $this->rolPermisoRepository->incrementarVersionPermisosUsuario($usuarioId, $actorId);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        // Snapshot DESPUÉS
        $contextoDespues = $this->permisoResolver->resolverContextoUsuario($usuarioId);
        $permitirDespues = [];
        $denegarDespues = [];
        $temporalesDespues = [];
        foreach ($listaGuardar as $e) {
            $codigo = (string) $porId[$e['permiso_id']]['codigo'];
            if ($e['tipo'] === 'PERMITIR') {
                $permitirDespues[] = $codigo;
            } else {
                $denegarDespues[] = $codigo;
            }
            if (!empty($e['expira_at'])) {
                $temporalesDespues[$codigo] = (string) $e['expira_at'];
            }
        }
        sort($permitirDespues);
        sort($denegarDespues);

        if ($usuarioId === $actorId) {
            $this->sessionManager->refrescarContextoPermisosEnSesion($usuarioId, $nuevaVersion);
        }

        $this->auditLogger->registrar(
            'ACTUALIZAR_EXCEPCIONES_USUARIO',
            'usuarios',
            $usuarioId,
            [
                'usuario'              => (string) $usuario['usuario'],
                'excepciones_permitir' => $permitirAntes,
                'excepciones_denegar'  => $denegarAntes,
                'permisos'             => $contextoAntes['permisos'],
                'total_efectivos'      => count($contextoAntes['permisos']),
            ],
            [
                'usuario'                => (string) $usuario['usuario'],
                'excepciones_permitir'   => $permitirDespues,
                'excepciones_denegar'    => $denegarDespues,
                'excepciones_temporales' => $temporalesDespues,
                'permisos'               => $contextoDespues['permisos'],
                'total_efectivos'        => count($contextoDespues['permisos']),
                'motivo'                 => $motivoGlobal,
                'permisos_version'       => $nuevaVersion,
            ],
            $actorId,
            $empresaId
        );

        return [
            'ok'      => true,
            'message' => sprintf(
                'Excepciones de "@%s" actualizadas (+%d permitir / -%d denegar%s). Aplican de inmediato.',
                (string) $usuario['usuario'],
                count($permitirDespues),
                count($denegarDespues),
                count($temporalesDespues) > 0 ? sprintf(', %d temporal(es)', count($temporalesDespues)) : ''
            ),
            'errors'  => [],
            'data'    => [
                'usuario_id'       => $usuarioId,
                'permitir'         => count($permitirDespues),
                'denegar'          => count($denegarDespues),
                'temporales'       => count($temporalesDespues),
                'total_efectivos'  => count($contextoDespues['permisos']),
                'permisos_version' => $nuevaVersion,
            ],
        ];
    }

    /**
     * Activa o desactiva un usuario (borrado lógico + Kill Switch instantáneo de sesiones).
     *
     * @return array{ok: bool, message: string, data: array<string, mixed>}
     */
    public function cambiarEstado(int $empresaId, int $usuarioId, string $nuevoEstado, int $actorId): array
    {
        $usuario = $this->usuarioRepository->buscarPorIdEmpresa($usuarioId, $empresaId);
        if ($usuario === null) {
            return [
                'ok'      => false,
                'message' => 'El usuario solicitado no existe.',
                'data'    => [],
            ];
        }

        if ($nuevoEstado === 'INACTIVO') {
            if ($usuarioId === $actorId) {
                return [
                    'ok'      => false,
                    'message' => 'No puedes desactivar tu propia cuenta mientras tienes sesión abierta.',
                    'data'    => [],
                ];
            }

            if ($this->rolPermisoRepository->usuarioTieneCargoSistemaActivo($usuarioId)) {
                $otrosAdmins = $this->usuarioRepository->contarAdminsActivos($empresaId, $usuarioId);
                if ($otrosAdmins <= 0) {
                    return [
                        'ok'      => false,
                        'message' => 'No se puede desactivar al último Administrador activo del sistema.',
                        'data'    => [],
                    ];
                }
            }
        }

        $estadoAnterior = (string) $usuario['estado'];
        if ($estadoAnterior === $nuevoEstado) {
            return [
                'ok'      => true,
                'message' => 'El usuario ya se encontraba en ese estado.',
                'data'    => ['id' => $usuarioId, 'estado' => $nuevoEstado],
            ];
        }

        $ahora = (new DateTimeImmutable('now'))->format('Y-m-d H:i:s');
        $sesionesRevocadas = 0;

        $this->pdo->beginTransaction();
        try {
            $this->usuarioRepository->cambiarEstado($usuarioId, $empresaId, $nuevoEstado, $actorId);
            if ($nuevoEstado === 'INACTIVO') {
                $sesionesRevocadas = $this->sessionRepository->revocarTodasDeUsuario($usuarioId, $ahora, null);
                $this->activationTokenRepository->revocarPendientesDeUsuario($usuarioId, $ahora);
                $this->rolPermisoRepository->incrementarVersionPermisosUsuario($usuarioId, $actorId);
            }
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $this->auditLogger->registrar(
            'CAMBIAR_ESTADO_USUARIO',
            'usuarios',
            $usuarioId,
            ['estado' => $estadoAnterior],
            [
                'estado'             => $nuevoEstado,
                'usuario'            => (string) $usuario['usuario'],
                'sesiones_revocadas' => $sesionesRevocadas,
            ],
            $actorId,
            $empresaId
        );

        $mensaje = $nuevoEstado === 'ACTIVO'
            ? sprintf('Usuario "@%s" activado correctamente.', (string) $usuario['usuario'])
            : sprintf(
                'Usuario "@%s" desactivado%s.',
                (string) $usuario['usuario'],
                $sesionesRevocadas > 0 ? sprintf(' y se cerraron %d sesión(es) activa(s)', $sesionesRevocadas) : ''
            );

        return [
            'ok'      => true,
            'message' => $mensaje,
            'data'    => [
                'id'                 => $usuarioId,
                'estado'             => $nuevoEstado,
                'sesiones_revocadas' => $sesionesRevocadas,
            ],
        ];
    }

    /**
     * Revoca sesiones activas y enlaces previos, invalida la contraseña anterior y genera un nuevo
     * enlace de activación/recuperación de un solo uso (24h o 48h).
     *
     * @return array{ok: bool, message: string, data: array<string, mixed>}
     */
    public function generarEnlaceRecuperacion(
        int $empresaId,
        int $usuarioId,
        int $vigenciaHoras,
        int $actorId
    ): array {
        $usuario = $this->usuarioRepository->buscarPorIdEmpresa($usuarioId, $empresaId);
        if ($usuario === null) {
            return [
                'ok'      => false,
                'message' => 'El usuario solicitado no existe.',
                'data'    => [],
            ];
        }

        if (($usuario['estado'] ?? '') !== 'ACTIVO') {
            return [
                'ok'      => false,
                'message' => 'Activa primero la cuenta del usuario antes de generar un enlace de acceso.',
                'data'    => [],
            ];
        }

        if ($usuarioId === $actorId) {
            return [
                'ok'      => false,
                'message' => 'Para cambiar tu propia contraseña utiliza la sección "Mi Cuenta".',
                'data'    => [],
            ];
        }

        $hashAleatorio = password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT);
        $ahora = (new DateTimeImmutable('now'))->format('Y-m-d H:i:s');

        $this->pdo->beginTransaction();
        try {
            $this->usuarioRepository->actualizarPassword($usuarioId, $hashAleatorio, true, $actorId);
            $sesionesRevocadas = $this->sessionRepository->revocarTodasDeUsuario($usuarioId, $ahora, null);
            $enlace = $this->activacionService->emitirEnlace($empresaId, $usuarioId, 'RECUPERACION', $vigenciaHoras, $actorId);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $contextoRoles = $this->permisoResolver->resolverContextoUsuario($usuarioId);
        $nombreCompleto = trim((string) $usuario['nombres'] . ' ' . (string) $usuario['apellidos']);

        $this->auditLogger->registrar(
            'GENERAR_ENLACE_RECUPERACION',
            'usuarios',
            $usuarioId,
            ['debe_cambiar_clave' => (bool) $usuario['debe_cambiar_clave']],
            [
                'usuario'              => (string) $usuario['usuario'],
                'vigencia_horas'       => $enlace['vigencia_horas'],
                'activacion_expira_at' => $enlace['expira_at_db'],
                'sesiones_revocadas'   => $sesionesRevocadas,
            ],
            $actorId,
            $empresaId
        );

        $branding = $this->brandingService->obtenerConfiguracion($empresaId);

        return [
            'ok'      => true,
            'message' => sprintf(
                'Enlace de recuperación generado para "@%s" (vigente %dh%s).',
                (string) $usuario['usuario'],
                $enlace['vigencia_horas'],
                $sesionesRevocadas > 0 ? sprintf(', %d sesión(es) cerrada(s)', $sesionesRevocadas) : ''
            ),
            'data'    => [
                'id'                 => $usuarioId,
                'sesiones_revocadas' => $sesionesRevocadas,
                'entrega_enlace'     => [
                    'tipo'             => 'RECUPERACION',
                    'empresa_nombre'   => (string) ($branding['nombre_comercial'] ?? 'ERP Embotelladora'),
                    'nombre_completo'  => $nombreCompleto,
                    'usuario'          => (string) $usuario['usuario'],
                    'correo'           => $usuario['correo'] !== null ? (string) $usuario['correo'] : '',
                    'celular'          => $usuario['celular'] !== null ? (string) $usuario['celular'] : '',
                    'roles_detalle'    => $contextoRoles['roles_detalle'],
                    'url_activacion'   => $enlace['url_activacion'],
                    'url_login'        => $enlace['url_login'],
                    'vigencia_horas'   => $enlace['vigencia_horas'],
                    'expira_at_ui'     => $enlace['expira_at_ui'],
                    'soporte_nombre'   => (string) ($branding['soporte_nombre'] ?? ''),
                    'soporte_telefono' => (string) ($branding['soporte_telefono'] ?? ''),
                    'soporte_correo'   => (string) ($branding['soporte_correo'] ?? ''),
                ],
            ],
        ];
    }

    /**
     * Cierra remotamente todas las sesiones activas de un usuario en todos sus dispositivos.
     *
     * @return array{ok: bool, message: string, data: array<string, mixed>}
     */
    public function cerrarSesiones(int $empresaId, int $usuarioId, int $actorId): array
    {
        $usuario = $this->usuarioRepository->buscarPorIdEmpresa($usuarioId, $empresaId);
        if ($usuario === null) {
            return [
                'ok'      => false,
                'message' => 'El usuario solicitado no existe.',
                'data'    => [],
            ];
        }

        $ahora = (new DateTimeImmutable('now'))->format('Y-m-d H:i:s');
        $exceptoHash = $usuarioId === $actorId ? $this->sessionManager->obtenerHashTokenActual() : null;
        $revocadas = $this->sessionRepository->revocarTodasDeUsuario($usuarioId, $ahora, $exceptoHash);

        $this->auditLogger->registrar(
            'REVOCAR_SESIONES_USUARIO',
            'user_sessions',
            $usuarioId,
            null,
            [
                'usuario_objetivo'   => (string) $usuario['usuario'],
                'sesiones_revocadas' => $revocadas,
                'mantuvo_actual'     => $usuarioId === $actorId,
            ],
            $actorId,
            $empresaId
        );

        $mensaje = $revocadas > 0
            ? sprintf('Se cerraron %d sesión(es) activa(s) de "@%s".', $revocadas, (string) $usuario['usuario'])
            : sprintf('"@%s" no tenía otras sesiones activas para cerrar.', (string) $usuario['usuario']);

        return [
            'ok'      => true,
            'message' => $mensaje,
            'data'    => [
                'id'                 => $usuarioId,
                'sesiones_revocadas' => $revocadas,
            ],
        ];
    }

    private static function formatearFechaUi(string $fechaDb): string
    {
        try {
            return (new DateTimeImmutable($fechaDb))->format('d/m/Y H:i');
        } catch (Throwable) {
            return $fechaDb;
        }
    }
}
