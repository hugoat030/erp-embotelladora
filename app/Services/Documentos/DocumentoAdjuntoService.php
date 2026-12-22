<?php

declare(strict_types=1);

namespace App\Services\Documentos;

use App\Core\Database;
use App\Core\FileUploader;
use App\Repositories\Documentos\DocumentoAdjuntoRepository;
use App\Services\Seguridad\AuditLogger;
use PDO;

class DocumentoAdjuntoService
{
    public const ENTIDADES_VALIDAS = ['COMPRA', 'VENTA'];

    public const TIPOS_DOCUMENTO = [
        'FACTURA'       => 'Factura / Boleta',
        'GUIA_REMISION' => 'Guía de Remisión',
        'VOUCHER_PAGO'  => 'Voucher / Constancia de Pago',
        'COMPROBANTE'   => 'Comprobante / Evidencia',
        'OTRO'          => 'Otro documento',
    ];

    public const ALLOWED_MIMES = [
        'application/pdf' => 'pdf',
        'image/jpeg'      => 'jpg',
        'image/png'       => 'png',
        'image/webp'      => 'webp',
    ];

    public const MAX_BYTES = 5242880; // 5 MB

    private PDO $pdo;
    private DocumentoAdjuntoRepository $repository;
    private FileUploader $uploader;
    private AuditLogger $auditLogger;
    private string $storageBase;

    public function __construct(
        ?DocumentoAdjuntoRepository $repository = null,
        ?FileUploader $uploader = null,
        ?AuditLogger $auditLogger = null,
        ?PDO $pdo = null
    ) {
        $this->pdo = $pdo ?? Database::getConnection();
        $this->repository = $repository ?? new DocumentoAdjuntoRepository($this->pdo);
        $this->uploader = $uploader ?? new FileUploader();
        $this->auditLogger = $auditLogger ?? new AuditLogger();
        $this->storageBase = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'uploads';
    }

    /**
     * @return array{ok: bool, message: string, data: array<int, array<string, mixed>>}
     */
    public function listar(int $empresaId, string $entidadTipo, int $entidadId): array
    {
        $tipo = strtoupper(trim($entidadTipo));
        if (!in_array($tipo, self::ENTIDADES_VALIDAS, true) || $entidadId <= 0) {
            return ['ok' => false, 'message' => 'Entidad inválida para consultar adjuntos.', 'data' => []];
        }

        if (!$this->repository->existeEntidad($empresaId, $tipo, $entidadId)) {
            return ['ok' => false, 'message' => 'El documento solicitado no existe.', 'data' => []];
        }

        $rows = $this->repository->listarPorEntidad($empresaId, $tipo, $entidadId);
        $items = array_map(static function (array $r): array {
            $mime = (string) $r['mime_type'];
            return [
                'id'              => (int) $r['id'],
                'entidad_tipo'    => (string) $r['entidad_tipo'],
                'entidad_id'      => (int) $r['entidad_id'],
                'tipo_documento'  => (string) $r['tipo_documento'],
                'tipo_etiqueta'   => self::TIPOS_DOCUMENTO[(string) $r['tipo_documento']] ?? (string) $r['tipo_documento'],
                'nombre_original' => (string) $r['nombre_original'],
                'mime_type'       => $mime,
                'es_imagen'       => str_starts_with($mime, 'image/'),
                'es_pdf'          => $mime === 'application/pdf',
                'tamano_bytes'    => (int) $r['tamano_bytes'],
                'created_at'      => (string) $r['created_at'],
                'actor_nombre'    => trim((string) ($r['actor_nombre'] ?? $r['actor_usuario'] ?? '')),
            ];
        }, $rows);

        return ['ok' => true, 'message' => 'Adjuntos obtenidos.', 'data' => $items];
    }

