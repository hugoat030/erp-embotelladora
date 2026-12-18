<?php

declare(strict_types=1);

namespace App\Controllers\Seguridad;

use App\Core\Response;
use App\Core\View;
use App\Repositories\Configuracion\AlmacenRepository;
use App\Repositories\Seguridad\CargoRepository;
use App\Services\Configuracion\BrandingService;
use App\Services\Seguridad\UsuarioService;
use App\Validators\Seguridad\UsuarioValidator;
use Throwable;

class UsuarioController
{
    public function index(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $cargoRepository = new CargoRepository();
        $cargosActivos = $cargoRepository->listarActivos($empresaId);
        $cargosTodos = $cargoRepository->listarTodosEmpresa($empresaId);
        $almacenesActivos = (new AlmacenRepository())->listarActivosEmpresa($empresaId);

        View::renderWithLayout('seguridad/usuarios', [
            'pageTitle'        => 'Usuarios y Accesos',
            'breadcrumbs'      => [
                ['etiqueta' => 'Seguridad'],
                ['etiqueta' => 'Usuarios'],
            ],
            'cargosActivos'    => $cargosActivos,
            'cargosTodos'      => $cargosTodos,
            'almacenesActivos' => $almacenesActivos,
            'pageStyles'       => ['/assets/css/seguridad/seguridad.css'],
            'pageScripts'      => ['/assets/js/seguridad/usuarios.js'],
        ]);
    }

    public function listar(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $page = (int) ($_GET['page'] ?? 1);
        $perPage = (int) ($_GET['per_page'] ?? 25);
        $filtros = [
            'q'        => (string) ($_GET['q'] ?? ''),
            'cargo_id' => (int) ($_GET['cargo_id'] ?? 0),
            'estado'   => (string) ($_GET['estado'] ?? ''),
        ];

        try {
            $branding = (new BrandingService())->obtenerConfiguracion($empresaId);
            $timeoutMinutes = (int) ($branding['session_timeout_minutes'] ?? 30);

            $service = new UsuarioService();
            $resultado = $service->listarPaginado($empresaId, $filtros, $page, $perPage, $timeoutMinutes);

            Response::json(
                true,
                'Usuarios obtenidos correctamente.',
                [
                    'items'   => $resultado['items'],
                    'resumen' => $resultado['resumen'],
                ],
                [],
                $resultado['meta']
            );
        } catch (Throwable $e) {
            $this->logError('Error al listar usuarios: ' . $e->getMessage());
            Response::json(false, 'No se pudieron obtener los usuarios en este momento.', [], [], null, 500);
        }
    }

    public function crear(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $actorId = (int) ($_SESSION['user_id'] ?? 0);
        $input = $this->obtenerEntradaJsonOForm();

        $validator = new UsuarioValidator();
        $validation = $validator->validateGuardar($input, false);

        if (!$validation['valid']) {
            Response::json(false, $validation['message'] ?? 'Revisa los datos ingresados.', [], $validation['errors'], null, 422);
        }

        try {
            $service = new UsuarioService();
            $resultado = $service->crear($empresaId, $validation['data'], $actorId);

            if (!$resultado['ok']) {
                Response::json(false, $resultado['message'], [], $resultado['errors'], null, 422);
            }

            Response::json(true, $resultado['message'], $resultado['data'], [], null, 201);
        } catch (Throwable $e) {
            $this->logError('Error al crear usuario: ' . $e->getMessage());
            Response::json(false, 'No se pudo crear el usuario en este momento.', [], [], null, 500);
        }
    }

    public function editar(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $actorId = (int) ($_SESSION['user_id'] ?? 0);
        $input = $this->obtenerEntradaJsonOForm();

        $validator = new UsuarioValidator();
        $validation = $validator->validateGuardar($input, true);

        if (!$validation['valid']) {
            Response::json(false, $validation['message'] ?? 'Revisa los datos ingresados.', [], $validation['errors'], null, 422);
        }

        try {
            $service = new UsuarioService();
            $resultado = $service->editar($empresaId, $validation['data'], $actorId);

            if (!$resultado['ok']) {
                Response::json(false, $resultado['message'], [], $resultado['errors'], null, 422);
            }

            Response::json(true, $resultado['message'], $resultado['data']);
        } catch (Throwable $e) {
            $this->logError('Error al editar usuario: ' . $e->getMessage());
            Response::json(false, 'No se pudo actualizar el usuario en este momento.', [], [], null, 500);
        }
    }

    public function cambiarEstado(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $actorId = (int) ($_SESSION['user_id'] ?? 0);
        $input = $this->obtenerEntradaJsonOForm();

        $validator = new UsuarioValidator();
        $validation = $validator->validateEstado($input);

        if (!$validation['valid']) {
            Response::json(false, $validation['message'] ?? 'Datos inválidos.', [], $validation['errors'], null, 422);
        }

        try {
            $service = new UsuarioService();
            $resultado = $service->cambiarEstado(
                $empresaId,
                $validation['data']['id'],
                $validation['data']['estado'],
                $actorId
            );

            if (!$resultado['ok']) {
                Response::json(false, $resultado['message'], [], [], null, 422);
            }

            Response::json(true, $resultado['message'], $resultado['data']);
        } catch (Throwable $e) {
            $this->logError('Error al cambiar estado de usuario: ' . $e->getMessage());
            Response::json(false, 'No se pudo cambiar el estado del usuario.', [], [], null, 500);
        }
    }

