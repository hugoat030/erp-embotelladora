<?php

declare(strict_types=1);

namespace App\Controllers\Ventas;

use App\Core\Response;
use App\Core\View;
use App\Repositories\Configuracion\EmpresaRepository;
use App\Services\Configuracion\BrandingService;
use App\Services\Documentos\PdfService;
use App\Services\Ventas\VentaIAService;
use App\Services\Ventas\VentaService;
use App\Validators\Ventas\VentaIAValidator;
use App\Validators\Ventas\VentaValidator;
use Throwable;

class VentaController
{
    public function index(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $usuarioId = (int) ($_SESSION['user_id'] ?? 0);
        $service = new VentaService();
        $appConfig = require dirname(__DIR__, 3) . '/config/app.php';
        $iaConfig = is_array($appConfig['ventas_ia'] ?? null) ? $appConfig['ventas_ia'] : [];
        $iaHabilitada = (bool) ($iaConfig['enabled'] ?? false)
            && strtolower(trim((string) ($iaConfig['provider'] ?? 'none'))) !== 'none'
            && trim((string) ($iaConfig['api_key'] ?? '')) !== '';
        $iaMaxImageMb = max(1, min(10, (int) ($iaConfig['max_image_mb'] ?? 4)));

        View::renderWithLayout('ventas/index', [
            'pageTitle'           => 'Ventas a Clientes',
            'breadcrumbs'         => [
                ['etiqueta' => 'Ventas'],
                ['etiqueta' => 'Registro de Ventas'],
            ],
            'almacenesPermitidos' => $service->obtenerAlmacenesPermitidos($usuarioId, $empresaId),
            'tiposComprobante'    => VentaService::TIPO_COMPROBANTE_META,
            'modosIgv'            => VentaService::MODO_IGV_META,
            'ventasIaHabilitada'  => $iaHabilitada,
            'ventasIaMaxImageMb'  => $iaMaxImageMb,
            'pageStyles'          => ['/assets/css/almacen/almacen.css'],
            'pageScripts'         => ['/assets/js/ventas/ventas.js'],
        ]);
    }

    public function listar(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $usuarioId = (int) ($_SESSION['user_id'] ?? 0);
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $perPage = max(1, min(100, (int) ($_GET['per_page'] ?? 25)));
        $filtros = [
            'q'           => (string) ($_GET['q'] ?? ''),
            'estado'      => (string) ($_GET['estado'] ?? ''),
            'tipo_doc'    => (string) ($_GET['tipo_doc'] ?? ''),
            'tercero_id'  => (int) ($_GET['tercero_id'] ?? 0),
            'fecha_desde' => (string) ($_GET['fecha_desde'] ?? ''),
            'fecha_hasta' => (string) ($_GET['fecha_hasta'] ?? ''),
        ];

        try {
            $res = (new VentaService())->listarPaginado($empresaId, $usuarioId, $filtros, $page, $perPage);
            Response::json(true, 'Ventas obtenidas correctamente.', [
                'items'   => $res['items'],
                'resumen' => $res['resumen'],
            ], [], $res['meta']);
        } catch (Throwable $e) {
            $this->logError('Error al listar ventas: ' . $e->getMessage());
            Response::json(false, 'No se pudo obtener el listado de ventas.', [], [], null, 500);
        }
    }

    public function detalle(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $usuarioId = (int) ($_SESSION['user_id'] ?? 0);
        $id = (int) ($_GET['id'] ?? 0);

        if ($id <= 0) {
            Response::json(false, 'Identificador de venta inválido.', [], [], null, 422);
        }

        try {
            $res = (new VentaService())->obtenerDetalle($id, $empresaId, $usuarioId);
            if (!$res['ok']) {
                Response::json(false, $res['message'], [], [], null, 404);
            }
            Response::json(true, $res['message'], $res['data']);
        } catch (Throwable $e) {
            $this->logError('Error al obtener detalle de venta: ' . $e->getMessage());
            Response::json(false, 'No se pudo consultar el detalle de la venta.', [], [], null, 500);
        }
    }

    public function crear(): void
    {
        $this->guardar(false);
    }

    public function editar(): void
    {
        $this->guardar(true);
    }

