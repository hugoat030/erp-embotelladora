<?php

declare(strict_types=1);

namespace App\Services\Terceros;

use App\Core\Database;
use App\Repositories\Terceros\EmpleadoPerfilRepository;
use App\Repositories\Terceros\TerceroRepository;
use App\Services\Seguridad\AuditLogger;
use DateTimeImmutable;
use PDO;
use Throwable;

class EmpleadoPerfilService
{
    private const MESES_CORTOS = [
        1 => 'Ene', 2 => 'Feb', 3 => 'Mar', 4 => 'Abr',
        5 => 'May', 6 => 'Jun', 7 => 'Jul', 8 => 'Ago',
        9 => 'Sep', 10 => 'Oct', 11 => 'Nov', 12 => 'Dic',
    ];

    private const MESES_LARGOS = [
        1 => 'Enero', 2 => 'Febrero', 3 => 'Marzo', 4 => 'Abril',
        5 => 'Mayo', 6 => 'Junio', 7 => 'Julio', 8 => 'Agosto',
        9 => 'Septiembre', 10 => 'Octubre', 11 => 'Noviembre', 12 => 'Diciembre',
    ];

    private PDO $pdo;
    private EmpleadoPerfilRepository $repository;
    private TerceroRepository $terceroRepository;
    private AuditLogger $auditLogger;

    public function __construct(
        ?EmpleadoPerfilRepository $repository = null,
        ?TerceroRepository $terceroRepository = null,
        ?AuditLogger $auditLogger = null,
        ?PDO $pdo = null
    ) {
        $this->pdo = $pdo ?? Database::getConnection();
        $this->repository = $repository ?? new EmpleadoPerfilRepository($this->pdo);
        $this->terceroRepository = $terceroRepository ?? new TerceroRepository($this->pdo);
        $this->auditLogger = $auditLogger ?? new AuditLogger();
    }

    /**
     * Obtiene la ficha completa de identificación del empleado (requiere `directorio.ficha_empleado.ver`).
     *
     * @return array{ok: bool, message: string, data: array<string, mixed>, status: int}
     */
    public function obtenerFicha(int $terceroId, int $empresaId): array
    {
        $tercero = $this->terceroRepository->buscarPorId($terceroId, $empresaId);
        if ($tercero === null) {
            return [
                'ok'      => false,
                'message' => 'El colaborador solicitado no existe o fue eliminado.',
                'data'    => [],
                'status'  => 404,
            ];
        }

        if ((string) ($tercero['tipo_persona'] ?? '') !== 'NATURAL' || !$this->terceroTieneHistorialEmpleado($tercero)) {
            return [
                'ok'      => false,
                'message' => 'La ficha de identificación solo aplica a personas naturales con rol Empleado.',
                'data'    => [],
                'status'  => 422,
            ];
        }

        $perfil = $this->repository->buscarPorTerceroId($terceroId, $empresaId);
        $usuarioVinculado = $this->repository->buscarUsuarioVinculado($terceroId, $empresaId);
        $esEmpleadoActivo = $this->terceroTieneRolActivo($tercero, 'EMPLEADO');

        $fechaNac = $perfil !== null && !empty($perfil['fecha_nacimiento']) ? (string) $perfil['fecha_nacimiento'] : null;
        $fechaIng = $perfil !== null && !empty($perfil['fecha_ingreso']) ? (string) $perfil['fecha_ingreso'] : null;

        return [
            'ok'      => true,
            'message' => 'Ficha de empleado obtenida correctamente.',
            'status'  => 200,
            'data'    => [
                'tercero' => [
                    'id'                => (int) $tercero['id'],
                    'tipo_documento'    => (string) $tercero['tipo_documento'],
                    'numero_documento'  => (string) $tercero['numero_documento'],
                    'nombre_completo'   => (string) $tercero['nombre_completo'],
                    'telefono'          => (string) ($tercero['telefono'] ?? ''),
                    'correo'            => (string) ($tercero['correo'] ?? ''),
                    'direccion'         => (string) ($tercero['direccion'] ?? ''),
                    'sucursal_nombre'   => (string) ($tercero['sucursal_nombre'] ?? ''),
                    'estado'            => (string) $tercero['estado'],
                    'empleado_activo'   => $esEmpleadoActivo,
                ],
                'usuario_vinculado' => $usuarioVinculado,
                'perfil' => [
                    'tiene_perfil'               => $perfil !== null,
                    'fecha_nacimiento'           => $fechaNac ?? '',
                    'fecha_nacimiento_ui'        => $fechaNac !== null ? self::formatearFechaCorta($fechaNac) : '',
                    'edad'                       => $fechaNac !== null ? self::calcularEdad($fechaNac) : null,
                    'mostrar_cumpleanos'         => $perfil !== null ? (bool) $perfil['mostrar_cumpleanos'] : true,
                    'emergencia_contacto_nombre' => (string) ($perfil['emergencia_contacto_nombre'] ?? ''),
                    'emergencia_parentesco'      => (string) ($perfil['emergencia_parentesco'] ?? ''),
                    'emergencia_telefono'        => (string) ($perfil['emergencia_telefono'] ?? ''),
                    'emergencia_telefono_alt'    => (string) ($perfil['emergencia_telefono_alt'] ?? ''),
                    'grupo_sanguineo'            => (string) ($perfil['grupo_sanguineo'] ?? ''),
                    'alergias_o_condiciones'     => (string) ($perfil['alergias_o_condiciones'] ?? ''),
                    'area_trabajo'               => (string) ($perfil['area_trabajo'] ?? ''),
                    'puesto_interno'             => (string) ($perfil['puesto_interno'] ?? ''),
                    'fecha_ingreso'              => $fechaIng ?? '',
                    'fecha_ingreso_ui'           => $fechaIng !== null ? self::formatearFechaCorta($fechaIng) : '',
                ],
            ],
        ];
    }