    public function resetearClave(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $actorId = (int) ($_SESSION['user_id'] ?? 0);
        $input = $this->obtenerEntradaJsonOForm();

        $validator = new UsuarioValidator();
        $validation = $validator->validateResetClave($input);

        if (!$validation['valid']) {
            Response::json(false, $validation['message'] ?? 'Revisa los datos ingresados.', [], $validation['errors'], null, 422);
        }

        try {
            $service = new UsuarioService();
            $resultado = $service->generarEnlaceRecuperacion(
                $empresaId,
                $validation['data']['id'],
                $validation['data']['vigencia_horas'],
                $actorId
            );

            if (!$resultado['ok']) {
                Response::json(false, $resultado['message'], [], [], null, 422);
            }

            Response::json(true, $resultado['message'], $resultado['data']);
        } catch (Throwable $e) {
            $this->logError('Error al generar enlace de recuperación: ' . $e->getMessage());
            Response::json(false, 'No se pudo generar el enlace de recuperación.', [], [], null, 500);
        }
    }

    public function cerrarSesiones(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $actorId = (int) ($_SESSION['user_id'] ?? 0);
        $input = $this->obtenerEntradaJsonOForm();
        $usuarioId = (int) ($input['id'] ?? 0);

        if ($usuarioId <= 0) {
            Response::json(false, 'Usuario no especificado.', [], ['id' => 'ID inválido.'], null, 422);
        }

        try {
            $service = new UsuarioService();
            $resultado = $service->cerrarSesiones($empresaId, $usuarioId, $actorId);

            if (!$resultado['ok']) {
                Response::json(false, $resultado['message'], [], [], null, 422);
            }

            Response::json(true, $resultado['message'], $resultado['data']);
        } catch (Throwable $e) {
            $this->logError('Error al cerrar sesiones de usuario: ' . $e->getMessage());
            Response::json(false, 'No se pudieron cerrar las sesiones del usuario.', [], [], null, 500);
        }
    }

    /**
     * Consulta preventiva de usuarios homónimos (nombres + apellidos) para evitar duplicaciones accidentales.
     */
    public function verificarHomonimos(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $nombres = (string) ($_GET['nombres'] ?? '');
        $apellidos = (string) ($_GET['apellidos'] ?? '');
        $excluirId = (int) ($_GET['excluir_id'] ?? 0);

        try {
            $service = new UsuarioService();
            $coincidencias = $service->verificarHomonimos(
                $empresaId,
                $nombres,
                $apellidos,
                $excluirId > 0 ? $excluirId : null
            );

            Response::json(true, 'Verificación de homónimos completada.', [
                'coincidencias' => $coincidencias,
                'total'         => count($coincidencias),
            ]);
        } catch (Throwable $e) {
            $this->logError('Error al verificar homónimos: ' . $e->getMessage());
            Response::json(false, 'No se pudo verificar homónimos en este momento.', [], [], null, 500);
        }
    }

    /**
     * Sugiere un nombre de usuario disponible en formato `nombre+numero` (ej. `walter01`).
     */
    public function sugerirUsuario(): void
    {
        $nombres = (string) ($_GET['nombres'] ?? '');

        try {
            $service = new UsuarioService();
            $sugerido = $service->sugerirUsuarioDisponible($nombres);

            Response::json(true, 'Sugerencia generada correctamente.', [
                'usuario' => $sugerido,
            ]);
        } catch (Throwable $e) {
            $this->logError('Error al sugerir nombre de usuario: ' . $e->getMessage());
            Response::json(false, 'No se pudo generar la sugerencia de usuario.', [], [], null, 500);
        }
    }

    /**
     * Busca colaboradores elegibles (personas naturales activas con rol Empleado sin cuenta asignada)
     * para poblar el selector remoto Tom Select en el modal de Usuarios.
     */
    public function buscarTerceros(): void
    {
        $empresaId = (int) ($_SESSION['empresa_id'] ?? 1);
        $q = (string) ($_GET['q'] ?? '');
        $limit = (int) ($_GET['limit'] ?? 20);

        try {
            $items = (new UsuarioService())->buscarEmpleadosDisponibles($empresaId, $q, $limit);
            Response::json(true, 'Colaboradores disponibles obtenidos correctamente.', [
                'items' => $items,
            ]);
        } catch (Throwable $e) {
            $this->logError('Error al buscar colaboradores disponibles: ' . $e->getMessage());
            Response::json(false, 'No se pudieron buscar colaboradores en este momento.', [], [], null, 500);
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

        $entry = sprintf('[%s] [USUARIOS] %s%s', date('Y-m-d H:i:s'), $message, PHP_EOL);
        @file_put_contents($logDir . '/app.log', $entry, FILE_APPEND | LOCK_EX);
    }
}