    /**
     * Extrae sugerencias de pedido desde texto o imagen usando IA (solo lectura, no guarda ni confirma).
     */
    public function extraerConIA(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $usuarioId = (int) ($_SESSION['user_id'] ?? 0);

        $iaService = new VentaIAService();
        $file = is_array($_FILES['imagen'] ?? null) ? $_FILES['imagen'] : null;
        $val = (new VentaIAValidator())->validarExtraccion($_POST, $file, $iaService->getMaxImageMb());

        if (!$val['ok']) {
            Response::json(false, $val['message'], [], $val['errors'], null, 422);
        }

        try {
            $res = $iaService->extraerSugerenciaPedido(
                $empresaId,
                $usuarioId,
                $val['data']['texto'],
                $val['data']['imagen_base64'],
                $val['data']['imagen_mime']
            );

            Response::json(
                $res['ok'],
                $res['message'],
                $res['data'],
                [],
                null,
                $res['status']
            );
        } catch (Throwable $e) {
            $this->logError('Error inesperado en extraerConIA: ' . $e->getMessage());
            Response::json(
                false,
                'No se pudo procesar la solicitud de IA en este momento. Puedes continuar registrando la venta manualmente.',
                [],
                [],
                null,
                500
            );
        }
    }

    public function contextoConfirmacion(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $usuarioId = (int) ($_SESSION['user_id'] ?? 0);
        $id = (int) ($_GET['id'] ?? 0);
        if ($id <= 0) {
            Response::json(false, 'Identificador de venta inválido.', [], [], null, 422);
        }

        try {
            $res = (new VentaService())->obtenerContextoConfirmacion($empresaId, $usuarioId, $id);
            if (!$res['ok']) {
                Response::json(false, $res['message'], [], [], null, 422);
            }
            Response::json(true, $res['message'], $res['data']);
        } catch (Throwable $e) {
            $this->logError('Error al obtener contexto de confirmación de venta: ' . $e->getMessage());
            Response::json(false, 'No se pudo cargar la disponibilidad de almacenes para confirmar.', [], [], null, 500);
        }
    }

    public function confirmar(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $actorId = (int) ($_SESSION['user_id'] ?? 0);
        $input = $this->obtenerPayload();
        $voucherFile = isset($_FILES['voucher']) && is_array($_FILES['voucher']) ? $_FILES['voucher'] : [];

        $val = (new VentaValidator())->validateConfirmar($input, null, $voucherFile);
        if (!$val['valid']) {
            Response::json(false, $val['message'] ?? 'Datos inválidos para confirmar.', [], $val['errors'], null, 422);
        }

        $voucherPath = null;
        try {
            if (!empty($val['data']['cobro_inmediato']['registrar_cobro'])) {
                $upload = \App\Services\Tesoreria\TesoreriaService::subirVoucher($voucherFile, 'vta');
                if (!$upload['ok']) {
                    Response::json(false, (string) ($upload['error'] ?? 'Voucher inválido.'), [], ['voucher' => (string) ($upload['error'] ?? 'Voucher inválido.')], null, 422);
                }
                $voucherPath = $upload['filename'];
                $val['data']['cobro_inmediato']['voucher_path'] = $voucherPath;
            }

            $res = (new VentaService())->confirmar(
                $empresaId,
                $actorId,
                $val['data']['id'],
                $val['data']['almacen_origen_id'],
                $val['data']['tercero_id'],
                $val['data']['modo_precio'],
                $val['data']['fecha_despacho'],
                $val['data']['lineas_almacen'],
                $val['data']['cobro_inmediato']
            );
            if (!$res['ok']) {
                \App\Services\Tesoreria\TesoreriaService::eliminarVoucher($voucherPath);
                Response::json(false, $res['message'], $res['data'], [], null, 422);
            }
            Response::json(true, $res['message'], $res['data']);
        } catch (Throwable $e) {
            \App\Services\Tesoreria\TesoreriaService::eliminarVoucher($voucherPath);
            $this->logError('Error al confirmar venta: ' . $e->getMessage());
            Response::json(false, 'No se pudo confirmar la venta ni registrar la salida en Kardex.', [], [], null, 500);
        }
    }

