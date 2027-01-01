<?php

declare(strict_types=1);

namespace App\Controllers\Tesoreria;

use App\Core\Response;
use App\Core\View;
use App\Repositories\Tesoreria\ConceptoRepository;
use App\Repositories\Tesoreria\CuentaRepository;
use App\Repositories\Tesoreria\MovimientoRepository;
use App\Services\Seguridad\AuditLogger;
use App\Services\Tesoreria\CuentaService;
use App\Services\Tesoreria\TesoreriaService;
use App\Validators\Tesoreria\CuentaValidator;
use App\Validators\Tesoreria\MovimientoValidator;
use Throwable;

class TesoreriaController
{
    public function cuentas(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $cuentaRepo = new CuentaRepository();

        View::renderWithLayout('tesoreria/cuentas', [
            'pageTitle'   => 'Cajas y Cuentas Bancarias',
            'breadcrumbs' => [
                ['etiqueta' => 'Tesorería'],
                ['etiqueta' => 'Cajas y Bancos'],
            ],
            'sucursales'  => $cuentaRepo->listarSucursalesActivas($empresaId),
            'pageStyles'  => ['/assets/css/almacen/almacen.css'],
            'pageScripts' => ['/assets/js/tesoreria/cuentas.js'],
        ]);
    }

    public function listarCuentas(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $perPage = max(1, min(100, (int) ($_GET['per_page'] ?? 25)));
        $filtros = [
            'q'      => (string) ($_GET['q'] ?? ''),
            'tipo'   => (string) ($_GET['tipo'] ?? ''),
            'moneda' => (string) ($_GET['moneda'] ?? ''),
            'estado' => (string) ($_GET['estado'] ?? ''),
        ];

        try {
            $res = (new CuentaService())->listar($empresaId, $filtros, $page, $perPage);
            Response::json(true, 'Cuentas obtenidas correctamente.', [
                'items' => $res['rows'],
                'kpis'  => $res['kpis'],
            ], [], $res['meta']);
        } catch (Throwable $e) {
            $this->logError('Error al listar cuentas de tesorería: ' . $e->getMessage());
            Response::json(false, 'No se pudo obtener el listado de cuentas.', [], [], null, 500);
        }
    }

    public function obtenerCuenta(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $id = (int) ($_GET['id'] ?? 0);
        if ($id <= 0) {
            Response::json(false, 'Identificador de cuenta inválido.', [], [], null, 422);
        }

        try {
            $cuenta = (new CuentaService())->obtener($id, $empresaId);
            if ($cuenta === null) {
                Response::json(false, 'La cuenta solicitada no existe.', [], [], null, 404);
            }
            Response::json(true, 'Cuenta obtenida correctamente.', $cuenta);
        } catch (Throwable $e) {
            $this->logError('Error al obtener cuenta: ' . $e->getMessage());
            Response::json(false, 'No se pudo consultar la cuenta.', [], [], null, 500);
        }
    }

    public function crearCuenta(): void
    {
        $this->guardarCuenta(false);
    }

    public function editarCuenta(): void
    {
        $this->guardarCuenta(true);
    }

    public function estadoCuenta(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $usuarioId = (int) ($_SESSION['user_id'] ?? 0);
        $id = (int) ($_POST['id'] ?? 0);
        $estado = (string) ($_POST['estado'] ?? '');

        if ($id <= 0) {
            Response::json(false, 'Identificador de cuenta inválido.', [], [], null, 422);
        }

        try {
            $res = (new CuentaService())->cambiarEstado($id, $empresaId, $estado, $usuarioId);
            Response::json($res['ok'], $res['message'], $res['data'], [], null, $res['ok'] ? 200 : 422);
        } catch (Throwable $e) {
            $this->logError('Error al cambiar estado de cuenta: ' . $e->getMessage());
            Response::json(false, 'No se pudo cambiar el estado de la cuenta.', [], [], null, 500);
        }
    }

    public function conceptos(): void
    {
        View::renderWithLayout('tesoreria/conceptos', [
            'pageTitle'   => 'Conceptos de Tesorería',
            'breadcrumbs' => [
                ['etiqueta' => 'Tesorería'],
                ['etiqueta' => 'Conceptos'],
            ],
            'pageStyles'  => ['/assets/css/almacen/almacen.css'],
            'pageScripts' => ['/assets/js/tesoreria/conceptos.js'],
        ]);
    }

