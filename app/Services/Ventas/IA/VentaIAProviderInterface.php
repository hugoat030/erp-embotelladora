<?php

declare(strict_types=1);

namespace App\Services\Ventas\IA;

/**
 * Contrato único para proveedores de IA encargados de extraer sugerencias
 * de pedidos en el módulo de Ventas. Permite cambiar de proveedor (Gemini, OpenAI, etc.)
 * sin modificar controladores ni vistas.
 */
interface VentaIAProviderInterface
{
    public function nombre(): string;

    public function estaConfigurado(): bool;

    /**
     * Solicita la extracción estructurada del pedido.
     *
     * @param string      $promptInstrucciones Prompt con reglas de negocio y catálogo compacto.
     * @param string      $textoUsuario        Texto pegado del mensaje del cliente (opcional si hay imagen).
     * @param string|null $imagenBase64        Imagen codificada en Base64 (opcional).
     * @param string|null $imagenMime          MIME real de la imagen (image/jpeg, image/png, image/webp).
     * @return array{
     *     ok: bool,
     *     data: ?array<string, mixed>,
     *     error_tecnico: ?string
     * }
     */
    public function extraerPedido(
        string $promptInstrucciones,
        string $textoUsuario,
        ?string $imagenBase64 = null,
        ?string $imagenMime = null
    ): array;
}