    /**
     * @param array<string, mixed> $file
     * @return array{ok: bool, message: string, data: array<string, mixed>}
     */
    public function subir(
        int $empresaId,
        int $usuarioId,
        string $entidadTipo,
        int $entidadId,
        string $tipoDocumento,
        array $file
    ): array {
        $tipo = strtoupper(trim($entidadTipo));
        if (!in_array($tipo, self::ENTIDADES_VALIDAS, true) || $entidadId <= 0) {
            return ['ok' => false, 'message' => 'Entidad inválida para adjuntar archivos.', 'data' => []];
        }
        if (!$this->repository->existeEntidad($empresaId, $tipo, $entidadId)) {
            return ['ok' => false, 'message' => 'El documento destino no existe.', 'data' => []];
        }

        $tipoDoc = strtoupper(trim($tipoDocumento));
        if (!isset(self::TIPOS_DOCUMENTO[$tipoDoc])) {
            $tipoDoc = 'COMPROBANTE';
        }

        $subDir = $tipo === 'COMPRA' ? 'compras' : 'ventas';
        $targetDir = $this->storageBase . DIRECTORY_SEPARATOR . $subDir;
        $prefix = strtolower($tipo) . '_' . $entidadId;

        $up = $this->uploader->subirDocumento($file, $targetDir, $prefix, self::ALLOWED_MIMES, self::MAX_BYTES);
        if (!$up['ok'] || $up['filename'] === null) {
            return ['ok' => false, 'message' => $up['error'] ?? 'No se pudo subir el archivo.', 'data' => []];
        }

        $rutaRel = $subDir . '/' . $up['filename'];
        $adjId = $this->repository->crear([
            'empresa_id'      => $empresaId,
            'entidad_tipo'    => $tipo,
            'entidad_id'      => $entidadId,
            'tipo_documento'  => $tipoDoc,
            'nombre_original' => $up['original_name'] ?? $up['filename'],
            'nombre_archivo'  => $up['filename'],
            'ruta_relativa'   => $rutaRel,
            'mime_type'       => $up['mime_type'] ?? 'application/octet-stream',
            'tamano_bytes'    => $up['size'],
            'usuario_id'      => $usuarioId,
        ]);

        $this->auditLogger->registrar(
            'SUBIR_ADJUNTO',
            'documento_adjuntos',
            $adjId,
            null,
            [
                'entidad_tipo'    => $tipo,
                'entidad_id'      => $entidadId,
                'tipo_documento'  => $tipoDoc,
                'nombre_original' => $up['original_name'] ?? $up['filename'],
                'tamano_bytes'    => $up['size'],
            ],
            $usuarioId,
            $empresaId
        );

        return [
            'ok'      => true,
            'message' => 'Archivo adjuntado correctamente.',
            'data'    => ['id' => $adjId],
        ];
    }

    /**
     * @return array{ok: bool, message?: string, path?: string, mime?: string, nombre?: string}
     */
    public function obtenerParaLectura(int $id, int $empresaId): array
    {
        $row = $this->repository->buscarPorId($id, $empresaId);
        if ($row === null) {
            return ['ok' => false, 'message' => 'El archivo adjunto no existe.'];
        }

        $subDir = ((string) $row['entidad_tipo']) === 'COMPRA' ? 'compras' : 'ventas';
        $safeFile = basename((string) $row['nombre_archivo']);
        $fullPath = $this->storageBase . DIRECTORY_SEPARATOR . $subDir . DIRECTORY_SEPARATOR . $safeFile;

        if (!is_file($fullPath)) {
            return ['ok' => false, 'message' => 'El archivo físico ya no se encuentra en el servidor.'];
        }

        return [
            'ok'     => true,
            'path'   => $fullPath,
            'mime'   => (string) $row['mime_type'],
            'nombre' => (string) $row['nombre_original'],
        ];
    }

    /**
     * @return array{ok: bool, message: string}
     */
    public function eliminar(int $id, int $empresaId, int $usuarioId): array
    {
        $row = $this->repository->buscarPorId($id, $empresaId);
        if ($row === null) {
            return ['ok' => false, 'message' => 'El archivo adjunto no existe o ya fue eliminado.'];
        }

        $this->repository->eliminarLogico($id, $empresaId);

        $subDir = ((string) $row['entidad_tipo']) === 'COMPRA' ? 'compras' : 'ventas';
        $targetDir = $this->storageBase . DIRECTORY_SEPARATOR . $subDir;
        $this->uploader->eliminar($targetDir, (string) $row['nombre_archivo']);

        $this->auditLogger->registrar(
            'ELIMINAR_ADJUNTO',
            'documento_adjuntos',
            $id,
            [
                'entidad_tipo'    => $row['entidad_tipo'],
                'entidad_id'      => (int) $row['entidad_id'],
                'nombre_original' => $row['nombre_original'],
            ],
            ['eliminado_logico' => true],
            $usuarioId,
            $empresaId
        );

        return ['ok' => true, 'message' => 'Archivo adjunto eliminado correctamente.'];
    }
}
