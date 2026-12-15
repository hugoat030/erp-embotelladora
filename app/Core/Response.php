<?php

declare(strict_types=1);

namespace App\Core;

class Response
{
    /**
     * Determina si la petición HTTP espera una respuesta JSON (Fetch API / AJAX).
     */
    public static function isJsonRequest(): bool
    {
        $accept = (string) ($_SERVER['HTTP_ACCEPT'] ?? '');
        $xRequestedWith = strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? ''));
        $contentType = (string) ($_SERVER['CONTENT_TYPE'] ?? '');

        return str_contains($accept, 'application/json')
            || $xRequestedWith === 'xmlhttprequest'
            || str_contains($contentType, 'application/json');
    }

    /**
     * Emite una respuesta JSON cumpliendo estrictamente el contrato estándar del ERP.
     *
     * @param array<string, mixed>      $data
     * @param array<string, mixed>      $errors
     * @param array<string, mixed>|null $meta
     */
    public static function json(
        bool $success,
        string $message,
        array $data = [],
        array $errors = [],
        ?array $meta = null,
        int $statusCode = 200
    ): never {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate');

        $payload = [
            'success' => $success,
            'message' => $message,
            'data'    => $data === [] ? new \stdClass() : $data,
            'errors'  => $errors === [] ? new \stdClass() : $errors,
            'meta'    => $meta ?? [
                'page'      => 1,
                'per_page'  => 25,
                'total'     => 0,
                'last_page' => 1,
            ],
        ];

        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    /**
     * Redirige a una ruta relativa a BASE_URL.
     */
    public static function redirect(string $path): never
    {
        $base = defined('BASE_URL') ? (string) BASE_URL : '';
        $cleanPath = '/' . ltrim($path, '/');
        header('Location: ' . $base . $cleanPath);
        exit;
    }
}
