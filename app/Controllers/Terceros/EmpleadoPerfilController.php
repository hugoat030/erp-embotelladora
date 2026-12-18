<?php

declare(strict_types=1);

namespace App\Controllers\Terceros;

use App\Core\Response;
use App\Services\Terceros\EmpleadoPerfilService;
use App\Validators\Terceros\EmpleadoPerfilValidator;
use Throwable;

class EmpleadoPerfilController
{
    public function obtener(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $terceroId = (int) ($_GET['tercero_id'] ?? 0);

        if ($terceroId <= 0) {
            Response::json(false, 'El colaborador especificado no es válido.', [], ['tercero_id' => 'ID inválido.'], null, 422);
        }

        try {
            $res = (new EmpleadoPerfilService())->obtenerFicha($terceroId, $empresaId);
            if (!$res['ok']) {
                Response::json(false, $res['message'], [], [], null, $res['status']);
            }
            Response::json(true, $res['message'], $res['data']);
        } catch (Throwable $e) {
            $this->logError('Error al obtener ficha de empleado: ' . $e->getMessage());
            Response::json(false, 'No se pudo cargar la ficha del empleado en este momento.', [], [], null, 500);
        }
    }

    public function guardar(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $actorId = (int) ($_SESSION['user_id'] ?? 0);
        $input = $this->obtenerEntradaJsonOForm();

        $validation = (new EmpleadoPerfilValidator())->validateGuardar($input);
        if (!$validation['valid']) {
            Response::json(
                false,
                $validation['message'] ?? 'Revisa los datos de la ficha del empleado.',
                [],
                $validation['errors'],
                null,
                422
            );
        }

        try {
            $res = (new EmpleadoPerfilService())->guardarFicha($empresaId, $validation['data'], $actorId);
            if (!$res['ok']) {
                Response::json(false, $res['message'], [], $res['errors'], null, 422);
            }
            Response::json(true, $res['message'], $res['data']);
        } catch (Throwable $e) {
            $this->logError('Error al guardar ficha de empleado: ' . $e->getMessage());
            Response::json(false, 'No se pudo guardar la ficha del empleado en este momento.', [], [], null, 500);
        }
    }

    public function cumpleanosMes(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);

        try {
            $res = (new EmpleadoPerfilService())->listarCumpleanosMesActual($empresaId);
            Response::json(true, 'Cumpleaños del mes obtenidos correctamente.', $res);
        } catch (Throwable $e) {
            $this->logError('Error al obtener cumpleaños del mes: ' . $e->getMessage());
            Response::json(false, 'No se pudieron obtener los cumpleaños del mes.', [], [], null, 500);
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
        $entry = sprintf('[%s] [FICHA_EMPLEADO] %s%s', date('Y-m-d H:i:s'), $message, PHP_EOL);
        @file_put_contents($logDir . '/app.log', $entry, FILE_APPEND | LOCK_EX);
    }
}
