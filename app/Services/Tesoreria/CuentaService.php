<?php

declare(strict_types=1);

namespace App\Services\Tesoreria;

use App\Core\Database;
use App\Repositories\Tesoreria\CuentaRepository;
use App\Services\Seguridad\AuditLogger;
use DomainException;
use PDO;
use Throwable;

class CuentaService
{
    public const METODOS_PAGO_META = [
        'EFECTIVO'      => 'EFECTIVO',
        'YAPE_PLIN'     => 'YAPE / PLIN',
        'TRANSFERENCIA' => 'TRANSFERENCIA',
        'DEPOSITO'      => 'DEPÓSITO',
        'TARJETA'       => 'TARJETA',
        'CHEQUE'        => 'CHEQUE',
    ];

    public const METODOS_POR_TIPO_DEFAULT = [
        'CAJA_EFECTIVO'     => ['EFECTIVO'],
        'BILLETERA_DIGITAL' => ['YAPE_PLIN'],
        'CUENTA_BANCARIA'   => ['TRANSFERENCIA', 'DEPOSITO', 'YAPE_PLIN', 'CHEQUE'],
        'POS_TARJETA'       => ['TARJETA'],
    ];

    private PDO $pdo;
    private CuentaRepository $repository;
    private AuditLogger $auditLogger;

    public function __construct(
        ?PDO $pdo = null,
        ?CuentaRepository $repository = null,
        ?AuditLogger $auditLogger = null
    ) {
        $this->pdo = $pdo ?? Database::getConnection();
        $this->repository = $repository ?? new CuentaRepository($this->pdo);
        $this->auditLogger = $auditLogger ?? new AuditLogger();
    }

    /**
     * Resuelve la lista efectiva de métodos de pago permitidos para una cuenta.
     * Si el valor almacenado es NULL o vacío, aplica el fallback oficial según el tipo de cuenta.
     *
     * @return array<int, string>
     */
    public static function resolverMetodosPermitidos(string $tipo, mixed $rawMetodos = null): array
    {
        $tipoNorm = strtoupper(trim($tipo));
        $defaults = self::METODOS_POR_TIPO_DEFAULT[$tipoNorm] ?? ['EFECTIVO'];
        $validos = array_keys(self::METODOS_PAGO_META);

        $lista = null;
        if (is_array($rawMetodos)) {
            $lista = $rawMetodos;
        } elseif (is_string($rawMetodos) && trim($rawMetodos) !== '') {
            $decoded = json_decode($rawMetodos, true);
            if (is_array($decoded)) {
                $lista = $decoded;
            }
        }

        if (!is_array($lista) || empty($lista)) {
            return $defaults;
        }

        $limpios = [];
        foreach ($lista as $item) {
            $cod = strtoupper(trim((string) $item));
            if (in_array($cod, $validos, true) && !in_array($cod, $limpios, true)) {
                $limpios[] = $cod;
            }
        }

        if (empty($limpios)) {
            return $defaults;
        }

        // Priorizar el orden natural del tipo de cuenta para que el método principal quede primero
        $ordenados = [];
        foreach ($defaults as $pref) {
            if (in_array($pref, $limpios, true)) {
                $ordenados[] = $pref;
            }
        }
        foreach ($limpios as $cod) {
            if (!in_array($cod, $ordenados, true)) {
                $ordenados[] = $cod;
            }
        }

        return $ordenados;
    }

