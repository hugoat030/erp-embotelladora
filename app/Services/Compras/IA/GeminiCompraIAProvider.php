<?php

declare(strict_types=1);

namespace App\Services\Compras\IA;

/**
 * Adaptador REST nativo (cURL) para Google Gemini API enfocado en Compras.
 * Soporta texto + imagen/PDF multimodal y Structured Outputs (JSON Schema).
 */
class GeminiCompraIAProvider implements CompraIAProviderInterface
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

    public function extraerCompra(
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
            $parts[] = ['text' => "TEXTO DE LA ORDEN / COMPROBANTE DEL PROVEEDOR:\n" . $textoUsuario];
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

        $payload = [
            'systemInstruction' => [
                'parts' => [
                    ['text' => $promptInstrucciones],
                ],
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
                'responseSchema'   => [
                    'type'       => 'OBJECT',
                    'properties' => [
                        'tercero_id' => [
                            'type'     => 'INTEGER',
                            'nullable' => true,
                        ],
                        'moneda' => [
                            'type'     => 'STRING',
                            'nullable' => true,
                        ],
                        'fecha_emision' => [
                            'type'     => 'STRING',
                            'nullable' => true,
                        ],
                        'nro_guia_referencia' => [
                            'type'     => 'STRING',
                            'nullable' => true,
                        ],
                        'observaciones' => [
                            'type'     => 'STRING',
                            'nullable' => true,
                        ],
                        'lineas' => [
                            'type'  => 'ARRAY',
                            'items' => [
                                'type'       => 'OBJECT',
                                'properties' => [
                                    'item_id'           => ['type' => 'INTEGER'],
                                    'cantidad'          => ['type' => 'NUMBER'],
                                    'precio_unitario'   => ['type' => 'NUMBER', 'nullable' => true],
                                    'lote_codigo'       => ['type' => 'STRING', 'nullable' => true],
                                    'fecha_vencimiento' => ['type' => 'STRING', 'nullable' => true],
                                ],
                                'required' => ['item_id', 'cantidad'],
                            ],
                        ],
                        'notas_ia' => [
                            'type'     => 'STRING',
                            'nullable' => true,
                        ],
                        'no_encontrados' => [
                            'type'  => 'ARRAY',
                            'items' => ['type' => 'STRING'],
                        ],
                    ],
                    'required' => ['lineas'],
                ],
            ],
        ];

        $bodyJson = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($bodyJson)) {
            return [
                'ok'            => false,
                'data'          => null,
                'error_tecnico' => 'No se pudo serializar la solicitud hacia Gemini.',
            ];
        }

        $endpoint = sprintf(
            '%s/models/%s:generateContent',
            rtrim($this->baseUrl, '/'),
            rawurlencode($this->model)
        );

        $ch = curl_init($endpoint);
        if ($ch === false) {
            return [
                'ok'            => false,
                'data'          => null,
                'error_tecnico' => 'No se pudo inicializar el cliente HTTP cURL.',
            ];
        }

        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_IPRESOLVE      => CURL_IPRESOLVE_V4,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'x-goog-api-key: ' . $this->apiKey,
            ],
            CURLOPT_POSTFIELDS     => $bodyJson,
            CURLOPT_TIMEOUT        => max(5, min(45, $this->timeout)),
            CURLOPT_CONNECTTIMEOUT => max(2, min(15, $this->connectTimeout)),
            CURLOPT_SSL_VERIFYPEER => $this->sslVerify,
            CURLOPT_SSL_VERIFYHOST => $this->sslVerify ? 2 : 0,
        ]);

        $responseBody = curl_exec($ch);
        $curlErrno = curl_errno($ch);
        $curlError = curl_error($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($curlErrno !== 0 || !is_string($responseBody)) {
            return [
                'ok'            => false,
                'data'          => null,
                'error_tecnico' => sprintf('Error de red cURL (%d): %s', $curlErrno, $curlError),
            ];
        }

        $decoded = json_decode($responseBody, true);
        if ($httpCode < 200 || $httpCode >= 300) {
            $apiMsg = is_array($decoded) ? (string) ($decoded['error']['message'] ?? '') : '';
            return [
                'ok'            => false,
                'data'          => null,
                'error_tecnico' => sprintf('Gemini respondió HTTP %d%s', $httpCode, $apiMsg !== '' ? ': ' . $apiMsg : '.'),
            ];
        }

        $textJson = $decoded['candidates'][0]['content']['parts'][0]['text'] ?? null;
        if (!is_string($textJson) || trim($textJson) === '') {
            return [
                'ok'            => false,
                'data'          => null,
                'error_tecnico' => 'La respuesta de Gemini no contiene texto JSON utilizable.',
            ];
        }

        $extracted = json_decode($textJson, true);
        if (!is_array($extracted)) {
            return [
                'ok'            => false,
                'data'          => null,
                'error_tecnico' => 'El JSON devuelto por Gemini no pudo decodificarse.',
            ];
        }

        return [
            'ok'            => true,
            'data'          => $extracted,
            'error_tecnico' => null,
        ];
    }
}
