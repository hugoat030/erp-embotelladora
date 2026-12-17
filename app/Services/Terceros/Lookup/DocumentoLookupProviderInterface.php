<?php

declare(strict_types=1);

namespace App\Services\Terceros\Lookup;

/**
 * Contrato único para proveedores externos de consulta DNI (RENIEC) y RUC (SUNAT).
 * Permite intercambiar Decolecta por APIsPERU, API PERÚ u otros sin modificar controladores ni vistas.
 */
interface DocumentoLookupProviderInterface
{
    public function nombre(): string;

    public function estaConfigurado(): bool;

    /**
     * Consulta datos públicos de un DNI peruano (8 dígitos).
     *
     * @return array{
     *     status: string,
     *     datos: ?array<string, mixed>,
     *     error_tecnico: ?string
     * }
     */
    public function consultarDni(string $dni): array;

    /**
     * Consulta datos fiscales de un RUC peruano (11 dígitos).
     *
     * @return array{
     *     status: string,
     *     datos: ?array<string, mixed>,
     *     error_tecnico: ?string
     * }
     */
    public function consultarRuc(string $ruc): array;
}
