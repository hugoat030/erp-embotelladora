<?php

declare(strict_types=1);

namespace App\Controllers\Terceros;

use App\Core\Response;
use App\Core\View;
use App\Repositories\Configuracion\SucursalRepository;
use App\Services\Terceros\DocumentoLookupService;
use App\Services\Terceros\TerceroService;
use App\Validators\Terceros\TerceroValidator;
use Throwable;

class TerceroController
{
    public function index(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $sucursales = (new SucursalRepository())->listarActivas($empresaId);
        $listasPrecios = [];
        try {
            $listasPrecios = (new \App\Repositories\Ventas\ListaPrecioRepository())->listarActivas($empresaId);
        } catch (Throwable) {
            $listasPrecios = [];
        }

        View::renderWithLayout('terceros/index', [
            'pageTitle'     => 'Directorio de Terceros',
            'breadcrumbs'   => [
                ['etiqueta' => 'Directorio'],
                ['etiqueta' => 'Terceros'],
            ],
            'sucursales'    => $sucursales,
            'listasPrecios' => $listasPrecios,
            'pageStyles'  => [
                '/assets/css/configuracion/organizacion.css',
                '/assets/css/terceros/directorio.css',
            ],
            'pageScripts' => ['/assets/js/terceros/directorio.js'],
        ]);
    }

    public function listar(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $page = (int) ($_GET['page'] ?? 1);
        $perPage = (int) ($_GET['per_page'] ?? 25);
        $filtros = [
            'q'              => (string) ($_GET['q'] ?? ''),
            'rol'            => (string) ($_GET['rol'] ?? ''),
            'tipo_persona'   => (string) ($_GET['tipo_persona'] ?? ''),
            'tipo_documento' => (string) ($_GET['tipo_documento'] ?? ''),
            'estado'         => (string) ($_GET['estado'] ?? ''),
        ];

        try {
            $resultado = (new TerceroService())->listarPaginado($empresaId, $filtros, $page, $perPage);

            Response::json(
                true,
                'Terceros obtenidos correctamente.',
                [
                    'items'   => $resultado['items'],
                    'resumen' => $resultado['resumen'],
                ],
                [],
                $resultado['meta']
            );
        } catch (Throwable $e) {
            $this->logError('Error al listar terceros: ' . $e->getMessage());
            Response::json(false, 'No se pudo obtener el directorio de terceros en este momento.', [], [], null, 500);
        }
    }

    public function detalle(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $id = (int) ($_GET['id'] ?? 0);

        if ($id <= 0) {
            Response::json(false, 'El tercero especificado no es válido.', [], ['id' => 'ID inválido.'], null, 422);
        }

        try {
            $res = (new TerceroService())->obtenerDetalle($id, $empresaId);
            if (!$res['ok']) {
                Response::json(false, $res['message'], [], [], null, 404);
            }
            Response::json(true, $res['message'], $res['data']);
        } catch (Throwable $e) {
            $this->logError('Error al obtener detalle de tercero: ' . $e->getMessage());
            Response::json(false, 'No se pudo obtener el detalle del tercero.', [], [], null, 500);
        }
    }

    public function buscar(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $q = (string) ($_GET['q'] ?? '');
        $rol = (string) ($_GET['rol'] ?? '');
        $limit = (int) ($_GET['limit'] ?? 20);

        try {
            $items = (new TerceroService())->buscarParaSelector($empresaId, $q, $rol, $limit);
            Response::json(true, 'Resultados obtenidos correctamente.', ['items' => $items]);
        } catch (Throwable $e) {
            $this->logError('Error al buscar terceros para selector: ' . $e->getMessage());
            Response::json(false, 'No se pudieron buscar terceros en este momento.', [], [], null, 500);
        }
    }

    public function consultarDocumento(): void
    {
        if (!$this->tieneAlgunPermiso(['directorio.terceros.crear', 'directorio.terceros.editar'])) {
            Response::json(false, 'No cuentas con permiso para consultar el padrón de DNI/RUC.', [], [], null, 403);
        }

        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $input = $this->obtenerEntradaJsonOForm();

        $validation = (new TerceroValidator())->validateConsultaDocumento($input);
        if (!$validation['valid']) {
            Response::json(
                false,
                $validation['message'] ?? 'Documento inválido para consulta.',
                [],
                $validation['errors'],
                null,
                422
            );
        }

        try {
            $res = (new DocumentoLookupService())->consultar(
                $empresaId,
                $validation['data']['tipo_documento'],
                $validation['data']['numero_documento'],
                $validation['data']['forzar_refresco'],
                $validation['data']['excluir_id']
            );

            Response::json(true, $res['mensaje'], $res);
        } catch (Throwable $e) {
            $this->logError('Error inesperado al consultar documento: ' . $e->getMessage());
            Response::json(
                true,
                'No fue posible consultar el servicio externo en este momento. Puedes ingresar los datos manualmente.',
                [
                    'estado_consulta'     => 'SERVICIO_NO_DISPONIBLE',
                    'mensaje'             => 'No fue posible consultar el servicio externo en este momento. Puedes ingresar los datos manualmente.',
                    'desde_cache'         => false,
                    'proveedor'           => 'interno',
                    'datos'               => null,
                    'existente'           => null,
                    'posible_relacionado' => null,
                ]
            );
        }
    }

