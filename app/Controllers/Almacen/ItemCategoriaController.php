<?php

declare(strict_types=1);

namespace App\Controllers\Almacen;

use App\Core\Response;
use App\Services\Almacen\ItemCategoriaService;
use App\Validators\Almacen\ItemCategoriaValidator;
use Throwable;

class ItemCategoriaController
{
    public function listar(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        try {
            $items = (new ItemCategoriaService())->listarTodas($empresaId);
            Response::json(true, 'Categorías obtenidas correctamente.', ['items' => $items]);
        } catch (Throwable $e) {
            $this->logError('Error al listar categorías: ' . $e->getMessage());
            Response::json(false, 'No se pudieron cargar las categorías.', [], [], null, 500);
        }
    }

    public function crear(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $actorId = (int) ($_SESSION['user_id'] ?? 0);
        $input = $this->obtenerEntradaJsonOForm();

        $val = (new ItemCategoriaValidator())->validateGuardar($input, false);
        if (!$val['valid']) {
            Response::json(false, $val['message'] ?? 'Revisa los datos ingresados.', [], $val['errors'], null, 422);
        }

        try {
            $res = (new ItemCategoriaService())->crear($empresaId, $val['data'], $actorId);
            if (!$res['ok']) {
                Response::json(false, $res['message'], [], $res['errors'], null, 422);
            }
            Response::json(true, $res['message'], $res['data'], [], null, 201);
        } catch (Throwable $e) {
            $this->logError('Error al crear categoría: ' . $e->getMessage());
            Response::json(false, 'No se pudo registrar la categoría.', [], [], null, 500);
        }
    }

    public function editar(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $actorId = (int) ($_SESSION['user_id'] ?? 0);
        $input = $this->obtenerEntradaJsonOForm();

        $val = (new ItemCategoriaValidator())->validateGuardar($input, true);
        if (!$val['valid']) {
            Response::json(false, $val['message'] ?? 'Revisa los datos ingresados.', [], $val['errors'], null, 422);
        }

        try {
            $res = (new ItemCategoriaService())->editar($empresaId, $val['data'], $actorId);
            if (!$res['ok']) {
                Response::json(false, $res['message'], [], $res['errors'], null, 422);
            }
            Response::json(true, $res['message'], $res['data']);
        } catch (Throwable $e) {
            $this->logError('Error al editar categoría: ' . $e->getMessage());
            Response::json(false, 'No se pudo actualizar la categoría.', [], [], null, 500);
        }
    }

    public function eliminar(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $actorId = (int) ($_SESSION['user_id'] ?? 0);
        $input = $this->obtenerEntradaJsonOForm();

        $val = (new ItemCategoriaValidator())->validateId($input);
        if (!$val['valid']) {
            Response::json(false, $val['message'] ?? 'Datos inválidos.', [], $val['errors'], null, 422);
        }

        try {
            $res = (new ItemCategoriaService())->eliminar($empresaId, $val['data']['id'], $actorId);
            if (!$res['ok']) {
                Response::json(false, $res['message'], [], [], null, 422);
            }
            Response::json(true, $res['message'], $res['data']);
        } catch (Throwable $e) {
            $this->logError('Error al eliminar categoría: ' . $e->getMessage());
            Response::json(false, 'No se pudo eliminar la categoría.', [], [], null, 500);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function obtenerEntradaJsonOForm(): array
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
        @file_put_contents($logDir . '/app.log', sprintf('[%s] [CATEGORIAS] %s%s', date('Y-m-d H:i:s'), $message, PHP_EOL), FILE_APPEND | LOCK_EX);
    }
}
