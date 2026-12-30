<?php

declare(strict_types=1);

namespace App\Services\Produccion;

use App\Core\TextNormalizer;
use App\Repositories\Almacen\ItemRepository;
use App\Repositories\Configuracion\AlmacenRepository;
use App\Repositories\Produccion\ProduccionIARepository;
use App\Services\Produccion\IA\GeminiProduccionIAProvider;
use App\Services\Produccion\IA\NullProduccionIAProvider;
use App\Services\Produccion\IA\ProduccionIAProviderInterface;

/**
 * Asistente IA de solo lectura para prellenar borradores de Órdenes de Producción (Entrega 3A).
 *
 * Garantías Human-in-the-Loop:
 * - Nunca guarda, confirma ni modifica stock, Kardex o envases retornables.
 * - Valida estrictamente cada receta_id, item_id y almacen_id contra la BD real.
 * - Aplica regla anti-ambigüedad: ante duda, deja el campo vacío y reporta en advertencias[].
 * - Degrada limpiamente con NullProduccionIAProvider cuando IA_ENABLED=false o falta API Key.
 */
class ProduccionIAService
{
    private readonly ProduccionIARepository $repository;
    private readonly AlmacenRepository $almacenRepo;
    private readonly ProduccionIAProviderInterface $provider;
    /** @var array<string, mixed> */
    private readonly array $config;
    private readonly bool $debug;

    /**
     * @param array<string, mixed>|null $config
     */
    public function __construct(
        ?ProduccionIARepository $repository = null,
        ?AlmacenRepository $almacenRepo = null,
        ?ProduccionIAProviderInterface $provider = null,
        ?array $config = null
    ) {
        $this->repository = $repository ?? new ProduccionIARepository();
        $this->almacenRepo = $almacenRepo ?? new AlmacenRepository();
        $appConfig = require dirname(__DIR__, 3) . '/config/app.php';
        $this->debug = (bool) ($appConfig['debug'] ?? false);
        $rawCfg = $appConfig['produccion_ia'] ?? ($appConfig['compras_ia'] ?? ($appConfig['ventas_ia'] ?? []));
        $this->config = $config ?? (is_array($rawCfg) ? $rawCfg : []);
        $this->provider = $provider ?? $this->crearProveedorDesdeConfig($this->config);
    }

    public function estaHabilitado(): bool
    {
        return $this->provider->estaConfigurado();
    }

    public function getMaxImageMb(): int
    {
        return max(1, min(10, (int) ($this->config['max_image_mb'] ?? 4)));
    }

