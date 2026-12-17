<?php

declare(strict_types=1);

namespace App\Services\Terceros\Lookup;

/**
 * Adaptador nulo usado cuando la consulta externa está desactivada o sin proveedor configurado.
 * Garantiza degradación elegante al modo manual sin lanzar errores 500.
 */
class NullDocumentoLookupProvider implements DocumentoLookupProviderInterface
{
    public function nombre(): string
    {
        return 'none';
    }

    public function estaConfigurado(): bool
    {
        return false;
    }

    public function consultarDni(string $dni): array
    {
        return [
            'status'        => 'NO_CONFIGURADO',
            'datos'         => null,
            'error_tecnico' => null,
        ];
    }

    public function consultarRuc(string $ruc): array
    {
        return [
            'status'        => 'NO_CONFIGURADO',
            'datos'         => null,
            'error_tecnico' => null,
        ];
    }
}