    public function crear(): void
    {
        $actorId = (int) ($_SESSION['user_id'] ?? 0);
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $input = $this->obtenerEntradaJsonOForm();

        $validation = (new TerceroValidator())->validateGuardar($input, false);
        if (!$validation['valid']) {
            Response::json(false, $validation['message'] ?? 'Revisa los datos ingresados.', [], $validation['errors'], null, 422);
        }

        try {
            $res = (new TerceroService())->crear($validation['data'], $actorId, $empresaId);
            if (!$res['ok']) {
                Response::json(false, $res['message'], $res['data'], $res['errors'], null, 422);
            }
            Response::json(true, $res['message'], $res['data'], [], null, 201);
        } catch (Throwable $e) {
            $this->logError('Error al crear tercero: ' . $e->getMessage());
            Response::json(false, 'No se pudo registrar el tercero en este momento.', [], [], null, 500);
        }
    }

    public function editar(): void
    {
        $actorId = (int) ($_SESSION['user_id'] ?? 0);
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $input = $this->obtenerEntradaJsonOForm();

        $validation = (new TerceroValidator())->validateGuardar($input, true);
        if (!$validation['valid']) {
            Response::json(false, $validation['message'] ?? 'Revisa los datos ingresados.', [], $validation['errors'], null, 422);
        }

        try {
            $puedeRegularizarDoc = $this->tieneAlgunPermiso(['directorio.terceros.regularizar_doc']);
            $res = (new TerceroService())->editar($validation['data'], $actorId, $empresaId, $puedeRegularizarDoc);
            if (!$res['ok']) {
                $status = !empty($res['data']['forbidden']) ? 403 : 422;
                Response::json(false, $res['message'], $res['data'], $res['errors'], null, $status);
            }
            Response::json(true, $res['message'], $res['data']);
        } catch (Throwable $e) {
            $this->logError('Error al editar tercero: ' . $e->getMessage());
            Response::json(false, 'No se pudo actualizar el tercero en este momento.', [], [], null, 500);
        }
    }

    public function cambiarEstado(): void
    {
        $actorId = (int) ($_SESSION['user_id'] ?? 0);
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $input = $this->obtenerEntradaJsonOForm();

        $validation = (new TerceroValidator())->validateEstado($input);
        if (!$validation['valid']) {
            Response::json(false, $validation['message'] ?? 'Datos inválidos.', [], $validation['errors'], null, 422);
        }

        try {
            $res = (new TerceroService())->cambiarEstado(
                $validation['data']['id'],
                $validation['data']['estado'],
                $actorId,
                $empresaId
            );
            if (!$res['ok']) {
                Response::json(false, $res['message'], [], [], null, 422);
            }
            Response::json(true, $res['message'], $res['data']);
        } catch (Throwable $e) {
            $this->logError('Error al cambiar estado de tercero: ' . $e->getMessage());
            Response::json(false, 'No se pudo cambiar el estado del tercero.', [], [], null, 500);
        }
    }

    public function eliminar(): void
    {
        $actorId = (int) ($_SESSION['user_id'] ?? 0);
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $input = $this->obtenerEntradaJsonOForm();

        $validation = (new TerceroValidator())->validateEliminar($input);
        if (!$validation['valid']) {
            Response::json(false, $validation['message'] ?? 'Datos inválidos.', [], $validation['errors'], null, 422);
        }

        try {
            $res = (new TerceroService())->eliminar($validation['data']['id'], $actorId, $empresaId);
            if (!$res['ok']) {
                Response::json(false, $res['message'], [], [], null, 422);
            }
            Response::json(true, $res['message'], $res['data']);
        } catch (Throwable $e) {
            $this->logError('Error al eliminar tercero: ' . $e->getMessage());
            Response::json(false, 'No se pudo eliminar el tercero en este momento.', [], [], null, 500);
        }
    }

    /**
     * @param array<int, string> $permisosRequeridos
     */
    private function tieneAlgunPermiso(array $permisosRequeridos): bool
    {
        if (isset($_SESSION['user_permissions']) && is_array($_SESSION['user_permissions'])) {
            foreach ($permisosRequeridos as $perm) {
                if (in_array($perm, $_SESSION['user_permissions'], true)) {
                    return true;
                }
            }
            return false;
        }

        $cargo = strtoupper((string) ($_SESSION['user_cargo_codigo'] ?? ''));
        return $cargo === 'ADMIN';
    }

    public function listarPrecios(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $terceroId = (int) ($_GET['tercero_id'] ?? 0);
        if ($terceroId <= 0) {
            Response::json(false, 'Identificador de tercero inválido.', [], [], null, 422);
        }

        try {
            $items = (new \App\Repositories\Terceros\TerceroPrecioRepository())->listarPorTercero($empresaId, $terceroId);
            $listaInfo = ['lista_id' => null, 'lista_nombre' => null, 'precios' => []];
            try {
                $listaInfo = (new \App\Repositories\Ventas\ListaPrecioRepository())->obtenerPreciosListaDeTercero($empresaId, $terceroId);
            } catch (Throwable) {
                // Silencioso si aún no se migró listas_precios
            }
            Response::json(true, 'Lista de precios obtenida.', [
                'items'         => $items,
                'lista_nombre'  => $listaInfo['lista_nombre'],
                'lista_precios' => $listaInfo['precios'],
                'lista_tramos'  => $listaInfo['tramos'] ?? [],
            ]);
        } catch (Throwable $e) {
            $this->logError('Error al listar precios del tercero: ' . $e->getMessage());
            Response::json(false, 'No se pudo obtener la lista de precios.', [], [], null, 500);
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
        $entry = sprintf('[%s] [TERCEROS] %s%s', date('Y-m-d H:i:s'), $message, PHP_EOL);
        @file_put_contents($logDir . '/app.log', $entry, FILE_APPEND | LOCK_EX);
    }
}
