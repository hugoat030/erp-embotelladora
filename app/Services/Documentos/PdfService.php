<?php

declare(strict_types=1);

namespace App\Services\Documentos;

use Dompdf\Dompdf;
use Dompdf\Options;
use RuntimeException;

/**
 * Servicio centralizado para renderizar documentos HTML a PDF real (Dompdf)
 * y enviarlos inline al navegador (A4 o rollo térmico 80mm con alto dinámico).
 */
class PdfService
{
    /** Ancho de rollo térmico 80mm expresado en puntos PDF (80 * 72 / 25.4). */
    private const TICKET_80MM_WIDTH_PT = 226.77;

    /**
     * Renderiza HTML a PDF y devuelve el contenido binario (para controladores de reportes o pruebas).
     */
    public function renderPdfBinary(
        string $html,
        string $formato = 'a4',
        string $orientation = 'portrait',
        float $ticketMinHeightPt = 240.0
    ): string {
        if (!class_exists(Dompdf::class)) {
            throw new RuntimeException('La librería dompdf/dompdf no está instalada. Ejecuta: composer install --ignore-platform-req=ext-gd');
        }

        $es80mm = strtolower(trim($formato)) === '80mm';
        if ($es80mm) {
            $dompdf = $this->renderTicketAltoDinamico($html, $ticketMinHeightPt);
        } else {
            $dompdf = $this->crearInstancia();
            $dompdf->loadHtml($html, 'UTF-8');
            $dompdf->setPaper('A4', $orientation === 'landscape' ? 'landscape' : 'portrait');
            $dompdf->render();
        }

        return (string) $dompdf->output();
    }

    /**
     * Compila `tokens.css` + `print.css` resolviendo variables CSS (`var(--erp-...)`)
     * a propiedades compatibles con el motor CSS 2.1 de Dompdf sin escribir colores `#hex` en vistas PHP.
     */
    public static function obtenerCssCorporativo(): string
    {
        $cssDir = dirname(__DIR__, 3) . '/public/assets/css/core';
        $tokensRaw = is_file($cssDir . '/tokens.css') ? (string) @file_get_contents($cssDir . '/tokens.css') : '';
        $printRaw = is_file($cssDir . '/print.css') ? (string) @file_get_contents($cssDir . '/print.css') : '';

        $vars = [];
        if (preg_match_all('/(--[a-zA-Z0-9_-]+)\s*:\s*([^;]+);/', $tokensRaw, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $m) {
                $vars[trim($m[1])] = trim($m[2]);
            }
        }

        // Asegurar fuente Unicode nativa de Dompdf al inicio de las pilas tipográficas
        if (isset($vars['--erp-font-sans']) && !str_contains($vars['--erp-font-sans'], 'DejaVu Sans')) {
            $vars['--erp-font-sans'] = '"DejaVu Sans", ' . $vars['--erp-font-sans'];
        }
        if (isset($vars['--erp-font-mono']) && !str_contains($vars['--erp-font-mono'], 'DejaVu Sans Mono')) {
            $vars['--erp-font-mono'] = '"DejaVu Sans Mono", "DejaVu Sans", ' . $vars['--erp-font-mono'];
        }

        // Resolver referencias cruzadas entre variables (ej. --bs-primary: var(--erp-primary))
        for ($pass = 0; $pass < 3; $pass++) {
            foreach ($vars as $k => $val) {
                $vars[$k] = (string) preg_replace_callback(
                    '/var\(\s*(--[a-zA-Z0-9_-]+)(?:\s*,\s*([^)]+))?\s*\)/',
                    static fn (array $m): string => $vars[$m[1]] ?? (isset($m[2]) ? trim($m[2]) : $m[0]),
                    $val
                );
            }
        }

        $compiled = (string) preg_replace_callback(
            '/var\(\s*(--[a-zA-Z0-9_-]+)(?:\s*,\s*([^)]+))?\s*\)/',
            static fn (array $m): string => $vars[$m[1]] ?? (isset($m[2]) ? trim($m[2]) : ''),
            $printRaw
        );

        return $compiled;
    }

