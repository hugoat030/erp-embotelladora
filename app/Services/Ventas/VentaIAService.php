<?php

declare(strict_types=1);

namespace App\Services\Ventas;

use App\Repositories\Ventas\VentaIARepository;
use App\Services\Ventas\IA\GeminiVentaIAProvider;
use App\Services\Ventas\IA\NullVentaIAProvider;
use App\Services\Ventas\IA\VentaIAProviderInterface;

/**
 * Servicio aislado de asistencia IA para el modal de Nueva Venta (Fase 1).
 *
 * Garantías de seguridad:
 * - Solo lectura de catálogos (terceros clientes activos e ítems vendibles).
 * - Jamás guarda ventas, confirma documentos ni toca Kardex o Tesorería.
 * - Valida estrictamente cada `tercero_id` e `item_id` devuelto contra la BD real.
 * - Degrada limpiamente si IA_ENABLED=false, falta API Key o falla la red.
 */
class VentaIAService
{
    private readonly VentaIARepository $repository;
    private readonly VentaIAProviderInterface $provider;
    /** @var array<string, mixed> */
    private readonly array $config;
    private readonly bool $debug;

    /**
     * @param array<string, mixed>|null $config
     */
    public function __construct(
        ?VentaIARepository $repository = null,
        ?VentaIAProviderInterface $provider = null,
        ?array $config = null
    ) {
        $this->repository = $repository ?? new VentaIARepository();
        $appConfig = require dirname(__DIR__, 3) . '/config/app.php';
        $this->debug = (bool) ($appConfig['debug'] ?? false);
        $this->config = $config ?? (is_array($appConfig['ventas_ia'] ?? null) ? $appConfig['ventas_ia'] : []);
        $this->provider = $provider ?? $this->crearProveedorDesdeConfig($this->config);
    }

    public function getMaxImageMb(): int
    {
        return max(1, min(10, (int) ($this->config['max_image_mb'] ?? 4)));
    }

    /**
     * Analiza texto y/o imagen de un pedido y devuelve sugerencias verificadas contra el catálogo real.
     *
     * @return array{
     *     ok: bool,
     *     status: int,
     *     message: string,
     *     data: array<string, mixed>
     * }
     */
    public function extraerSugerenciaPedido(
        int $empresaId,
        int $usuarioId,
        string $texto,
        ?string $imagenBase64 = null,
        ?string $imagenMime = null
    ): array {
        if (!$this->provider->estaConfigurado()) {
            return [
                'ok'      => false,
                'status'  => 503,
                'message' => 'El asistente de IA no está habilitado actualmente. Puedes registrar la venta de forma manual.',
                'data'    => [],
            ];
        }

        if (!$this->verificarRateLimit($usuarioId)) {
            return [
                'ok'      => false,
                'status'  => 429,
                'message' => 'Has alcanzado el límite de solicitudes de IA por minuto. Espera unos segundos o ingresa la venta manualmente.',
                'data'    => [],
            ];
        }

        $clientes = $this->repository->listarClientesActivos($empresaId, 300);
        $items = $this->repository->listarItemsVendiblesActivos($empresaId, 300);

        if ($items === []) {
            return [
                'ok'      => false,
                'status'  => 422,
                'message' => 'No hay ítems vendibles activos en el catálogo para cruzar el pedido.',
                'data'    => [],
            ];
        }

        $prompt = $this->construirPrompt($clientes, $items);
        $respuesta = $this->provider->extraerPedido($prompt, $texto, $imagenBase64, $imagenMime);

        if (!$respuesta['ok'] || !is_array($respuesta['data'])) {
            $errorTecnico = (string) ($respuesta['error_tecnico'] ?? 'Error desconocido');
            $this->logInfo('Fallo al consultar proveedor IA (' . $this->provider->nombre() . '): ' . $errorTecnico);

            $mensaje = 'No se pudo interpretar el pedido con IA en este momento. Puedes continuar registrando la venta manualmente.';
            $payloadError = [];
            if ($this->debug) {
                $mensaje .= ' [DEBUG: ' . $errorTecnico . ']';
                $payloadError['error_tecnico'] = $errorTecnico;
            }

            return [
                'ok'      => false,
                'status'  => 502,
                'message' => $mensaje,
                'data'    => $payloadError,
            ];
        }

        $sugerencia = $this->cruzarYValidarRespuesta($respuesta['data'], $clientes, $items);

        return [
            'ok'      => true,
            'status'  => 200,
            'message' => 'Sugerencia generada por IA. Revisa cliente, unidades, precios y cantidades antes de guardar.',
            'data'    => $sugerencia,
        ];
    }

