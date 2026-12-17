<?php

declare(strict_types=1);

namespace App\Services\Seguridad;

use App\Core\Database;
use App\Repositories\Seguridad\PermisoRepository;
use App\Repositories\Seguridad\UsuarioRolPermisoRepository;
use PDO;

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
     * Resuelve los cargos activos y permisos efectivos finales de un usuario
     * mediante la unión de permisos de sus roles ACTIVOS.
     *
     * @return array{
     *     cargos: array<int, array<string, mixed>>,
     *     cargo_ids: array<int, int>,
     *     cargo_codigos: array<int, string>,
     *     cargo_principal: ?array<string, mixed>,
     *     roles_resumen: string,
     *     roles_detalle: string,
     *     permisos: array<int, string>,
     *     es_admin: bool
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
                'cargos'          => [],
                'cargo_ids'       => [],
                'cargo_codigos'   => [],
                'cargo_principal' => null,
                'roles_resumen'   => '',
                'roles_detalle'   => '',
                'permisos'        => [],
                'es_admin'        => false,
            ];
        }

        $catalogo = $this->permisoRepository->listarTodos();
        $heredadosRaw = $this->rolPermisoRepository->obtenerPermisosHeredadosDetallado($usuarioId);

        $heredadosSet = [];
        foreach ($heredadosRaw as $row) {
            $heredadosSet[(string) $row['permiso_codigo']] = true;
        }

        $verPorRecurso = [];
        foreach ($catalogo as $p) {
            $recursoKey = (string) $p['modulo'] . '.' . (string) $p['recurso'];
            if ((string) $p['accion'] === 'ver') {
                $verPorRecurso[$recursoKey] = (string) $p['codigo'];
            }
        }

        // Unión de permisos de roles activos garantizando `.ver` para cualquier acción operativa
        $efectivosMap = [];
        foreach ($catalogo as $p) {
            $codigo = (string) $p['codigo'];
            $recursoKey = (string) $p['modulo'] . '.' . (string) $p['recurso'];

            if (isset($heredadosSet[$codigo])) {
                $efectivosMap[$codigo] = true;
                if (isset($verPorRecurso[$recursoKey])) {
                    $efectivosMap[$verPorRecurso[$recursoKey]] = true;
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
            'cargos'          => $cargosActivos,
            'cargo_ids'       => $cargoIds,
            'cargo_codigos'   => $cargoCodigos,
            'cargo_principal' => $cargoPrincipal,
            'roles_resumen'   => $rolesResumen,
            'roles_detalle'   => $rolesDetalle,
            'permisos'        => $permisosEfectivos,
            'es_admin'        => $esAdmin,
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
