<?php

declare(strict_types=1);

namespace App\Controllers\Almacen;

use App\Core\Response;
use App\Core\View;
use App\Services\Almacen\KardexService;
use App\Services\Seguridad\AuditLogger;
use App\Validators\Almacen\KardexValidator;
use Throwable;

class KardexController
{
    public function index(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $usuarioId = (int) ($_SESSION['user_id'] ?? 0);
        $service = new KardexService();

        View::renderWithLayout('almacen/kardex', [
            'pageTitle'           => 'Kardex Transaccional',
            'breadcrumbs'         => [
                ['etiqueta' => 'Almacén'],
                ['etiqueta' => 'Kardex'],
            ],
            'almacenesPermitidos' => $service->obtenerAlmacenesPermitidos($usuarioId, $empresaId),
            'tiposOperacion'      => KardexService::TIPO_OPERACION_META,
            'subtiposSugeridos'   => KardexService::SUBTIPOS_SUGERIDOS,
            'pageStyles'          => ['/assets/css/almacen/almacen.css'],
            'pageScripts'         => ['/assets/js/almacen/kardex.js'],
        ]);
    }

    public function listar(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $usuarioId = (int) ($_SESSION['user_id'] ?? 0);
        $page = (int) ($_GET['page'] ?? 1);
        $perPage = (int) ($_GET['per_page'] ?? 25);
        $filtros = [
            'q'              => (string) ($_GET['q'] ?? ''),
            'tipo_operacion' => (string) ($_GET['tipo_operacion'] ?? ''),
            'almacen_id'     => (int) ($_GET['almacen_id'] ?? 0),
            'item_id'        => (int) ($_GET['item_id'] ?? 0),
            'estado'         => (string) ($_GET['estado'] ?? ''),
            'fecha_desde'    => (string) ($_GET['fecha_desde'] ?? ''),
            'fecha_hasta'    => (string) ($_GET['fecha_hasta'] ?? ''),
        ];

        try {
            $res = (new KardexService())->listarPaginado($empresaId, $usuarioId, $filtros, $page, $perPage);
            Response::json(true, 'Movimientos de Kardex obtenidos correctamente.', [
                'items'   => $res['items'],
                'resumen' => $res['resumen'],
            ], [], $res['meta']);
        } catch (Throwable $e) {
            $this->logError('Error al listar Kardex: ' . $e->getMessage());
            Response::json(false, 'No se pudo consultar el historial de Kardex.', [], [], null, 500);
        }
    }

    public function detalle(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $usuarioId = (int) ($_SESSION['user_id'] ?? 0);
        $id = (int) ($_GET['id'] ?? 0);

        if ($id <= 0) {
            Response::json(false, 'Documento inválido.', [], [], null, 422);
        }

        try {
            $res = (new KardexService())->obtenerDetalle($id, $empresaId, $usuarioId);
            if (!$res['ok']) {
                Response::json(false, $res['message'], [], [], null, 404);
            }
            Response::json(true, $res['message'], $res['data']);
        } catch (Throwable $e) {
            $this->logError('Error al obtener detalle Kardex: ' . $e->getMessage());
            Response::json(false, 'No se pudo cargar el detalle del documento.', [], [], null, 500);
        }
    }

    public function registrar(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $usuarioId = (int) ($_SESSION['user_id'] ?? 0);
        $input = $this->obtenerEntradaJsonOForm();

        $val = (new KardexValidator())->validateRegistrar($input);
        if (!$val['valid']) {
            Response::json(false, $val['message'] ?? 'Revisa los datos del movimiento.', [], $val['errors'], null, 422);
        }

        $tipoOp = (string) ($val['data']['tipo_operacion'] ?? '');
        $esAjuste = in_array($tipoOp, ['AJUSTE_POSITIVO', 'AJUSTE_NEGATIVO'], true);
        $permisoRequerido = $esAjuste ? 'almacen.kardex.ajustar' : 'almacen.kardex.crear';

        if (!$this->tienePermiso($permisoRequerido)) {
            (new AuditLogger())->registrar(
                'ACCESO_DENEGADO',
                'seguridad',
                $usuarioId,
                null,
                [
                    'usuario'           => (string) ($_SESSION['user_usuario'] ?? ''),
                    'metodo'            => 'POST',
                    'ruta'              => '/almacen/kardex/registrar',
                    'tipo_operacion'    => $tipoOp,
                    'permiso_requerido' => $permisoRequerido,
                ],
                $usuarioId,
                $empresaId
            );
            Response::json(
                false,
                $esAjuste
                    ? 'No cuentas con permiso (almacen.kardex.ajustar) para registrar ajustes o mermas de inventario.'
                    : 'No cuentas con permiso (almacen.kardex.crear) para registrar movimientos de Kardex.',
                [],
                ['tipo_operacion' => 'Operación no autorizada para tu cargo.'],
                null,
                403
            );
        }

        try {
            $res = (new KardexService())->registrarMovimiento($empresaId, $usuarioId, $val['data']);
            if (!$res['ok']) {
                Response::json(false, $res['message'], [], $res['errors'], null, 422);
            }
            Response::json(true, $res['message'], $res['data'], [], null, 201);
        } catch (Throwable $e) {
            $this->logError('Error al registrar Kardex: ' . $e->getMessage());
            Response::json(false, 'No se pudo procesar el movimiento de Kardex.', [], [], null, 500);
        }
    }

    public function anular(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $usuarioId = (int) ($_SESSION['user_id'] ?? 0);
        $input = $this->obtenerEntradaJsonOForm();

        $val = (new KardexValidator())->validateAnular($input);
        if (!$val['valid']) {
            Response::json(false, $val['message'] ?? 'Datos de anulación inválidos.', [], $val['errors'], null, 422);
        }

        try {
            $res = (new KardexService())->anularDocumento($empresaId, $usuarioId, $val['data']['id'], $val['data']['motivo']);
            if (!$res['ok']) {
                Response::json(false, $res['message'], [], [], null, 422);
            }
            Response::json(true, $res['message'], $res['data']);
        } catch (Throwable $e) {
            $this->logError('Error al anular documento Kardex: ' . $e->getMessage());
            Response::json(false, 'No se pudo anular el documento de Kardex.', [], [], null, 500);
        }
    }

    private function tienePermiso(string $permiso): bool
    {
        if (isset($_SESSION['user_permissions']) && is_array($_SESSION['user_permissions'])) {
            return in_array($permiso, $_SESSION['user_permissions'], true);
        }
        $cargo = strtoupper((string) ($_SESSION['user_cargo_codigo'] ?? ''));
        return $cargo === 'ADMIN';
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
        @file_put_contents($logDir . '/app.log', sprintf('[%s] [KARDEX] %s%s', date('Y-m-d H:i:s'), $message, PHP_EOL), FILE_APPEND | LOCK_EX);
    }
}
