<?php

declare(strict_types=1);

namespace App\Services\Compras;

use App\Core\TextNormalizer;
use App\Repositories\Almacen\ItemRepository;
use App\Repositories\Compras\CompraIARepository;
use App\Services\Compras\IA\CompraIAProviderInterface;
use App\Services\Compras\IA\GeminiCompraIAProvider;
use App\Services\Compras\IA\NullCompraIAProvider;

/**
 * Servicio aislado de asistencia IA para el modal de Nueva Compra (Human-in-the-Loop).
 * Solo lectura: nunca guarda compras, nunca confirma ni toca Kardex o Tesorería.
 */
class CompraIAService
{
    private readonly CompraIARepository $repository;
    private readonly CompraIAProviderInterface $provider;
    /** @var array<string, mixed> */
    private readonly array $config;
    private readonly bool $debug;

    /**
     * @param array<string, mixed>|null $config
     */
    public function __construct(
        ?CompraIARepository $repository = null,
        ?CompraIAProviderInterface $provider = null,
        ?array $config = null
    ) {
        $this->repository = $repository ?? new CompraIARepository();
        $appConfig = require dirname(__DIR__, 3) . '/config/app.php';
        $this->debug = (bool) ($appConfig['debug'] ?? false);
        $rawCfg = $appConfig['compras_ia'] ?? ($appConfig['ventas_ia'] ?? []);
        $this->config = $config ?? (is_array($rawCfg) ? $rawCfg : []);
        $this->provider = $provider ?? $this->crearProveedorDesdeConfig($this->config);
    }

    public function getMaxImageMb(): int
    {
        return max(1, min(10, (int) ($this->config['max_image_mb'] ?? 4)));
    }

    /**
     * @return array{ok: bool, status: int, message: string, data: array<string, mixed>}
     */
    public function extraerSugerenciaCompra(
        int $empresaId,
        int $usuarioId,
        string $texto,
        ?string $archivoBase64 = null,
        ?string $archivoMime = null
    ): array {
        if (!$this->provider->estaConfigurado()) {
            return [
                'ok'      => false,
                'status'  => 503,
                'message' => 'El asistente de IA no está habilitado actualmente. Puedes registrar la compra de forma manual.',
                'data'    => [],
            ];
        }

        if (!$this->verificarRateLimit($usuarioId)) {
            return [
                'ok'      => false,
                'status'  => 429,
                'message' => 'Has alcanzado el límite de solicitudes de IA por minuto. Espera unos segundos o ingresa la compra manualmente.',
                'data'    => [],
            ];
        }

        $proveedores = $this->repository->listarProveedoresActivos($empresaId, 300);
        $items = $this->repository->listarItemsComprablesActivos($empresaId, 300);

        if ($items === []) {
            return [
                'ok'      => false,
                'status'  => 422,
                'message' => 'No hay ítems comprables activos en el catálogo para cruzar el documento.',
                'data'    => [],
            ];
        }

        $itemIds = array_map(static fn (array $it): int => (int) $it['id'], $items);
        $convBatch = (new ItemRepository())->listarConversionesBatch($itemIds, $empresaId);

        $prompt = $this->construirPrompt($proveedores, $items, $convBatch);
        $respuesta = $this->provider->extraerCompra($prompt, $texto, $archivoBase64, $archivoMime);

        if (!$respuesta['ok'] || !is_array($respuesta['data'])) {
            $errorTecnico = (string) ($respuesta['error_tecnico'] ?? 'Error desconocido');
            $this->logInfo('Fallo al consultar proveedor IA (' . $this->provider->nombre() . '): ' . $errorTecnico);

            $esCuota = str_contains($errorTecnico, 'HTTP 429');
            $mensaje = $esCuota
                ? 'Se agotó temporalmente la cuota de IA. Intenta en unos segundos o continúa registrando la compra manualmente.'
                : 'No se pudo interpretar el documento con IA en este momento. Puedes continuar registrando la compra manualmente.';

            $payloadError = [];
            if ($this->debug) {
                $mensaje .= ' [DEBUG: ' . $errorTecnico . ']';
                $payloadError['error_tecnico'] = $errorTecnico;
            }

            return [
                'ok'      => false,
                'status'  => $esCuota ? 429 : 502,
                'message' => $mensaje,
                'data'    => $payloadError,
            ];
        }

        $sugerencia = $this->cruzarYValidarRespuesta($respuesta['data'], $proveedores, $items, $convBatch);

        return [
            'ok'      => true,
            'status'  => 200,
            'message' => 'Sugerencia generada por IA. Revisa proveedor, moneda, precios, lotes y cantidades antes de guardar.',
            'data'    => $sugerencia,
        ];
    }