    public function listarConceptos(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $perPage = max(1, min(100, (int) ($_GET['per_page'] ?? 25)));
        $filtros = [
            'q'          => (string) ($_GET['q'] ?? ''),
            'tipo_flujo' => (string) ($_GET['tipo_flujo'] ?? ''),
            'estado'     => (string) ($_GET['estado'] ?? ''),
        ];

        try {
            $res = (new \App\Services\Tesoreria\ConceptoService())->listarPaginado($empresaId, $filtros, $page, $perPage);
            Response::json(true, 'Conceptos obtenidos correctamente.', ['items' => $res['rows']], [], $res['meta']);
        } catch (Throwable $e) {
            $this->logError('Error al listar conceptos: ' . $e->getMessage());
            Response::json(false, 'No se pudo obtener el listado de conceptos.', [], [], null, 500);
        }
    }

    public function obtenerConcepto(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $id = (int) ($_GET['id'] ?? 0);
        if ($id <= 0) {
            Response::json(false, 'Identificador de concepto inválido.', [], [], null, 422);
        }

        try {
            $res = (new \App\Services\Tesoreria\ConceptoService())->obtener($id, $empresaId);
            Response::json($res['ok'], $res['message'], $res['data'], [], null, $res['ok'] ? 200 : 404);
        } catch (Throwable $e) {
            $this->logError('Error al obtener concepto: ' . $e->getMessage());
            Response::json(false, 'No se pudo consultar el concepto.', [], [], null, 500);
        }
    }

    public function crearConcepto(): void
    {
        $this->guardarConcepto(false);
    }

    public function editarConcepto(): void
    {
        $this->guardarConcepto(true);
    }

    public function estadoConcepto(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $usuarioId = (int) ($_SESSION['user_id'] ?? 0);
        $id = (int) ($_POST['id'] ?? 0);
        $estado = (string) ($_POST['estado'] ?? '');

        if ($id <= 0) {
            Response::json(false, 'Identificador de concepto inválido.', [], [], null, 422);
        }

        try {
            $res = (new \App\Services\Tesoreria\ConceptoService())->cambiarEstado($id, $empresaId, $estado, $usuarioId);
            Response::json($res['ok'], $res['message'], $res['data'], [], null, $res['ok'] ? 200 : 422);
        } catch (Throwable $e) {
            $this->logError('Error al cambiar estado de concepto: ' . $e->getMessage());
            Response::json(false, 'No se pudo cambiar el estado del concepto.', [], [], null, 500);
        }
    }

    public function eliminarConcepto(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $usuarioId = (int) ($_SESSION['user_id'] ?? 0);
        $id = (int) ($_POST['id'] ?? 0);

        if ($id <= 0) {
            Response::json(false, 'Identificador de concepto inválido.', [], [], null, 422);
        }

        try {
            $res = (new \App\Services\Tesoreria\ConceptoService())->eliminar($id, $empresaId, $usuarioId);
            Response::json($res['ok'], $res['message'], $res['data'], [], null, $res['ok'] ? 200 : 422);
        } catch (Throwable $e) {
            $this->logError('Error al eliminar concepto: ' . $e->getMessage());
            Response::json(false, 'No se pudo eliminar el concepto.', [], [], null, 500);
        }
    }

    private function guardarConcepto(bool $esEdicion): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $usuarioId = (int) ($_SESSION['user_id'] ?? 0);
        $val = (new \App\Validators\Tesoreria\ConceptoValidator())->validarGuardar($_POST, $esEdicion);
        if (!$val['ok']) {
            Response::json(false, $val['message'] ?? 'Revisa los datos del concepto.', [], $val['errors'], null, 422);
        }

