<?php

declare(strict_types=1);

namespace App\Services\Terceros\Lookup;

/**
 * Adaptador para Decolecta (https://api.decolecta.com) — DNI (RENIEC) y RUC (SUNAT).
 * Traduce la respuesta del proveedor al formato normalizado único del ERP.
 */
class DecolectaProvider implements DocumentoLookupProviderInterface
{
    private string $baseUrl;
    private string $token;
    private HttpClient $httpClient;

    public function __construct(string $baseUrl, string $token, ?HttpClient $httpClient = null)
    {
        $this->baseUrl = rtrim(trim($baseUrl), '/');
        if ($this->baseUrl === '') {
            $this->baseUrl = 'https://api.decolecta.com';
        }
        $this->token = trim($token);
        $this->httpClient = $httpClient ?? new HttpClient();
    }

    public function nombre(): string
    {
        return 'decolecta';
    }

    public function estaConfigurado(): bool
    {
        return $this->token !== '' && $this->baseUrl !== '';
    }

    public function consultarDni(string $dni): array
    {
        if (!$this->estaConfigurado()) {
            return [
                'status'        => 'NO_CONFIGURADO',
                'datos'         => null,
                'error_tecnico' => null,
            ];
        }

        $url = $this->baseUrl . '/v1/reniec/dni?numero=' . rawurlencode($dni);
        $res = $this->httpClient->getJson($url, $this->cabeceras());

        $errorEstado = $this->evaluarEstadoHttp($res);
        if ($errorEstado !== null) {
            return $errorEstado;
        }

        $payload = $res['json'] ?? [];
        $nombres = $this->extraerTexto($payload, ['first_name', 'nombres', 'nombre']);
        $apePat = $this->extraerTexto($payload, ['first_last_name', 'apellido_paterno', 'apellidoPaterno']);
        $apeMat = $this->extraerTexto($payload, ['second_last_name', 'apellido_materno', 'apellidoMaterno']);
        $fullName = $this->extraerTexto($payload, ['full_name', 'nombre_completo', 'nombreCompleto']);

        $nombreCompleto = trim(implode(' ', array_filter([$nombres, $apePat, $apeMat])));
        if ($nombreCompleto === '' && $fullName !== '') {
            $nombreCompleto = $fullName;
        }

        if ($nombreCompleto === '') {
            return [
                'status'        => 'NO_ENCONTRADO',
                'datos'         => null,
                'error_tecnico' => null,
            ];
        }

        return [
            'status'        => 'ENCONTRADO',
            'datos'         => [
                'tipo_persona'     => 'NATURAL',
                'tipo_documento'   => 'DNI',
                'numero_documento' => $dni,
                'nombres'          => $nombres,
                'apellido_paterno' => $apePat,
                'apellido_materno' => $apeMat,
                'razon_social'     => '',
                'nombre_comercial' => '',
                'nombre_completo'  => $nombreCompleto,
                'direccion'        => '',
                'ubigeo'           => '',
                'departamento'     => '',
                'provincia'        => '',
                'distrito'         => '',
                'estado_sunat'     => '',
                'condicion_sunat'  => '',
            ],
            'error_tecnico' => null,
        ];
    }

