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

    /**
     * Abrevia formas societarias largas de SUNAT al final de la razón social
     * usando las siglas estándar en Perú (E.I.R.L., S.R.L., S.A.C., S.A.A., S.A.).
     * Uso exclusivo para presentación (ej. PDFs), sin alterar el registro en BD.
     */
    public static function abreviarRazonSocial(string $texto): string
    {
        $limpio = trim($texto);
        if ($limpio === '') {
            return '';
        }

        $patrones = [
            '/[\s,]+EMPRESA\s+INDIVIDUAL\s+DE\s+RESPONSABILIDAD\s+LIMITADA\.?(?:[\s,-]+E\.?\s*I\.?\s*R\.?\s*L\.?)?$/iu' => ' E.I.R.L.',
            '/[\s,]+SOCIEDAD\s+COMERCIAL\s+DE\s+RESPONSABILIDAD\s+LIMITADA\.?(?:[\s,-]+S\.?\s*C?\.?\s*R\.?\s*L\.?)?$/iu' => ' S.R.L.',
            '/[\s,]+SOCIEDAD\s+DE\s+RESPONSABILIDAD\s+LIMITADA\.?(?:[\s,-]+S\.?\s*R\.?\s*L\.?)?$/iu'                     => ' S.R.L.',
            '/[\s,]+SOCIEDAD\s+AN[OÓ]NIMA\s+CERRADA\.?(?:[\s,-]+S\.?\s*A\.?\s*C\.?)?$/iu'                                => ' S.A.C.',
            '/[\s,]+SOCIEDAD\s+AN[OÓ]NIMA\s+ABIERTA\.?(?:[\s,-]+S\.?\s*A\.?\s*A\.?)?$/iu'                                => ' S.A.A.',
            '/[\s,]+SOCIEDAD\s+AN[OÓ]NIMA\.?(?:[\s,-]+S\.?\s*A\.?)?$/iu'                                                  => ' S.A.',
        ];

        foreach ($patrones as $regex => $sigla) {
            $resultado = preg_replace($regex, $sigla, $limpio, 1, $count);
            if ($count > 0 && is_string($resultado)) {
                return $resultado;
            }
        }

        return $limpio;
    }
}
