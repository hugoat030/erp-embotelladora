<?php

declare(strict_types=1);

namespace App\Validators\Compras;

use finfo;

/**
 * Valida las entradas del asistente IA de Compras (texto pegado y/o captura/PDF de comprobante o guía).
 * Nunca almacena el archivo en disco ni en base de datos.
 */
class CompraIAValidator
{
    private const MAX_TEXT_LENGTH = 4000;

    /** @var array<string, string> */
    private const ALLOWED_MIME_EXT = [
        'image/jpeg'      => 'jpg',
        'image/png'       => 'png',
        'image/webp'      => 'webp',
        'application/pdf' => 'pdf',
    ];

    /**
     * @param array<string, mixed>      $input
     * @param array<string, mixed>|null $file  Elemento de $_FILES['imagen'] si se adjuntó.
     * @return array{
     *     ok: bool,
     *     message: string,
     *     errors: array<string, string>,
     *     data: array{
     *         texto: string,
     *         imagen_base64: ?string,
     *         imagen_mime: ?string
     *     }
     * }
     */
    public function validarExtraccion(array $input, ?array $file, int $maxImageMb = 4): array
    {
        $errors = [];
        $texto = trim((string) ($input['texto'] ?? ''));
        $maxBytes = max(1, $maxImageMb) * 1024 * 1024;

        if (mb_strlen($texto) > self::MAX_TEXT_LENGTH) {
            $errors['texto'] = sprintf('El texto no debe superar los %d caracteres.', self::MAX_TEXT_LENGTH);
        }

        $imagenBase64 = null;
        $imagenMime = null;
        $tieneArchivo = is_array($file)
            && isset($file['error'])
            && (int) $file['error'] !== UPLOAD_ERR_NO_FILE;

        if ($tieneArchivo) {
            $uploadError = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
            if ($uploadError !== UPLOAD_ERR_OK) {
                $errors['imagen'] = match ($uploadError) {
                    UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => sprintf('El archivo excede el tamaño máximo permitido (%d MB).', $maxImageMb),
                    UPLOAD_ERR_PARTIAL                        => 'El archivo se subió de forma incompleta. Intenta nuevamente.',
                    default                                   => 'No se pudo procesar el archivo adjunto.',
                };
            } else {
                $tmpPath = (string) ($file['tmp_name'] ?? '');
                $size = (int) ($file['size'] ?? 0);

                if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
                    $errors['imagen'] = 'Archivo inválido.';
                } elseif ($size <= 0 || $size > $maxBytes) {
                    $errors['imagen'] = sprintf('El archivo debe pesar entre 1 byte y %d MB.', $maxImageMb);
                } else {
                    $finfo = new finfo(FILEINFO_MIME_TYPE);
                    $mimeReal = (string) ($finfo->file($tmpPath) ?: '');

                    if (!array_key_exists($mimeReal, self::ALLOWED_MIME_EXT)) {
                        $errors['imagen'] = 'Formato no permitido. Usa JPG, PNG, WEBP o PDF.';
                    } else {
                        $raw = @file_get_contents($tmpPath);
                        if ($raw === false || $raw === '') {
                            $errors['imagen'] = 'No se pudo leer el contenido del archivo.';
                        } else {
                            $imagenMime = $mimeReal;
                            $imagenBase64 = base64_encode($raw);
                        }
                    }
                }
            }
        }

        if ($texto === '' && $imagenBase64 === null && !isset($errors['imagen'])) {
            $errors['texto'] = 'Pega el texto de la orden/factura o adjunta una captura o PDF.';
        }

        $ok = $errors === [];

        return [
            'ok'      => $ok,
            'message' => $ok ? 'OK' : (string) reset($errors),
            'errors'  => $errors,
            'data'    => [
                'texto'         => $texto,
                'imagen_base64' => $imagenBase64,
                'imagen_mime'   => $imagenMime,
            ],
        ];
    }
}
