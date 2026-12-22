<?php

declare(strict_types=1);

namespace App\Controllers\Ventas;

use App\Core\Response;
use App\Core\View;
use App\Repositories\Terceros\TerceroRepository;
use App\Services\Ventas\VentaService;
use App\Validators\Ventas\VentaValidator;
use Throwable;

class VentaController
{
    public function index(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);$usuarioId = (int) ($_SESSION['user_id'] ?? 0);$service = new VentaService();
        $almacenes =$service->obtenerAlmacenesPermitidos($usuarioId,$empresaId);

        $clientes = [];
        try {
            $terceroRepo = new TerceroRepository();$clientesRes = $terceroRepo->paginar($empresaId,
                ['rol' => 'CLIENTE', 'estado' => 'ACTIVO'],
                1,
                500
            );
            $clientes = is_array($clientesRes['items'] ?? null) ? $clientesRes['items'] : [];
        } catch (Throwable $e) {$clientes = [];
        }

        View::renderWithLayout('ventas/index', [
            'pageTitle'           => 'Ventas a Clientes',
            'breadcrumbs'         => [
                ['etiqueta' => 'Ventas'],
                ['etiqueta' => 'Registro de Ventas'],
            ],
            'almacenesPermitidos' => $almacenes,
            'almacenes'           => $almacenes,
            'clientes'            => $clientes,
            'items'               => [],
            'tiposComprobante'    => VentaService::TIPO_COMPROBANTE_META,
            'tiposComp'           => VentaService::TIPO_COMPROBANTE_META,
            'modosIgv'            => VentaService::MODO_IGV_META,
            'csrfToken'           => (string) ($_SESSION['csrf_token'] ?? ''),
            'permisos'            => [
                'crear'     => true,
                'editar'    => true,
                'confirmar' => true,
                'anular'    => true,
                'eliminar'  => true,
                'exportar'  => true,
            ],
            'pageStyles'          => ['/assets/css/almacen/almacen.css'],
            'pageScripts'         => ['/assets/js/ventas/ventas.js'],
        ]);
    }

    public function listar(): void
    {
        try {
            $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);$usuarioId = (int) ($_SESSION['user_id'] ?? 0);$page = max(1, (int) ($_GET['page'] ?? 1));$perPage = max(1, min(100, (int) ($_GET['per_page'] ?? 25)));$filtros = [
                'q'           => trim((string) ($_GET['q'] ?? '')),
                'estado'      => trim((string) ($_GET['estado'] ?? '')),
                'tercero_id'  => (int) ($_GET['tercero_id'] ?? 0), 'fecha_desde' => trim((string) ($_GET['fecha_desde'] ?? '')),
                'fecha_hasta' => trim((string) ($_GET['fecha_hasta'] ?? '')),
            ];

            $service = new VentaService();$res = $service->listarPaginado($empresaId, $usuarioId,$filtros, $page,$perPage);

            Response::json(
                true,
                'Ventas obtenidas.',
                $res['items'] ?? [],
                [],
                $res['meta'] ?? null,
                200
            );
        } catch (Throwable $e) {
            Response::json(
                false,
                $e->getMessage() !== '' ?$e->getMessage() : 'Error al listar ventas.',
                [],
                [],
                null,
                500
            );
        }
    }

    public function detalle(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $usuarioId = (int) ($_SESSION['user_id'] ?? 0);
        $id = (int) ($_GET['id'] ?? 0);

        if ($id <= 0) {
            Response::json(false, 'Identificador de venta inválido.', [], ['id' => 'ID inválido'], null, 422);
        }

        $service = new VentaService();$res = $service->obtenerDetalle($id, $empresaId,$usuarioId);
        $ok = (bool) ($res['ok'] ?? false);

        Response::json(
            $ok,
            (string) ($res['message'] ?? ($ok ? 'OK' : 'No encontrado')),
            $res['data'] ?? [],
            [],
            null,
            $ok ? 200 : 404
        );
    }

    public function crear(): void
    {
        $this->guardar(false);
    }

    public function editar(): void
    {
        $this->guardar(true);
    }

    private function guardar(bool $esEdicion): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $usuarioId = (int) ($_SESSION['user_id'] ?? 0);
        $input =$this->obtenerPayload();

        $validator = new VentaValidator();
        $val =$validator->validarGuardado($input,$esEdicion);
        if (!$val['ok']) {
            Response::json(
                false,
                'Revisa los campos marcados en el formulario.',
                [],
                $val['errors'] ?? [],
                null,
                422
            );
        }

        try {
            $service = new VentaService();
            $res =$service->guardarBorrador($empresaId,$usuarioId, $val['data'],$esEdicion);
            $ok = (bool) ($res['ok'] ?? false);

            Response::json(
                $ok,
                (string) ($res['message'] ?? ($ok ? 'Guardado' : 'Error')),
                $res['data'] ?? [],$res['errors'] ?? [],
                null,
                $ok ? 200 : 422
            );
        } catch (Throwable $e) {
            Response::json(false, 'Error interno al guardar la venta.', [], [], null, 500);
        }
    }

    public function confirmar(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $usuarioId = (int) ($_SESSION['user_id'] ?? 0);
        $input =$this->obtenerPayload();
        $id = (int) ($input['id'] ?? 0);

        if ($id <= 0) {
            Response::json(false, 'Identificador de venta inválido.', [], ['id' => 'ID inválido'], null, 422);
        }

        $service = new VentaService();$res = $service->confirmar($empresaId, $usuarioId,$id);
        $ok = (bool) ($res['ok'] ?? false);

        Response::json(
            $ok,
            (string) ($res['message'] ?? ($ok ? 'Confirmada' : 'Error')),
            $res['data'] ?? [],
            [],
            null,
            $ok ? 200 : 422
        );
    }

    public function anular(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $usuarioId = (int) ($_SESSION['user_id'] ?? 0);
        $input =$this->obtenerPayload();
        $id = (int) ($input['id'] ?? 0);
        $motivo = trim((string) ($input['motivo'] ?? ''));

        if ($id <= 0) {
            Response::json(false, 'Identificador de venta inválido.', [], ['id' => 'ID inválido'], null, 422);
        }
        if (mb_strlen($motivo) < 3) {
            Response::json(false, 'Indica el motivo de anulación (mínimo 3 caracteres).', [], ['motivo' => 'Motivo muy corto'], null, 422);
        }

        $service = new VentaService();
        $res =$service->anular($empresaId,$usuarioId, $id,$motivo);
        $ok = (bool) ($res['ok'] ?? false);

        Response::json(
            $ok,
            (string) ($res['message'] ?? ($ok ? 'Anulada' : 'Error')),
            $res['data'] ?? [],
            [],
            null,
            $ok ? 200 : 422
        );
    }

    public function eliminar(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $usuarioId = (int) ($_SESSION['user_id'] ?? 0);
        $input =$this->obtenerPayload();
        $id = (int) ($input['id'] ?? 0);

        if ($id <= 0) {
            Response::json(false, 'Identificador de venta inválido.', [], ['id' => 'ID inválido'], null, 422);
        }

        $service = new VentaService();$res = $service->eliminarBorrador($empresaId, $usuarioId,$id);
        $ok = (bool) ($res['ok'] ?? false);

        Response::json(
            $ok,
            (string) ($res['message'] ?? ($ok ? 'Eliminada' : 'Error')),
            $res['data'] ?? [],
            [],
            null,
            $ok ? 200 : 422
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function obtenerPayload(): array
    {
        $raw = file_get_contents('php://input');
        if (is_string($raw) &&$raw !== '') {
            $json = json_decode($raw, true);
            if (is_array($json)) {
                return $json;
            }
        }
        return $_POST;
    }
}