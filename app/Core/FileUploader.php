<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

class FileUploader
{
    /**
     * Valida y guarda una imagen subida por HTTP fuera de `public/` con nombre aleatorio seguro.
     * Valida código de subida, tamaño máximo, MIME real (`finfo_file`) y extensión permitida.
     *
     * @param array<string, mixed>  $file          Elemento de `$_FILES['campo']`.
     * @param string                $targetDir     Carpeta absoluta destino (ej. `storage/uploads/branding`).
     * @param string                $prefix        Prefijo del archivo (ej. `logo`, `fondo`, `favicon`).
     * @param array<string, string> $allowedMimes  Mapa `[mime_real => extension]` permitido.
     * @param int                   $maxBytes      Tamaño máximo en bytes.
     * @return array{ok: bool, filename: ?string, error: ?string}
     */
    public function subirImagen(
        array $file,
        string $targetDir,
        string $prefix,
        array $allowedMimes,
        int $maxBytes
    ): array {
        $errorCode = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);

        if ($errorCode === UPLOAD_ERR_NO_FILE) {
            return ['ok' => true, 'filename' => null, 'error' => null];
        }

        if ($errorCode === UPLOAD_ERR_INI_SIZE || $errorCode === UPLOAD_ERR_FORM_SIZE) {
            return ['ok' => false, 'filename' => null, 'error' => 'El archivo excede el tamaño máximo permitido.'];
        }