    public function anular(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $actorId = (int) ($_SESSION['user_id'] ?? 0);
        $input = $this->obtenerPayload();

        $val = (new VentaValidator())->validateAnular($input);
        if (!$val['valid']) {
            Response::json(false, $val['message'] ?? 'Datos inválidos.', [], $val['errors'], null, 422);
        }

        try {
            $res = (new VentaService())->anular($empresaId, $actorId, $val['data']['id'], $val['data']['motivo']);
            if (!$res['ok']) {
                Response::json(false, $res['message'], [], [], null, 422);
            }
            Response::json(true, $res['message'], $res['data']);
        } catch (Throwable $e) {
            $this->logError('Error al anular venta: ' . $e->getMessage());
            Response::json(false, 'No se pudo anular la venta.', [], [], null, 500);
        }
    }

    public function eliminar(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $actorId = (int) ($_SESSION['user_id'] ?? 0);
        $input = $this->obtenerPayload();

        $val = (new VentaValidator())->validateId($input);
        if (!$val['valid']) {
            Response::json(false, $val['message'] ?? 'Venta inválida.', [], $val['errors'], null, 422);
        }

        try {
            $res = (new VentaService())->eliminarBorrador($empresaId, $actorId, $val['data']['id']);
            if (!$res['ok']) {
                Response::json(false, $res['message'], [], [], null, 422);
            }
            Response::json(true, $res['message'], $res['data']);
        } catch (Throwable $e) {
            $this->logError('Error al eliminar borrador de venta: ' . $e->getMessage());
            Response::json(false, 'No se pudo eliminar el borrador.', [], [], null, 500);
        }
    }

    public function prevalidarProforma(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $usuarioId = (int) ($_SESSION['user_id'] ?? 0);
        $id = (int) ($_GET['id'] ?? 0);
        if ($id <= 0) {
            Response::json(false, 'Identificador de proforma inválido.', [], [], null, 422);
        }

        try {
            $res = (new VentaService())->prevalidarConversionProforma($empresaId, $usuarioId, $id);
            if (!$res['ok']) {
                Response::json(false, $res['message'], [], [], null, 422);
            }
            Response::json(true, $res['message'], $res['data']);
        } catch (Throwable $e) {
            $this->logError('Error al prevalidar proforma: ' . $e->getMessage());
            Response::json(false, 'No se pudo validar la proforma.', [], [], null, 500);
        }
    }

    public function excel(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $usuarioId = (int) ($_SESSION['user_id'] ?? 0);
        $filtros = [
            'q'           => (string) ($_GET['q'] ?? ''),
            'estado'      => (string) ($_GET['estado'] ?? ''),
            'tipo_doc'    => (string) ($_GET['tipo_doc'] ?? ''),
            'tercero_id'  => (int) ($_GET['tercero_id'] ?? 0),
            'fecha_desde' => (string) ($_GET['fecha_desde'] ?? ''),
            'fecha_hasta' => (string) ($_GET['fecha_hasta'] ?? ''),
        ];

        try {
            $res = (new VentaService())->exportarExcel($empresaId, $usuarioId, $filtros);
            $this->emitirDescarga(
                $res['content'],
                $res['filename'],
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                false
            );
        } catch (Throwable $e) {
            $this->logError('Error al exportar ventas Excel: ' . $e->getMessage());
            http_response_code(500);
            echo 'No se pudo exportar el listado de ventas.';
        }
    }

    public function rechazarProforma(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $actorId = (int) ($_SESSION['user_id'] ?? 0);
        $input = $this->obtenerPayload();
        $val = (new VentaValidator())->validateId($input);
        if (!$val['valid']) {
            Response::json(false, $val['message'] ?? 'Proforma inválida.', [], $val['errors'], null, 422);
        }
        $motivo = mb_substr(trim((string) ($input['motivo'] ?? '')), 0, 255);

        try {
            $res = (new VentaService())->rechazarProforma($empresaId, $actorId, $val['data']['id'], $motivo);
            if (!$res['ok']) {
                Response::json(false, $res['message'], [], [], null, 422);
            }
            Response::json(true, $res['message'], $res['data']);
        } catch (Throwable $e) {
            $this->logError('Error al rechazar proforma: ' . $e->getMessage());
            Response::json(false, 'No se pudo rechazar la proforma.', [], [], null, 500);
        }
    }