    public function consultarRuc(string $ruc): array
    {
        if (!$this->estaConfigurado()) {
            return [
                'status'        => 'NO_CONFIGURADO',
                'datos'         => null,
                'error_tecnico' => null,
            ];
        }

        $url = $this->baseUrl . '/v1/sunat/ruc?numero=' . rawurlencode($ruc);
        $res = $this->httpClient->getJson($url, $this->cabeceras());

        $errorEstado = $this->evaluarEstadoHttp($res);
        if ($errorEstado !== null) {
            return $errorEstado;
        }

        $payload = $res['json'] ?? [];
        $razonSocial = $this->extraerTexto($payload, ['razon_social', 'razonSocial', 'nombre', 'nombre_o_razon_social']);

        if ($razonSocial === '') {
            return [
                'status'        => 'NO_ENCONTRADO',
                'datos'         => null,
                'error_tecnico' => null,
            ];
        }

        $esJuridica = str_starts_with($ruc, '20');
        $tipoPersona = $esJuridica ? 'JURIDICA' : 'NATURAL';

        $nombres = '';
        $apePat = '';
        $apeMat = '';
        if (!$esJuridica) {
            $nombres = $this->extraerTexto($payload, ['first_name', 'nombres']);
            $apePat = $this->extraerTexto($payload, ['first_last_name', 'apellido_paterno', 'apellidoPaterno']);
            $apeMat = $this->extraerTexto($payload, ['second_last_name', 'apellido_materno', 'apellidoMaterno']);

            // En SUNAT el RUC 10 suele venir como "APELLIDO_PAT APELLIDO_MAT NOMBRES" en razon_social
            if ($nombres === '' && $apePat === '') {
                $partes = preg_split('/\s+/', $razonSocial) ?: [];
                if (count($partes) >= 3) {
                    $apePat = (string) $partes[0];
                    $apeMat = (string) $partes[1];
                    $nombres = implode(' ', array_slice($partes, 2));
                } elseif (count($partes) === 2) {
                    $apePat = (string) $partes[0];
                    $nombres = (string) $partes[1];
                }
            }
        }

        $direccion = $this->extraerTexto($payload, ['direccion', 'direccion_completa', 'domicilio_fiscal']);
        $ubigeoRaw = $this->extraerTexto($payload, ['ubigeo']);
        $ubigeo = preg_replace('/\D+/', '', $ubigeoRaw) ?? '';
        if (strlen($ubigeo) !== 6) {
            $ubigeo = '';
        }

        $departamento = $this->extraerTexto($payload, ['departamento']);
        $provincia = $this->extraerTexto($payload, ['provincia']);
        $distrito = $this->extraerTexto($payload, ['distrito']);
        $estadoSunat = $this->extraerTexto($payload, ['estado']);
        $condicionSunat = $this->extraerTexto($payload, ['condicion']);

        $nombreCompleto = $esJuridica
            ? $razonSocial
            : (trim(implode(' ', array_filter([$nombres, $apePat, $apeMat]))) ?: $razonSocial);

        return [
            'status'        => 'ENCONTRADO',
            'datos'         => [
                'tipo_persona'     => $tipoPersona,
                'tipo_documento'   => 'RUC',
                'numero_documento' => $ruc,
                'nombres'          => $nombres,
                'apellido_paterno' => $apePat,
                'apellido_materno' => $apeMat,
                'razon_social'     => $razonSocial,
                'nombre_comercial' => $this->extraerTexto($payload, ['nombre_comercial', 'nombreComercial']),
                'nombre_completo'  => $nombreCompleto,
                'direccion'        => $direccion === '-' ? '' : $direccion,
                'ubigeo'           => $ubigeo,
                'departamento'     => $departamento === '-' ? '' : $departamento,
                'provincia'        => $provincia === '-' ? '' : $provincia,
                'distrito'         => $distrito === '-' ? '' : $distrito,
                'estado_sunat'     => $estadoSunat,
                'condicion_sunat'  => $condicionSunat,
            ],
            'error_tecnico' => null,
        ];
    }

    /**
     * @return array<int, string>
     */
    private function cabeceras(): array
    {
        return [
            'Authorization: Bearer ' . $this->token,
            'Accept: application/json',
        ];
    }

    /**
     * Mapea códigos HTTP y errores de red a estados internos sin filtrar detalles sensibles.
     *
     * @param array{ok: bool, status_code: int, json: ?array<string, mixed>, error: ?string} $res
     * @return array{status: string, datos: null, error_tecnico: ?string}|null
     */
    private function evaluarEstadoHttp(array $res): ?array
    {
        if ($res['error'] !== null) {
            return [
                'status'        => 'SERVICIO_NO_DISPONIBLE',
                'datos'         => null,
                'error_tecnico' => $res['error'],
            ];
        }

        $code = $res['status_code'];
        if ($code === 404 || $code === 422) {
            return [
                'status'        => 'NO_ENCONTRADO',
                'datos'         => null,
                'error_tecnico' => null,
            ];
        }

        if ($code === 429) {
            return [
                'status'        => 'CUOTA_AGOTADA',
                'datos'         => null,
                'error_tecnico' => 'Decolecta respondió HTTP 429 (límite de consultas alcanzado).',
            ];
        }

        if ($code === 401 || $code === 403) {
            return [
                'status'        => 'SERVICIO_NO_DISPONIBLE',
                'datos'         => null,
                'error_tecnico' => sprintf('Decolecta rechazó credenciales (HTTP %d). Revisa DOC_LOOKUP_TOKEN en .env.', $code),
            ];
        }

        if (!$res['ok']) {
            return [
                'status'        => 'SERVICIO_NO_DISPONIBLE',
                'datos'         => null,
                'error_tecnico' => sprintf('Decolecta devolvió HTTP %d.', $code),
            ];
        }

        return null;
    }

    /**
     * @param array<string, mixed> $payload
     * @param array<int, string>   $claves
     */
    private function extraerTexto(array $payload, array $claves): string
    {
        foreach ($claves as $clave) {
            if (isset($payload[$clave]) && is_scalar($payload[$clave])) {
                $valor = trim((string) $payload[$clave]);
                if ($valor !== '' && $valor !== '-') {
                    return $valor;
                }
            }
        }
        return '';
    }
}