    /**
     * Renderiza HTML a PDF y lo transmite inline al visor nativo del navegador.
     */
    public function streamPdf(
        string $html,
        string $filename,
        string $formato = 'a4',
        string $orientation = 'portrait',
        float $ticketMinHeightPt = 240.0
    ): void {
        if (!class_exists(Dompdf::class)) {
            throw new RuntimeException('La librería dompdf/dompdf no está instalada. Ejecuta: composer install --ignore-platform-req=ext-gd');
        }

        $es80mm = strtolower(trim($formato)) === '80mm';
        $safeFilename = $this->sanitizarNombreArchivo($filename);

        if ($es80mm) {
            $dompdf = $this->renderTicketAltoDinamico($html, $ticketMinHeightPt);
        } else {
            $dompdf = $this->crearInstancia();
            $dompdf->loadHtml($html, 'UTF-8');
            $dompdf->setPaper('A4', $orientation === 'landscape' ? 'landscape' : 'portrait');
            $dompdf->render();
        }

        if (ob_get_length() > 0) {
            @ob_end_clean();
        }

        $dompdf->stream($safeFilename, [
            'Attachment' => false,
            'compress'   => true,
        ]);
    }

    /**
     * Convierte un archivo de imagen físico en disco a Data URI Base64.
     * Garantiza el renderizado en Dompdf sin depender de red ni rutas HTTP (local / cPanel).
     */
    public static function fileToBase64(string $filePath): string
    {
        $real = @realpath($filePath);
        if ($real === false || !is_file($real) || !is_readable($real)) {
            return '';
        }

        $ext = strtolower(pathinfo($real, PATHINFO_EXTENSION));
        $mime = match ($ext) {
            'png'  => 'image/png',
            'jpg', 'jpeg' => 'image/jpeg',
            'gif'  => 'image/gif',
            'webp' => 'image/webp',
            'svg'  => 'image/svg+xml',
            default => '',
        };

        if ($mime === '' && function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo !== false) {
                $detected = (string) finfo_file($finfo, $real);
                finfo_close($finfo);
                if (str_starts_with($detected, 'image/')) {
                    $mime = $detected;
                }
            }
        }

        if ($mime === '') {
            $mime = 'image/png';
        }

        $raw = @file_get_contents($real);
        if (!is_string($raw) || $raw === '') {
            return '';
        }