    public function convertirProforma(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $actorId = (int) ($_SESSION['user_id'] ?? 0);
        $input = $this->obtenerPayload();
        $val = (new VentaValidator())->validateId($input);
        if (!$val['valid']) {
            Response::json(false, $val['message'] ?? 'Proforma inválida.', [], $val['errors'], null, 422);
        }
        $modoPrecio = strtoupper(trim((string) ($input['modo_precio'] ?? 'MANTENER')));
        if (!in_array($modoPrecio, ['MANTENER', 'ACTUALIZAR'], true)) {
            $modoPrecio = 'MANTENER';
        }

        $almacenRaw = $input['almacen_origen_id'] ?? null;
        $almacenOrigenId = ($almacenRaw === null || $almacenRaw === '' || (int) $almacenRaw <= 0)
            ? null
            : (int) $almacenRaw;

        try {
            $res = (new VentaService())->convertirProforma($empresaId, $actorId, $val['data']['id'], $modoPrecio, $almacenOrigenId);
            if (!$res['ok']) {
                Response::json(false, $res['message'], $res['data'], [], null, 422);
            }
            Response::json(true, $res['message'], $res['data']);
        } catch (Throwable $e) {
            $this->logError('Error al convertir proforma: ' . $e->getMessage());
            Response::json(false, 'No se pudo convertir la proforma a venta.', [], [], null, 500);
        }
    }

    public function imprimir(): void
    {
        $tipoRaw = strtolower(trim((string) ($_GET['tipo'] ?? '')));
        $vista = match ($tipoRaw) {
            'despacho'          => 'ventas/despacho',
            'proforma', 'nota_venta', '' => 'ventas/imprimir',
            // Preparado para futuros comprobantes electrónicos XML de SUNAT:
            // 'sunat_comprobante' => 'ventas/sunat_comprobante',
            // 'sunat_guia'        => 'ventas/sunat_guia',
            default             => 'ventas/imprimir',
        };
        $this->renderImpresion($vista, $tipoRaw);
    }

    public function despacho(): void
    {
        $this->renderImpresion('ventas/despacho', 'despacho');
    }

    private function renderImpresion(string $vista, string $tipoParam = ''): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $usuarioId = (int) ($_SESSION['user_id'] ?? 0);
        $id = (int) ($_GET['id'] ?? 0);
        $formatoRaw = strtolower(trim((string) ($_GET['formato'] ?? 'a4')));
        $formato = in_array($formatoRaw, ['ticket', '80mm'], true) ? '80mm' : 'a4';
        $copias = max(1, min(10, (int) ($_GET['copias'] ?? 1)));

        if ($id <= 0) {
            http_response_code(422);
            echo 'Identificador de venta inválido.';
            return;
        }

