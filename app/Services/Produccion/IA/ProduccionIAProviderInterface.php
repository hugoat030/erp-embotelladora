<?php

declare(strict_types=1);

namespace App\Services\Produccion\IA;

/**
 * Contrato único para proveedores de IA encargados de extraer sugerencias
 * de Órdenes de Producción (texto, dictado por voz o foto de parte diario).
 */
interface ProduccionIAProviderInterface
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
    public function extraerOrdenProduccion(
        string $promptInstrucciones,
        string $textoUsuario,
        ?string $archivoBase64 = null,
        ?string $archivoMime = null
    ): array;

    /**
     * @return array{
     *     ok: bool,
     *     data: ?array<string, mixed>,
     *     error_tecnico: ?string
     * }
     */
    public function extraerRecetaBom(
        string $promptInstrucciones,
        string $textoUsuario,
        ?string $archivoBase64 = null,
        ?string $archivoMime = null
    ): array;

    /**
     * Entrega 3C: Redacta un resumen ejecutivo breve en texto plano/estructurado
     * a partir de métricas ya calculadas en PHP (el LLM no realiza cálculos).
     *
     * @return array{ok: bool, texto: ?string, error_tecnico: ?string}
     */
    public function redactarResumenAnalisis(
        string $promptInstrucciones,
        string $datosJsonCalculados
    ): array;
}
