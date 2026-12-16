<?php

declare(strict_types=1);

namespace App\Services\Seguridad;

use App\Core\Database;
use App\Repositories\Seguridad\PermisoRepository;
use App\Repositories\Seguridad\UsuarioRolPermisoRepository;
use DateTimeImmutable;
use PDO;
use Throwable;

class PermisoResolverService
{
    /**
     * Permisos críticos protegidos contra bloqueo accidental en administradores de sistema.
     */
    public const PERMISOS_PROTEGIDOS_ADMIN = [
        'seguridad.cargos.ver',
        'seguridad.cargos.permisos',
        'seguridad.usuarios.ver',
        'seguridad.usuarios.editar',
        'seguridad.usuarios.permisos',
        'seguridad.usuarios.estado',
    ];

    private PermisoRepository $permisoRepository;
    private UsuarioRolPermisoRepository $rolPermisoRepository;

    public function __construct(
        ?PermisoRepository $permisoRepository = null,
        ?UsuarioRolPermisoRepository $rolPermisoRepository = null,
        ?PDO $pdo = null
    ) {
        $conn = $pdo ?? Database::getConnection();
        $this->permisoRepository = $permisoRepository ?? new PermisoRepository($conn);
        $this->rolPermisoRepository = $rolPermisoRepository ?? new UsuarioRolPermisoRepository($conn);
    }

    /**
     * Resuelve los cargos activos y permisos efectivos finales de un usuario:
     * Efectivos = (Unión de permisos de roles ACTIVOS ∪ PERMITIR) \ DENEGAR
     * Aplicando cascada: DENEGAR `.ver` revoca las acciones hijas del mismo recurso.
     *
     * @return array{
     *     cargos: array<int, array<string, mixed>>,
     *     cargo_ids: array<int, int>,
     *     cargo_codigos: array<int, string>,
     *     cargo_principal: ?array<string, mixed>,
     *     roles_resumen: string,
     *     roles_detalle: string,
     *     permisos: array<int, string>,
     *     es_admin: bool,
     *     proxima_expiracion_ts: ?int
     * }
     */
    public function resolverContextoUsuario(int $usuarioId): array
    {
        $cargosActivos = $this->rolPermisoRepository->obtenerCargosDeUsuario($usuarioId, true);
        $cargoIds = [];
        $cargoCodigos = [];
        $nombres = [];
        $esAdmin = false;

        foreach ($cargosActivos as $cargo) {
            $cargoIds[] = (int) $cargo['id'];
            $cargoCodigos[] = strtoupper((string) $cargo['codigo']);
            $nombres[] = (string) $cargo['nombre'];
            if (!empty($cargo['es_sistema'])) {
                $esAdmin = true;
            }
        }

        $cargoPrincipal = $cargosActivos[0] ?? null;
        $rolesResumen = $this->formatearResumenRoles($nombres);
        $rolesDetalle = implode(', ', $nombres);

        if (empty($cargosActivos)) {
            return [
                'cargos'                => [],
                'cargo_ids'             => [],
                'cargo_codigos'         => [],
                'cargo_principal'       => null,
                'roles_resumen'         => '',
                'roles_detalle'         => '',
                'permisos'              => [],
                'es_admin'              => false,
                'proxima_expiracion_ts' => null,
            ];
        }

        $catalogo = $this->permisoRepository->listarTodos();
        $heredadosRaw = $this->rolPermisoRepository->obtenerPermisosHeredadosDetallado($usuarioId);
        $excepcionesRaw = $this->rolPermisoRepository->obtenerExcepcionesUsuario($usuarioId, true);

        $heredadosSet = [];
        foreach ($heredadosRaw as $row) {
            $heredadosSet[(string) $row['permiso_codigo']] = true;
        }

        $permitirSet = [];
        $denegarSet = [];
        $proximaExpiracionTs = null;
        foreach ($excepcionesRaw as $exc) {
            $codigo = (string) $exc['codigo'];
            $tipo = strtoupper((string) $exc['tipo']);
            if ($tipo === 'PERMITIR') {
                $permitirSet[$codigo] = true;
            } elseif ($tipo === 'DENEGAR') {
                $denegarSet[$codigo] = true;
            }
            if (!empty($exc['expira_at'])) {
                try {
                    $ts = (new DateTimeImmutable((string) $exc['expira_at']))->getTimestamp();
                    if ($proximaExpiracionTs === null || $ts < $proximaExpiracionTs) {
                        $proximaExpiracionTs = $ts;
                    }
                } catch (Throwable) {
                    // Ignorar formato inválido
                }
            }
        }

        // Identificar recursos cuyo permiso `.ver` fue explícitamente denegado
        $recursosVerDenegado = [];
        $verPorRecurso = [];
        foreach ($catalogo as $p) {
            $recursoKey = (string) $p['modulo'] . '.' . (string) $p['recurso'];
            $codigo = (string) $p['codigo'];
            if ((string) $p['accion'] === 'ver') {
                $verPorRecurso[$recursoKey] = $codigo;
                if (isset($denegarSet[$codigo])) {
                    $recursosVerDenegado[$recursoKey] = true;
                }
            }
        }

        // Paso 1: Unión de roles + excepciones PERMITIR, menos DENEGAR y cascada de `.ver` denegado
        $efectivosMap = [];
        foreach ($catalogo as $p) {
            $codigo = (string) $p['codigo'];
            $recursoKey = (string) $p['modulo'] . '.' . (string) $p['recurso'];

            if (isset($denegarSet[$codigo]) || isset($recursosVerDenegado[$recursoKey])) {
                continue;
            }

            if (isset($heredadosSet[$codigo]) || isset($permitirSet[$codigo])) {
                $efectivosMap[$codigo] = true;
                // Si tiene cualquier acción operativa permitida y `.ver` no está denegado, garantizar `.ver`
                if (isset($verPorRecurso[$recursoKey])) {
                    $verCodigo = $verPorRecurso[$recursoKey];
                    if (!isset($denegarSet[$verCodigo])) {
                        $efectivosMap[$verCodigo] = true;
                    }
                }
            }
        }

        // Mantener orden oficial del catálogo
        $permisosEfectivos = [];
        foreach ($catalogo as $p) {
            $codigo = (string) $p['codigo'];
            if (isset($efectivosMap[$codigo])) {
                $permisosEfectivos[] = $codigo;
            }
        }

        return [
            'cargos'                => $cargosActivos,
            'cargo_ids'             => $cargoIds,
            'cargo_codigos'         => $cargoCodigos,
            'cargo_principal'       => $cargoPrincipal,
            'roles_resumen'         => $rolesResumen,
            'roles_detalle'         => $rolesDetalle,
            'permisos'              => $permisosEfectivos,
            'es_admin'              => $esAdmin,
            'proxima_expiracion_ts' => $proximaExpiracionTs,
        ];
    }

