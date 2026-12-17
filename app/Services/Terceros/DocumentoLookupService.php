<?php

declare(strict_types=1);

namespace App\Services\Terceros;

use App\Core\Database;
use App\Repositories\Terceros\DocumentoConsultaCacheRepository;
use App\Repositories\Terceros\TerceroRepository;
use App\Services\Terceros\Lookup\DocumentoLookupProviderFactory;
use App\Services\Terceros\Lookup\DocumentoLookupProviderInterface;
use PDO;
use Throwable;

/**
 * Orquestador backend de consulta DNI / RUC.
 * Prioriza el ahorro de cuota externa (duplicado en BD -> caché local -> rate limit -> adaptador)
 * y garantiza degradación elegante al modo manual ante cualquier indisponibilidad.
 */
class DocumentoLookupService
{
    private TerceroRepository $terceroRepository;
    private DocumentoConsultaCacheRepository $cacheRepository;
    private DocumentoLookupProviderInterface $provider;
    /** @var array<string, mixed> */
    private array $config;

    /**
     * @param array<string, mixed>|null $config
     */
    public function __construct(
        ?TerceroRepository $terceroRepository = null,
        ?DocumentoConsultaCacheRepository $cacheRepository = null,
        ?DocumentoLookupProviderInterface $provider = null,
        ?array $config = null,
        ?PDO $pdo = null
    ) {
        $conn = $pdo ?? Database::getConnection();
        $this->terceroRepository = $terceroRepository ?? new TerceroRepository($conn);
        $this->cacheRepository = $cacheRepository ?? new DocumentoConsultaCacheRepository($conn);

        if ($config === null) {
            $appConfig = require dirname(__DIR__, 3) . '/config/app.php';
            $config = is_array($appConfig['documento_lookup'] ?? null) ? $appConfig['documento_lookup'] : [];
        }
        $this->config = $config;
        $this->provider = $provider ?? DocumentoLookupProviderFactory::crearDesdeConfig($this->config);
    }

