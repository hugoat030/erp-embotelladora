<?php

declare(strict_types=1);

namespace App\Controllers\Documentos;

use App\Core\Response;
use App\Services\Documentos\DocumentoAdjuntoService;
use Throwable;

class DocumentoAdjuntoController
{
    public function listar(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $entidadTipo = (string) ($_GET['entidad_tipo'] ?? '');
        $entidadId = (int) ($_GET['entidad_id'] ?? 0);

        try {
            $res = (new DocumentoAdjuntoService())->listar($empresaId, $entidadTipo, $entidadId);
            if (!$res['ok']) {
                Response::json(false, $res['message'], [], [], null, 422);
            }
            Response::json(true, $res['message'], ['items' => $res['data']]);
        } catch (Throwable $e) {
            $this->logError('Error al listar adjuntos: ' . $e->getMessage());
            Response::json(false, 'No se pudieron obtener los documentos adjuntos.', [], [], null, 500);
        }
    }

    public function subir(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $usuarioId = (int) ($_SESSION['user_id'] ?? 0);
        $entidadTipo = (string) ($_POST['entidad_tipo'] ?? '');
        $entidadId = (int) ($_POST['entidad_id'] ?? 0);
        $tipoDoc = (string) ($_POST['tipo_documento'] ?? 'COMPROBANTE');
        $file = $_FILES['archivo'] ?? [];

        try {
            $res = (new DocumentoAdjuntoService())->subir($empresaId, $usuarioId, $entidadTipo, $entidadId, $tipoDoc, is_array($file) ? $file : []);
            if (!$res['ok']) {
                Response::json(false, $res['message'], [], [], null, 422);
            }
            Response::json(true, $res['message'], $res['data'], [], null, 201);
        } catch (Throwable $e) {
            $this->logError('Error al subir adjunto: ' . $e->getMessage());
            Response::json(false, 'No se pudo guardar el archivo adjunto.', [], [], null, 500);
        }
    }

    public function ver(): void
    {
        $this->servirArchivo(true);
    }

    public function descargar(): void
    {
        $this->servirArchivo(false);
    }

    public function eliminar(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $usuarioId = (int) ($_SESSION['user_id'] ?? 0);
        $input = $this->obtenerPayload();
        $id = (int) ($input['id'] ?? 0);

        if ($id <= 0) {
            Response::json(false, 'Identificador de adjunto inválido.', [], [], null, 422);
        }

        try {
            $res = (new DocumentoAdjuntoService())->eliminar($id, $empresaId, $usuarioId);
            if (!$res['ok']) {
                Response::json(false, $res['message'], [], [], null, 422);
            }
            Response::json(true, $res['message']);
        } catch (Throwable $e) {
            $this->logError('Error al eliminar adjunto: ' . $e->getMessage());
            Response::json(false, 'No se pudo eliminar el archivo adjunto.', [], [], null, 500);
        }
    }

    private function servirArchivo(bool $inline): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $id = (int) ($_GET['id'] ?? 0);

        if ($id <= 0) {
            http_response_code(422);
            echo 'Adjunto inválido.';
            return;
        }

        try {
            $res = (new DocumentoAdjuntoService())->obtenerParaLectura($id, $empresaId);
            if (!$res['ok']) {
                http_response_code(404);
                echo htmlspecialchars((string) ($res['message'] ?? 'No encontrado.'), ENT_QUOTES, 'UTF-8');
                return;
            }

            $disp = $inline ? 'inline' : 'attachment';
            $nombreSeguro = preg_replace('/["\r\n]/', '', (string) $res['nombre']) ?: 'archivo';
            header('Content-Type: ' . $res['mime']);
            header('Content-Disposition: ' . $disp . '; filename="' . $nombreSeguro . '"');
            header('Content-Length: ' . (string) filesize((string) $res['path']));
            header('X-Content-Type-Options: nosniff');
            header('Cache-Control: private, max-age=300');
            readfile((string) $res['path']);
        } catch (Throwable $e) {
            $this->logError('Error al servir adjunto: ' . $e->getMessage());
            http_response_code(500);
            echo 'No se pudo abrir el archivo solicitado.';
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function obtenerPayload(): array
    {
        $contentType = (string) ($_SERVER['CONTENT_TYPE'] ?? '');
        if (str_contains($contentType, 'application/json')) {
            $raw = file_get_contents('php://input');
            $decoded = is_string($raw) ? json_decode($raw, true) : null;
            return is_array($decoded) ? $decoded : [];
        }
        return $_POST;
    }

    private function logError(string $message): void
    {
        $logDir = dirname(__DIR__, 3) . '/storage/logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0775, true);
        }
        @file_put_contents(
            $logDir . '/app.log',
            sprintf('[%s] [ADJUNTOS] %s%s', date('Y-m-d H:i:s'), $message, PHP_EOL),
            FILE_APPEND | LOCK_EX
        );
    }
}