        try {
            $res = (new VentaService())->obtenerDetalle($id, $empresaId, $usuarioId);
            if (!$res['ok']) {
                http_response_code(404);
                echo htmlspecialchars((string) ($res['message'] ?? 'No encontrado.'), ENT_QUOTES, 'UTF-8');
                return;
            }

            $venta = $res['data']['venta'];
            $detalles = $res['data']['detalles'];
            if (is_array($detalles) && count($detalles) > 1) {
                $prioridadCategoria = static function (string $cat): int {
                    $c = mb_strtoupper(trim($cat), 'UTF-8');
                    if (str_contains($c, 'AGUA')) {
                        if (str_contains($c, 'SIN GAS')) {
                            return 10;
                        }
                        if (str_contains($c, 'CON GAS')) {
                            return 11;
                        }
                        return 12;
                    }
                    if (str_contains($c, 'GASEOSA')) {
                        return 20;
                    }
                    return 30;
                };
                usort($detalles, static function (array $a, array $b) use ($prioridadCategoria): int {
                    $catA = trim((string) ($a['categoria_nombre'] ?? ''));
                    $catB = trim((string) ($b['categoria_nombre'] ?? ''));
                    $pA = $prioridadCategoria($catA);
                    $pB = $prioridadCategoria($catB);
                    if ($pA !== $pB) {
                        return $pA <=> $pB;
                    }
                    $cmpCat = strcasecmp($catA, $catB);
                    if ($cmpCat !== 0) {
                        return $cmpCat;
                    }
                    return strcasecmp((string) ($a['item_nombre'] ?? ''), (string) ($b['item_nombre'] ?? ''));
                });
            }
            $empresaDocId = (int) ($venta['empresa_id'] ?? $empresaId);

            $empresaRepo = new EmpresaRepository();
            $empresa = $empresaRepo->buscarPorId($empresaDocId) ?? $empresaRepo->buscarPrincipal() ?? [];
            $brandingService = new BrandingService();
            $branding = $brandingService->obtenerConfiguracion($empresaDocId);

            $rutaLogoDoc = $brandingService->obtenerRutaFisicaLogo($empresaDocId);
            if ($rutaLogoDoc !== null) {
                $branding['logo_fisico_path'] = $rutaLogoDoc;
                $branding['logo_url'] = PdfService::fileToBase64($rutaLogoDoc);
            } elseif (!empty($branding['logo_url'])) {
                $branding['logo_url'] = PdfService::logoToBase64((string) $branding['logo_url']);
            }

            $viewFile = dirname(__DIR__, 2) . '/Views/' . ltrim($vista, '/') . '.php';
            if (!is_file($viewFile)) {
                http_response_code(404);
                echo 'Plantilla de impresión no encontrada.';
                return;
            }

            $tipo = $tipoParam;

            ob_start();
            require $viewFile;
            $html = (string) ob_get_clean();

            $prefijoArchivo = match ($vista) {
                'ventas/despacho' => 'DESPACHO',
                default           => in_array((string) ($venta['estado'] ?? ''), ['BORRADOR', 'PROFORMA'], true)
                    ? 'PROFORMA'
                    : 'NOTA_VENTA',
            };
            $codigoVenta = (string) ($venta['codigo_venta'] ?? $id);
            $clienteNombre = (string) ($venta['cliente_nombre'] ?? '');
            $filename = PdfService::construirNombreArchivo($prefijoArchivo, $codigoVenta, $clienteNombre);

            (new PdfService())->streamPdf($html, $filename, $formato);
        } catch (Throwable $e) {
            if (ob_get_length() > 0) {
                @ob_end_clean();
            }
            $this->logError('Error al generar PDF de venta/despacho: ' . $e->getMessage());
            http_response_code(500);
            echo htmlspecialchars('No se pudo generar el PDF: ' . $e->getMessage(), ENT_QUOTES, 'UTF-8');
        }
    }

    private function guardar(bool $esEdicion): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $actorId = (int) ($_SESSION['user_id'] ?? 0);
        $input = $this->obtenerPayload();

        $val = (new VentaValidator())->validarGuardado($input, $esEdicion);
        if (!$val['ok']) {
            Response::json(false, 'Revisa los campos marcados en el formulario.', [], $val['errors'], null, 422);
        }

        try {
            $perms = is_array($_SESSION['user_permissions'] ?? null) ? $_SESSION['user_permissions'] : [];
            $dataGuardar = array_merge($val['data'], [
                'puede_pago_rapido'        => in_array('tesoreria.pagos.rapido', $perms, true),
                'puede_gestionar_proforma' => in_array('ventas.proformas.gestionar', $perms, true),
                'puede_bonificar'          => in_array('ventas.ordenes.bonificar', $perms, true),
            ]);
            $res = (new VentaService())->guardarBorrador($empresaId, $actorId, $dataGuardar, $esEdicion);
            if (!$res['ok']) {
                Response::json(false, $res['message'], [], $res['errors'], null, 422);
            }
            Response::json(true, $res['message'], $res['data'], [], null, $esEdicion ? 200 : 201);
        } catch (Throwable $e) {
            $this->logError('Error al guardar borrador de venta: ' . $e->getMessage());
            Response::json(false, 'No se pudo guardar el borrador de venta.', [], [], null, 500);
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

    private function emitirDescarga(string $content, string $filename, string $mime, bool $inline): void
    {
        $disp = $inline ? 'inline' : 'attachment';
        header('Content-Type: ' . $mime);
        header('Content-Disposition: ' . $disp . '; filename="' . $filename . '"');
        header('Content-Length: ' . strlen($content));
        header('Cache-Control: no-store, no-cache, must-revalidate');
        echo $content;
    }

    private function logError(string $message): void
    {
        $logDir = dirname(__DIR__, 3) . '/storage/logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0775, true);
        }
        @file_put_contents(
            $logDir . '/app.log',
            sprintf('[%s] [VENTAS] %s%s', date('Y-m-d H:i:s'), $message, PHP_EOL),
            FILE_APPEND | LOCK_EX
        );
    }
}
