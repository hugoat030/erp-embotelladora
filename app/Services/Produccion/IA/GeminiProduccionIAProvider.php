<?php

declare(strict_types=1);

namespace App\Services\Produccion\IA;

/**
 * Adaptador REST nativo (cURL) para Google Gemini API enfocado en Órdenes de Producción.
 * Soporta texto + imagen/PDF multimodal y Structured Outputs (JSON Schema).
 */
class GeminiProduccionIAProvider implements ProduccionIAProviderInterface
{
    public function __construct(
        private readonly string $apiKey,
        private readonly string $model = 'gemini-3.5-flash-lite',
        private readonly string $baseUrl = 'https://generativelanguage.googleapis.com/v1beta',
        private readonly int $timeout = 20,
        private readonly int $connectTimeout = 5,
        private readonly bool $sslVerify = true
    ) {
    }

    public function nombre(): string
    {
        return 'gemini';
    }

    public function estaConfigurado(): bool
    {
        return trim($this->apiKey) !== '' && trim($this->model) !== '';
    }

    public function extraerOrdenProduccion(
        string $promptInstrucciones,
        string $textoUsuario,
        ?string $archivoBase64 = null,
        ?string $archivoMime = null
    ): array {
        if (!$this->estaConfigurado()) {
            return [
                'ok'            => false,
                'data'          => null,
                'error_tecnico' => 'Falta configurar IA_API_KEY o IA_MODEL en .env.',
            ];
        }

        if (!function_exists('curl_init')) {
            return [
                'ok'            => false,
                'data'          => null,
                'error_tecnico' => 'La extensión PHP cURL no está habilitada.',
            ];
        }

        $parts = [];
        if (trim($textoUsuario) !== '') {
            $parts[] = ['text' => "PARTE / INSTRUCCIÓN DE PRODUCCIÓN:\n" . $textoUsuario];
        }
        if ($archivoBase64 !== null && $archivoBase64 !== '' && $archivoMime !== null && $archivoMime !== '') {
            $parts[] = [
                'inline_data' => [
                    'mime_type' => $archivoMime,
                    'data'      => $archivoBase64,
                ],
            ];
        }

        if ($parts === []) {
            return [
                'ok'            => false,
                'data'          => null,
                'error_tecnico' => 'No se recibió texto ni archivo para analizar.',
            ];
        }

        $schema = [
            'type'       => 'OBJECT',
            'properties' => [
                'receta_id'            => ['type' => 'INTEGER', 'nullable' => true],
                'cantidad_lotes'       => ['type' => 'NUMBER', 'nullable' => true],
                'fecha_produccion'     => ['type' => 'STRING', 'nullable' => true],
                'hora_inicio'          => ['type' => 'STRING', 'nullable' => true],
                'hora_fin'             => ['type' => 'STRING', 'nullable' => true],
                'almacen_origen_id'    => ['type' => 'INTEGER', 'nullable' => true],
                'almacen_destino_id'   => ['type' => 'INTEGER', 'nullable' => true],
                'lote_codigo_pt'       => ['type' => 'STRING', 'nullable' => true],
                'fecha_vencimiento_pt' => ['type' => 'STRING', 'nullable' => true],
                'observaciones'        => ['type' => 'STRING', 'nullable' => true],
                'lineas'               => [
                    'type'  => 'ARRAY',
                    'items' => [
                        'type'       => 'OBJECT',
                        'properties' => [
                            'item_id'     => ['type' => 'INTEGER', 'nullable' => true],
                            'cantidad'    => ['type' => 'NUMBER', 'nullable' => true],
                            'almacen_id'  => ['type' => 'INTEGER', 'nullable' => true],
                            'lote_codigo' => ['type' => 'STRING', 'nullable' => true],
                            'texto_raw'   => ['type' => 'STRING', 'nullable' => true],
                        ],
                    ],
                ],
                'advertencias' => [
                    'type'  => 'ARRAY',
                    'items' => ['type' => 'STRING'],
                ],
            ],
        ];

        $payload = [
            'systemInstruction' => [
                'parts' => [['text' => $promptInstrucciones]],
            ],
            'contents' => [
                [
                    'role'  => 'user',
                    'parts' => $parts,
                ],
            ],
            'generationConfig' => [
                'temperature'      => 0.1,
                'responseMimeType' => 'application/json',
                'responseSchema'   => $schema,
            ],
        ];

        $url = sprintf(
            '%s/models/%s:generateContent?key=%s',
            rtrim($this->baseUrl, '/'),
            rawurlencode($this->model),
            rawurlencode($this->apiKey)
        );

        $ch = curl_init($url);
        if ($ch === false) {
            return ['ok' => false, 'data' => null, 'error_tecnico' => 'No se pudo inicializar cURL.'];
        }

        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json; charset=utf-8'],
            CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            CURLOPT_TIMEOUT        => $this->timeout,
            CURLOPT_CONNECTTIMEOUT => $this->connectTimeout,
            CURLOPT_SSL_VERIFYPEER => $this->sslVerify,
            CURLOPT_SSL_VERIFYHOST => $this->sslVerify ? 2 : 0,
        ]);

        $raw = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        curl_close($ch);

        if (!is_string($raw) || $raw === '') {
            return [
                'ok'            => false,
                'data'          => null,
                'error_tecnico' => 'Sin respuesta de Gemini: ' . ($curlErr !== '' ? $curlErr : 'HTTP ' . $httpCode),
            ];
        }

        if ($httpCode < 200 || $httpCode >= 300) {
            return [
                'ok'            => false,
                'data'          => null,
                'error_tecnico' => 'HTTP ' . $httpCode . ': ' . mb_substr($raw, 0, 260),
            ];
        }

        $decoded = json_decode($raw, true);
        $jsonText = $decoded['candidates'][0]['content']['parts'][0]['text'] ?? null;
        if (!is_string($jsonText) || trim($jsonText) === '') {
            return [
                'ok'            => false,
                'data'          => null,
                'error_tecnico' => 'Gemini no devolvió contenido JSON válido.',
            ];
        }

        $parsed = json_decode($jsonText, true);
        if (!is_array($parsed)) {
            return [
                'ok'            => false,
                'data'          => null,
                'error_tecnico' => 'JSON devuelto por Gemini malformado.',
            ];
        }

        return [
            'ok'            => true,
            'data'          => $parsed,
            'error_tecnico' => null,
        ];
    }

    public function extraerRecetaBom(
        string $promptInstrucciones,
        string $textoUsuario,
        ?string $archivoBase64 = null,
        ?string $archivoMime = null
    ): array {
        if (!$this->estaConfigurado()) {
            return ['ok' => false, 'data' => null, 'error_tecnico' => 'Falta configurar IA_API_KEY o IA_MODEL en .env.'];
        }
        if (!function_exists('curl_init')) {
            return ['ok' => false, 'data' => null, 'error_tecnico' => 'La extensión PHP cURL no está habilitada.'];
        }

        $parts = [];
        if (trim($textoUsuario) !== '') {
            $parts[] = ['text' => "FICHA TÉCNICA / FÓRMULA DE RECETA:\n" . $textoUsuario];
        }
        if ($archivoBase64 !== null && $archivoBase64 !== '' && $archivoMime !== null && $archivoMime !== '') {
            $parts[] = [
                'inline_data' => [
                    'mime_type' => $archivoMime,
                    'data'      => $archivoBase64,
                ],
            ];
        }
        if ($parts === []) {
            return ['ok' => false, 'data' => null, 'error_tecnico' => 'No se recibió texto ni archivo para analizar.'];
        }

        $schema = [
            'type'       => 'OBJECT',
            'properties' => [
                'codigo'               => ['type' => 'STRING', 'nullable' => true],
                'nombre'               => ['type' => 'STRING', 'nullable' => true],
                'item_id'              => ['type' => 'INTEGER', 'nullable' => true],
                'rendimiento_cantidad' => ['type' => 'NUMBER', 'nullable' => true],
                'descripcion'          => ['type' => 'STRING', 'nullable' => true],
                'lineas'               => [
                    'type'  => 'ARRAY',
                    'items' => [
                        'type'       => 'OBJECT',
                        'properties' => [
                            'item_id'            => ['type' => 'INTEGER', 'nullable' => true],
                            'cantidad_requerida' => ['type' => 'NUMBER', 'nullable' => true],
                            'porcentaje_merma'   => ['type' => 'NUMBER', 'nullable' => true],
                            'notas'              => ['type' => 'STRING', 'nullable' => true],
                            'texto_raw'          => ['type' => 'STRING', 'nullable' => true],
                        ],
                    ],
                ],
                'advertencias' => [
                    'type'  => 'ARRAY',
                    'items' => ['type' => 'STRING'],
                ],
            ],
        ];

        $payload = [
            'systemInstruction' => ['parts' => [['text' => $promptInstrucciones]]],
            'contents'          => [['role' => 'user', 'parts' => $parts]],
            'generationConfig'  => [
                'temperature'      => 0.1,
                'responseMimeType' => 'application/json',
                'responseSchema'   => $schema,
            ],
        ];

        $url = sprintf(
            '%s/models/%s:generateContent?key=%s',
            rtrim($this->baseUrl, '/'),
            rawurlencode($this->model),
            rawurlencode($this->apiKey)
        );

        $ch = curl_init($url);
        if ($ch === false) {
            return ['ok' => false, 'data' => null, 'error_tecnico' => 'No se pudo inicializar cURL.'];
        }
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json; charset=utf-8'],
            CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            CURLOPT_TIMEOUT        => $this->timeout,
            CURLOPT_CONNECTTIMEOUT => $this->connectTimeout,
            CURLOPT_SSL_VERIFYPEER => $this->sslVerify,
            CURLOPT_SSL_VERIFYHOST => $this->sslVerify ? 2 : 0,
        ]);

        $raw = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        curl_close($ch);

        if (!is_string($raw) || $raw === '') {
            return ['ok' => false, 'data' => null, 'error_tecnico' => 'Sin respuesta de Gemini: ' . ($curlErr !== '' ? $curlErr : 'HTTP ' . $httpCode)];
        }
        if ($httpCode < 200 || $httpCode >= 300) {
            return ['ok' => false, 'data' => null, 'error_tecnico' => 'HTTP ' . $httpCode . ': ' . mb_substr($raw, 0, 260)];
        }

        $decoded = json_decode($raw, true);
        $jsonText = $decoded['candidates'][0]['content']['parts'][0]['text'] ?? null;
        if (!is_string($jsonText) || trim($jsonText) === '') {
            return ['ok' => false, 'data' => null, 'error_tecnico' => 'Gemini no devolvió contenido JSON válido.'];
        }
        $parsed = json_decode($jsonText, true);
        if (!is_array($parsed)) {
            return ['ok' => false, 'data' => null, 'error_tecnico' => 'JSON devuelto por Gemini malformado.'];
        }

        return ['ok' => true, 'data' => $parsed, 'error_tecnico' => null];
    }

    public function redactarResumenAnalisis(
        string $promptInstrucciones,
        string $datosJsonCalculados
    ): array {
        if (!$this->estaConfigurado()) {
            return ['ok' => false, 'texto' => null, 'error_tecnico' => 'Falta configurar IA_API_KEY o IA_MODEL en .env.'];
        }
        if (!function_exists('curl_init')) {
            return ['ok' => false, 'texto' => null, 'error_tecnico' => 'La extensión PHP cURL no está habilitada.'];
        }

        $payload = [
            'systemInstruction' => ['parts' => [['text' => $promptInstrucciones]]],
            'contents'          => [[
                'role'  => 'user',
                'parts' => [['text' => "MÉTRICAS EXACTAS CALCULADAS POR EL ERP (JSON):\n" . $datosJsonCalculados]],
            ]],
            'generationConfig' => [
                'temperature' => 0.2,
            ],
        ];

        $url = sprintf(
            '%s/models/%s:generateContent?key=%s',
            rtrim($this->baseUrl, '/'),
            rawurlencode($this->model),
            rawurlencode($this->apiKey)
        );

        $ch = curl_init($url);
        if ($ch === false) {
            return ['ok' => false, 'texto' => null, 'error_tecnico' => 'No se pudo inicializar cURL.'];
        }
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json; charset=utf-8'],
            CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            CURLOPT_TIMEOUT        => $this->timeout,
            CURLOPT_CONNECTTIMEOUT => $this->connectTimeout,
            CURLOPT_SSL_VERIFYPEER => $this->sslVerify,
            CURLOPT_SSL_VERIFYHOST => $this->sslVerify ? 2 : 0,
        ]);

        $raw = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        curl_close($ch);

        if (!is_string($raw) || $raw === '') {
            return ['ok' => false, 'texto' => null, 'error_tecnico' => 'Sin respuesta de Gemini: ' . ($curlErr !== '' ? $curlErr : 'HTTP ' . $httpCode)];
        }
        if ($httpCode < 200 || $httpCode >= 300) {
            return ['ok' => false, 'texto' => null, 'error_tecnico' => 'HTTP ' . $httpCode . ': ' . mb_substr($raw, 0, 260)];
        }

        $decoded = json_decode($raw, true);
        $texto = $decoded['candidates'][0]['content']['parts'][0]['text'] ?? null;
        if (!is_string($texto) || trim($texto) === '') {
            return ['ok' => false, 'texto' => null, 'error_tecnico' => 'Gemini no devolvió texto de resumen.'];
        }

        return ['ok' => true, 'texto' => trim($texto), 'error_tecnico' => null];
    }
}