        if ($errorCode !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'filename' => null, 'error' => 'No se pudo completar la subida del archivo.'];
        }

        $tmpPath = (string) ($file['tmp_name'] ?? '');
        $size = (int) ($file['size'] ?? 0);

        if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
            return ['ok' => false, 'filename' => null, 'error' => 'Archivo subido inválido.'];
        }

        if ($size <= 0 || $size > $maxBytes) {
            $maxMb = round($maxBytes / (1024 * 1024), 2);
            return [
                'ok'       => false,
                'filename' => null,
                'error'    => sprintf('El archivo supera el límite permitido de %s MB.', (string) $maxMb),
            ];
        }

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo === false) {
            throw new RuntimeException('No se pudo inicializar finfo para validar MIME.');
        }

        $mimeReal = (string) finfo_file($finfo, $tmpPath);
        finfo_close($finfo);

        if (!isset($allowedMimes[$mimeReal])) {
            $exts = implode(', ', array_unique(array_map('strtoupper', array_values($allowedMimes))));
            return [
                'ok'       => false,
                'filename' => null,
                'error'    => sprintf('Formato no permitido. Usa únicamente: %s.', $exts),
            ];
        }

        $ext = $allowedMimes[$mimeReal];

        // Verificación adicional de imagen raster válida para PNG/JPG/WEBP
        if (in_array($ext, ['png', 'jpg', 'webp'], true)) {
            $imgInfo = @getimagesize($tmpPath);
            if ($imgInfo === false) {
                return ['ok' => false, 'filename' => null, 'error' => 'El archivo no corresponde a una imagen válida.'];
            }
        }

        if (!is_dir($targetDir) && !@mkdir($targetDir, 0775, true) && !is_dir($targetDir)) {
            throw new RuntimeException('No se pudo crear el directorio de almacenamiento.');
        }

        $safePrefix = preg_replace('/[^a-z0-9_-]/i', '', $prefix) ?: 'file';
        $filename = sprintf('%s_%s.%s', strtolower($safePrefix), bin2hex(random_bytes(12)), $ext);
        $destination = rtrim($targetDir, '/\\') . DIRECTORY_SEPARATOR . $filename;

        if (!move_uploaded_file($tmpPath, $destination)) {
            return ['ok' => false, 'filename' => null, 'error' => 'No se pudo guardar el archivo en el servidor.'];
        }

        return ['ok' => true, 'filename' => $filename, 'error' => null];
    }

    /**
     * Valida y guarda un documento o imagen de evidencia (PDF, JPG, PNG, WEBP) fuera de `public/`.
     *
     * @param array<string, mixed>  $file
     * @param string                $targetDir
     * @param string                $prefix
     * @param array<string, string> $allowedMimes
     * @param int                   $maxBytes
     * @return array{ok: bool, filename: ?string, mime_type: ?string, size: int, original_name: ?string, error: ?string}
     */
    public function subirDocumento(
        array $file,
        string $targetDir,
        string $prefix,
        array $allowedMimes,
        int $maxBytes
    ): array {
        $errorCode = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);

        if ($errorCode === UPLOAD_ERR_NO_FILE) {
            return ['ok' => false, 'filename' => null, 'mime_type' => null, 'size' => 0, 'original_name' => null, 'error' => 'Selecciona un archivo para subir.'];
        }
        if ($errorCode === UPLOAD_ERR_INI_SIZE || $errorCode === UPLOAD_ERR_FORM_SIZE) {
            return ['ok' => false, 'filename' => null, 'mime_type' => null, 'size' => 0, 'original_name' => null, 'error' => 'El archivo excede el tamaño máximo permitido.'];
        }
        if ($errorCode !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'filename' => null, 'mime_type' => null, 'size' => 0, 'original_name' => null, 'error' => 'No se pudo completar la subida del archivo.'];
        }

        $tmpPath = (string) ($file['tmp_name'] ?? '');
        $size = (int) ($file['size'] ?? 0);
        $originalName = basename(trim((string) ($file['name'] ?? 'documento')));
        if ($originalName === '') {
            $originalName = 'documento';
        }

        if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
            return ['ok' => false, 'filename' => null, 'mime_type' => null, 'size' => 0, 'original_name' => null, 'error' => 'Archivo subido inválido.'];
        }

        if ($size <= 0 || $size > $maxBytes) {
            $maxMb = round($maxBytes / (1024 * 1024), 2);
            return [
                'ok'            => false,
                'filename'      => null,
                'mime_type'     => null,
                'size'          => $size,
                'original_name' => $originalName,
                'error'         => sprintf('El archivo supera el límite permitido de %s MB.', (string) $maxMb),
            ];
        }

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo === false) {
            throw new RuntimeException('No se pudo inicializar finfo para validar MIME.');
        }
        $mimeReal = (string) finfo_file($finfo, $tmpPath);
        finfo_close($finfo);

        if (!isset($allowedMimes[$mimeReal])) {
            $exts = implode(', ', array_unique(array_map('strtoupper', array_values($allowedMimes))));
            return [
                'ok'            => false,
                'filename'      => null,
                'mime_type'     => $mimeReal,
                'size'          => $size,
                'original_name' => $originalName,
                'error'         => sprintf('Formato no permitido. Usa únicamente: %s.', $exts),
            ];
        }

        $ext = $allowedMimes[$mimeReal];
        if (in_array($ext, ['png', 'jpg', 'jpeg', 'webp'], true) && @getimagesize($tmpPath) === false) {
            return ['ok' => false, 'filename' => null, 'mime_type' => $mimeReal, 'size' => $size, 'original_name' => $originalName, 'error' => 'El archivo no corresponde a una imagen válida.'];
        }

        if (!is_dir($targetDir) && !@mkdir($targetDir, 0775, true) && !is_dir($targetDir)) {
            throw new RuntimeException('No se pudo crear el directorio de almacenamiento.');
        }

        $safePrefix = preg_replace('/[^a-z0-9_-]/i', '', $prefix) ?: 'doc';
        $filename = sprintf('%s_%s.%s', strtolower($safePrefix), bin2hex(random_bytes(12)), $ext);
        $destination = rtrim($targetDir, '/\\') . DIRECTORY_SEPARATOR . $filename;

        if (!move_uploaded_file($tmpPath, $destination)) {
            return ['ok' => false, 'filename' => null, 'mime_type' => $mimeReal, 'size' => $size, 'original_name' => $originalName, 'error' => 'No se pudo guardar el archivo en el servidor.'];
        }

        return [
            'ok'            => true,
            'filename'      => $filename,
            'mime_type'     => $mimeReal,
            'size'          => $size,
            'original_name' => mb_substr($originalName, 0, 180),
            'error'         => null,
        ];
    }

    /**
     * Elimina de forma segura un archivo dentro de una carpeta permitida (sin traversal).
     */
    public function eliminar(string $targetDir, ?string $filename): void
    {
        if ($filename === null || trim($filename) === '') {
            return;
        }

        $safeName = basename($filename);
        $fullPath = rtrim($targetDir, '/\\') . DIRECTORY_SEPARATOR . $safeName;
        if (is_file($fullPath)) {
            @unlink($fullPath);
        }
    }
}