        try {
            $service = new \App\Services\Tesoreria\ConceptoService();
            $res = $esEdicion
                ? $service->editar($empresaId, $usuarioId, $val['data'])
                : $service->crear($empresaId, $usuarioId, $val['data']);
            Response::json($res['ok'], $res['message'], $res['data'], $res['errors'], null, $res['ok'] ? ($esEdicion ? 200 : 201) : 422);
        } catch (Throwable $e) {
            $this->logError('Error al guardar concepto: ' . $e->getMessage());
            Response::json(false, 'No se pudo guardar el concepto.', [], [], null, 500);
        }
    }

    public function eliminarCuenta(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $usuarioId = (int) ($_SESSION['user_id'] ?? 0);
        $id = (int) ($_POST['id'] ?? 0);

        if ($id <= 0) {
            Response::json(false, 'Identificador de cuenta inválido.', [], [], null, 422);
        }

        try {
            $res = (new CuentaService())->eliminar($id, $empresaId, $usuarioId);
            Response::json($res['ok'], $res['message'], $res['data'], [], null, $res['ok'] ? 200 : 422);
        } catch (Throwable $e) {
            $this->logError('Error al eliminar cuenta: ' . $e->getMessage());
            Response::json(false, 'No se pudo eliminar la cuenta.', [], [], null, 500);
        }
    }

    public function movimientos(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $cuentaRepo = new CuentaRepository();
        $conceptoRepo = new ConceptoRepository();

        View::renderWithLayout('tesoreria/movimientos', [
            'pageTitle'   => 'Movimientos de Caja y Bancos',
            'breadcrumbs' => [
                ['etiqueta' => 'Tesorería'],
                ['etiqueta' => 'Movimientos'],
            ],
            'cuentas'     => $cuentaRepo->listarActivas($empresaId),
            'conceptos'   => $conceptoRepo->listarActivos($empresaId),
            'pageStyles'  => ['/assets/css/almacen/almacen.css'],
            'pageScripts' => ['/assets/js/tesoreria/movimientos.js'],
        ]);
    }

    public function listarMovimientos(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $perPage = max(1, min(100, (int) ($_GET['per_page'] ?? 25)));
        $filtros = [
            'q'               => (string) ($_GET['q'] ?? ''),
            'cuenta_id'       => (int) ($_GET['cuenta_id'] ?? 0),
            'concepto_id'     => (int) ($_GET['concepto_id'] ?? 0),
            'tipo_movimiento' => (string) ($_GET['tipo_movimiento'] ?? ''),
            'metodo_pago'     => (string) ($_GET['metodo_pago'] ?? ''),
            'estado'          => (string) ($_GET['estado'] ?? ''),
            'fecha_desde'     => (string) ($_GET['fecha_desde'] ?? ''),
            'fecha_hasta'     => (string) ($_GET['fecha_hasta'] ?? ''),
        ];

        try {
            $res = (new MovimientoRepository())->listarPaginado($empresaId, $filtros, $page, $perPage);
            Response::json(true, 'Movimientos obtenidos correctamente.', [
                'items'   => $res['rows'],
                'resumen' => $res['resumen'],
            ], [], $res['meta']);
        } catch (Throwable $e) {
            $this->logError('Error al listar movimientos: ' . $e->getMessage());
            Response::json(false, 'No se pudo obtener el listado de movimientos.', [], [], null, 500);
        }
    }

    public function detalleMovimiento(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $id = (int) ($_GET['id'] ?? 0);
        if ($id <= 0) {
            Response::json(false, 'Identificador de movimiento inválido.', [], [], null, 422);
        }

        try {
            $repo = new MovimientoRepository();
            $mov = $repo->buscarPorId($id, $empresaId);
            if ($mov === null) {
                Response::json(false, 'El movimiento solicitado no existe.', [], [], null, 404);
            }
            $aplicaciones = $repo->listarAplicacionesPorMovimiento($id, $empresaId);
            Response::json(true, 'Detalle obtenido correctamente.', [
                'movimiento'   => $mov,
                'aplicaciones' => $aplicaciones,
            ]);
        } catch (Throwable $e) {
            $this->logError('Error al obtener detalle de movimiento: ' . $e->getMessage());
            Response::json(false, 'No se pudo obtener el detalle del movimiento.', [], [], null, 500);
        }
    }

    public function registrarMovimiento(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $sucursalId = (int) ($_SESSION['sucursal_id'] ?? 1);
        $usuarioId = (int) ($_SESSION['user_id'] ?? 0);
        $voucherFile = isset($_FILES['voucher']) && is_array($_FILES['voucher']) ? $_FILES['voucher'] : [];

        $val = (new MovimientoValidator())->validarManual($_POST, $voucherFile);
        if (!$val['ok']) {
            Response::json(false, 'Revisa los campos del movimiento.', [], $val['errors'], null, 422);
        }

        $voucherPath = null;
        try {
            $upload = TesoreriaService::subirVoucher($voucherFile, 'mov');
            if (!$upload['ok']) {
                Response::json(false, (string) ($upload['error'] ?? 'Voucher inválido.'), [], ['voucher' => (string) ($upload['error'] ?? 'Voucher inválido.')], null, 422);
            }
            $voucherPath = $upload['filename'];
            $val['data']['voucher_path'] = $voucherPath;

            $res = (new TesoreriaService())->registrarMovimientoManual($empresaId, $sucursalId, $usuarioId, $val['data']);
            if (!$res['ok'] || !empty($res['data']['duplicado'])) {
                TesoreriaService::eliminarVoucher($voucherPath);
            }
            Response::json($res['ok'], $res['message'], $res['data'], $res['errors'], null, $res['ok'] ? 200 : 422);
        } catch (Throwable $e) {
            TesoreriaService::eliminarVoucher($voucherPath);
            $this->logError('Error al registrar movimiento: ' . $e->getMessage());
            Response::json(false, 'Ocurrió un error al registrar el movimiento.', [], [], null, 500);
        }
    }

    public function verVoucher(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $id = (int) ($_GET['id'] ?? 0);

        if ($id <= 0) {
            http_response_code(422);
            echo 'Movimiento inválido.';
            return;
        }

        try {
            $mov = (new MovimientoRepository())->buscarPorId($id, $empresaId);
            if ($mov === null || empty($mov['voucher_path'])) {
                http_response_code(404);
                echo 'Voucher no encontrado.';
                return;
            }

            $safeName = basename((string) $mov['voucher_path']);
            $fullPath = TesoreriaService::voucherDir() . DIRECTORY_SEPARATOR . $safeName;
            if (!is_file($fullPath)) {
                http_response_code(404);
                echo 'El archivo del voucher no está disponible.';
                return;
            }

            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime = $finfo !== false ? (string) finfo_file($finfo, $fullPath) : 'application/octet-stream';
            if ($finfo !== false) {
                finfo_close($finfo);
            }
            if (!isset(TesoreriaService::VOUCHER_ALLOWED_MIMES[$mime])) {
                http_response_code(403);
                echo 'Tipo de archivo no permitido.';
                return;
            }

            header('Content-Type: ' . $mime);
            header('Content-Disposition: inline; filename="' . $safeName . '"');
            header('Content-Length: ' . (string) filesize($fullPath));
            header('X-Content-Type-Options: nosniff');
            header('Cache-Control: private, max-age=300');
            readfile($fullPath);
        } catch (Throwable $e) {
            $this->logError('Error al servir voucher: ' . $e->getMessage());
            http_response_code(500);
            echo 'No se pudo abrir el voucher solicitado.';
        }
    }

    public function anularMovimiento(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $usuarioId = (int) ($_SESSION['user_id'] ?? 0);

        $val = (new MovimientoValidator())->validarAnulacion($_POST);
        if (!$val['ok']) {
            Response::json(false, 'Debes indicar un motivo de anulación válido.', [], $val['errors'], null, 422);
        }

        try {
            $res = (new TesoreriaService())->anularMovimiento(
                $empresaId,
                $usuarioId,
                (int) $val['data']['id'],
                (string) $val['data']['motivo']
            );
            Response::json($res['ok'], $res['message'], $res['data'], [], null, $res['ok'] ? 200 : 422);
        } catch (Throwable $e) {
            $this->logError('Error al anular movimiento: ' . $e->getMessage());
            Response::json(false, 'Ocurrió un error al anular el movimiento.', [], [], null, 500);
        }
    }

    public function cxc(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $cuentaRepo = new CuentaRepository();

        View::renderWithLayout('tesoreria/cxc', [
            'pageTitle'   => 'Cuentas por Cobrar (Clientes)',
            'breadcrumbs' => [
                ['etiqueta' => 'Tesorería'],
                ['etiqueta' => 'Cuentas por Cobrar'],
            ],
            'cuentas'     => $cuentaRepo->listarActivas($empresaId),
            'pageStyles'  => ['/assets/css/almacen/almacen.css'],
            'pageScripts' => ['/assets/js/tesoreria/cxc.js'],
        ]);
    }

    public function listarCxc(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $perPage = max(1, min(100, (int) ($_GET['per_page'] ?? 25)));
        $filtros = [
            'q'              => (string) ($_GET['q'] ?? ''),
            'estado_pago'    => (string) ($_GET['estado_pago'] ?? 'PENDIENTES'),
            'condicion_pago' => (string) ($_GET['condicion_pago'] ?? ''),
            'moneda'         => (string) ($_GET['moneda'] ?? ''),
            'tercero_id'     => (int) ($_GET['tercero_id'] ?? 0),
        ];

        try {
            $repo = new MovimientoRepository();
            $res = $repo->listarCuentasPorCobrar($empresaId, $filtros, $page, $perPage);
            $res['kpis']['anticipos'] = $repo->sumarAnticiposDisponibles($empresaId, 'CXC', $filtros['tercero_id'] > 0 ? $filtros['tercero_id'] : null);
            Response::json(true, 'Cuentas por cobrar obtenidas.', [
                'items' => $res['rows'],
                'kpis'  => $res['kpis'],
            ], [], $res['meta']);
        } catch (Throwable $e) {
            $this->logError('Error al listar CxC: ' . $e->getMessage());
            Response::json(false, 'No se pudo obtener las cuentas por cobrar.', [], [], null, 500);
        }
    }

    public function listarHistorialCxc(): void
    {
        $this->listarHistorialModulo('VENTA');
    }

    public function previewFifoCxc(): void
    {
        $this->previewFifoModulo('VENTA');
    }

    public function cobrarFifoCxc(): void
    {
        $this->registrarVoucherFifoModulo('VENTA');
    }

    public function cobrarVenta(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $sucursalId = (int) ($_SESSION['sucursal_id'] ?? 1);
        $usuarioId = (int) ($_SESSION['user_id'] ?? 0);
        $voucherFile = isset($_FILES['voucher']) && is_array($_FILES['voucher']) ? $_FILES['voucher'] : [];

        $val = (new MovimientoValidator())->validarAplicacionDocumentos($_POST, $voucherFile);
        if (!$val['ok']) {
            Response::json(false, 'Revisa los datos del cobro.', [], $val['errors'], null, 422);
        }

        $voucherPath = null;
        try {
            $upload = TesoreriaService::subirVoucher($voucherFile, 'cxc');
            if (!$upload['ok']) {
                Response::json(false, (string) ($upload['error'] ?? 'Voucher inválido.'), [], ['voucher' => (string) ($upload['error'] ?? 'Voucher inválido.')], null, 422);
            }
            $voucherPath = $upload['filename'];
            $val['data']['voucher_path'] = $voucherPath;

            $res = (new TesoreriaService())->registrarCobroVentas($empresaId, $sucursalId, $usuarioId, $val['data']);
            if (!$res['ok'] || !empty($res['data']['duplicado'])) {
                TesoreriaService::eliminarVoucher($voucherPath);
            }
            Response::json($res['ok'], $res['message'], $res['data'], $res['errors'], null, $res['ok'] ? 200 : 422);
        } catch (Throwable $e) {
            TesoreriaService::eliminarVoucher($voucherPath);
            $this->logError('Error al registrar cobro: ' . $e->getMessage());
            Response::json(false, 'Ocurrió un error al registrar el cobro.', [], [], null, 500);
        }
    }

    public function cxp(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $cuentaRepo = new CuentaRepository();

        View::renderWithLayout('tesoreria/cxp', [
            'pageTitle'   => 'Cuentas por Pagar (Proveedores)',
            'breadcrumbs' => [
                ['etiqueta' => 'Tesorería'],
                ['etiqueta' => 'Cuentas por Pagar'],
            ],
            'cuentas'     => $cuentaRepo->listarActivas($empresaId),
            'pageStyles'  => ['/assets/css/almacen/almacen.css'],
            'pageScripts' => ['/assets/js/tesoreria/cxp.js'],
        ]);
    }

    public function listarCxp(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $perPage = max(1, min(100, (int) ($_GET['per_page'] ?? 25)));
        $filtros = [
            'q'              => (string) ($_GET['q'] ?? ''),
            'estado_pago'    => (string) ($_GET['estado_pago'] ?? 'PENDIENTES'),
            'condicion_pago' => (string) ($_GET['condicion_pago'] ?? ''),
            'moneda'         => (string) ($_GET['moneda'] ?? ''),
            'tercero_id'     => (int) ($_GET['tercero_id'] ?? 0),
        ];

        try {
            $repo = new MovimientoRepository();
            $res = $repo->listarCuentasPorPagar($empresaId, $filtros, $page, $perPage);
            $res['kpis']['anticipos'] = $repo->sumarAnticiposDisponibles($empresaId, 'CXP', $filtros['tercero_id'] > 0 ? $filtros['tercero_id'] : null);
            Response::json(true, 'Cuentas por pagar obtenidas.', [
                'items' => $res['rows'],
                'kpis'  => $res['kpis'],
            ], [], $res['meta']);
        } catch (Throwable $e) {
            $this->logError('Error al listar CxP: ' . $e->getMessage());
            Response::json(false, 'No se pudo obtener las cuentas por pagar.', [], [], null, 500);
        }
    }

    public function listarHistorialCxp(): void
    {
        $this->listarHistorialModulo('COMPRA');
    }

    public function previewFifoCxp(): void
    {
        $this->previewFifoModulo('COMPRA');
    }

    public function pagarFifoCxp(): void
    {
        $this->registrarVoucherFifoModulo('COMPRA');
    }

    public function vouchersPorDocumento(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $usuarioId = (int) ($_SESSION['user_id'] ?? 0);
        $tipo = strtoupper(trim((string) ($_GET['tipo'] ?? '')));
        $docId = (int) ($_GET['documento_id'] ?? 0);

        if (!in_array($tipo, ['VENTA', 'COMPRA'], true) || $docId <= 0) {
            Response::json(false, 'Parámetros inválidos.', [], [], null, 422);
        }

        $permitidos = $tipo === 'VENTA'
            ? ['ventas.ordenes.ver', 'tesoreria.cxc.ver', 'tesoreria.movimientos.ver']
            : ['compras.ordenes.ver', 'tesoreria.cxp.ver', 'tesoreria.movimientos.ver'];

        if (!$this->tieneAlgunPermiso($permitidos)) {
            (new AuditLogger())->registrar(
                'ACCESO_DENEGADO',
                'seguridad',
                $usuarioId > 0 ? $usuarioId : null,
                null,
                [
                    'usuario'             => (string) ($_SESSION['user_usuario'] ?? ''),
                    'metodo'              => 'GET',
                    'ruta'                => '/tesoreria/documentos/vouchers',
                    'tipo_documento'      => $tipo,
                    'permisos_requeridos' => $permitidos,
                ],
                $usuarioId > 0 ? $usuarioId : null,
                $empresaId
            );
            Response::json(false, 'No cuentas con permiso para consultar los vouchers de este documento.', [], [], null, 403);
        }

        try {
            $vouchers = (new MovimientoRepository())->listarVouchersPorDocumento($empresaId, $tipo, $docId);
            Response::json(true, 'Vouchers obtenidos correctamente.', [
                'items' => $vouchers,
            ]);
        } catch (Throwable $e) {
            $this->logError('Error al listar vouchers por documento: ' . $e->getMessage());
            Response::json(false, 'No se pudieron obtener los vouchers del documento.', [], [], null, 500);
        }
    }

    public function pagarCompra(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $sucursalId = (int) ($_SESSION['sucursal_id'] ?? 1);
        $usuarioId = (int) ($_SESSION['user_id'] ?? 0);
        $voucherFile = isset($_FILES['voucher']) && is_array($_FILES['voucher']) ? $_FILES['voucher'] : [];

        $val = (new MovimientoValidator())->validarAplicacionDocumentos($_POST, $voucherFile);
        if (!$val['ok']) {
            Response::json(false, 'Revisa los datos del pago.', [], $val['errors'], null, 422);
        }

        $voucherPath = null;
        try {
            $upload = TesoreriaService::subirVoucher($voucherFile, 'cxp');
            if (!$upload['ok']) {
                Response::json(false, (string) ($upload['error'] ?? 'Voucher inválido.'), [], ['voucher' => (string) ($upload['error'] ?? 'Voucher inválido.')], null, 422);
            }
            $voucherPath = $upload['filename'];
            $val['data']['voucher_path'] = $voucherPath;

            $res = (new TesoreriaService())->registrarPagoCompras($empresaId, $sucursalId, $usuarioId, $val['data']);
            if (!$res['ok'] || !empty($res['data']['duplicado'])) {
                TesoreriaService::eliminarVoucher($voucherPath);
            }
            Response::json($res['ok'], $res['message'], $res['data'], $res['errors'], null, $res['ok'] ? 200 : 422);
        } catch (Throwable $e) {
            TesoreriaService::eliminarVoucher($voucherPath);
            $this->logError('Error al registrar pago: ' . $e->getMessage());
            Response::json(false, 'Ocurrió un error al registrar el pago.', [], [], null, 500);
        }
    }

    public function tipoCambioActual(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $moneda = (string) ($_GET['moneda'] ?? 'USD');

        try {
            $data = (new TesoreriaService())->obtenerTipoCambioActual($empresaId, $moneda);
            Response::json(true, 'Tipo de cambio obtenido.', $data);
        } catch (Throwable $e) {
            $this->logError('Error al obtener tipo de cambio: ' . $e->getMessage());
            Response::json(false, 'No se pudo obtener el tipo de cambio.', [], [], null, 500);
        }
    }

    public function guardarTipoCambio(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $usuarioId = (int) ($_SESSION['user_id'] ?? 0);
        $compra = (float) ($_POST['tipo_cambio_compra'] ?? 0);
        $venta = (float) ($_POST['tipo_cambio_venta'] ?? 0);
        $fecha = trim((string) ($_POST['fecha'] ?? date('Y-m-d')));

        try {
            $res = (new TesoreriaService())->guardarTipoCambio($empresaId, $usuarioId, $compra, $venta, $fecha);
            Response::json($res['ok'], $res['message'], $res['data'], [], null, $res['ok'] ? 200 : 422);
        } catch (Throwable $e) {
            $this->logError('Error al guardar tipo de cambio: ' . $e->getMessage());
            Response::json(false, 'No se pudo guardar el tipo de cambio.', [], [], null, 500);
        }
    }

    private function listarHistorialModulo(string $documentoTipo): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $perPage = max(1, min(100, (int) ($_GET['per_page'] ?? 25)));
        $filtros = [
            'q'           => (string) ($_GET['q'] ?? ''),
            'tercero_id'  => (int) ($_GET['tercero_id'] ?? 0),
            'moneda'      => (string) ($_GET['moneda'] ?? ''),
            'estado'      => (string) ($_GET['estado'] ?? ''),
            'fecha_desde' => (string) ($_GET['fecha_desde'] ?? ''),
            'fecha_hasta' => (string) ($_GET['fecha_hasta'] ?? ''),
        ];

        try {
            $res = (new MovimientoRepository())->listarHistorialVouchers($empresaId, $documentoTipo, $filtros, $page, $perPage);
            Response::json(true, 'Historial obtenido correctamente.', [
                'items'   => $res['rows'],
                'resumen' => $res['resumen'],
            ], [], $res['meta']);
        } catch (Throwable $e) {
            $this->logError('Error al listar historial ' . $documentoTipo . ': ' . $e->getMessage());
            Response::json(false, 'No se pudo obtener el historial.', [], [], null, 500);
        }
    }

    private function previewFifoModulo(string $documentoTipo): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $terceroId = (int) ($_GET['tercero_id'] ?? 0);
        $moneda = strtoupper(trim((string) ($_GET['moneda'] ?? 'PEN')));
        $monto = (float) ($_GET['monto'] ?? 0);

        if ($terceroId <= 0 || !in_array($moneda, ['PEN', 'USD'], true)) {
            Response::json(false, 'Selecciona un tercero y una moneda válidos.', [], [], null, 422);
        }

        try {
            $plan = (new TesoreriaService())->previsualizarVoucherFifo($empresaId, $documentoTipo, $terceroId, $moneda, $monto);
            Response::json(true, 'Simulación FIFO generada.', $plan);
        } catch (Throwable $e) {
            $this->logError('Error en preview FIFO ' . $documentoTipo . ': ' . $e->getMessage());
            Response::json(false, 'No se pudo simular la distribución FIFO.', [], [], null, 500);
        }
    }

    private function registrarVoucherFifoModulo(string $documentoTipo): void
    {
        $esVenta = $documentoTipo === 'VENTA';
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $sucursalId = (int) ($_SESSION['sucursal_id'] ?? 1);
        $usuarioId = (int) ($_SESSION['user_id'] ?? 0);
        $voucherFile = isset($_FILES['voucher']) && is_array($_FILES['voucher']) ? $_FILES['voucher'] : [];

        $val = (new MovimientoValidator())->validarVoucherFifo($_POST, $voucherFile);
        if (!$val['ok']) {
            Response::json(false, 'Revisa los datos del voucher.', [], $val['errors'], null, 422);
        }

        $voucherPath = null;
        try {
            $upload = TesoreriaService::subirVoucher($voucherFile, $esVenta ? 'cxc' : 'cxp');
            if (!$upload['ok']) {
                Response::json(false, (string) ($upload['error'] ?? 'Voucher inválido.'), [], ['voucher' => (string) ($upload['error'] ?? 'Voucher inválido.')], null, 422);
            }
            $voucherPath = $upload['filename'];
            $val['data']['voucher_path'] = $voucherPath;

            $res = (new TesoreriaService())->registrarVoucherFifo($documentoTipo, $empresaId, $sucursalId, $usuarioId, $val['data']);
            if (!$res['ok'] || !empty($res['data']['duplicado'])) {
                TesoreriaService::eliminarVoucher($voucherPath);
            }
            Response::json($res['ok'], $res['message'], $res['data'], $res['errors'], null, $res['ok'] ? 200 : 422);
        } catch (Throwable $e) {
            TesoreriaService::eliminarVoucher($voucherPath);
            $this->logError('Error al registrar voucher FIFO ' . $documentoTipo . ': ' . $e->getMessage());
            Response::json(false, 'Ocurrió un error al registrar el voucher.', [], [], null, 500);
        }
    }

    private function guardarCuenta(bool $esEdicion): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $usuarioId = (int) ($_SESSION['user_id'] ?? 0);

        $val = (new CuentaValidator())->validarGuardado($_POST, $esEdicion);
        if (!$val['ok']) {
            Response::json(false, 'Revisa los campos de la cuenta.', [], $val['errors'], null, 422);
        }

        try {
            $res = (new CuentaService())->guardar($empresaId, $usuarioId, $val['data'], $esEdicion);
            Response::json($res['ok'], $res['message'], $res['data'], $res['errors'], null, $res['ok'] ? 200 : 422);
        } catch (Throwable $e) {
            $this->logError('Error al guardar cuenta: ' . $e->getMessage());
            Response::json(false, 'Ocurrió un error al guardar la cuenta.', [], [], null, 500);
        }
    }

    /**
     * @param array<int, string> $permisosRequeridos
     */
    private function tieneAlgunPermiso(array $permisosRequeridos): bool
    {
        if (isset($_SESSION['user_permissions']) && is_array($_SESSION['user_permissions'])) {
            return !empty(array_intersect($permisosRequeridos, $_SESSION['user_permissions']));
        }

        $cargoCodigos = [];
        if (isset($_SESSION['user_cargo_codigos']) && is_array($_SESSION['user_cargo_codigos'])) {
            $cargoCodigos = array_map(static fn ($c): string => strtoupper((string) $c), $_SESSION['user_cargo_codigos']);
        } elseif (!empty($_SESSION['user_cargo_codigo'])) {
            $cargoCodigos = [strtoupper((string) $_SESSION['user_cargo_codigo'])];
        }

        return in_array('ADMIN', $cargoCodigos, true);
    }

    private function logError(string $mensaje): void
    {
        $logDir = dirname(__DIR__, 3) . '/storage/logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0775, true);
        }
        @file_put_contents($logDir . '/app.log', '[' . date('Y-m-d H:i:s') . '] ' . $mensaje . PHP_EOL, FILE_APPEND);
    }
}
