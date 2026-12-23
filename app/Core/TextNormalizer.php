<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Helper centralizado para la normalización estándar de textos (UTF-8).
 *
 * Garantiza respeto por tildes, diéresis y la letra Ñ/ñ usando funciones multibyte.
 */
final class TextNormalizer
{
    private function __construct()
    {
    }

    /**
     * Recorta espacios extremos y convierte a MAYÚSCULAS en UTF-8.
     */
    public static function upper(mixed $value): string
    {
        $trimmed = trim((string) ($value ?? ''));
        if ($trimmed === '') {
            return '';
        }

        return mb_strtoupper($trimmed, 'UTF-8');
    }

    /**
     * Recorta espacios extremos y convierte a MAYÚSCULAS en UTF-8; retorna null si queda vacío.
     */
    public static function upperNullable(mixed $value): ?string
    {
        $normalized = self::upper($value);

        return $normalized !== '' ? $normalized : null;
    }

    /**
     * Recorta espacios extremos y convierte a minúsculas en UTF-8.
     */
    public static function lower(mixed $value): string
    {
        $trimmed = trim((string) ($value ?? ''));
        if ($trimmed === '') {
            return '';
        }

        return mb_strtolower($trimmed, 'UTF-8');
    }

    /**
     * Recorta espacios extremos y convierte a minúsculas en UTF-8; retorna null si queda vacío.
     */
    public static function lowerNullable(mixed $value): ?string
    {
        $normalized = self::lower($value);

        return $normalized !== '' ? $normalized : null;
    }
}
