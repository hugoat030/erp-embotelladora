<?php

declare(strict_types=1);

namespace App\Services\Configuracion;

use App\Core\Database;
use App\Core\FileUploader;
use App\Repositories\Configuracion\EmpresaRepository;
use App\Services\Seguridad\AuditLogger;
use PDO;
use Throwable;

class EmpresaService
{
    private const LOGO_MIMES = [
        'image/png'  => 'png',
        'image/jpeg' => 'jpg',
        'image/webp' => 'webp',
    ];

    private const LOGO_MAX_BYTES = 2 * 1024 * 1024; // 2 MB

    private PDO $pdo;
    private EmpresaRepository $repository;
    private AuditLogger $auditLogger;
    private FileUploader $uploader;
    private string $uploadDir;

    public function __construct(
        ?EmpresaRepository $repository = null,
        ?AuditLogger $auditLogger = null,
        ?PDO $pdo = null,
        ?FileUploader $uploader = null
    ) {
        $this->pdo = $pdo ?? Database::getConnection();
        $this->repository = $repository ?? new EmpresaRepository($this->pdo);
        $this->auditLogger = $auditLogger ?? new AuditLogger();
        $this->uploader = $uploader ?? new FileUploader();
        $this->uploadDir = dirname(__DIR__, 3) . '/storage/uploads/branding';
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
            $movTot = (int) ($row['movimientos_total'] ?? 0);
            $esPrincipal = !empty($row['es_principal']);
            $rucBloqueado = $esPrincipal ? ($movTot > 0) : ($movTot > 0 || $refTot > 0);
            $logoPath = $this->verificarArchivoLogo($row['logo_path'] ?? null);
            $logoUrl = $logoPath !== null ? $this->construirLogoUrl((int) $row['id'], $logoPath) : null;

            $items[] = [
                'id'                => (int) $row['id'],
                'ruc'               => (string) $row['ruc'],
                'razon_social'      => (string) $row['razon_social'],
                'nombre_comercial'  => (string) $row['nombre_comercial'],
                'direccion_fiscal'  => (string) ($row['direccion_fiscal'] ?? ''),
                'telefono'          => (string) ($row['telefono'] ?? ''),
                'correo'            => (string) ($row['correo'] ?? ''),
                'logo_path'         => $logoPath,
                'logo_url'          => $logoUrl,
                'moneda_base'       => (string) $row['moneda_base'],
                'es_principal'      => $esPrincipal,
                'estado'            => (string) $row['estado'],
                'sucursales_total'  => $sucTot,
                'almacenes_total'   => $almTot,
                'usuarios_total'    => $usrTot,
                'cargos_total'      => $carTot,
                'referencias_total' => $refTot,
                'movimientos_total' => $movTot,
                'ruc_bloqueado'     => $rucBloqueado,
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
     * @param array<string, mixed> $files
     * @return array{ok: bool, message: string, errors: array<string, string>, data: array<string, mixed>}
     */
    public function crear(array $data, int $actorId, int $empresaContextoId, array $files = []): array
    {
        if ($this->repository->existeRuc((string) $data['ruc'])) {
            return [
                'ok'      => false,
                'message' => 'Ya existe una empresa registrada con ese RUC.',
                'errors'  => ['ruc' => 'Este RUC ya se encuentra registrado.'],
                'data'    => [],
            ];
        }

        $subidaLogo = $this->uploader->subirImagen(
            is_array($files['logo'] ?? null) ? $files['logo'] : [],
            $this->uploadDir,
            'empresa_logo',
            self::LOGO_MIMES,
            self::LOGO_MAX_BYTES
        );
        if (!$subidaLogo['ok']) {
            return [
                'ok'      => false,
                'message' => (string) $subidaLogo['error'],
                'errors'  => ['logo' => (string) $subidaLogo['error']],
                'data'    => [],
            ];
        }

        $logoFinal = $subidaLogo['filename'];

        $this->pdo->beginTransaction();
        try {
            $nuevoId = $this->repository->crear(array_merge($data, [
                'logo_path'  => $logoFinal,
                'created_by' => $actorId,
            ]));
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            if ($logoFinal !== null) {
                $this->uploader->eliminar($this->uploadDir, $logoFinal);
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
                'logo_path'        => $logoFinal,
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
     * @param array<string, mixed> $files
     * @return array{ok: bool, message: string, errors: array<string, string>, data: array<string, mixed>}
     */
    public function editar(array $data, int $actorId, int $empresaContextoId, array $files = []): array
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

        // Regla de RUC editable:
        // - Empresa principal: editable mientras NO tenga movimientos (ventas, compras o kardex).
        // - Empresa secundaria: editable mientras NO tenga movimientos ni referencias estructurales.
        $movs = $this->repository->contarMovimientosTransaccionales($id);
        $refs = $this->repository->contarReferenciasTotales($id);
        $rucBloqueado = !empty($actual['es_principal'])
            ? ($movs['total'] > 0)
            : ($movs['total'] > 0 || $refs['total'] > 0);
        $rucActual = (string) $actual['ruc'];

        if ($rucBloqueado && (string) $data['ruc'] !== $rucActual) {
            $motivo = $movs['total'] > 0
                ? sprintf(
                    'El RUC está protegido porque esta empresa tiene %d movimiento(s) registrado(s) (ventas: %d, compras: %d, kardex: %d).',
                    $movs['total'],
                    $movs['ventas'],
                    $movs['compras'],
                    $movs['kardex']
                )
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

        $logoActual = $this->verificarArchivoLogo($actual['logo_path'] ?? null);
        $subidaLogo = $this->uploader->subirImagen(
            is_array($files['logo'] ?? null) ? $files['logo'] : [],
            $this->uploadDir,
            'empresa_logo',
            self::LOGO_MIMES,
            self::LOGO_MAX_BYTES
        );
        if (!$subidaLogo['ok']) {
            return [
                'ok'      => false,
                'message' => (string) $subidaLogo['error'],
                'errors'  => ['logo' => (string) $subidaLogo['error']],
                'data'    => [],
            ];
        }

        $logoNuevo = $subidaLogo['filename'];
        $logoFinal = $logoActual;
        $logoAEliminar = null;

        if ($logoNuevo !== null) {
            $logoFinal = $logoNuevo;
            if ($logoActual !== null && $logoActual !== $logoNuevo) {
                $logoAEliminar = $logoActual;
            }
        } elseif (!empty($data['quitar_logo'])) {
            $logoFinal = null;
            if ($logoActual !== null) {
                $logoAEliminar = $logoActual;
            }
        }

        $this->pdo->beginTransaction();
        try {
            $this->repository->actualizar($id, array_merge($data, [
                'logo_path'  => $logoFinal,
                'updated_by' => $actorId,
            ]));
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            if ($logoNuevo !== null) {
                $this->uploader->eliminar($this->uploadDir, $logoNuevo);
            }
            throw $e;
        }

        if ($logoAEliminar !== null && !$this->logoUsadoPorBranding($logoAEliminar)) {
            $this->uploader->eliminar($this->uploadDir, $logoAEliminar);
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
                'logo_path'        => $actual['logo_path'] ?? null,
            ],
            [
                'ruc'              => $data['ruc'],
                'razon_social'     => $data['razon_social'],
                'nombre_comercial' => $data['nombre_comercial'],
                'direccion_fiscal' => $data['direccion_fiscal'],
                'moneda_base'      => $data['moneda_base'],
                'logo_path'        => $logoFinal,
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

    private function verificarArchivoLogo(mixed $filename): ?string
    {
        if (!is_string($filename) || trim($filename) === '') {
            return null;
        }

        $safe = basename($filename);
        $fullPath = $this->uploadDir . DIRECTORY_SEPARATOR . $safe;
        return is_file($fullPath) ? $safe : null;
    }

    private function construirLogoUrl(int $empresaId, string $filename): string
    {
        $fullPath = $this->uploadDir . DIRECTORY_SEPARATOR . $filename;
        $version = is_file($fullPath) ? (int) @filemtime($fullPath) : 0;
        $base = defined('BASE_URL') ? (string) BASE_URL : '';

        return sprintf(
            '%s/media/branding?tipo=empresa_logo&empresa_id=%d%s',
            $base,
            $empresaId,
            $version > 0 ? '&v=' . $version : ''
        );
    }

    private function logoUsadoPorBranding(string $filename): bool
    {
        $stmt = $this->pdo->prepare(
            'SELECT COUNT(*) FROM branding_config WHERE logo_path = :logo_path AND deleted_at IS NULL'
        );
        $stmt->execute(['logo_path' => $filename]);

        return (int) $stmt->fetchColumn() > 0;
    }
}
