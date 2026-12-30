<?php

declare(strict_types=1);

namespace App\Validators\Produccion;

class ProduccionIAValidator
{
    public const ALLOWED_MIMES = [
        'image/jpeg',
        'image/png',
        'image/webp',
        'application/pdf',
    ];

    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed>|null $file
     * @return array{valid: bool, message: string, data: array<string, mixed>}
     */
    public function validarExtraccion(array $input, ?array $file, int $maxImageMb = 4): array
    {
        $texto = trim((string) ($input['texto'] ?? ''));
        if (mb_strlen($texto) > 4000) {
            return [
                'valid'   => false,
                'message' => 'El texto no puede superar los 4000 caracteres.',
                'data'    => [],
            ];
        }

        $archivoBase64 = null;
        $archivoMime = null;

        if (is_array($file) && isset($file['tmp_name']) && (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            if ((int) ($file['error'] ?? 0) !== UPLOAD_ERR_OK) {
                return [
                    'valid'   => false,
                    'message' => 'No se pudo procesar el archivo adjunto. Intenta subirlo nuevamente.',
                    'data'    => [],
                ];
            }

            $maxBytes = max(1, $maxImageMb) * 1024 * 1024;
            $size = (int) ($file['size'] ?? 0);
            if ($size <= 0 || $size > $maxBytes) {
                return [
                    'valid'   => false,
                    'message' => sprintf('El archivo debe pesar entre 1 byte y %d MB.', $maxImageMb),
                    'data'    => [],
                ];
            }

            $tmp = (string) $file['tmp_name'];
            $finfo = function_exists('finfo_open') ? finfo_open(FILEINFO_MIME_TYPE) : false;
            $mime = $finfo !== false ? (string) finfo_file($finfo, $tmp) : (string) ($file['type'] ?? '');
            if ($finfo !== false) {
                finfo_close($finfo);
            }

            if (!in_array($mime, self::ALLOWED_MIMES, true)) {
                return [
                    'valid'   => false,
                    'message' => 'Solo se permiten imágenes (JPG, PNG, WEBP) o archivos PDF.',
                    'data'    => [],
                ];
            }

            $raw = @file_get_contents($tmp);
            if (!is_string($raw) || $raw === '') {
                return [
                    'valid'   => false,
                    'message' => 'El archivo adjunto está vacío o no se pudo leer.',
                    'data'    => [],
                ];
            }

            $archivoBase64 = base64_encode($raw);
            $archivoMime = $mime;
        }

        if ($texto === '' && $archivoBase64 === null) {
            return [
                'valid'   => false,
                'message' => 'Escribe/dicta la instrucción de producción o adjunta una foto o PDF del parte diario.',
                'data'    => [],
            ];
        }

        return [
            'valid'   => true,
            'message' => '',
            'data'    => [
                'texto'          => $texto,
                'archivo_base64' => $archivoBase64,
                'archivo_mime'   => $archivoMime,
            ],
        ];
    }
}