        return 'data:' . $mime . ';base64,' . base64_encode($raw);
    }

    /**
     * Convierte una ruta física, ruta relativa o URL de logo local en Data URI base64
     * para evitar fallos de resolución HTTP dentro de Dompdf (XAMPP / cPanel).
     */
    public static function logoToBase64(string $logoUrl, ?string $publicDir = null): string
    {
        $url = trim($logoUrl);
        if ($url === '') {
            return '';
        }

        if (str_starts_with($url, 'data:image/')) {
            return $url;
        }

        // Si ya es una ruta física existente en disco, convertir directamente
        $direct = self::fileToBase64($url);
        if ($direct !== '') {
            return $direct;
        }

        $basePublic = $publicDir !== null ? rtrim($publicDir, '/\\') : dirname(__DIR__, 3) . '/public';
        $path = parse_url($url, PHP_URL_PATH);
        if (!is_string($path) || $path === '') {
            return '';
        }

        // Intentar resolver la ruta local bajo /public (soporta subcarpeta como /erp-embotelladora/public/...)
        $candidatos = [];
        $posPublic = stripos($path, '/public/');
        if ($posPublic !== false) {
            $rel = substr($path, $posPublic + strlen('/public/'));
            $candidatos[] = $basePublic . '/' . ltrim($rel, '/');
        }
        $posAssets = stripos($path, '/assets/');
        if ($posAssets !== false) {
            $rel = substr($path, $posAssets + 1);
            $candidatos[] = $basePublic . '/' . ltrim($rel, '/');
        }
        $posUploads = stripos($path, '/uploads/');
        if ($posUploads !== false) {
            $rel = substr($path, $posUploads + 1);
            $candidatos[] = $basePublic . '/' . ltrim($rel, '/');
        }
        $candidatos[] = $basePublic . '/' . ltrim($path, '/');

        foreach ($candidatos as $archivo) {
            $encoded = self::fileToBase64($archivo);
            if ($encoded !== '') {
                return $encoded;
            }
        }

        return '';
    }

    /**
     * Renderiza un ticket 80mm en dos pasadas para ajustar exactamente el alto del rollo.
     */
    private function renderTicketAltoDinamico(string $html, float $minHeightPt): Dompdf
    {
        $maxBottom = 0.0;

        $probe = $this->crearInstancia();
        $probe->loadHtml($html, 'UTF-8');
        $probe->setPaper([0, 0, self::TICKET_80MM_WIDTH_PT, 2400.0]);
        $probe->setCallbacks([
            [
                'event' => 'end_frame',
                'f'     => static function ($frame) use (&$maxBottom): void {
                    if (!method_exists($frame, 'get_padding_box')) {
                        return;
                    }
                    $box = $frame->get_padding_box();
                    if (!is_array($box) || !isset($box['y'], $box['h'])) {
                        return;
                    }
                    $bottom = (float) $box['y'] + (float) $box['h'];
                    if ($bottom > $maxBottom && $bottom < 2350.0) {
                        $maxBottom = $bottom;
                    }
                },
            ],
        ]);
        $probe->render();

        $altoFinal = max($minHeightPt, ceil($maxBottom + 28.0));

        $dompdf = $this->crearInstancia();
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper([0, 0, self::TICKET_80MM_WIDTH_PT, $altoFinal]);
        $dompdf->render();

        return $dompdf;
    }

    private function crearInstancia(): Dompdf
    {
        $options = new Options();
        $options->set('isRemoteEnabled', true);
        $options->set('isHtml5ParserEnabled', true);
        $options->set('defaultFont', 'DejaVu Sans');
        $options->set('chroot', dirname(__DIR__, 3) . '/public');

        return new Dompdf($options);
    }

    /**
     * Construye un nombre de archivo PDF estandarizado y seguro:
     * `{TIPO}_{NUMERO}_{CLIENTE}.pdf`
     *
     * Ejemplos:
     * - DESPACHO_VNT-2026-000003_SUYOSGROUP.pdf
     * - PROFORMA_VNT-2026-000004_SUYOSGROUP.pdf
     * - NOTA_VENTA_VNT-2026-000005_SUYOSGROUP.pdf
     * - COMPRA_CMP-2026-000001_PROVEEDOR.pdf
     */
    public static function construirNombreArchivo(string $tipo, string $numero, string $entidadNombre = ''): string
    {
        $tipoLimpio = self::sanitizarSegmentoNombre($tipo, 20);
        if ($tipoLimpio === '') {
            $tipoLimpio = 'DOCUMENTO';
        }

        $numeroLimpio = preg_replace('/[^A-Za-z0-9-]+/', '_', trim($numero)) ?? '';
        $numeroLimpio = trim((string) preg_replace('/_+/', '_', $numeroLimpio), '_');
        $numeroLimpio = strtoupper($numeroLimpio);
        if ($numeroLimpio === '') {
            $numeroLimpio = '0';
        }

        $entidadLimpia = self::sanitizarNombreEntidad($entidadNombre, 25);

        $partes = [$tipoLimpio, $numeroLimpio];
        if ($entidadLimpia !== '') {
            $partes[] = $entidadLimpia;
        }

        return implode('_', $partes) . '.pdf';
    }

    /**
     * Quita la forma societaria, tildes, puntos y caracteres especiales,
     * reemplaza espacios por `_`, convierte a mayúsculas y recorta a `$maxLen`.
     */
    private static function sanitizarNombreEntidad(string $nombre, int $maxLen = 25): string
    {
        $limpio = trim($nombre);
        if ($limpio === '') {
            return '';
        }

        // Quitar formas societarias largas o abreviadas al final
        $patrones = [
            '/\s+EMPRESA\s+INDIVIDUAL\s+DE\s+RESPONSABILIDAD\s+LIMITADA\.?$/iu',
            '/\s+SOCIEDAD\s+COMERCIAL\s+DE\s+RESPONSABILIDAD\s+LIMITADA\.?$/iu',
            '/\s+SOCIEDAD\s+DE\s+RESPONSABILIDAD\s+LIMITADA\.?$/iu',
            '/\s+SOCIEDAD\s+AN[OÓ]NIMA\s+CERRADA\.?$/iu',
            '/\s+SOCIEDAD\s+AN[OÓ]NIMA\s+ABIERTA\.?$/iu',
            '/\s+SOCIEDAD\s+AN[OÓ]NIMA\.?$/iu',
            '/\s+E\.?\s*I\.?\s*R\.?\s*L\.?$/iu',
            '/\s+S\.?\s*R\.?\s*L\.?$/iu',
            '/\s+S\.?\s*A\.?\s*C\.?$/iu',
            '/\s+S\.?\s*A\.?\s*A\.?$/iu',
            '/\s+S\.?\s*A\.?$/iu',
        ];
        foreach ($patrones as $regex) {
            $res = preg_replace($regex, '', $limpio, 1, $count);
            if ($count > 0 && is_string($res)) {
                $limpio = trim($res);
                break;
            }
        }

        return self::sanitizarSegmentoNombre($limpio, $maxLen);
    }

    private static function sanitizarSegmentoNombre(string $texto, int $maxLen): string
    {
        $limpio = trim($texto);
        if ($limpio === '') {
            return '';
        }

        // Reemplazar tildes y eñes por equivalentes ASCII
        $mapa = [
            'Á' => 'A', 'À' => 'A', 'Ä' => 'A', 'Â' => 'A', 'Ã' => 'A',
            'á' => 'A', 'à' => 'A', 'ä' => 'A', 'â' => 'A', 'ã' => 'A',
            'É' => 'E', 'È' => 'E', 'Ë' => 'E', 'Ê' => 'E',
            'é' => 'E', 'è' => 'E', 'ë' => 'E', 'ê' => 'E',
            'Í' => 'I', 'Ì' => 'I', 'Ï' => 'I', 'Î' => 'I',
            'í' => 'I', 'ì' => 'I', 'ï' => 'I', 'î' => 'I',
            'Ó' => 'O', 'Ò' => 'O', 'Ö' => 'O', 'Ô' => 'O', 'Õ' => 'O',
            'ó' => 'O', 'ò' => 'O', 'ö' => 'O', 'ô' => 'O', 'õ' => 'O',
            'Ú' => 'U', 'Ù' => 'U', 'Ü' => 'U', 'Û' => 'U',
            'ú' => 'U', 'ù' => 'U', 'ü' => 'U', 'û' => 'U',
            'Ñ' => 'N', 'ñ' => 'N', 'Ç' => 'C', 'ç' => 'C',
        ];
        $limpio = strtr($limpio, $mapa);
        $limpio = mb_strtoupper($limpio, 'UTF-8');
        $limpio = str_replace(['.', ',', ';', ':'], '', $limpio);
        $limpio = (string) preg_replace('/[^A-Z0-9\s_]+/', '', $limpio);
        $limpio = (string) preg_replace('/[\s_]+/', '_', $limpio);
        $limpio = trim($limpio, '_');

        if ($maxLen > 0 && strlen($limpio) > $maxLen) {
            $limpio = rtrim(substr($limpio, 0, $maxLen), '_');
        }

        return $limpio;
    }

    private function sanitizarNombreArchivo(string $filename): string
    {
        $clean = preg_replace('/[^A-Za-z0-9._-]+/', '_', trim($filename)) ?? 'documento.pdf';
        if (!str_ends_with(strtolower($clean), '.pdf')) {
            $clean .= '.pdf';
        }
        return $clean !== '' ? $clean : 'documento.pdf';
    }
}
