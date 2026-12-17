<?php

declare(strict_types=1);

namespace App\Services\Terceros\Lookup;

/**
 * Cliente HTTP liviano sobre cURL nativo de PHP para consultas externas controladas.
 * Aplica timeouts cortos, desactiva redirecciones abiertas (anti-SSRF) y nunca expone cabeceras secretas.
 */
class HttpClient
{
    private int $timeout;
    private int $connectTimeout;
    private bool $sslVerify;

    public function __construct(int $timeout = 5, int $connectTimeout = 3, bool $sslVerify = true)
    {
        $this->timeout = max(2, min(15, $timeout));
        $this->connectTimeout = max(1, min(10, $connectTimeout));
        $this->sslVerify = $sslVerify;
    }

    /**
     * Ejecuta una petición GET devolviendo cuerpo decodificado JSON y código HTTP.
     *
     * @param array<int, string> $headers
     * @return array{
     *     ok: bool,
     *     status_code: int,
     *     json: ?array<string, mixed>,
     *     error: ?string
     * }
     */
    public function getJson(string $url, array $headers = []): array
    {
        if (!function_exists('curl_init')) {
            return [
                'ok'          => false,
                'status_code' => 0,
                'json'        => null,
                'error'       => 'La extensión cURL de PHP no está habilitada en el servidor.',
            ];
        }

        $ch = curl_init($url);
        if ($ch === false) {
            return [
                'ok'          => false,
                'status_code' => 0,
                'json'        => null,
                'error'       => 'No se pudo inicializar el cliente HTTP cURL.',
            ];
        }

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPGET        => true,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_CONNECTTIMEOUT => $this->connectTimeout,
            CURLOPT_TIMEOUT        => $this->timeout,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_MAXREDIRS      => 0,
            CURLOPT_SSL_VERIFYPEER => $this->sslVerify,
            CURLOPT_SSL_VERIFYHOST => $this->sslVerify ? 2 : 0,
            CURLOPT_USERAGENT      => 'ERP-Embotelladora/1.0',
        ]);

        $raw = curl_exec($ch);
        $errno = curl_errno($ch);
        $errorMsg = curl_error($ch);
        $statusCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($raw === false || $errno !== 0) {
            return [
                'ok'          => false,
                'status_code' => $statusCode,
                'json'        => null,
                'error'       => sprintf('cURL #%d: %s', $errno, $errorMsg !== '' ? $errorMsg : 'Error de red'),
            ];
        }

        $decoded = json_decode((string) $raw, true);
        if (!is_array($decoded)) {
            return [
                'ok'          => false,
                'status_code' => $statusCode,
                'json'        => null,
                'error'       => sprintf('Respuesta no JSON desde servicio externo (HTTP %d).', $statusCode),
            ];
        }

        return [
            'ok'          => $statusCode >= 200 && $statusCode < 300,
            'status_code' => $statusCode,
            'json'        => $decoded,
            'error'       => null,
        ];
    }
}
