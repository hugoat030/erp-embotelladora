<?php

declare(strict_types=1);

namespace App\Services\Compras\IA;

/**
 * Contrato único para proveedores de IA encargados de extraer sugerencias
 * de compras desde texto, capturas o PDF de proveedores.
 */
interface CompraIAProviderInterface
{
    public function nombre(): string;

    public function estaConfigurado(): bool;

    /**
     * @return array{
     *     ok: bool,
     *     data: ?array<string, mixed>,
     *     error_tecnico: ?string
     * }
     */
    public function extraerCompra(
        string $promptInstrucciones,
        string $textoUsuario,
        ?string $archivoBase64 = null,
        ?string $archivoMime = null
    ): array;
}