    /**
     * @param array<string, mixed> $config
     */
    private function crearProveedorDesdeConfig(array $config): VentaIAProviderInterface
    {
        $enabled = (bool) ($config['enabled'] ?? false);
        $provider = strtolower(trim((string) ($config['provider'] ?? 'none')));

        if (!$enabled || $provider === '' || $provider === 'none') {
            return new NullVentaIAProvider();
        }

        return match ($provider) {
            'gemini' => new GeminiVentaIAProvider(
                (string) ($config['api_key'] ?? ''),
                (string) ($config['model'] ?? 'gemini-3.5-flash-lite'),
                (string) ($config['base_url'] ?? 'https://generativelanguage.googleapis.com/v1beta'),
                (int) ($config['timeout'] ?? 20),
                (int) ($config['connect_timeout'] ?? 5),
                (bool) ($config['ssl_verify'] ?? true)
            ),
            default => new NullVentaIAProvider(),
        };
    }

    /**
     * Control ligero por sesión para evitar abuso accidental de cuota.
     */
    private function verificarRateLimit(int $usuarioId): bool
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return true;
        }

        $maxPerMin = max(1, (int) ($this->config['rate_limit_per_min'] ?? 10));
        $ahora = time();
        $ventana = 60;
        $key = 'ventas_ia_rate_' . $usuarioId;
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
     * @param array<int, array{id: int, numero_documento: string, nombre_completo: string, nombre_comercial: string}> $clientes
     * @param array<int, array{id: int, sku: string, nombre: string, unidad_abrev: string, unidad_nombre: string}>   $items
     */
    private function construirPrompt(array $clientes, array $items): string
    {
        $listaClientes = [];
        foreach ($clientes as $c) {
            $alias = $c['nombre_comercial'] !== '' && $c['nombre_comercial'] !== $c['nombre_completo']
                ? ' | NC: ' . $c['nombre_comercial']
                : '';
            $doc = $c['numero_documento'] !== '' ? ' | DOC: ' . $c['numero_documento'] : '';
            $listaClientes[] = sprintf('%d: %s%s%s', $c['id'], $c['nombre_completo'], $alias, $doc);
        }

        $listaItems = [];
        foreach ($items as $it) {
            $listaItems[] = sprintf('%d: [%s] %s (%s)', $it['id'], $it['sku'], $it['nombre'], $it['unidad_abrev']);
        }

        $clientesTexto = $listaClientes !== [] ? implode("\n", $listaClientes) : '(Sin clientes cargados)';
        $itemsTexto = implode("\n", $listaItems);

        return <<<PROMPT
Eres un asistente interno de toma de pedidos para una empresa embotelladora de bebidas en Perú.
Tu tarea es leer el texto pegado del cliente y/o la imagen adjunta (captura de WhatsApp o pedido en papel) y extraer una SUGERENCIA estructurada en JSON.

REGLAS ESTRICTAS:
1. Usa EXCLUSIVAMENTE los IDs reales que aparecen en los catálogos de abajo. Jamás inventes `tercero_id` ni `item_id`.
2. ANTI-AMBIGÜEDAD EN CLIENTES: Si el cliente mencionado coincide con 2 o más clientes del catálogo, o no puedes identificarlo con certeza, NUNCA adivines ni elijas al azar: devuelve `tercero_id: null` y explica la ambigüedad en `notas_ia` listando las opciones candidatas (ej. "Ambigüedad de cliente: coincide con Juan Pérez A y Juan Pérez B. Selecciónalo manualmente.").
3. ANTI-AMBIGÜEDAD EN PRODUCTOS: Incluye en `lineas` únicamente los productos que coincidan de forma inequívoca con UN solo ítem del catálogo y tengan una cantidad positiva (`cantidad > 0`). Si un producto pedido es incompleto y puede corresponder a 2 o más ítems activos (ej. "agua 625" existiendo x15 y x20), NO lo agregues a `lineas`; regístralo en `no_encontrados` y explica las opciones posibles en `notas_ia` para que el usuario elija manualmente.
4. Si en el pedido aparece el mismo ítem más de una vez, suma las cantidades en una sola línea.
5. Si mencionan un producto o cliente que no coincide con el catálogo, regístralo brevemente en `no_encontrados`.
6. En `observaciones` resume indicaciones de entrega, horario, dirección, envases o referencias relevantes (máximo 500 caracteres). Si el mensaje/imagen menciona vehículos, camiones, colores de unidad, placas, choferes, turnos o notas de entrega (ej. "Camión azul:", "Camión blanco", "para mañana"), colócalos SIEMPRE en `observaciones` y NUNCA los asignes ni confundas con `tercero_id`/cliente. Si el mensaje solo incluye ese encabezado de camión y la lista de productos (sin razón social ni nombre de cliente real), devuelve `tercero_id: null` para que el usuario elija el cliente manualmente. Si no hay indicaciones, devuelve `""`.
7. En `notas_ia` explica brevemente cualquier interpretación o ambigüedad (clientes o productos candidatos) que el usuario deba revisar manualmente.
8. No incluyas precios, impuestos ni totales: el ERP los resolverá automáticamente desde sus reglas comerciales.

CATÁLOGO DE CLIENTES ACTIVOS (id: nombre | NC | DOC):
{$clientesTexto}

CATÁLOGO DE ÍTEMS VENDIBLES ACTIVOS (id: [SKU] nombre (unidad)):
{$itemsTexto}
PROMPT;
    }

    /**
     * Valida la salida cruda del modelo contra los catálogos reales de BD.
     *
     * @param array<string, mixed>                                                                                    $raw
     * @param array<int, array{id: int, numero_documento: string, nombre_completo: string, nombre_comercial: string}> $clientes
     * @param array<int, array{id: int, sku: string, nombre: string, unidad_abrev: string, unidad_nombre: string}>   $items
     * @return array<string, mixed>
     */
    private function cruzarYValidarRespuesta(array $raw, array $clientes, array $items): array
    {
        $clientesMap = [];
        foreach ($clientes as $c) {
            $clientesMap[$c['id']] = $c;
        }

        $itemsMap = [];
        foreach ($items as $it) {
            $itemsMap[$it['id']] = $it;
        }

        $advertencias = [];
        $terceroId = isset($raw['tercero_id']) && is_numeric($raw['tercero_id']) ? (int) $raw['tercero_id'] : null;
        $terceroNombre = null;
        $clienteEncontrado = false;

        if ($terceroId !== null && isset($clientesMap[$terceroId])) {
            $terceroNombre = $clientesMap[$terceroId]['nombre_completo'];
            $clienteEncontrado = true;
        } else {
            if ($terceroId !== null && $terceroId > 0) {
                $advertencias[] = 'La IA propuso un cliente que no existe o no está activo; selecciónalo manualmente.';
            }
            $terceroId = null;
        }

        $lineasAgrupadas = [];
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
                $advertencias[] = 'Se descartó un ítem sugerido que no existe en el catálogo vendible activo.';
                continue;
            }

            if (isset($lineasAgrupadas[$itemId])) {
                $lineasAgrupadas[$itemId]['cantidad'] = round($lineasAgrupadas[$itemId]['cantidad'] + $cantidad, 4);
            } else {
                $item = $itemsMap[$itemId];
                $lineasAgrupadas[$itemId] = [
                    'item_id'      => $item['id'],
                    'sku'          => $item['sku'],
                    'nombre'       => $item['nombre'],
                    'unidad_abrev' => $item['unidad_abrev'],
                    'cantidad'     => round($cantidad, 4),
                ];
            }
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

        $observaciones = mb_substr(trim((string) ($raw['observaciones'] ?? '')), 0, 1000);
        $notasIa = mb_substr(trim((string) ($raw['notas_ia'] ?? '')), 0, 400);

        return [
            'tercero_id'         => $terceroId,
            'tercero_nombre'     => $terceroNombre,
            'cliente_encontrado' => $clienteEncontrado,
            'observaciones'      => $observaciones,
            'lineas'             => array_values($lineasAgrupadas),
            'notas_ia'           => $notasIa,
            'advertencias'       => array_values(array_unique($advertencias)),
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
            sprintf('[%s] [VENTAS_IA] %s%s', date('Y-m-d H:i:s'), $message, PHP_EOL),
            FILE_APPEND | LOCK_EX
        );
    }
}