    /**
     * Consulta un DNI o RUC respetando duplicados, caché, rate-limit y respaldo manual.
     *
     * @return array{
     *     estado_consulta: string,
     *     mensaje: string,
     *     desde_cache: bool,
     *     proveedor: string,
     *     datos: ?array<string, mixed>,
     *     existente: ?array<string, mixed>,
     *     posible_relacionado: ?array<string, mixed>
     * }
     */
    public function consultar(
        int $empresaId,
        string $tipoDocumento,
        string $numeroDocumento,
        bool $forzarRefresco = false,
        ?int $excluirId = null
    ): array {
        // 1. Verificar duplicado exacto en el directorio propio (0 consultas externas)
        $existente = $this->terceroRepository->buscarPorDocumento(
            $empresaId,
            $tipoDocumento,
            $numeroDocumento,
            $excluirId
        );
        if ($existente !== null) {
            return [
                'estado_consulta'     => 'YA_REGISTRADO',
                'mensaje'             => sprintf(
                    'El documento %s %s ya está registrado a nombre de "%s". Puedes abrir su ficha para editarla o activar roles adicionales.',
                    $tipoDocumento,
                    $numeroDocumento,
                    (string) $existente['nombre_completo']
                ),
                'desde_cache'         => false,
                'proveedor'           => 'interno',
                'datos'               => null,
                'existente'           => $this->resumirTercero($existente),
                'posible_relacionado' => null,
            ];
        }

        // 2. Detectar posible cruce peruano DNI <-> RUC 10 (informativo, no bloqueante)
        $relacionado = $this->terceroRepository->buscarPosibleRelacionadoDniRuc10(
            $empresaId,
            $tipoDocumento,
            $numeroDocumento,
            $excluirId
        );
        $relacionadoResumen = $relacionado !== null ? $this->resumirTercero($relacionado) : null;

        // 3. Consultar caché local vigente en MySQL (0 consultas externas)
        if (!$forzarRefresco) {
            try {
                $cacheHit = $this->cacheRepository->buscarVigente($tipoDocumento, $numeroDocumento);
                if ($cacheHit !== null) {
                    return [
                        'estado_consulta'     => 'ENCONTRADO',
                        'mensaje'             => 'Datos cargados desde caché reciente del padrón. Puedes revisarlos o editarlos manualmente antes de guardar.',
                        'desde_cache'         => true,
                        'proveedor'           => $cacheHit['proveedor'],
                        'datos'               => $cacheHit['datos'],
                        'existente'           => null,
                        'posible_relacionado' => $relacionadoResumen,
                    ];
                }
            } catch (Throwable $e) {
                $this->logTecnico('Error leyendo caché local de documentos: ' . $e->getMessage());
            }
        }

        // 4. Verificar si el proveedor externo está habilitado y configurado con token
        if (!$this->provider->estaConfigurado()) {
            return [
                'estado_consulta'     => 'NO_CONFIGURADO',
                'mensaje'             => 'La consulta automática de DNI/RUC no está configurada en el servidor. Puedes ingresar todos los datos manualmente.',
                'desde_cache'         => false,
                'proveedor'           => $this->provider->nombre(),
                'datos'               => null,
                'existente'           => null,
                'posible_relacionado' => $relacionadoResumen,
            ];
        }

        // 5. Rate limit por usuario autenticado en ventana deslizante de 60 segundos
        if (!$this->consumirCupoRateLimit()) {
            return [
                'estado_consulta'     => 'LIMITE_USUARIO',
                'mensaje'             => 'Has realizado varias consultas automáticas seguidas. Espera unos segundos o continúa ingresando los datos manualmente.',
                'desde_cache'         => false,
                'proveedor'           => $this->provider->nombre(),
                'datos'               => null,
                'existente'           => null,
                'posible_relacionado' => $relacionadoResumen,
            ];
        }

        // 6. Invocar adaptador externo (Decolecta por defecto)
        $respuesta = $tipoDocumento === 'DNI'
            ? $this->provider->consultarDni($numeroDocumento)
            : $this->provider->consultarRuc($numeroDocumento);

        if (!empty($respuesta['error_tecnico'])) {
            $this->logTecnico(sprintf(
                '[%s] %s %s: %s',
                strtoupper($this->provider->nombre()),
                $tipoDocumento,
                $numeroDocumento,
                (string) $respuesta['error_tecnico']
            ));
        }

        $status = (string) ($respuesta['status'] ?? 'SERVICIO_NO_DISPONIBLE');
        $datos = is_array($respuesta['datos'] ?? null) ? $respuesta['datos'] : null;

        if ($status === 'ENCONTRADO' && $datos !== null) {
            $ttlDias = $tipoDocumento === 'DNI'
                ? (int) ($this->config['cache_days_dni'] ?? 30)
                : (int) ($this->config['cache_days_ruc'] ?? 7);

            try {
                $this->cacheRepository->guardar(
                    $tipoDocumento,
                    $numeroDocumento,
                    $this->provider->nombre(),
                    $datos,
                    $ttlDias
                );
            } catch (Throwable $e) {
                $this->logTecnico('No se pudo guardar resultado en caché local: ' . $e->getMessage());
            }

            return [
                'estado_consulta'     => 'ENCONTRADO',
                'mensaje'             => 'Datos autocompletados desde el padrón. Puedes revisar o editar cualquier campo antes de guardar.',
                'desde_cache'         => false,
                'proveedor'           => $this->provider->nombre(),
                'datos'               => $datos,
                'existente'           => null,
                'posible_relacionado' => $relacionadoResumen,
            ];
        }

        $mensaje = match ($status) {
            'NO_ENCONTRADO'  => 'No se encontraron datos en el padrón para este documento. Puedes completar el registro manualmente.',
            'CUOTA_AGOTADA'  => 'El servicio externo alcanzó su límite temporal de consultas. Puedes ingresar los datos manualmente sin inconvenientes.',
            'NO_CONFIGURADO' => 'La consulta automática de DNI/RUC no está configurada en el servidor. Puedes ingresar los datos manualmente.',
            default          => 'No fue posible consultar el servicio externo en este momento. Puedes ingresar o editar los datos manualmente.',
        };

        return [
            'estado_consulta'     => $status,
            'mensaje'             => $mensaje,
            'desde_cache'         => false,
            'proveedor'           => $this->provider->nombre(),
            'datos'               => null,
            'existente'           => null,
            'posible_relacionado' => $relacionadoResumen,
        ];
    }

    /**
     * Limita consultas externas reales por minuto en la sesión actual.
     */
    private function consumirCupoRateLimit(): bool
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return true;
        }

        $limite = max(1, (int) ($this->config['rate_limit_per_min'] ?? 20));
        $ahora = time();
        $ventana = $_SESSION['doc_lookup_rate_window'] ?? [];
        if (!is_array($ventana)) {
            $ventana = [];
        }

        $ventana = array_values(array_filter(
            $ventana,
            static fn ($ts): bool => is_int($ts) && ($ahora - $ts) < 60
        ));

        if (count($ventana) >= $limite) {
            $_SESSION['doc_lookup_rate_window'] = $ventana;
            return false;
        }

        $ventana[] = $ahora;
        $_SESSION['doc_lookup_rate_window'] = $ventana;
        return true;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function resumirTercero(array $row): array
    {
        $rolesActivos = [];
        foreach ((array) ($row['roles_detalle'] ?? []) as $rd) {
            if (is_array($rd) && ($rd['estado'] ?? '') === 'ACTIVO' && !empty($rd['rol'])) {
                $rolesActivos[] = (string) $rd['rol'];
            }
        }
        sort($rolesActivos);

        return [
            'id'               => (int) $row['id'],
            'tipo_documento'   => (string) $row['tipo_documento'],
            'numero_documento' => (string) $row['numero_documento'],
            'nombre_completo'  => (string) $row['nombre_completo'],
            'estado'           => (string) $row['estado'],
            'roles'            => $rolesActivos,
        ];
    }

    private function logTecnico(string $message): void
    {
        $logDir = dirname(__DIR__, 3) . '/storage/logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0775, true);
        }
        $entry = sprintf('[%s] [DOC_LOOKUP] %s%s', date('Y-m-d H:i:s'), $message, PHP_EOL);
        @file_put_contents($logDir . '/app.log', $entry, FILE_APPEND | LOCK_EX);
    }
}
