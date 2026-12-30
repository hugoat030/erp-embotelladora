<?php

declare(strict_types=1);

namespace App\Services\Produccion\IA;

/**
 * Proveedor de respaldo cuando la IA está deshabilitada o falta configurar la API Key.
 */
class NullProduccionIAProvider implements ProduccionIAProviderInterface
{
    public function nombre(): string
    {
        return 'none';
    }

    public function estaConfigurado(): bool
    {
        return false;
    }

    public function extraerOrdenProduccion(
        string $promptInstrucciones,
        string $textoUsuario,
        ?string $archivoBase64 = null,
        ?string $archivoMime = null
    ): array {
        return [
            'ok'            => false,
            'data'          => null,
            'error_tecnico' => 'Asistente de IA deshabilitado o sin configuración.',
        ];
    }

    public function extraerRecetaBom(
        string $promptInstrucciones,
        string $textoUsuario,
        ?string $archivoBase64 = null,
        ?string $archivoMime = null
    ): array {
        return [
            'ok'            => false,
            'data'          => null,
            'error_tecnico' => 'Asistente de IA deshabilitado o sin configuración.',
        ];
    }

    public function redactarResumenAnalisis(
        string $promptInstrucciones,
        string $datosJsonCalculados
    ): array {
        return [
            'ok'            => false,
            'texto'         => null,
            'error_tecnico' => 'Asistente de IA deshabilitado o sin configuración.',
        ];
    }
}
