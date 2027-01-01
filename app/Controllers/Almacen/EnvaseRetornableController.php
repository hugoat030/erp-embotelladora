<?php

declare(strict_types=1);

namespace App\Controllers\Almacen;

use App\Core\Response;
use App\Core\View;
use App\Services\Almacen\EnvaseRetornableService;
use App\Services\Seguridad\AuditLogger;
use App\Validators\Almacen\EnvaseRetornableValidator;
use Throwable;

class EnvaseRetornableController
{
    public const EVENTOS_AJUSTE_ESTADO = [
        'LAVADO',
        'MARCAR_DANADO',
        'BAJA_DANADOS',
    ];
    public function index(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $usuarioId = (int) ($_SESSION['user_id'] ?? 0);
        $service = new EnvaseRetornableService();

        View::renderWithLayout('almacen/envases', [
            'pageTitle'           => 'Envases Retornables',
            'breadcrumbs'         => [
                ['etiqueta' => 'Almacén'],
                ['etiqueta' => 'Envases Retornables'],
            ],
            'almacenesPermitidos' => $service->obtenerAlmacenesPermitidos($usuarioId, $empresaId),
            'eventosMeta'         => EnvaseRetornableService::EVENTO_META,
            'pageStyles'          => ['/assets/css/almacen/almacen.css'],
            'pageScripts'         => ['/assets/js/almacen/envases.js'],
        ]);
    }

    public function listarAlmacen(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $usuarioId = (int) ($_SESSION['user_id'] ?? 0);
        $page = (int) ($_GET['page'] ?? 1);
        $perPage = (int) ($_GET['per_page'] ?? 25);
        $filtros = [
            'q'          => (string) ($_GET['q'] ?? ''),
            'almacen_id' => (int) ($_GET['almacen_id'] ?? 0),
        ];

        try {
            $res = (new EnvaseRetornableService())->listarSaldosAlmacen($empresaId, $usuarioId, $filtros, $page, $perPage);
            Response::json(true, 'Saldos de envases obtenidos.', [
                'items'   => $res['items'],
                'resumen' => $res['resumen'],
            ], [], $res['meta']);
        } catch (Throwable $e) {
            $this->logError('Error al listar saldos de envases: ' . $e->getMessage());
            Response::json(false, 'No se pudieron obtener los saldos de envases.', [], [], null, 500);
        }
    }

    public function listarTerceros(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $page = (int) ($_GET['page'] ?? 1);
        $perPage = (int) ($_GET['per_page'] ?? 25);
        $filtros = [
            'q'               => (string) ($_GET['q'] ?? ''),
            'solo_pendientes' => !isset($_GET['solo_pendientes']) || filter_var($_GET['solo_pendientes'], FILTER_VALIDATE_BOOLEAN),
        ];

        try {
            $res = (new EnvaseRetornableService())->listarSaldosTerceros($empresaId, $filtros, $page, $perPage);
            Response::json(true, 'Cuenta corriente de envases obtenida.', [
                'items' => $res['items'],
            ], [], $res['meta']);
        } catch (Throwable $e) {
            $this->logError('Error al listar envases en terceros: ' . $e->getMessage());
            Response::json(false, 'No se pudo consultar la cuenta corriente de envases.', [], [], null, 500);
        }
    }

    public function listarMovimientos(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $usuarioId = (int) ($_SESSION['user_id'] ?? 0);
        $page = (int) ($_GET['page'] ?? 1);
        $perPage = (int) ($_GET['per_page'] ?? 25);
        $filtros = [
            'q'           => (string) ($_GET['q'] ?? ''),
            'almacen_id'  => (int) ($_GET['almacen_id'] ?? 0),
            'tipo_evento' => (string) ($_GET['tipo_evento'] ?? ''),
        ];

        try {
            $res = (new EnvaseRetornableService())->listarMovimientos($empresaId, $usuarioId, $filtros, $page, $perPage);
            Response::json(true, 'Historial de envases obtenido.', [
                'items' => $res['items'],
            ], [], $res['meta']);
        } catch (Throwable $e) {
            $this->logError('Error al listar historial de envases: ' . $e->getMessage());
            Response::json(false, 'No se pudo obtener el historial de envases.', [], [], null, 500);
        }
    }

    public function registrar(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $usuarioId = (int) ($_SESSION['user_id'] ?? 0);
        $input = $this->obtenerEntradaJsonOForm();

        $val = (new EnvaseRetornableValidator())->validateEvento($input);
        if (!$val['valid']) {
            Response::json(false, $val['message'] ?? 'Revisa los datos ingresados.', [], $val['errors'], null, 422);
        }

        $tipoEvento = (string) ($val['data']['tipo_evento'] ?? '');
        $esAjusteEstado = in_array($tipoEvento, self::EVENTOS_AJUSTE_ESTADO, true);
        $permisoRequerido = $esAjusteEstado ? 'almacen.envases.editar' : 'almacen.envases.crear';

        if (!$this->tienePermiso($permisoRequerido)) {
            (new AuditLogger())->registrar(
                'ACCESO_DENEGADO',
                'seguridad',
                $usuarioId > 0 ? $usuarioId : null,
                null,
                [
                    'usuario'           => (string) ($_SESSION['user_usuario'] ?? ''),
                    'metodo'            => 'POST',
                    'ruta'              => '/almacen/envases/registrar',
                    'tipo_evento'       => $tipoEvento,
                    'permiso_requerido' => $permisoRequerido,
                ],
                $usuarioId > 0 ? $usuarioId : null,
                $empresaId
            );
            Response::json(
                false,
                $esAjusteEstado
                    ? 'No cuentas con permiso (almacen.envases.editar) para actualizar el estado operativo de envases.'
                    : 'No cuentas con permiso (almacen.envases.crear) para registrar movimientos de envases.',
                [],
                ['tipo_evento' => 'Operación no autorizada para tu cargo.'],
                null,
                403
            );
        }

        try {
            $res = (new EnvaseRetornableService())->registrarEvento($empresaId, $usuarioId, $val['data']);
            if (!$res['ok']) {
                Response::json(false, $res['message'], [], $res['errors'], null, 422);
            }
            Response::json(true, $res['message'], $res['data'], [], null, 201);
        } catch (Throwable $e) {
            $this->logError('Error al registrar movimiento de envases: ' . $e->getMessage());
            Response::json(false, 'No se pudo registrar el movimiento de envases.', [], [], null, 500);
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

    private function tienePermiso(string $permiso): bool
    {
        if (isset($_SESSION['user_permissions']) && is_array($_SESSION['user_permissions'])) {
            return in_array($permiso, $_SESSION['user_permissions'], true);
        }

        $cargoCodigos = [];
        if (isset($_SESSION['user_cargo_codigos']) && is_array($_SESSION['user_cargo_codigos'])) {
            $cargoCodigos = array_map(static fn ($c): string => strtoupper((string) $c), $_SESSION['user_cargo_codigos']);
        } elseif (!empty($_SESSION['user_cargo_codigo'])) {
            $cargoCodigos = [strtoupper((string) $_SESSION['user_cargo_codigo'])];
        }

        return in_array('ADMIN', $cargoCodigos, true);
    }

    private function logError(string $message): void
    {
        $logDir = dirname(__DIR__, 3) . '/storage/logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0775, true);
        }
        @file_put_contents($logDir . '/app.log', sprintf('[%s] [ENVASES] %s%s', date('Y-m-d H:i:s'), $message, PHP_EOL), FILE_APPEND | LOCK_EX);
    }
}
