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
use App\Repositories\Terceros\TerceroRepository;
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
    private TerceroRepository $terceroRepository;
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
        ?BrandingService $brandingService = null,
        ?TerceroRepository $terceroRepository = null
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
        $this->terceroRepository = $terceroRepository ?? new TerceroRepository($this->pdo);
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
                'tercero_id'             => $row['tercero_id'] !== null ? (int) $row['tercero_id'] : null,
                'tercero_origen_datos'   => $row['tercero_origen_datos'] !== null ? (string) $row['tercero_origen_datos'] : '',
                'tercero_estado'         => $row['tercero_estado'] !== null ? (string) $row['tercero_estado'] : '',
                'usuario'                => (string) $row['usuario'],
                'nombres'                => (string) $row['nombres'],
                'apellidos'              => (string) $row['apellidos'],
                'nombre_completo'        => !empty($row['nombre_completo_resuelto'])
                    ? (string) $row['nombre_completo_resuelto']
                    : trim((string) $row['nombres'] . ' ' . (string) $row['apellidos']),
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
     * Genera un nombre de usuario sugerido en formato `nombre+numero` (ej. `walter01`, `walter02`),
     * normalizado sin tildes ni caracteres especiales y garantizado disponible en BD.
     */
    public function sugerirUsuarioDisponible(string $nombres): string
    {
        $limpio = trim($nombres);
        if ($limpio === '') {
            return '';
        }

        $partes = preg_split('/\s+/', $limpio) ?: [];
        $primerNombre = (string) ($partes[0] ?? '');
        $base = self::normalizarBaseUsuario($primerNombre);
        if ($base === '') {
            return '';
        }

        $base = substr($base, 0, 40);
        $existentes = array_fill_keys($this->usuarioRepository->listarUsuariosConPrefijo($base), true);

        for ($n = 1; $n <= 9999; $n++) {
            $candidato = sprintf('%s%02d', $base, $n);
            if (!isset($existentes[$candidato])) {
                return $candidato;
            }
        }

        return sprintf('%s%d', $base, random_int(10000, 99999));
    }

    private static function normalizarBaseUsuario(string $texto): string
    {
        $mapa = [
            'á' => 'a', 'à' => 'a', 'ä' => 'a', 'â' => 'a', 'ã' => 'a',
            'é' => 'e', 'è' => 'e', 'ë' => 'e', 'ê' => 'e',
            'í' => 'i', 'ì' => 'i', 'ï' => 'i', 'î' => 'i',
            'ó' => 'o', 'ò' => 'o', 'ö' => 'o', 'ô' => 'o', 'õ' => 'o',
            'ú' => 'u', 'ù' => 'u', 'ü' => 'u', 'û' => 'u',
            'ñ' => 'n', 'ç' => 'c',
            'Á' => 'a', 'À' => 'a', 'Ä' => 'a', 'Â' => 'a', 'Ã' => 'a',
            'É' => 'e', 'È' => 'e', 'Ë' => 'e', 'Ê' => 'e',
            'Í' => 'i', 'Ì' => 'i', 'Ï' => 'i', 'Î' => 'i',
            'Ó' => 'o', 'Ò' => 'o', 'Ö' => 'o', 'Ô' => 'o', 'Õ' => 'o',
            'Ú' => 'u', 'Ù' => 'u', 'Ü' => 'u', 'Û' => 'u',
            'Ñ' => 'n', 'Ç' => 'c',
        ];
        $sinAcentos = strtr($texto, $mapa);
        $lower = strtolower($sinAcentos);
        return preg_replace('/[^a-z0-9]/', '', $lower) ?? '';
    }

    /**
     * Búsqueda remota acotada para el Tom Select de creación de usuarios:
     * lista personas naturales activas con rol `EMPLEADO` activo que aún no tienen cuenta de acceso.
     *
     * @return array<int, array<string, mixed>>
     */
    public function buscarEmpleadosDisponibles(int $empresaId, string $q = '', int $limit = 20): array
    {
        $filas = $this->terceroRepository->buscarEmpleadosDisponiblesParaUsuario($empresaId, $q, $limit);
        $items = [];

        foreach ($filas as $row) {
            $doc = trim((string) $row['tipo_documento'] . ' ' . (string) $row['numero_documento']);
            $contacto = trim((string) ($row['telefono'] ?? ''));
            if ($contacto === '') {
                $contacto = trim((string) ($row['correo'] ?? ''));
            }
            $sublabel = $contacto !== '' ? $doc . ' · ' . $contacto : $doc . ' · Sin contacto';

            $items[] = [
                'value'    => (string) (int) $row['id'],
                'label'    => (string) $row['nombre_completo'],
                'sublabel' => $sublabel,
                'tercero'  => [
                    'id'               => (int) $row['id'],
                    'tipo_documento'   => (string) $row['tipo_documento'],
                    'numero_documento' => (string) $row['numero_documento'],
                    'nombres'          => (string) ($row['nombres'] ?? ''),
                    'apellido_paterno' => (string) ($row['apellido_paterno'] ?? ''),
                    'apellido_materno' => (string) ($row['apellido_materno'] ?? ''),
                    'nombre_completo'  => (string) $row['nombre_completo'],
                    'correo'           => (string) ($row['correo'] ?? ''),
                    'telefono'         => (string) ($row['telefono'] ?? ''),
                    'origen_datos'     => (string) ($row['origen_datos'] ?? 'MANUAL'),
                ],
            ];
        }

        return $items;
    }

    /**
     * Crea un usuario interno vinculado obligatoriamente a un Tercero (Persona Natural con rol EMPLEADO),
     * leyendo identidad y contacto desde Terceros como única fuente de verdad y emitiendo enlace único de activación.
     *
     * @param array<string, mixed> $data
     * @return array{ok: bool, message: string, errors: array<string, string>, data: array<string, mixed>}
     */
    public function crear(int $empresaId, array $data, int $actorId): array
    {
        $errors = [];

        $terceroId = (int) ($data['tercero_id'] ?? 0);
        $tercero = $terceroId > 0 ? $this->terceroRepository->buscarPorId($terceroId, $empresaId) : null;

        if ($tercero === null) {
            $errors['tercero_id'] = 'El colaborador seleccionado no existe o fue eliminado.';
        } elseif ((string) ($tercero['estado'] ?? '') !== 'ACTIVO') {
            $errors['tercero_id'] = 'El colaborador seleccionado se encuentra inactivo en el directorio de Terceros.';
        } elseif ((string) ($tercero['tipo_persona'] ?? '') !== 'NATURAL') {
            $errors['tercero_id'] = 'Solo personas naturales (DNI, RUC 10, CE o Pasaporte) pueden tener cuenta de usuario.';
        } elseif (!$this->terceroTieneRolActivo($tercero, 'EMPLEADO')) {
            $errors['tercero_id'] = 'El tercero seleccionado debe tener activo el rol Empleado en el directorio.';
        } elseif ($this->usuarioRepository->existeTerceroVinculado($terceroId)) {
            $errors['tercero_id'] = 'Este colaborador ya cuenta con un usuario asignado en el sistema.';
        }

        if ($this->usuarioRepository->existeUsuario((string) $data['usuario'])) {
            $errors['usuario'] = 'Este nombre de usuario ya está registrado.';
        }

        $cargoId = (int) ($data['cargo_id'] ?? 0);
        $cargosValidos = $cargoId > 0 ? $this->cargoRepository->buscarActivosPorIds($empresaId, [$cargoId]) : [];
        $cargoIdsValidos = array_map(static fn (array $c): int => (int) $c['id'], $cargosValidos);

        if ($cargoId <= 0 || count($cargoIdsValidos) !== 1) {
            $errors['cargo_id'] = 'El cargo seleccionado no existe o se encuentra inactivo.';
        }

        $cargoPrincipalId = $cargoIdsValidos[0] ?? 0;

        $accesoTodos = array_key_exists('acceso_todos_almacenes', $data)
            ? (bool) $data['acceso_todos_almacenes']
            : true;
        $almacenIdsValidos = $accesoTodos
            ? []
            : $this->almacenRepository->filtrarIdsValidosEmpresa($empresaId, (array) ($data['almacen_ids'] ?? []));

        if (!$accesoTodos && empty($almacenIdsValidos)) {
            $errors['almacen_ids'] = 'Selecciona al menos un almacén válido.';
        }

        if (!empty($errors) || $tercero === null) {
            return [
                'ok'      => false,
                'message' => reset($errors) ?: 'Revisa los datos ingresados.',
                'errors'  => $errors,
                'data'    => [],
            ];
        }

        $nombresSnap = trim((string) ($tercero['nombres'] ?? ''));
        $apellidosSnap = trim((string) ($tercero['apellido_paterno'] ?? '') . ' ' . (string) ($tercero['apellido_materno'] ?? ''));
        $nombreCompleto = trim((string) ($tercero['nombre_completo'] ?? trim($nombresSnap . ' ' . $apellidosSnap)));
        if ($nombresSnap === '') {
            $nombresSnap = mb_substr($nombreCompleto, 0, 100, 'UTF-8');
        }
        $nombresSnap = mb_substr($nombresSnap, 0, 100, 'UTF-8');
        $apellidosSnap = mb_substr($apellidosSnap, 0, 100, 'UTF-8');

        $docTipo = (string) ($tercero['tipo_documento'] ?? '');
        $docNum = (string) ($tercero['numero_documento'] ?? '');
        $correoTercero = trim((string) ($tercero['correo'] ?? ''));
        $telefonoTercero = trim((string) ($tercero['telefono'] ?? ''));

        $vigenciaHoras = (int) ($data['vigencia_horas'] ?? ActivacionService::VIGENCIA_DEFECTO);
        // Hash aleatorio inusable hasta que el usuario configure su clave personal vía enlace de un solo uso
        $passwordHash = password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT);

        $this->pdo->beginTransaction();
        try {
            $nuevoId = $this->usuarioRepository->crear([
                'empresa_id'             => $empresaId,
                'tercero_id'             => $terceroId,
                'cargo_id'               => $cargoPrincipalId,
                'usuario'                => (string) $data['usuario'],
                'password_hash'          => $passwordHash,
                'nombres'                => $nombresSnap,
                'apellidos'              => $apellidosSnap,
                'documento_tipo'         => null,
                'documento_numero'       => null,
                'correo'                 => null,
                'celular'                => null,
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

        $this->auditLogger->registrar(
            'CREAR_USUARIO',
            'usuarios',
            $nuevoId,
            null,
            [
                'tercero_id'             => $terceroId,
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
            'message' => sprintf('Usuario "%s" creado. Entrega el enlace de activación (vigente %dh).', (string) $data['usuario'], $enlace['vigencia_horas']),
            'errors'  => [],
            'data'    => [
                'id'             => $nuevoId,
                'entrega_enlace' => [
                    'tipo'             => 'ALTA',
                    'empresa_nombre'   => (string) ($branding['nombre_comercial'] ?? 'ERP Embotelladora'),
                    'nombre_completo'  => $nombreCompleto,
                    'usuario'          => (string) $data['usuario'],
                    'documento_tipo'   => $docTipo,
                    'correo'           => $correoTercero,
                    'celular'          => $telefonoTercero,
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
     * Edita datos de acceso (login, cargo RBAC y alcance de almacenes) de un usuario con protección Anti-Lockout
     * y propagación en vivo vía `usuarios.permisos_version`. En usuarios vinculados a Tercero los datos personales
     * y de contacto permanecen centralizados en Directorio de Terceros.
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

        $tieneTercero = $actual['tercero_id'] !== null;
        $errors = [];

        if ($this->usuarioRepository->existeUsuario((string) $data['usuario'], $usuarioId)) {
            $errors['usuario'] = 'Este nombre de usuario ya está en uso.';
        }

        $nombresEditar = (string) $actual['nombres'];
        $apellidosEditar = (string) $actual['apellidos'];
        $docTipoEditar = $actual['documento_tipo'] !== null ? (string) $actual['documento_tipo'] : null;
        $docNumEditar = $actual['documento_numero'] !== null ? (string) $actual['documento_numero'] : null;
        $correoEditar = $actual['correo'] !== null ? (string) $actual['correo'] : null;
        $celularEditar = $actual['celular'] !== null ? (string) $actual['celular'] : null;

        // Compatibilidad con cuentas técnicas heredadas sin tercero_id (ej. admin)
        if (!$tieneTercero) {
            if (!empty($data['nombres'])) {
                $nombresEditar = (string) $data['nombres'];
            }
            if (!empty($data['apellidos'])) {
                $apellidosEditar = (string) $data['apellidos'];
            }
        }

        $cargoId = (int) ($data['cargo_id'] ?? 0);
        $cargosValidos = $cargoId > 0 ? $this->cargoRepository->buscarActivosPorIds($empresaId, [$cargoId]) : [];
        $cargoIdsValidos = array_map(static fn (array $c): int => (int) $c['id'], $cargosValidos);

        if ($cargoId <= 0 || count($cargoIdsValidos) !== 1) {
            $errors['cargo_id'] = 'El cargo seleccionado no existe o se encuentra inactivo.';
        }

        $cargoPrincipalId = $cargoIdsValidos[0] ?? 0;

        // Protección Anti-Lockout: impedir quitar el rol de sistema (ADMIN) al último administrador activo
        $eraSistema = $this->rolPermisoRepository->usuarioTieneCargoSistemaActivo($usuarioId);
        $seraSistema = !empty($cargosValidos[0]['es_sistema']);
        if ($eraSistema && !$seraSistema) {
            $otrosAdmins = $this->usuarioRepository->contarAdminsActivos($empresaId, $usuarioId);
            if ($otrosAdmins <= 0) {
                $errors['cargo_id'] = 'No puedes retirar el rol de Administrador al último administrador activo del sistema.';
            }
        }

        $accesoTodos = array_key_exists('acceso_todos_almacenes', $data)
            ? (bool) $data['acceso_todos_almacenes']
            : true;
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
            if ($tieneTercero) {
                $this->usuarioRepository->actualizarCuentaVinculada($usuarioId, $empresaId, [
                    'cargo_id'               => $cargoPrincipalId,
                    'usuario'                => (string) $data['usuario'],
                    'acceso_todos_almacenes' => $accesoTodos,
                    'updated_by'             => $actorId,
                ]);
            } else {
                $this->usuarioRepository->actualizar($usuarioId, $empresaId, [
                    'cargo_id'               => $cargoPrincipalId,
                    'usuario'                => (string) $data['usuario'],
                    'nombres'                => $nombresEditar,
                    'apellidos'              => $apellidosEditar,
                    'documento_tipo'         => $docTipoEditar,
                    'documento_numero'       => $docNumEditar,
                    'correo'                 => $correoEditar,
                    'celular'                => $celularEditar,
                    'acceso_todos_almacenes' => $accesoTodos,
                    'updated_by'             => $actorId,
                ]);
            }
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
            $_SESSION['user_name'] = trim($nombresEditar . ' ' . $apellidosEditar);
            $this->sessionManager->refrescarContextoPermisosEnSesion($usuarioId, $nuevaVersion, $accesoTodos);
        }

        $cargoCodigosNuevos = array_map(static fn (array $c): string => (string) $c['codigo'], $cargosValidos);

        $this->auditLogger->registrar(
            'EDITAR_USUARIO',
            'usuarios',
            $usuarioId,
            [
                'tercero_id'             => $actual['tercero_id'] !== null ? (int) $actual['tercero_id'] : null,
                'usuario'                => $actual['usuario'],
                'nombres'                => $actual['nombres'],
                'apellidos'              => $actual['apellidos'],
                'cargo_principal_id'     => (int) $actual['cargo_id'],
                'cargo_ids'              => $cargoIdsAnteriores,
                'cargo_codigos'          => $cargoCodigosAnteriores,
                'acceso_todos_almacenes' => (bool) ($actual['acceso_todos_almacenes'] ?? true),
                'almacen_ids'            => $almacenIdsAnteriores,
            ],
            [
                'tercero_id'             => $actual['tercero_id'] !== null ? (int) $actual['tercero_id'] : null,
                'usuario'                => (string) $data['usuario'],
                'nombres'                => $nombresEditar,
                'apellidos'              => $apellidosEditar,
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

        if ($nuevoEstado === 'ACTIVO' && $usuario['tercero_id'] !== null) {
            $terceroVinculado = $this->terceroRepository->buscarPorId((int) $usuario['tercero_id'], $empresaId);
            if ($terceroVinculado === null || (string) ($terceroVinculado['estado'] ?? '') !== 'ACTIVO') {
                return [
                    'ok'      => false,
                    'message' => 'No se puede activar este usuario porque su ficha en Directorio de Terceros se encuentra inactiva. Actívalo primero en Terceros.',
                    'data'    => [],
                ];
            }
            if (!$this->terceroTieneRolActivo($terceroVinculado, 'EMPLEADO')) {
                return [
                    'ok'      => false,
                    'message' => 'No se puede activar este usuario porque su ficha en Terceros no tiene el rol Empleado activo.',
                    'data'    => [],
                ];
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
            ? sprintf('Usuario "%s" activado correctamente.', (string) $usuario['usuario'])
            : sprintf(
                'Usuario "%s" desactivado%s.',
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
                'Enlace de recuperación generado para "%s" (vigente %dh%s).',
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
                    'documento_tipo'   => $usuario['documento_tipo'] !== null ? (string) $usuario['documento_tipo'] : '',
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
            ? sprintf('Se cerraron %d sesión(es) activa(s) de "%s".', $revocadas, (string) $usuario['usuario'])
            : sprintf('"%s" no tenía otras sesiones activas para cerrar.', (string) $usuario['usuario']);

        return [
            'ok'      => true,
            'message' => $mensaje,
            'data'    => [
                'id'                 => $usuarioId,
                'sesiones_revocadas' => $revocadas,
            ],
        ];
    }

    /**
     * @param array<string, mixed> $tercero
     */
    private function terceroTieneRolActivo(array $tercero, string $rolBuscado): bool
    {
        $roles = is_array($tercero['roles_detalle'] ?? null) ? $tercero['roles_detalle'] : [];
        foreach ($roles as $rd) {
            if (
                strtoupper((string) ($rd['rol'] ?? '')) === $rolBuscado
                && strtoupper((string) ($rd['estado'] ?? '')) === 'ACTIVO'
            ) {
                return true;
            }
        }
        return false;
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