    /**
     * @param array<string, mixed> $config
     */
    private function crearProveedorDesdeConfig(array $config): CompraIAProviderInterface
    {
        $enabled = (bool) ($config['enabled'] ?? false);
        $provider = strtolower(trim((string) ($config['provider'] ?? 'none')));

        if (!$enabled || $provider === '' || $provider === 'none') {
            return new NullCompraIAProvider();
        }

        return match ($provider) {
            'gemini' => new GeminiCompraIAProvider(
                (string) ($config['api_key'] ?? ''),
                (string) ($config['model'] ?? 'gemini-3.5-flash-lite'),
                (string) ($config['base_url'] ?? 'https://generativelanguage.googleapis.com/v1beta'),
                (int) ($config['timeout'] ?? 20),
                (int) ($config['connect_timeout'] ?? 5),
                (bool) ($config['ssl_verify'] ?? true)
            ),
            default => new NullCompraIAProvider(),
        };
    }

    private function verificarRateLimit(int $usuarioId): bool
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return true;
        }

        $maxPerMin = max(1, (int) ($this->config['rate_limit_per_min'] ?? 10));
        $ahora = time();
        $ventana = 60;
        $key = 'compras_ia_rate_' . $usuarioId;
        $historial = is_array($_SESSION[$key] ?? null) ? $_SESSION[$key] : [];
        $recientes = array_values(array_filter(
            $historial,
            static fn ($ts): bool => is_int($ts) && ($ahora - $ts) < $ventana
        ));

        if (count($recientes) >= $maxPerMin) {
            $_SESSION[$key] = $recientes;
            return false;
        }

        $recientes[] = $ahora;
        $_SESSION[$key] = $recientes;
        return true;
    }

    /**
     * @param array<int, array{id: int, numero_documento: string, nombre_completo: string, nombre_comercial: string}> $proveedores
     * @param array<int, array{id: int, sku: string, nombre: string, unidad_base_id: int, unidad_abrev: string, unidad_nombre: string, controla_lote: bool, costo_referencial: float}> $items
     * @param array<int, array<int, array<string, mixed>>> $convBatch
     */
    private function construirPrompt(array $proveedores, array $items, array $convBatch = []): string
    {
        $listaProv = [];
        foreach ($proveedores as $p) {
            $alias = $p['nombre_comercial'] !== '' && $p['nombre_comercial'] !== $p['nombre_completo']
                ? ' | NC: ' . $p['nombre_comercial']
                : '';
            $doc = $p['numero_documento'] !== '' ? ' | DOC: ' . $p['numero_documento'] : '';
            $listaProv[] = sprintf('%d: %s%s%s', $p['id'], $p['nombre_completo'], $alias, $doc);
        }

        $listaItems = [];
        foreach ($items as $it) {
            $loteTag = $it['controla_lote'] ? ' [LOTE]' : '';
            $presTags = [];
            foreach ($convBatch[$it['id']] ?? [] as $cv) {
                $etq = trim((string) ($cv['etiqueta'] ?? ''));
                $fac = rtrim(rtrim(number_format((float) $cv['factor_conversion'], 4, '.', ''), '0'), '.');
                $presTags[] = $etq !== ''
                    ? sprintf('%s "%s" x%s', (string) $cv['unidad_nombre'], $etq, $fac)
                    : sprintf('%s x%s', (string) $cv['unidad_nombre'], $fac);
            }
            $presTxt = $presTags !== [] ? ' | Presentaciones: ' . implode('; ', $presTags) : '';
            $listaItems[] = sprintf('%d: [%s] %s (%s)%s%s', $it['id'], $it['sku'], $it['nombre'], $it['unidad_abrev'], $loteTag, $presTxt);
        }

        $provTexto = $listaProv !== [] ? implode("\n", $listaProv) : '(Sin proveedores cargados)';
        $itemsTexto = implode("\n", $listaItems);

        return <<<PROMPT
Eres un asistente interno de registro de compras para una empresa embotelladora de bebidas en Perú.
Tu tarea es leer el texto pegado (orden de compra, correo, WhatsApp) y/o la imagen o PDF adjunto (factura, boleta, guía de remisión de proveedor) y extraer una SUGERENCIA estructurada en JSON.

REGLAS ESTRICTAS:
1. Usa EXCLUSIVAMENTE los IDs reales que aparecen en los catálogos de abajo. Jamás inventes `tercero_id` ni `item_id`.
2. ANTI-AMBIGÜEDAD EN PROVEEDORES: Si el proveedor coincide con 2 o más registros o no puedes identificarlo con certeza, devuelve `tercero_id: null` y explica la ambigüedad en `notas_ia`.
3. ANTI-AMBIGÜEDAD EN ÍTEMS: Incluye en `lineas` únicamente los ítems que coincidan inequívocamente con UN solo ítem del catálogo y tengan `cantidad > 0`. Si hay duda, regístralo en `no_encontrados` y explica en `notas_ia`.
4. Si el comprobante o nota muestra explícitamente el `precio_unitario` pagado, inclúyelo; si no menciona precios (ej. pedido o nota por WhatsApp), devuelve `precio_unitario: null` (jamás inventes precios).
5. Si el documento indica código de lote o fecha de vencimiento (`YYYY-MM-DD`), inclúyelos en `lote_codigo` / `fecha_vencimiento`.
6. En `moneda` devuelve `"PEN"` o `"USD"` si está claro (o `null`). En `fecha_emision` devuelve `YYYY-MM-DD` si está presente (o `null`). En `nro_guia_referencia` devuelve la guía de remisión si aparece (máx 40 caracteres, o `null`).
7. En `observaciones` resume brevemente condiciones o notas de entrega (máximo 500 caracteres).
8. En `notas_ia` indica cualquier ambigüedad o dato que el usuario deba revisar manualmente.

CATÁLOGO DE PROVEEDORES ACTIVOS (id: nombre | NC | DOC):
{$provTexto}

CATÁLOGO DE ÍTEMS COMPRABLES ACTIVOS (id: [SKU] nombre (unidad)):
{$itemsTexto}
PROMPT;
    }

    /**
     * @param array<string, mixed> $raw
     * @param array<int, array{id: int, numero_documento: string, nombre_completo: string, nombre_comercial: string}> $proveedores
     * @param array<int, array{id: int, sku: string, nombre: string, unidad_base_id: int, unidad_abrev: string, unidad_nombre: string, controla_lote: bool, costo_referencial: float}> $items
     * @param array<int, array<int, array<string, mixed>>> $convBatch
     * @return array<string, mixed>
     */
    private function cruzarYValidarRespuesta(array $raw, array $proveedores, array $items, array $convBatch = []): array
    {
        $provMap = [];
        foreach ($proveedores as $p) {
            $provMap[$p['id']] = $p;
        }
        $itemsMap = [];
        foreach ($items as $it) {
            $itemsMap[$it['id']] = $it;
        }

        $advertencias = [];
        $terceroId = isset($raw['tercero_id']) && is_numeric($raw['tercero_id']) ? (int) $raw['tercero_id'] : null;
        $terceroNombre = null;
        $terceroDoc = '';
        $proveedorEncontrado = false;

        if ($terceroId !== null && isset($provMap[$terceroId])) {
            $terceroNombre = $provMap[$terceroId]['nombre_completo'];
            $terceroDoc = $provMap[$terceroId]['numero_documento'];
            $proveedorEncontrado = true;
        } else {
            if ($terceroId !== null && $terceroId > 0) {
                $advertencias[] = 'La IA propuso un proveedor que no existe o no está activo; selecciónalo manualmente.';
            }
            $terceroId = null;
        }

        $moneda = TextNormalizer::upper($raw['moneda'] ?? '');
        if (!in_array($moneda, ['PEN', 'USD'], true)) {
            $moneda = null;
        }

        $fechaEmision = trim((string) ($raw['fecha_emision'] ?? ''));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaEmision)) {
            $fechaEmision = null;
        } else {
            [$y, $m, $d] = array_map('intval', explode('-', $fechaEmision));
            if (!checkdate($m, $d, $y)) {
                $fechaEmision = null;
            }
        }

        $nroGuia = mb_substr(TextNormalizer::upper($raw['nro_guia_referencia'] ?? ''), 0, 40);
        if ($nroGuia === '') {
            $nroGuia = null;
        }

        $lineas = [];
        $vistos = [];
        $rawLineas = is_array($raw['lineas'] ?? null) ? $raw['lineas'] : [];
        foreach ($rawLineas as $ln) {
            if (!is_array($ln)) {
                continue;
            }
            $itemId = isset($ln['item_id']) && is_numeric($ln['item_id']) ? (int) $ln['item_id'] : 0;
            $cantidad = isset($ln['cantidad']) && is_numeric($ln['cantidad']) ? (float) $ln['cantidad'] : 0.0;
            if ($itemId <= 0 || $cantidad <= 0) {
                continue;
            }
            if (!isset($itemsMap[$itemId])) {
                $advertencias[] = 'Se descartó un ítem sugerido que no existe en el catálogo comprable activo.';
                continue;
            }

            $lote = mb_substr(TextNormalizer::upper($ln['lote_codigo'] ?? ''), 0, 50);
            $venc = trim((string) ($ln['fecha_vencimiento'] ?? ''));
            if ($venc !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $venc)) {
                [$vy, $vm, $vd] = array_map('intval', explode('-', $venc));
                if (!checkdate($vm, $vd, $vy)) {
                    $venc = '';
                }
            } else {
                $venc = '';
            }

            $precioRaw = isset($ln['precio_unitario']) && is_numeric($ln['precio_unitario']) ? (float) $ln['precio_unitario'] : null;
            $tienePrecioExplicito = $precioRaw !== null && $precioRaw > 0;
            $item = $itemsMap[$itemId];
            $key = $itemId . '|' . $lote;
            if (isset($vistos[$key])) {
                $idx = $vistos[$key];
                $lineas[$idx]['cantidad'] = round($lineas[$idx]['cantidad'] + $cantidad, 4);
                continue;
            }
            $vistos[$key] = count($lineas);

            $unidadesItem = [
                [
                    'item_unidad_id'    => null,
                    'tercero_id'        => null,
                    'unidad_id'         => $item['unidad_base_id'],
                    'codigo'            => $item['unidad_abrev'],
                    'nombre'            => $item['unidad_nombre'],
                    'etiqueta'          => '',
                    'abreviatura'       => $item['unidad_abrev'],
                    'factor_conversion' => 1.0,
                    'es_base'           => true,
                ],
            ];
            foreach ($convBatch[$item['id']] ?? [] as $cv) {
                $cvProv = $cv['tercero_id'] !== null ? (int) $cv['tercero_id'] : null;
                if ($terceroId !== null && $cvProv !== null && $cvProv !== $terceroId) {
                    continue;
                }
                $unidadesItem[] = [
                    'item_unidad_id'    => (int) $cv['id'],
                    'tercero_id'        => $cvProv,
                    'unidad_id'         => (int) $cv['unidad_id'],
                    'codigo'            => (string) $cv['unidad_codigo'],
                    'nombre'            => (string) $cv['unidad_nombre'],
                    'etiqueta'          => (string) ($cv['etiqueta'] ?? ''),
                    'abreviatura'       => (string) $cv['unidad_abrev'],
                    'factor_conversion' => (float) $cv['factor_conversion'],
                    'es_base'           => false,
                ];
            }

            $lineas[] = [
                'item_id'                   => $item['id'],
                'sku'                       => $item['sku'],
                'item_nombre'               => $item['nombre'],
                'unidad_base_id'            => $item['unidad_base_id'],
                'unidad_id'                 => $item['unidad_base_id'],
                'item_unidad_id'            => null,
                'unidad_abrev'              => $item['unidad_abrev'],
                'unidad_base_abrev'         => $item['unidad_abrev'],
                'unidad_nombre'             => $item['unidad_nombre'],
                'controla_lote'             => $item['controla_lote'],
                'factor_conversion'         => 1,
                'cantidad'                  => round($cantidad, 4),
                'precio_explicito'          => $tienePrecioExplicito,
                'precio_unitario_ingresado' => $tienePrecioExplicito ? round((float) $precioRaw, 4) : 0.0,
                'costo_referencial'         => $item['costo_referencial'],
                'lote_codigo'               => $lote,
                'fecha_vencimiento'         => $venc,
                'unidades'                  => $unidadesItem,
            ];
        }

        $noEncontrados = [];
        if (is_array($raw['no_encontrados'] ?? null)) {
            foreach ($raw['no_encontrados'] as $ne) {
                $txt = trim((string) $ne);
                if ($txt !== '') {
                    $noEncontrados[] = mb_substr($txt, 0, 150);
                }
            }
        }
        if ($noEncontrados !== []) {
            $advertencias[] = 'No se encontraron coincidencias exactas para: ' . implode(', ', array_slice($noEncontrados, 0, 5));
        }

        return [
            'tercero_id'           => $terceroId,
            'tercero_nombre'       => $terceroNombre,
            'tercero_documento'    => $terceroDoc,
            'proveedor_encontrado' => $proveedorEncontrado,
            'moneda'               => $moneda,
            'fecha_emision'        => $fechaEmision,
            'nro_guia_referencia'  => $nroGuia,
            'observaciones'        => mb_substr(trim((string) ($raw['observaciones'] ?? '')), 0, 1000),
            'lineas'               => $lineas,
            'notas_ia'             => mb_substr(trim((string) ($raw['notas_ia'] ?? '')), 0, 400),
            'advertencias'         => array_values(array_unique($advertencias)),
        ];
    }

    private function logInfo(string $message): void
    {
        $logDir = dirname(__DIR__, 3) . '/storage/logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0775, true);
        }
        @file_put_contents(
            $logDir . '/app.log',
            sprintf('[%s] [COMPRAS_IA] %s%s', date('Y-m-d H:i:s'), $message, PHP_EOL),
            FILE_APPEND | LOCK_EX
        );
    }
}