    /**
     * Guarda o actualiza la ficha interna del empleado dentro de una transacción ACID
     * y deja rastro forense en `audit_logs`.
     *
     * @param array<string, mixed> $data
     * @return array{ok: bool, message: string, errors: array<string, string>, data: array<string, mixed>}
     */
    public function guardarFicha(int $empresaId, array $data, int $actorId): array
    {
        $terceroId = (int) ($data['tercero_id'] ?? 0);
        $tercero = $this->terceroRepository->buscarPorId($terceroId, $empresaId);

        if ($tercero === null) {
            return [
                'ok'      => false,
                'message' => 'El colaborador solicitado no existe o fue eliminado.',
                'errors'  => ['tercero_id' => 'Colaborador no encontrado.'],
                'data'    => [],
            ];
        }

        if ((string) ($tercero['tipo_persona'] ?? '') !== 'NATURAL' || !$this->terceroTieneRolActivo($tercero, 'EMPLEADO')) {
            return [
                'ok'      => false,
                'message' => 'Solo se puede editar la ficha de personas naturales con el rol Empleado activo.',
                'errors'  => ['tercero_id' => 'El tercero no tiene activo el rol Empleado.'],
                'data'    => [],
            ];
        }

        $anterior = $this->repository->buscarPorTerceroId($terceroId, $empresaId);

        $this->pdo->beginTransaction();
        try {
            $perfilId = $this->repository->guardarUpsert($empresaId, $terceroId, $data, $actorId);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $snapshotAnt = $anterior !== null ? $this->extraerSnapshotAuditoria($anterior) : null;
        $snapshotNvo = $this->extraerSnapshotAuditoria($data);
        $snapshotNvo['tercero_documento'] = (string) $tercero['tipo_documento'] . ' ' . (string) $tercero['numero_documento'];
        $snapshotNvo['tercero_nombre'] = (string) $tercero['nombre_completo'];

        if ($snapshotAnt === null || $snapshotAnt !== array_intersect_key($snapshotNvo, $snapshotAnt)) {
            $this->auditLogger->registrar(
                'ACTUALIZAR_FICHA_EMPLEADO',
                'empleado_perfiles',
                $perfilId,
                $snapshotAnt,
                $snapshotNvo,
                $actorId,
                $empresaId
            );
        }

        $fichaActualizada = $this->obtenerFicha($terceroId, $empresaId);

        return [
            'ok'      => true,
            'message' => sprintf('Ficha de "%s" guardada correctamente.', (string) $tercero['nombre_completo']),
            'errors'  => [],
            'data'    => $fichaActualizada['data'] ?? ['id' => $perfilId],
        ];
    }

    /**
     * Lista cumpleaños del mes actual para el widget del Dashboard.
     * Por privacidad, devuelve únicamente día y mes (nunca año de nacimiento ni edad).
     *
     * @return array{
     *     mes_numero: int,
     *     mes_nombre: string,
     *     total: int,
     *     hoy_total: int,
     *     items: array<int, array<string, mixed>>
     * }
     */
    public function listarCumpleanosMesActual(int $empresaId, ?DateTimeImmutable $ahora = null): array
    {
        $hoy = $ahora ?? new DateTimeImmutable('today');
        $mesActual = (int) $hoy->format('n');
        $diaActual = (int) $hoy->format('j');

        $filas = $this->repository->listarCumpleanosDelMes($empresaId, $mesActual);
        $proximos = [];
        $pasados = [];
        $hoyTotal = 0;

        foreach ($filas as $row) {
            $dia = (int) $row['dia'];
            $mes = (int) $row['mes'];
            $diff = $dia - $diaActual;
            $esHoy = $diff === 0;
            if ($esHoy) {
                $hoyTotal++;
            }

            if ($esHoy) {
                $etiqueta = '¡Hoy!';
                $estado = 'HOY';
            } elseif ($diff === 1) {
                $etiqueta = 'Mañana';
                $estado = 'PROXIMO';
            } elseif ($diff > 1) {
                $etiqueta = sprintf('En %d días', $diff);
                $estado = 'PROXIMO';
            } else {
                $etiqueta = 'Celebrado';
                $estado = 'PASADO';
            }

            $item = [
                'tercero_id'      => (int) $row['tercero_id'],
                'nombre_completo' => (string) $row['nombre_completo'],
                'area_trabajo'    => (string) ($row['area_trabajo'] ?? ''),
                'puesto_interno'  => (string) ($row['puesto_interno'] ?? ''),
                'dia'             => $dia,
                'mes'             => $mes,
                'fecha_corta'     => sprintf('%02d %s', $dia, self::MESES_CORTOS[$mes] ?? ''),
                'es_hoy'          => $esHoy,
                'estado_fecha'    => $estado,
                'etiqueta_cuando' => $etiqueta,
            ];

            if ($diff >= 0) {
                $proximos[] = $item;
            } else {
                $pasados[] = $item;
            }
        }

        $items = array_merge($proximos, $pasados);

        return [
            'mes_numero' => $mesActual,
            'mes_nombre' => self::MESES_LARGOS[$mesActual] ?? '',
            'total'      => count($items),
            'hoy_total'  => $hoyTotal,
            'items'      => $items,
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

    /**
     * @param array<string, mixed> $tercero
     */
    private function terceroTieneHistorialEmpleado(array $tercero): bool
    {
        $roles = is_array($tercero['roles_detalle'] ?? null) ? $tercero['roles_detalle'] : [];
        foreach ($roles as $rd) {
            if (strtoupper((string) ($rd['rol'] ?? '')) === 'EMPLEADO') {
                return true;
            }
        }
        return false;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function extraerSnapshotAuditoria(array $row): array
    {
        return [
            'fecha_nacimiento'           => $row['fecha_nacimiento'] ?? null,
            'mostrar_cumpleanos'         => !empty($row['mostrar_cumpleanos']),
            'emergencia_contacto_nombre' => $row['emergencia_contacto_nombre'] ?? null,
            'emergencia_parentesco'      => $row['emergencia_parentesco'] ?? null,
            'emergencia_telefono'        => $row['emergencia_telefono'] ?? null,
            'emergencia_telefono_alt'    => $row['emergencia_telefono_alt'] ?? null,
            'grupo_sanguineo'            => $row['grupo_sanguineo'] ?? null,
            'alergias_o_condiciones'     => $row['alergias_o_condiciones'] ?? null,
            'area_trabajo'               => $row['area_trabajo'] ?? null,
            'puesto_interno'             => $row['puesto_interno'] ?? null,
            'fecha_ingreso'              => $row['fecha_ingreso'] ?? null,
        ];
    }

    private static function formatearFechaCorta(string $fechaYmd): string
    {
        try {
            return (new DateTimeImmutable($fechaYmd))->format('d/m/Y');
        } catch (Throwable) {
            return $fechaYmd;
        }
    }

    private static function calcularEdad(string $fechaYmd): ?int
    {
        try {
            $nac = new DateTimeImmutable($fechaYmd);
            $hoy = new DateTimeImmutable('today');
            return $nac < $hoy ? (int) $nac->diff($hoy)->y : null;
        } catch (Throwable) {
            return null;
        }
    }
}
