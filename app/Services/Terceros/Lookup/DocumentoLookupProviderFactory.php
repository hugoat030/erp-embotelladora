<?php

declare(strict_types=1);

namespace App\Services\Terceros\Lookup;

/**
 * Fábrica que resuelve el proveedor externo activo desde `config/app.php` (`documento_lookup`).
 * Para migrar a APIsPERU o API PERÚ en el futuro, basta agregar un nuevo adaptador e incluirlo aquí.
 */
class DocumentoLookupProviderFactory
{
    /**
     * @param array<string, mixed> $config
     */
    public static function crearDesdeConfig(array $config): DocumentoLookupProviderInterface
    {
        $enabled = (bool) ($config['enabled'] ?? false);
        $provider = strtolower(trim((string) ($config['provider'] ?? 'none')));

        if (!$enabled || $provider === '' || $provider === 'none') {
            return new NullDocumentoLookupProvider();
        }

        $httpClient = new HttpClient(
            (int) ($config['timeout'] ?? 5),
            (int) ($config['connect_timeout'] ?? 3),
            (bool) ($config['ssl_verify'] ?? true)
        );

        $baseUrl = (string) ($config['base_url'] ?? '');
        $token = (string) ($config['token'] ?? '');

        return match ($provider) {
            'decolecta' => new DecolectaProvider($baseUrl, $token, $httpClient),
            default     => new NullDocumentoLookupProvider(),
        };
    }
}