    /**
     * @return array{ok: bool, status: int, message: string, data: array<string, mixed>}
     */
    public function extraerSugerenciaOrden(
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
                'message' => 'El asistente de IA no está habilitado actualmente. Puedes registrar la orden de producción manualmente.',
                'data'    => [],
            ];
        }

        if (!$this->verificarRateLimit($usuarioId)) {
            return [
                'ok'      => false,
                'status'  => 429,
                'message' => 'Has alcanzado el límite de solicitudes de IA por minuto. Espera unos segundos o continúa manualmente.',
                'data'    => [],
            ];
        }

        $recetas = $this->repository->listarRecetasActivas($empresaId, 300);
        if ($recetas === []) {
            return [
                'ok'      => false,
                'status'  => 422,
                'message' => 'No hay recetas BOM activas para cruzar la orden de producción.',
                'data'    => [],
            ];
        }

        $items = $this->repository->listarItemsActivos($empresaId, 300);
        $almacenes = $this->almacenRepo->obtenerAlmacenesPermitidosUsuario($usuarioId, $empresaId);

        $prompt = $this->construirPrompt($recetas, $items, $almacenes);
        $respuesta = $this->provider->extraerOrdenProduccion($prompt, $texto, $archivoBase64, $archivoMime);

        if (!$respuesta['ok'] || !is_array($respuesta['data'])) {
            $errorTecnico = (string) ($respuesta['error_tecnico'] ?? 'Error desconocido');
            error_log('[ProduccionIAService] Fallo proveedor IA (' . $this->provider->nombre() . '): ' . $errorTecnico);

            $esCuota = str_contains($errorTecnico, 'HTTP 429');
            $mensaje = $esCuota
                ? 'Se agotó temporalmente la cuota de IA. Intenta en unos segundos o continúa manualmente.'
                : 'No se pudo interpretar la orden con IA en este momento. Puedes continuar de forma manual.';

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

        $sugerencia = $this->cruzarYValidarRespuesta($respuesta['data'], $recetas, $items, $almacenes);

        return [
            'ok'      => true,
            'status'  => 200,
            'message' => 'Sugerencia generada por IA. Revisa receta, horario, almacenes, lotes y cantidades antes de guardar.',
            'data'    => $sugerencia,
        ];
    }

    /**
     * Entrega 3B: Extrae un borrador de Receta BOM desde texto, voz o foto/PDF de ficha técnica.
     * Solo lectura: nunca guarda recetas ni afecta inventario.
     *
     * @return array{ok: bool, status: int, message: string, data: array<string, mixed>}
     */
    public function extraerSugerenciaReceta(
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
                'message' => 'El asistente de IA no está habilitado actualmente. Puedes registrar la receta manualmente.',
                'data'    => [],
            ];
        }

        if (!$this->verificarRateLimit($usuarioId)) {
            return [
                'ok'      => false,
                'status'  => 429,
                'message' => 'Has alcanzado el límite de solicitudes de IA por minuto. Espera unos segundos o continúa manualmente.',
                'data'    => [],
            ];
        }

        $items = $this->repository->listarItemsActivos($empresaId, 300);
        if ($items === []) {
            return [
                'ok'      => false,
                'status'  => 422,
                'message' => 'No hay ítems activos en el catálogo para cruzar la ficha técnica.',
                'data'    => [],
            ];
        }

        $listaItems = array_map(
            static fn (array $i): string => sprintf(
                '%d|%s|%s|%s|%s%s',
                (int) $i['id'],
                (string) $i['sku'],
                (string) $i['nombre'],
                (string) $i['tipo_item'],
                (string) $i['unidad_abrev'],
                !empty($i['es_envase_retornable']) ? '|RETORNABLE' : ''
            ),
            $items
        );

        $prompt = implode("\n", [
            'Eres un asistente de extracción para Recetas BOM (Bill of Materials) de una embotelladora de bebidas (Perú).',
            'Devuelve EXCLUSIVAMENTE un objeto JSON acorde al esquema.',
            'REGLAS ESTRICTAS:',
            '1. Usa ÚNICAMENTE item_id reales de la lista proporcionada. Jamás inventes IDs.',
            '2. Regla anti-ambigüedad: si hay 2 o más ítems similares y no está claro cuál es, deja item_id en null y lista candidatos en "advertencias".',
            '3. El producto terminado ("item_id") NO puede repetirse dentro de "lineas". No dupliques insumos.',
            '4. Si un ítem está marcado RETORNABLE, devuelve porcentaje_merma = 0.',
            '5. No calcules costos ni stocks. Extrae cantidades por lote y rendimiento tal cual aparecen en el texto o imagen.',
            '',
            'ÍTEMS ACTIVOS (id|sku|nombre|tipo|unidad|retornable):',
            implode("\n", $listaItems),
        ]);

        $respuesta = $this->provider->extraerRecetaBom($prompt, $texto, $archivoBase64, $archivoMime);
        if (!$respuesta['ok'] || !is_array($respuesta['data'])) {
            $errorTecnico = (string) ($respuesta['error_tecnico'] ?? 'Error desconocido');
            error_log('[ProduccionIAService::receta] Fallo proveedor IA: ' . $errorTecnico);
            $esCuota = str_contains($errorTecnico, 'HTTP 429');
            $mensaje = $esCuota
                ? 'Se agotó temporalmente la cuota de IA. Intenta en unos segundos o continúa manualmente.'
                : 'No se pudo interpretar la ficha técnica con IA en este momento. Puedes continuar manualmente.';
            $payloadError = [];
            if ($this->debug) {
                $mensaje .= ' [DEBUG: ' . $errorTecnico . ']';
                $payloadError['error_tecnico'] = $errorTecnico;
            }
            return ['ok' => false, 'status' => $esCuota ? 429 : 502, 'message' => $mensaje, 'data' => $payloadError];
        }

        $raw = $respuesta['data'];
        $itemsMap = [];
        foreach ($items as $i) {
            $itemsMap[(int) $i['id']] = $i;
        }

        $advertencias = [];
        foreach (($raw['advertencias'] ?? []) as $adv) {
            if (is_string($adv) && trim($adv) !== '') {
                $advertencias[] = trim($adv);
            }
        }

        $itemPtId = isset($raw['item_id']) && is_numeric($raw['item_id']) ? (int) $raw['item_id'] : null;
        if ($itemPtId !== null && !isset($itemsMap[$itemPtId])) {
            $advertencias[] = 'El producto terminado sugerido no existe en el catálogo activo; selecciónalo manualmente.';
            $itemPtId = null;
        }

        $itemIdsNecesarios = [];
        if ($itemPtId !== null) {
            $itemIdsNecesarios[] = $itemPtId;
        }

        $lineasValidas = [];
        $vistos = [];
        foreach (($raw['lineas'] ?? []) as $ln) {
            if (!is_array($ln)) {
                continue;
            }
            $itId = isset($ln['item_id']) && is_numeric($ln['item_id']) ? (int) $ln['item_id'] : null;
            if ($itId === null || !isset($itemsMap[$itId])) {
                $txt = trim((string) ($ln['texto_raw'] ?? ''));
                if ($txt !== '') {
                    $advertencias[] = sprintf('No se pudo asignar el insumo "%s". Agrégalo manualmente.', $txt);
                }
                continue;
            }
            if ($itemPtId !== null && $itId === $itemPtId) {
                $advertencias[] = sprintf('Se omitió "%s" de las líneas porque coincide con el producto terminado.', (string) $itemsMap[$itId]['nombre']);
                continue;
            }
            if (isset($vistos[$itId])) {
                continue;
            }
            $vistos[$itId] = true;
            $itemIdsNecesarios[] = $itId;

            $esRet = !empty($itemsMap[$itId]['es_envase_retornable']);
            $cant = isset($ln['cantidad_requerida']) && is_numeric($ln['cantidad_requerida']) && (float) $ln['cantidad_requerida'] > 0
                ? round((float) $ln['cantidad_requerida'], 4)
                : '';
            $merma = $esRet
                ? 0.0
                : (isset($ln['porcentaje_merma']) && is_numeric($ln['porcentaje_merma']) ? max(0.0, min(100.0, round((float) $ln['porcentaje_merma'], 2))) : 0.0);

            $lineasValidas[] = [
                'item_id'              => $itId,
                'item_nombre'          => (string) $itemsMap[$itId]['nombre'],
                'es_envase_retornable' => $esRet,
                'cantidad_requerida'   => $cant,
                'porcentaje_merma'     => $merma,
                'notas'                => mb_substr(trim((string) ($ln['notas'] ?? '')), 0, 255),
            ];
        }

        // Cargar unidades/conversiones en batch (cero N+1 en frontend)
        $itemRepo = new ItemRepository();
        $convBatch = !empty($itemIdsNecesarios) ? $itemRepo->listarConversionesBatch($itemIdsNecesarios, $empresaId) : [];
        $buildUnidades = static function (int $id) use ($itemRepo, $convBatch, $empresaId): array {
            $full = $itemRepo->buscarPorId($id, $empresaId);
            if ($full === null) {
                return [];
            }
            $list = [[
                'item_unidad_id'    => null,
                'unidad_id'         => (int) $full['unidad_base_id'],
                'nombre'            => (string) $full['unidad_nombre'],
                'abreviatura'       => (string) $full['unidad_abrev'],
                'etiqueta'          => '',
                'factor_conversion' => 1.0,
                'es_base'           => true,
            ]];
            foreach ($convBatch[$id] ?? [] as $c) {
                $list[] = [
                    'item_unidad_id'    => (int) $c['id'],
                    'unidad_id'         => (int) $c['unidad_id'],
                    'nombre'            => (string) $c['unidad_nombre'],
                    'abreviatura'       => (string) $c['unidad_abrev'],
                    'etiqueta'          => (string) ($c['etiqueta'] ?? ''),
                    'factor_conversion' => (float) $c['factor_conversion'],
                    'es_base'           => false,
                ];
            }
            return $list;
        };

        $itemPtUnidades = $itemPtId !== null ? $buildUnidades($itemPtId) : [];
        foreach ($lineasValidas as &$lv) {
            $lv['unidades'] = $buildUnidades((int) $lv['item_id']);
        }
        unset($lv);

        $rend = isset($raw['rendimiento_cantidad']) && is_numeric($raw['rendimiento_cantidad']) && (float) $raw['rendimiento_cantidad'] > 0
            ? round((float) $raw['rendimiento_cantidad'], 4)
            : null;

        return [
            'ok'      => true,
            'status'  => 200,
            'message' => 'Borrador de receta sugerido por IA. Revisa producto, rendimiento, unidades, cantidades y merma antes de guardar.',
            'data'    => [
                'codigo'               => TextNormalizer::upper((string) ($raw['codigo'] ?? '')),
                'nombre'               => TextNormalizer::upper((string) ($raw['nombre'] ?? '')),
                'item_id'              => $itemPtId,
                'item_nombre'          => $itemPtId !== null ? (string) $itemsMap[$itemPtId]['nombre'] : '',
                'item_unidades'        => $itemPtUnidades,
                'rendimiento_cantidad' => $rend,
                'descripcion'          => trim((string) ($raw['descripcion'] ?? '')),
                'lineas'               => $lineasValidas,
                'advertencias'         => array_values(array_unique($advertencias)),
            ],
        ];
    }

    /**
     * Entrega 3C: Calcula en PHP todas las desviaciones de consumo, costos vs. compras recientes,
     * duración de turno y envases retornables, y opcionalmente solicita una síntesis narrativa al LLM.
     *
     * @return array{ok: bool, status: int, message: string, data: array<string, mixed>}
     */
    public function generarResumenOrden(int $empresaId, int $usuarioId, int $ordenId): array
    {
        $opService = new OrdenProduccionService();
        $det = $opService->obtenerDetalle($ordenId, $empresaId, $usuarioId);
        if (!$det['ok']) {
            return ['ok' => false, 'status' => 404, 'message' => $det['message'], 'data' => []];
        }

        $orden = $det['data']['orden'];
        $consumos = $det['data']['consumos'];

        $itemIds = [];
        foreach ($consumos as $c) {
            if (empty($c['es_envase_retornable'])) {
                $itemIds[] = (int) $c['item_id'];
            }
        }
        $ultimasCompras = $this->repository->obtenerUltimosCostosCompraBatch($empresaId, $itemIds);

        // Duración de turno en minutos (solo cálculo PHP)
        $duracionMin = null;
        $duracionTxt = 'No registrada';
        $hIni = trim((string) ($orden['hora_inicio'] ?? ''));
        $hFin = trim((string) ($orden['hora_fin'] ?? ''));
        if (preg_match('/^(\d{2}):(\d{2})$/', $hIni, $mi) && preg_match('/^(\d{2}):(\d{2})$/', $hFin, $mf)) {
            $minIni = ((int) $mi[1]) * 60 + ((int) $mi[2]);
            $minFin = ((int) $mf[1]) * 60 + ((int) $mf[2]);
            if ($minFin > $minIni) {
                $duracionMin = $minFin - $minIni;
                $hrs = intdiv($duracionMin, 60);
                $mins = $duracionMin % 60;
                $duracionTxt = sprintf('%dh %02dm', $hrs, $mins);
            }
        }

        $costoTeoricoTotal = 0.0;
        $costoRealTotal = 0.0;
        $lineasAnalisis = [];
        $envasesAnalisis = [];

        foreach ($consumos as $c) {
            if (!empty($c['es_envase_retornable'])) {
                $envasesAnalisis[] = [
                    'item'      => (string) $c['item_nombre'],
                    'teorico'   => round((float) $c['cantidad_teorica_base'], 4),
                    'real'      => round((float) $c['cantidad_real_base'], 4),
                    'unidad'    => (string) $c['unidad_base_abrev'],
                    'almacen'   => (string) $c['almacen_nombre'],
                ];
                continue;
            }

            $itId = (int) $c['item_id'];
            $cantTeo = (float) $c['cantidad_teorica_base'];
            $cantReal = (float) $c['cantidad_real_base'];
            $diffCant = round($cantReal - $cantTeo, 4);
            $diffCantPct = $cantTeo > 0 ? round(($diffCant / $cantTeo) * 100, 2) : 0.0;

            $cuReal = (float) $c['costo_unitario_base'];
            $ctReal = (float) $c['costo_total'];
            $ultCompra = $ultimasCompras[$itId] ?? null;
            $cuRefCompra = $ultCompra !== null ? (float) $ultCompra['costo_unitario_base'] : ($cuReal > 0 ? $cuReal : 0.0);
            $ctTeo = round($cantTeo * ($cuReal > 0 ? $cuReal : $cuRefCompra), 2);
            $diffCostoCompraPct = ($ultCompra !== null && $cuRefCompra > 0 && $cuReal > 0)
                ? round((($cuReal - $cuRefCompra) / $cuRefCompra) * 100, 2)
                : null;

            $costoTeoricoTotal += $ctTeo;
            $costoRealTotal += $ctReal;

            $lineasAnalisis[] = [
                'item'                   => (string) $c['item_nombre'],
                'unidad'                 => (string) $c['unidad_base_abrev'],
                'cantidad_teorica'       => $cantTeo,
                'cantidad_real'          => $cantReal,
                'variacion_cantidad'     => $diffCant,
                'variacion_cantidad_pct' => $diffCantPct,
                'costo_unitario_real'    => round($cuReal, 4),
                'costo_total_real'       => round($ctReal, 2),
                'ultimo_costo_compra'    => $ultCompra !== null ? round($cuRefCompra, 4) : null,
                'fecha_ultima_compra'    => $ultCompra['fecha_emision'] ?? null,
                'var_vs_compra_pct'      => $diffCostoCompraPct,
            ];
        }

        $diffCostoTotal = round($costoRealTotal - $costoTeoricoTotal, 2);
        $diffCostoTotalPct = $costoTeoricoTotal > 0 ? round(($diffCostoTotal / $costoTeoricoTotal) * 100, 2) : 0.0;

        $metricas = [
            'codigo_orden'          => (string) $orden['codigo_orden'],
            'estado'                => (string) $orden['estado'],
            'producto'              => (string) $orden['item_nombre'],
            'fecha_produccion'      => (string) $orden['fecha_produccion'],
            'duracion_turno'        => $duracionTxt,
            'duracion_minutos'      => $duracionMin,
            'cantidad_planificada'  => round((float) $orden['cantidad_planificada_base'], 4),
            'cantidad_producida'    => round((float) ($orden['cantidad_producida_base'] ?? 0), 4),
            'unidad_pt'             => (string) $orden['unidad_base_abrev'],
            'costo_teorico_total'   => round($costoTeoricoTotal, 2),
            'costo_real_total'      => round($costoRealTotal, 2),
            'variacion_costo_total' => $diffCostoTotal,
            'variacion_costo_pct'   => $diffCostoTotalPct,
            'costo_unitario_pt'     => round((float) $orden['costo_unitario_pt'], 4),
            'insumos'               => $lineasAnalisis,
            'envases_retornables'   => $envasesAnalisis,
        ];

        // Fallback limpio determinístico (si IA está deshabilitada o falla la cuota)
        $resumenLocal = sprintf(
            'Orden %s (%s) · Turno: %s · Costo teórico: S/ %s vs. real: S/ %s (variación: S/ %s, %s%%). Costo unitario PT: S/ %s/%s. Envases retornables excluidos del costo PT: %d línea(s).',
            $metricas['codigo_orden'],
            $metricas['estado'],
            $duracionTxt,
            number_format($metricas['costo_teorico_total'], 2),
            number_format($metricas['costo_real_total'], 2),
            number_format($metricas['variacion_costo_total'], 2),
            number_format($metricas['variacion_costo_pct'], 2),
            number_format($metricas['costo_unitario_pt'], 4),
            $metricas['unidad_pt'],
            count($envasesAnalisis)
        );

        $narrativa = $resumenLocal;
        $modo = 'CALCULO_LOCAL';
        $notaIa = null;

        if ($this->provider->estaConfigurado() && $this->verificarRateLimit($usuarioId)) {
            $prompt = implode("\n", [
                'Eres un analista industrial de una embotelladora de bebidas en Perú.',
                'Redacta un resumen ejecutivo breve (máximo 5 viñetas claras en español) comentando las métricas exactas recibidas en JSON.',
                'REGLAS ESTRICTAS:',
                '1. NO recalcules ni inventes cifras. Usa exactamente los valores del JSON.',
                '2. Destaca desviaciones relevantes de consumo (teórico vs real), variaciones de costo vs última compra y duración del turno.',
                '3. Menciona que los envases retornables NO suman al costo unitario PT cuando existan.',
                '4. Termina con 1 recomendación operativa concreta y realista.',
            ]);
            $resIa = $this->provider->redactarResumenAnalisis($prompt, (string) json_encode($metricas, JSON_UNESCAPED_UNICODE));
            if ($resIa['ok'] && is_string($resIa['texto']) && trim($resIa['texto']) !== '') {
                $narrativa = trim($resIa['texto']);
                $modo = 'IA_GEMINI';
            } else {
                $notaIa = 'Se mostró el resumen calculado localmente porque la IA no respondió en este momento.';
            }
        } elseif (!$this->provider->estaConfigurado()) {
            $notaIa = 'IA deshabilitada: se muestra el análisis determinístico calculado en servidor.';
        } else {
            $notaIa = 'Límite de solicitudes de IA alcanzado: se muestra el análisis calculado localmente.';
        }

        return [
            'ok'      => true,
            'status'  => 200,
            'message' => 'Análisis de desviaciones y costos generado.',
            'data'    => [
                'modo'      => $modo,
                'nota_ia'   => $notaIa,
                'narrativa' => $narrativa,
                'metricas'  => $metricas,
            ],
        ];
    }

    /**
     * @param array<string, mixed> $config
     */
    private function crearProveedorDesdeConfig(array $config): ProduccionIAProviderInterface
    {
        $enabled = (bool) ($config['enabled'] ?? false);
        $provider = strtolower(trim((string) ($config['provider'] ?? 'none')));

        if (!$enabled || $provider === '' || $provider === 'none') {
            return new NullProduccionIAProvider();
        }

        return match ($provider) {
            'gemini' => new GeminiProduccionIAProvider(
                (string) ($config['api_key'] ?? ''),
                (string) ($config['model'] ?? 'gemini-3.5-flash-lite'),
                (string) ($config['base_url'] ?? 'https://generativelanguage.googleapis.com/v1beta'),
                (int) ($config['timeout'] ?? 20),
                (int) ($config['connect_timeout'] ?? 5),
                (bool) ($config['ssl_verify'] ?? true)
            ),
            default => new NullProduccionIAProvider(),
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
        $key = 'produccion_ia_rate_' . $usuarioId;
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
     * @param array<int, array<string, mixed>> $recetas
     * @param array<int, array<string, mixed>> $items
     * @param array<int, array<string, mixed>> $almacenes
     */
    private function construirPrompt(array $recetas, array $items, array $almacenes): string
    {
        $hoy = date('Y-m-d');
        $listaRecetas = array_map(
            static fn (array $r): string => sprintf(
                '%d|%s|v%d|%s|%s%s',
                (int) $r['id'],
                (string) $r['codigo'],
                (int) $r['version'],
                (string) $r['item_nombre'],
                (string) $r['nombre'],
                !empty($r['es_vigente']) ? '|VIGENTE' : ''
            ),
            $recetas
        );
        $listaItems = array_map(
            static fn (array $i): string => sprintf(
                '%d|%s|%s|%s',
                (int) $i['id'],
                (string) $i['sku'],
                (string) $i['nombre'],
                (string) $i['unidad_abrev']
            ),
            $items
        );
        $listaAlmacenes = array_map(
            static fn (array $a): string => sprintf(
                '%d|%s|%s',
                (int) $a['id'],
                (string) ($a['codigo'] ?? ''),
                (string) ($a['nombre'] ?? '')
            ),
            $almacenes
        );

        return implode("\n", [
            'Eres un asistente de extracción de datos para Órdenes de Producción en una embotelladora de bebidas (Perú).',
            'Fecha actual de referencia: ' . $hoy . '.',
            'Devuelve EXCLUSIVAMENTE un objeto JSON acorde al esquema.',
            'REGLAS ESTRICTAS:',
            '1. Usa ÚNICAMENTE IDs reales de las listas proporcionadas. Jamás inventes IDs.',
            '2. Regla anti-ambigüedad: si hay 2 o más recetas, ítems o almacenes similares y no está claro cuál es, deja ese ID en null y explica las opciones candidatas en "advertencias".',
            '3. Convierte horas a formato 24h HH:MM (ej. "8 am" -> "08:00", "12:45 pm" -> "12:45", "6 pm" -> "18:00").',
            '4. Convierte fechas relativas ("hoy", "ayer", "mañana") a YYYY-MM-DD usando la fecha de referencia.',
            '5. No calcules mermas automáticas ni costos ni stocks. Extrae solo los consumos reales explícitamente mencionados en "lineas".',
            '6. En "lote_codigo_pt" y "lote_codigo" devuelve el código tal cual en MAYÚSCULAS.',
            '',
            'RECETAS ACTIVAS (id|codigo|version|producto|nombre|vigente):',
            implode("\n", $listaRecetas),
            '',
            'ALMACENES AUTORIZADOS (id|codigo|nombre):',
            implode("\n", $listaAlmacenes),
            '',
            'ÍTEMS ACTIVOS (id|sku|nombre|unidad):',
            implode("\n", $listaItems),
        ]);
    }

    /**
     * @param array<string, mixed> $raw
     * @param array<int, array<string, mixed>> $recetas
     * @param array<int, array<string, mixed>> $items
     * @param array<int, array<string, mixed>> $almacenes
     * @return array<string, mixed>
     */
    private function cruzarYValidarRespuesta(array $raw, array $recetas, array $items, array $almacenes): array
    {
        $recetasMap = [];
        foreach ($recetas as $r) {
            $recetasMap[(int) $r['id']] = $r;
        }
        $itemsMap = [];
        foreach ($items as $i) {
            $itemsMap[(int) $i['id']] = $i;
        }
        $almMap = [];
        foreach ($almacenes as $a) {
            $almMap[(int) $a['id']] = $a;
        }

        $advertencias = [];
        foreach (($raw['advertencias'] ?? []) as $adv) {
            if (is_string($adv) && trim($adv) !== '') {
                $advertencias[] = trim($adv);
            }
        }

        $recetaId = isset($raw['receta_id']) && is_numeric($raw['receta_id']) ? (int) $raw['receta_id'] : null;
        $recetaLabel = '';
        if ($recetaId !== null && !isset($recetasMap[$recetaId])) {
            $advertencias[] = 'La receta sugerida no coincide con una receta activa; selecciónala manualmente.';
            $recetaId = null;
        } elseif ($recetaId !== null) {
            $r = $recetasMap[$recetaId];
            $recetaLabel = sprintf('%s — %s (v%d)', (string) $r['codigo'], (string) $r['item_nombre'], (int) $r['version']);
        }

        $almOrigId = isset($raw['almacen_origen_id']) && is_numeric($raw['almacen_origen_id']) ? (int) $raw['almacen_origen_id'] : null;
        if ($almOrigId !== null && !isset($almMap[$almOrigId])) {
            $almOrigId = null;
        }

        $almDestId = isset($raw['almacen_destino_id']) && is_numeric($raw['almacen_destino_id']) ? (int) $raw['almacen_destino_id'] : null;
        if ($almDestId !== null && !isset($almMap[$almDestId])) {
            $almDestId = null;
        }

        $fechaProd = isset($raw['fecha_produccion']) && is_string($raw['fecha_produccion']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($raw['fecha_produccion']))
            ? trim($raw['fecha_produccion'])
            : null;

        $horaIni = isset($raw['hora_inicio']) && is_string($raw['hora_inicio']) && preg_match('/^\d{2}:\d{2}/', trim($raw['hora_inicio']))
            ? substr(trim($raw['hora_inicio']), 0, 5)
            : null;
        $horaFin = isset($raw['hora_fin']) && is_string($raw['hora_fin']) && preg_match('/^\d{2}:\d{2}/', trim($raw['hora_fin']))
            ? substr(trim($raw['hora_fin']), 0, 5)
            : null;

        $fechaVencPt = isset($raw['fecha_vencimiento_pt']) && is_string($raw['fecha_vencimiento_pt']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($raw['fecha_vencimiento_pt']))
            ? trim($raw['fecha_vencimiento_pt'])
            : null;

        $cantLotes = isset($raw['cantidad_lotes']) && is_numeric($raw['cantidad_lotes']) && (float) $raw['cantidad_lotes'] > 0
            ? round((float) $raw['cantidad_lotes'], 4)
            : null;

        $lineas = [];
        foreach (($raw['lineas'] ?? []) as $ln) {
            if (!is_array($ln)) {
                continue;
            }
            $itId = isset($ln['item_id']) && is_numeric($ln['item_id']) ? (int) $ln['item_id'] : null;
            if ($itId === null || !isset($itemsMap[$itId])) {
                $txt = trim((string) ($ln['texto_raw'] ?? ''));
                if ($txt !== '') {
                    $advertencias[] = sprintf('No se pudo asignar automáticamente el insumo "%s". Revísalo manualmente.', $txt);
                }
                continue;
            }
            $almId = isset($ln['almacen_id']) && is_numeric($ln['almacen_id']) && isset($almMap[(int) $ln['almacen_id']])
                ? (int) $ln['almacen_id']
                : null;
            $cant = isset($ln['cantidad']) && is_numeric($ln['cantidad']) && (float) $ln['cantidad'] > 0
                ? round((float) $ln['cantidad'], 4)
                : null;

            $lineas[] = [
                'item_id'     => $itId,
                'item_nombre' => (string) $itemsMap[$itId]['nombre'],
                'cantidad'    => $cant,
                'almacen_id'  => $almId,
                'lote_codigo' => TextNormalizer::upperNullable($ln['lote_codigo'] ?? null),
            ];
        }

        return [
            'receta_id'            => $recetaId,
            'receta_label'         => $recetaLabel,
            'cantidad_lotes'       => $cantLotes,
            'fecha_produccion'     => $fechaProd,
            'hora_inicio'          => $horaIni,
            'hora_fin'             => $horaFin,
            'almacen_origen_id'    => $almOrigId,
            'almacen_destino_id'   => $almDestId,
            'lote_codigo_pt'       => TextNormalizer::upperNullable($raw['lote_codigo_pt'] ?? null),
            'fecha_vencimiento_pt' => $fechaVencPt,
            'observaciones'        => trim((string) ($raw['observaciones'] ?? '')),
            'lineas'               => $lineas,
            'advertencias'         => array_values(array_unique($advertencias)),
        ];
    }
}