    /**
     * @param array<string, mixed> $filtros
     * @return array<string, mixed>
     */
    public function listar(int $empresaId, array $filtros, int $page, int $perPage): array
    {
        return $this->repository->listarPaginado($empresaId, $filtros, $page, $perPage);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function obtener(int $id, int $empresaId): ?array
    {
        return $this->repository->buscarPorId($id, $empresaId);
    }

    /**
     * @param array<string, mixed> $data
     * @return array{ok: bool, message: string, errors: array<string, string>, data: array<string, mixed>}
     */
    public function guardar(int $empresaId, int $usuarioId, array $data, bool $esEdicion): array
    {
        $id = (int) ($data['id'] ?? 0);
        $metodos = is_array($data['metodos_pago_permitidos'] ?? null) ? array_values($data['metodos_pago_permitidos']) : [];
        if (empty($metodos)) {
            return [
                'ok'      => false,
                'message' => 'Selecciona al menos un método de pago permitido.',
                'errors'  => ['metodos_pago_permitidos' => 'Selecciona al menos un método de pago permitido.'],
                'data'    => [],
            ];
        }
        $data['metodos_pago_permitidos'] = CuentaService::resolverMetodosPermitidos((string) ($data['tipo'] ?? 'CAJA_EFECTIVO'), $metodos);

        $this->pdo->beginTransaction();
        try {
            if ($esEdicion) {
                $actual = $this->repository->buscarPorId($id, $empresaId, true);
                if ($actual === null) {
                    throw new DomainException('La cuenta solicitada no existe.');
                }

                $refs = $this->repository->contarReferencias($id);
                $esPrincipal = (bool) $actual['es_principal'];

                // Regla 3.7 GEMINI.md: código inmutable si es principal o tiene movimientos
                if (($esPrincipal || $refs > 0) && (string) $data['codigo'] !== (string) $actual['codigo']) {
                    throw new DomainException('El código no puede modificarse porque la cuenta es principal o ya tiene movimientos.');
                }

                if ($this->repository->existeCodigo($empresaId, (string) $data['codigo'], $id)) {
                    throw new DomainException('Ya existe otra cuenta con el código ' . (string) $data['codigo'] . '.');
                }

                if (!empty($data['es_principal'])) {
                    $this->repository->desmarcarPrincipales($empresaId, (string) $actual['moneda'], $id);
                }

                $this->repository->actualizar($id, $empresaId, array_merge($data, [
                    'updated_by' => $usuarioId,
                ]));

                $this->pdo->commit();

                $this->auditLogger->registrar(
                    'EDITAR_CUENTA_TESORERIA',
                    'tesoreria_cuentas',
                    $id,
                    [
                        'codigo'                  => $actual['codigo'],
                        'nombre'                  => $actual['nombre'],
                        'es_principal'            => (int) $actual['es_principal'],
                        'metodos_pago_permitidos' => $actual['metodos_pago_permitidos'] ?? [],
                    ],
                    [
                        'codigo'                  => $data['codigo'],
                        'nombre'                  => $data['nombre'],
                        'es_principal'            => !empty($data['es_principal']) ? 1 : 0,
                        'metodos_pago_permitidos' => $data['metodos_pago_permitidos'],
                    ],
                    $usuarioId,
                    $empresaId
                );

                return [
                    'ok'      => true,
                    'message' => 'Cuenta de tesorería actualizada correctamente.',
                    'errors'  => [],
                    'data'    => ['id' => $id],
                ];
            }

            if ($this->repository->existeCodigo($empresaId, (string) $data['codigo'])) {
                throw new DomainException('Ya existe una cuenta con el código ' . (string) $data['codigo'] . '.');
            }

            $nuevoId = $this->repository->crear(array_merge($data, [
                'empresa_id' => $empresaId,
                'created_by' => $usuarioId,
            ]));

            if (!empty($data['es_principal'])) {
                $this->repository->desmarcarPrincipales($empresaId, (string) $data['moneda'], $nuevoId);
            }

            $this->pdo->commit();

            $this->auditLogger->registrar(
                'CREAR_CUENTA_TESORERIA',
                'tesoreria_cuentas',
                $nuevoId,
                null,
                [
                    'codigo'                  => $data['codigo'],
                    'nombre'                  => $data['nombre'],
                    'tipo'                    => $data['tipo'],
                    'moneda'                  => $data['moneda'],
                    'saldo_actual'            => (float) $data['saldo_actual'],
                    'metodos_pago_permitidos' => $data['metodos_pago_permitidos'],
                ],
                $usuarioId,
                $empresaId
            );

            return [
                'ok'      => true,
                'message' => 'Cuenta de tesorería creada correctamente.',
                'errors'  => [],
                'data'    => ['id' => $nuevoId],
            ];
        } catch (DomainException $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            return [
                'ok'      => false,
                'message' => $e->getMessage(),
                'errors'  => ['codigo' => $e->getMessage()],
                'data'    => [],
            ];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * @return array{ok: bool, message: string, data: array<string, mixed>}
     */
    public function cambiarEstado(int $id, int $empresaId, string $nuevoEstado, int $usuarioId): array
    {
        $estado = strtoupper(trim($nuevoEstado));
        if (!in_array($estado, ['ACTIVO', 'INACTIVO'], true)) {
            return ['ok' => false, 'message' => 'Estado inválido.', 'data' => []];
        }

        $actual = $this->repository->buscarPorId($id, $empresaId);
        if ($actual === null) {
            return ['ok' => false, 'message' => 'La cuenta solicitada no existe.', 'data' => []];
        }

        if ((bool) $actual['es_principal'] && $estado === 'INACTIVO') {
            return ['ok' => false, 'message' => 'No puedes desactivar la cuenta principal mientras esté marcada como principal.', 'data' => []];
        }

        $this->repository->cambiarEstado($id, $empresaId, $estado, $usuarioId);

        $this->auditLogger->registrar(
            'CAMBIAR_ESTADO_CUENTA_TESORERIA',
            'tesoreria_cuentas',
            $id,
            ['estado' => $actual['estado']],
            ['estado' => $estado],
            $usuarioId,
            $empresaId
        );

        return [
            'ok'      => true,
            'message' => $estado === 'ACTIVO' ? 'Cuenta activada correctamente.' : 'Cuenta desactivada correctamente.',
            'data'    => ['id' => $id, 'estado' => $estado],
        ];
    }

    /**
     * Eliminación lógica (Regla 3.2 GEMINI.md): solo si es_principal = 0 y 0 movimientos.
     *
     * @return array{ok: bool, message: string, data: array<string, mixed>}
     */
    public function eliminar(int $id, int $empresaId, int $usuarioId): array
    {
        $this->pdo->beginTransaction();
        try {
            $actual = $this->repository->buscarPorId($id, $empresaId, true);
            if ($actual === null) {
                throw new DomainException('La cuenta solicitada no existe.');
            }
            if ((bool) $actual['es_principal']) {
                throw new DomainException('No se puede eliminar una cuenta principal.');
            }
            $refs = $this->repository->contarReferencias($id);
            if ($refs > 0) {
                throw new DomainException('No se puede eliminar la cuenta porque tiene movimientos asociados. Puedes desactivarla en su lugar.');
            }

            $sufijo = '__D' . $id;
            $base = mb_substr((string) $actual['codigo'], 0, max(1, 30 - mb_strlen($sufijo)));
            $codigoArchivado = $base . $sufijo;

            $this->repository->eliminarLogico($id, $empresaId, $codigoArchivado, $usuarioId);
            $this->pdo->commit();

            $this->auditLogger->registrar(
                'ELIMINAR_CUENTA_TESORERIA',
                'tesoreria_cuentas',
                $id,
                ['codigo' => $actual['codigo'], 'nombre' => $actual['nombre']],
                ['deleted' => true],
                $usuarioId,
                $empresaId
            );

            return [
                'ok'      => true,
                'message' => 'Cuenta eliminada correctamente.',
                'data'    => ['id' => $id],
            ];
        } catch (DomainException $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            return ['ok' => false, 'message' => $e->getMessage(), 'data' => []];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }
}
