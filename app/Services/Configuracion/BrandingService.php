<?php

declare(strict_types=1);

namespace App\Services\Configuracion;

use App\Core\Database;
use App\Core\FileUploader;
use App\Repositories\Configuracion\BrandingRepository;
use App\Repositories\Configuracion\EmpresaRepository;
use App\Services\Seguridad\AuditLogger;
use PDO;
use Throwable;

class BrandingService
{
    private const LOGO_MIMES = [
        'image/png'  => 'png',
        'image/jpeg' => 'jpg',
        'image/webp' => 'webp',
    ];

    private const FONDO_MIMES = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];

    private const FAVICON_MIMES = [
        'image/png'                => 'png',
        'image/x-icon'             => 'ico',
        'image/vnd.microsoft.icon' => 'ico',
        'image/webp'               => 'webp',
    ];

    private const LOGO_MAX_BYTES = 2 * 1024 * 1024;     // 2 MB
    private const FONDO_MAX_BYTES = 4 * 1024 * 1024;    // 4 MB
    private const FAVICON_MAX_BYTES = 512 * 1024;       // 512 KB

    /** @var array<int, array<string, mixed>> */
    private static array $requestCache = [];

    private PDO $pdo;
    private BrandingRepository $repository;
    private EmpresaRepository $empresaRepository;
    private FileUploader $uploader;
    private AuditLogger $auditLogger;
    private string $uploadDir;

    public function __construct(
        ?BrandingRepository $repository = null,
        ?FileUploader $uploader = null,
        ?AuditLogger $auditLogger = null,
        ?PDO $pdo = null,
        ?EmpresaRepository $empresaRepository = null
    ) {
        $this->pdo = $pdo ?? Database::getConnection();
        $this->repository = $repository ?? new BrandingRepository($this->pdo);
        $this->empresaRepository = $empresaRepository ?? new EmpresaRepository($this->pdo);
        $this->uploader = $uploader ?? new FileUploader();
        $this->auditLogger = $auditLogger ?? new AuditLogger();
        $this->uploadDir = dirname(__DIR__, 3) . '/storage/uploads/branding';
    }

    /**
     * Devuelve la configuración efectiva de branding + timeout de sesión (BD con respaldo a config/app.php).
     *
     * @return array<string, mixed>
     */
    public function obtenerConfiguracion(int $empresaId = 1, bool $forzarRecarga = false): array
    {
        if (!$forzarRecarga && isset(self::$requestCache[$empresaId])) {
            return self::$requestCache[$empresaId];
        }

        $appConfig = require dirname(__DIR__, 3) . '/config/app.php';
        $defaults = is_array($appConfig['branding'] ?? null) ? $appConfig['branding'] : [];
        $defaultTimeout = (int) ($appConfig['session']['lifetime_minutes'] ?? 30);

        $row = null;
        try {
            $row = $this->repository->obtenerPorEmpresa($empresaId);
        } catch (Throwable) {
            $row = null;
        }

        $empresa = null;
        try {
            $empresa = $this->empresaRepository->buscarPorId($empresaId)
                ?? $this->empresaRepository->buscarPrincipal();
        } catch (Throwable) {
            $empresa = null;
        }

        $empresaIdEfectivo = isset($empresa['id']) ? (int) $empresa['id'] : $empresaId;
        $empresaNombre = trim((string) ($empresa['nombre_comercial'] ?? ''));
        $nombreComercial = $empresaNombre !== ''
            ? $empresaNombre
            : (string) ($row['nombre_comercial'] ?? ($defaults['nombre_comercial'] ?? 'ERP Embotelladora'));

        $brandingLogoPath = $this->verificarArchivoExistente($row['logo_path'] ?? null);
        $empresaLogoPath = $this->verificarArchivoExistente($empresa['logo_path'] ?? null);
        $logoPath = $brandingLogoPath ?? $empresaLogoPath;
        $loginBgPath = $this->verificarArchivoExistente($row['login_bg_path'] ?? null);
        $faviconPath = $this->verificarArchivoExistente($row['favicon_path'] ?? null);

        $brandingLogoUrl = $brandingLogoPath !== null ? $this->construirMediaUrl('logo', $brandingLogoPath) : null;
        $empresaLogoUrl = $empresaLogoPath !== null
            ? $this->construirMediaUrl('empresa_logo', $empresaLogoPath, $empresaIdEfectivo)
            : null;
        $logoUrl = $logoPath !== null
            ? ($brandingLogoPath !== null ? $brandingLogoUrl : $empresaLogoUrl)
            : null;
        $logoFisicoPath = $logoPath !== null
            ? $this->uploadDir . DIRECTORY_SEPARATOR . $logoPath
            : null;
        $loginBgUrl = $loginBgPath !== null
            ? $this->construirMediaUrl('fondo', $loginBgPath)
            : $this->resolverFondoManualEnPublic();
        $faviconUrl = $faviconPath !== null
            ? $this->construirMediaUrl('favicon', $faviconPath)
            : $logoUrl;

        $timeoutMinutes = isset($row['session_timeout_minutes']) && (int) $row['session_timeout_minutes'] >= 5
            ? (int) $row['session_timeout_minutes']
            : $defaultTimeout;

        $config = [
            'id'                       => isset($row['id']) ? (int) $row['id'] : null,
            'empresa_id'               => $empresaId,
            'nombre_comercial'         => $nombreComercial,
            'empresa_nombre_comercial' => $empresaNombre,
            'empresa_razon_social'     => trim((string) ($empresa['razon_social'] ?? '')),
            'empresa_ruc'              => trim((string) ($empresa['ruc'] ?? '')),
            'empresa_logo_path'        => $empresaLogoPath,
            'empresa_logo_url'         => $empresaLogoUrl,
            'branding_logo_path'       => $brandingLogoPath,
            'branding_logo_url'        => $brandingLogoUrl,
            'tiene_logo_override'      => $brandingLogoPath !== null,
            'subtitulo'                => (string) ($row['subtitulo_login'] ?? ($defaults['subtitulo'] ?? 'Gestión Industrial y Almacén')),
            'subtitulo_login'          => (string) ($row['subtitulo_login'] ?? ($defaults['subtitulo'] ?? 'Gestión Industrial y Almacén')),
            'pie'                      => (string) ($row['pie_login'] ?? ($defaults['pie'] ?? 'Plataforma interna de uso exclusivo para personal autorizado')),
            'pie_login'                => (string) ($row['pie_login'] ?? ($defaults['pie'] ?? 'Plataforma interna de uso exclusivo para personal autorizado')),
            'soporte_nombre'           => (string) ($row['soporte_nombre'] ?? ($defaults['soporte_nombre'] ?? 'Administración de Sistemas')),
            'soporte_telefono'         => (string) ($row['soporte_telefono'] ?? ($defaults['soporte_telefono'] ?? '+51 999 999 999')),
            'soporte_correo'           => (string) ($row['soporte_correo'] ?? ($defaults['soporte_correo'] ?? 'soporte@embotelladora.local')),
            'soporte_horario'          => (string) ($row['soporte_horario'] ?? ($defaults['soporte_horario'] ?? 'Lunes a Sábado, 08:00 – 18:00')),
            'logo_path'                => $logoPath,
            'logo_fisico_path'         => $logoFisicoPath,
            'login_bg_path'            => $loginBgPath,
            'favicon_path'             => $faviconPath,
            'logo_url'                 => $logoUrl,
            'login_bg_url'             => $loginBgUrl,
            'favicon_url'              => $faviconUrl,
            'tiene_favicon_propio'     => $faviconPath !== null,
            'tiene_fondo_subido'       => $loginBgPath !== null,
            'session_timeout_minutes'  => $timeoutMinutes,
        ];

        self::$requestCache[$empresaId] = $config;

        return $config;
    }

    /**
     * Valida subidas, guarda configuración de branding en transacción ACID y registra auditoría.
     *
     * @param array<string, mixed> $datos
     * @param array<string, mixed> $files
     * @return array{ok: bool, message: string, errors: array<string, string>}
     */
    public function actualizarConfiguracion(
        int $empresaId,
        array $datos,
        array $files,
        int $usuarioId
    ): array {
        $anterior = $this->repository->obtenerPorEmpresa($empresaId);
        $empresa = $this->empresaRepository->buscarPorId($empresaId)
            ?? $this->empresaRepository->buscarPrincipal();
        $empresaLogoActual = $this->verificarArchivoExistente($empresa['logo_path'] ?? null);
        $nombreComercialEmpresa = trim((string) ($empresa['nombre_comercial'] ?? ''));
        $nombreComercialFinal = $nombreComercialEmpresa !== ''
            ? $nombreComercialEmpresa
            : (string) ($anterior['nombre_comercial'] ?? ($datos['nombre_comercial'] ?? 'ERP Embotelladora'));

        $fileErrors = [];
        $archivosNuevos = [];
        $archivosAEliminar = [];

        $logoActual = $this->verificarArchivoExistente($anterior['logo_path'] ?? null);
        $fondoActual = $this->verificarArchivoExistente($anterior['login_bg_path'] ?? null);
        $faviconActual = $this->verificarArchivoExistente($anterior['favicon_path'] ?? null);

        // 1. Subir archivos nuevos (validando MIME real antes de tocar BD)
        $subidaLogo = $this->uploader->subirImagen(
            is_array($files['logo'] ?? null) ? $files['logo'] : [],
            $this->uploadDir,
            'logo',
            self::LOGO_MIMES,
            self::LOGO_MAX_BYTES
        );
        if (!$subidaLogo['ok']) {
            $fileErrors['logo'] = (string) $subidaLogo['error'];
        } elseif ($subidaLogo['filename'] !== null) {
            $archivosNuevos[] = $subidaLogo['filename'];
        }

        $subidaFondo = $this->uploader->subirImagen(
            is_array($files['login_bg'] ?? null) ? $files['login_bg'] : [],
            $this->uploadDir,
            'fondo',
            self::FONDO_MIMES,
            self::FONDO_MAX_BYTES
        );
        if (!$subidaFondo['ok']) {
            $fileErrors['login_bg'] = (string) $subidaFondo['error'];
        } elseif ($subidaFondo['filename'] !== null) {
            $archivosNuevos[] = $subidaFondo['filename'];
        }

        $subidaFavicon = $this->uploader->subirImagen(
            is_array($files['favicon'] ?? null) ? $files['favicon'] : [],
            $this->uploadDir,
            'favicon',
            self::FAVICON_MIMES,
            self::FAVICON_MAX_BYTES
        );
        if (!$subidaFavicon['ok']) {
            $fileErrors['favicon'] = (string) $subidaFavicon['error'];
        } elseif ($subidaFavicon['filename'] !== null) {
            $archivosNuevos[] = $subidaFavicon['filename'];
        }

        if (!empty($fileErrors)) {
            foreach ($archivosNuevos as $nuevo) {
                $this->uploader->eliminar($this->uploadDir, $nuevo);
            }
            return [
                'ok'      => false,
                'message' => reset($fileErrors) ?: 'Error al validar las imágenes seleccionadas.',
                'errors'  => $fileErrors,
            ];
        }

        // 2. Determinar rutas finales y qué archivos antiguos retirar tras commit
        $logoFinal = $logoActual;
        if ($subidaLogo['filename'] !== null) {
            $logoFinal = $subidaLogo['filename'];
            if ($logoActual !== null && $logoActual !== $empresaLogoActual) {
                $archivosAEliminar[] = $logoActual;
            }
        } elseif (!empty($datos['quitar_logo'])) {
            $logoFinal = null;
            if ($logoActual !== null && $logoActual !== $empresaLogoActual) {
                $archivosAEliminar[] = $logoActual;
            }
        }

        $fondoFinal = $fondoActual;
        if ($subidaFondo['filename'] !== null) {
            $fondoFinal = $subidaFondo['filename'];
            if ($fondoActual !== null) {
                $archivosAEliminar[] = $fondoActual;
            }
        } elseif (!empty($datos['quitar_fondo'])) {
            $fondoFinal = null;
            if ($fondoActual !== null) {
                $archivosAEliminar[] = $fondoActual;
            }
        }

        $faviconFinal = $faviconActual;
        if ($subidaFavicon['filename'] !== null) {
            $faviconFinal = $subidaFavicon['filename'];
            if ($faviconActual !== null) {
                $archivosAEliminar[] = $faviconActual;
            }
        } elseif (!empty($datos['quitar_favicon'])) {
            $faviconFinal = null;
            if ($faviconActual !== null) {
                $archivosAEliminar[] = $faviconActual;
            }
        }

        $payloadDb = [
            'nombre_comercial'        => $nombreComercialFinal,
            'razon_social'            => $anterior['razon_social'] ?? null,
            'ruc'                     => $anterior['ruc'] ?? null,
            'direccion_fiscal'        => $anterior['direccion_fiscal'] ?? null,
            'subtitulo_login'         => $datos['subtitulo_login'],
            'pie_login'               => $datos['pie_login'],
            'soporte_nombre'          => $datos['soporte_nombre'],
            'soporte_telefono'        => $datos['soporte_telefono'],
            'soporte_correo'          => $datos['soporte_correo'],
            'soporte_horario'         => $datos['soporte_horario'],
            'logo_path'               => $logoFinal,
            'login_bg_path'           => $fondoFinal,
            'favicon_path'            => $faviconFinal,
            'session_timeout_minutes' => (int) $datos['session_timeout_minutes'],
        ];

        $this->pdo->beginTransaction();
        try {
            $brandingId = $this->repository->guardarPorEmpresa($empresaId, $payloadDb, $usuarioId);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            foreach ($archivosNuevos as $nuevo) {
                $this->uploader->eliminar($this->uploadDir, $nuevo);
            }
            throw $e;
        }

        foreach ($archivosAEliminar as $antiguo) {
            $this->uploader->eliminar($this->uploadDir, $antiguo);
        }

        unset(self::$requestCache[$empresaId]);

        $this->auditLogger->registrar(
            'ACTUALIZAR_BRANDING',
            'branding_config',
            $brandingId,
            $anterior !== null ? [
                'nombre_comercial'        => $anterior['nombre_comercial'],
                'session_timeout_minutes' => $anterior['session_timeout_minutes'],
                'logo_path'               => $anterior['logo_path'],
                'login_bg_path'           => $anterior['login_bg_path'],
                'favicon_path'            => $anterior['favicon_path'],
            ] : null,
            [
                'nombre_comercial'        => $payloadDb['nombre_comercial'],
                'session_timeout_minutes' => $payloadDb['session_timeout_minutes'],
                'logo_path'               => $payloadDb['logo_path'],
                'login_bg_path'           => $payloadDb['login_bg_path'],
                'favicon_path'            => $payloadDb['favicon_path'],
            ],
            $usuarioId,
            $empresaId
        );

        return [
            'ok'      => true,
            'message' => 'La configuración de Branding se actualizó correctamente.',
            'errors'  => [],
        ];
    }

    /**
     * Resuelve el archivo físico y tipo MIME real para servirlo desde `GET /media/branding`.
     *
     * @return array{path: string, mime: string}|null
     */
    public function obtenerArchivoMedia(string $tipo, int $empresaId = 1, ?int $overrideEmpresaId = null): ?array
    {
        if ($tipo === 'empresa_logo') {
            $targetEmpresaId = ($overrideEmpresaId !== null && $overrideEmpresaId > 0)
                ? $overrideEmpresaId
                : $empresaId;
            $empresa = $this->empresaRepository->buscarPorId($targetEmpresaId)
                ?? $this->empresaRepository->buscarPrincipal();
            $filename = $this->verificarArchivoExistente($empresa['logo_path'] ?? null);
        } else {
            $columna = match ($tipo) {
                'logo'    => 'logo_path',
                'fondo'   => 'login_bg_path',
                'favicon' => 'favicon_path',
                default   => null,
            };

            if ($columna === null) {
                return null;
            }

            $row = $this->repository->obtenerPorEmpresa($empresaId);
            $filename = $this->verificarArchivoExistente($row[$columna] ?? null);

            if ($filename === null && $tipo === 'logo') {
                $empresa = $this->empresaRepository->buscarPorId($empresaId)
                    ?? $this->empresaRepository->buscarPrincipal();
                $filename = $this->verificarArchivoExistente($empresa['logo_path'] ?? null);
            }
        }

        if ($filename === null) {
            return null;
        }

        $fullPath = $this->uploadDir . DIRECTORY_SEPARATOR . $filename;
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = $finfo !== false ? (string) finfo_file($finfo, $fullPath) : 'application/octet-stream';
        if ($finfo !== false) {
            finfo_close($finfo);
        }

        return [
            'path' => $fullPath,
            'mime' => $mime !== '' ? $mime : 'application/octet-stream',
        ];
    }

    /**
     * Resuelve la ruta física en disco del logo de una empresa (con fallback a la principal o Branding).
     */
    public function obtenerRutaFisicaLogo(?int $empresaId = null): ?string
    {
        $empresa = null;
        if ($empresaId !== null && $empresaId > 0) {
            $empresa = $this->empresaRepository->buscarPorId($empresaId);
        }
        $empresa = $empresa ?? $this->empresaRepository->buscarPrincipal();
        $filename = $this->verificarArchivoExistente($empresa['logo_path'] ?? null);

        if ($filename === null) {
            $targetId = isset($empresa['id']) ? (int) $empresa['id'] : ($empresaId ?? 1);
            $row = $this->repository->obtenerPorEmpresa($targetId);
            $filename = $this->verificarArchivoExistente($row['logo_path'] ?? null);
        }

        return $filename !== null ? ($this->uploadDir . DIRECTORY_SEPARATOR . $filename) : null;
    }

    private function verificarArchivoExistente(mixed $filename): ?string
    {
        if (!is_string($filename) || trim($filename) === '') {
            return null;
        }

        $safe = basename($filename);
        $fullPath = $this->uploadDir . DIRECTORY_SEPARATOR . $safe;
        return is_file($fullPath) ? $safe : null;
    }

    private function construirMediaUrl(string $tipo, string $filename, ?int $empresaId = null): string
    {
        $fullPath = $this->uploadDir . DIRECTORY_SEPARATOR . $filename;
        $version = is_file($fullPath) ? (int) @filemtime($fullPath) : 0;
        $base = defined('BASE_URL') ? (string) BASE_URL : '';

        $params = ['tipo' => $tipo];
        if ($empresaId !== null && $empresaId > 0) {
            $params['empresa_id'] = (string) $empresaId;
        }
        if ($version > 0) {
            $params['v'] = (string) $version;
        }

        return $base . '/media/branding?' . http_build_query($params);
    }

    private function resolverFondoManualEnPublic(): ?string
    {
        $imgDir = dirname(__DIR__, 3) . '/public/assets/img';
        $base = defined('BASE_URL') ? (string) BASE_URL : '';
        foreach (['login-bg.jpg', 'login-bg.jpeg', 'login-bg.png', 'login-bg.webp'] as $filename) {
            $fullPath = $imgDir . '/' . $filename;
            if (is_file($fullPath)) {
                $version = (int) @filemtime($fullPath);
                return $base . '/assets/img/' . $filename . ($version > 0 ? '?v=' . $version : '');
            }
        }

        return null;
    }
}
