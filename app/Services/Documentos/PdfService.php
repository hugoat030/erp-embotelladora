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
     * Convierte una ruta/URL de logo local en Data URI base64 para evitar fallos
     * de resolución HTTP o rutas relativas dentro de Dompdf (XAMPP / cPanel).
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

        $basePublic = $publicDir !== null ? rtrim($publicDir, '/\\') : dirname(__DIR__, 3) . '/public';
        $path = parse_url($url, PHP_URL_PATH);
        if (!is_string($path) || $path === '') {
            return $url;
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
            $real = @realpath($archivo);
            if ($real !== false && is_file($real) && is_readable($real)) {
                $ext = strtolower(pathinfo($real, PATHINFO_EXTENSION));
                $mime = match ($ext) {
                    'png'  => 'image/png',
                    'jpg', 'jpeg' => 'image/jpeg',
                    'gif'  => 'image/gif',
                    'webp' => 'image/webp',
                    'svg'  => 'image/svg+xml',
                    default => (function_exists('mime_content_type') ? ((string) @mime_content_type($real)) : 'image/png'),
                };
                $raw = @file_get_contents($real);
                if (is_string($raw) && $raw !== '') {
                    return 'data:' . $mime . ';base64,' . base64_encode($raw);
                }
            }
        }

        return $url;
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

    private function sanitizarNombreArchivo(string $filename): string
    {
        $clean = preg_replace('/[^A-Za-z0-9._-]+/', '_', trim($filename)) ?? 'documento.pdf';
        if (!str_ends_with(strtolower($clean), '.pdf')) {
            $clean .= '.pdf';
        }
        return $clean !== '' ? $clean : 'documento.pdf';
    }
}
