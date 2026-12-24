<?php

declare(strict_types=1);

namespace App\Services\Ventas\IA;

/**
 * Proveedor seguro por defecto cuando IA_ENABLED=false o falta la API key.
 * Permite que el ERP funcione al 100% de forma manual sin errores.
 */
class NullVentaIAProvider implements VentaIAProviderInterface
{
    public function nombre(): string
    {
        return 'none';
    }

    public function estaConfigurado(): bool
    {
        return false;
    }

    public function extraerPedido(
        string $promptInstrucciones,
        string $textoUsuario,
        ?string $imagenBase64 = null,
        ?string $imagenMime = null
    ): array {
        return [
            'ok'            => false,
            'data'          => null,
            'error_tecnico' => 'Asistente IA no configurado o deshabilitado.',
        ];
    }
}