    /**
     * Construye la matriz tri-estado (Heredado / Permitir / Denegar) para el modal de excepciones de un usuario.
     *
     * @return array{
     *     modulos: array<int, array<string, mixed>>,
     *     resumen: array{total_catalogo: int, heredados: int, permitir: int, denegar: int, temporales: int, efectivos: int},
     *     permisos_protegidos_denegar: array<int, int>
     * }
     */
    public function construirMatrizExcepcionesUsuario(
        int $usuarioId,
        bool $protegerAdminCore
    ): array {
        $catalogo = $this->permisoRepository->listarTodos();
        $heredadosRaw = $this->rolPermisoRepository->obtenerPermisosHeredadosDetallado($usuarioId);
        $excepcionesRaw = $this->rolPermisoRepository->obtenerExcepcionesUsuario($usuarioId, true);

        $rolesPorPermisoId = [];
        foreach ($heredadosRaw as $row) {
            $pid = (int) $row['permiso_id'];
            $rolesPorPermisoId[$pid][] = (string) $row['cargo_nombre'];
        }

        $excepcionPorPermisoId = [];
        foreach ($excepcionesRaw as $exc) {
            $expiraDb = !empty($exc['expira_at']) ? (string) $exc['expira_at'] : null;
            $expiraInput = '';
            $expiraUi = '';
            if ($expiraDb !== null) {
                try {
                    $dt = new DateTimeImmutable($expiraDb);
                    $expiraInput = $dt->format('Y-m-d\TH:i');
                    $expiraUi = $dt->format('d/m/Y H:i');
                } catch (Throwable) {
                    $expiraDb = null;
                }
            }

            $excepcionPorPermisoId[(int) $exc['permiso_id']] = [
                'tipo'         => strtoupper((string) $exc['tipo']),
                'motivo'       => $exc['motivo'] !== null ? (string) $exc['motivo'] : '',
                'expira_at'    => $expiraInput,
                'expira_at_db' => $expiraDb,
                'expira_at_ui' => $expiraUi,
            ];
        }

        $contexto = $this->resolverContextoUsuario($usuarioId);
        $efectivosSet = array_fill_keys($contexto['permisos'], true);

        $modulos = [];
        $protegidosDenegar = [];
        $countHeredados = 0;
        $countPermitir = 0;
        $countDenegar = 0;
        $countTemporales = 0;

        foreach ($catalogo as $p) {
            $pid = (int) $p['id'];
            $codigo = (string) $p['codigo'];
            $modulo = (string) $p['modulo'];
            $recurso = (string) $p['recurso'];

            $rolesOrigen = array_values(array_unique($rolesPorPermisoId[$pid] ?? []));
            $heredado = !empty($rolesOrigen);
            if ($heredado) {
                $countHeredados++;
            }

            $excData = $excepcionPorPermisoId[$pid] ?? null;
            $estadoExcepcion = $excData !== null ? $excData['tipo'] : 'HEREDADO';
            if ($estadoExcepcion === 'PERMITIR') {
                $countPermitir++;
            } elseif ($estadoExcepcion === 'DENEGAR') {
                $countDenegar++;
            }
            if ($excData !== null && !empty($excData['expira_at_db'])) {
                $countTemporales++;
            }

            $bloqueadoDenegar = $protegerAdminCore && in_array($codigo, self::PERMISOS_PROTEGIDOS_ADMIN, true);
            if ($bloqueadoDenegar) {
                $protegidosDenegar[] = $pid;
            }

            if (!isset($modulos[$modulo])) {
                $modulos[$modulo] = [
                    'codigo'   => $modulo,
                    'nombre'   => (string) $p['modulo_nombre'],
                    'recursos' => [],
                ];
            }

            if (!isset($modulos[$modulo]['recursos'][$recurso])) {
                $modulos[$modulo]['recursos'][$recurso] = [
                    'codigo'   => $recurso,
                    'nombre'   => (string) $p['recurso_nombre'],
                    'permisos' => [],
                ];
            }

            $modulos[$modulo]['recursos'][$recurso]['permisos'][] = [
                'id'                => $pid,
                'accion'            => (string) $p['accion'],
                'accion_nombre'     => (string) $p['accion_nombre'],
                'codigo'            => $codigo,
                'descripcion'       => $p['descripcion'] !== null ? (string) $p['descripcion'] : '',
                'heredado'          => $heredado,
                'roles_origen'      => $rolesOrigen,
                'excepcion'         => $estadoExcepcion,
                'motivo'            => $excData['motivo'] ?? '',
                'expira_at'         => $excData['expira_at'] ?? '',
                'expira_at_db'      => $excData['expira_at_db'] ?? null,
                'expira_at_ui'      => $excData['expira_at_ui'] ?? '',
                'efectivo'          => isset($efectivosSet[$codigo]),
                'bloqueado_denegar' => $bloqueadoDenegar,
            ];
        }

        $modulosLista = [];
        foreach ($modulos as $mod) {
            $mod['recursos'] = array_values($mod['recursos']);
            $modulosLista[] = $mod;
        }

        return [
            'modulos' => $modulosLista,
            'resumen' => [
                'total_catalogo' => count($catalogo),
                'heredados'      => $countHeredados,
                'permitir'       => $countPermitir,
                'denegar'        => $countDenegar,
                'temporales'     => $countTemporales,
                'efectivos'      => count($efectivosSet),
            ],
            'permisos_protegidos_denegar' => $protegidosDenegar,
        ];
    }

    /**
     * @param array<int, string> $nombresRoles
     */
    public function formatearResumenRoles(array $nombresRoles): string
    {
        $limpios = array_values(array_filter(array_map('trim', $nombresRoles), static fn (string $n): bool => $n !== ''));
        $total = count($limpios);
        if ($total === 0) {
            return '';
        }
        if ($total === 1) {
            return $limpios[0];
        }

        return sprintf('%s (+%d)', $limpios[0], $total - 1);
    }
}
