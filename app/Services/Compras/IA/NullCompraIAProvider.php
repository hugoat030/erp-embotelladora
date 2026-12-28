<?php

declare(strict_types=1);

namespace App\Services\Compras\IA;

class NullCompraIAProvider implements CompraIAProviderInterface
{
    public function nombre(): string
    {
        return 'none';
    }

    public function estaConfigurado(): bool
    {
        return false;
    }

    public function extraerCompra(
        string $promptInstrucciones,
        string $textoUsuario,
        ?string $archivoBase64 = null,
        ?string $archivoMime = null
    ): array {
        return [
            'ok'            => false,
            'data'          => null,
            'error_tecnico' => 'Asistente de IA deshabilitado.',
        ];
    }
}
