<?php

declare(strict_types=1);

namespace App\Services\Tesoreria;

use App\Core\Database;
use App\Core\FileUploader;
use App\Repositories\Tesoreria\ConceptoRepository;
use App\Repositories\Tesoreria\CuentaRepository;
use App\Repositories\Tesoreria\MovimientoRepository;
use App\Services\Seguridad\AuditLogger;
use DomainException;
use PDO;
use PDOException;
use Throwable;

class TesoreriaService
{
    public const VOUCHER_MAX_BYTES = 4194304; // 4 MB
    public const VOUCHER_ALLOWED_MIMES = [
        'image/jpeg'      => 'jpg',
        'image/png'       => 'png',
        'image/webp'      => 'webp',
        'application/pdf' => 'pdf',
    ];

    private PDO $pdo;
    private CuentaRepository $cuentaRepo;
    private ConceptoRepository $conceptoRepo;
    private MovimientoRepository $movimientoRepo;
    private AuditLogger $auditLogger;

    public function __construct(
        ?PDO $pdo = null,
        ?AuditLogger $auditLogger = null,
        ?CuentaRepository $cuentaRepo = null,
        ?ConceptoRepository $conceptoRepo = null,
        ?MovimientoRepository $movimientoRepo = null
    ) {
        $this->pdo = $pdo ?? Database::getConnection();
        $this->auditLogger = $auditLogger ?? new AuditLogger();
        $this->cuentaRepo = $cuentaRepo ?? new CuentaRepository($this->pdo);
        $this->conceptoRepo = $conceptoRepo ?? new ConceptoRepository($this->pdo);
        $this->movimientoRepo = $movimientoRepo ?? new MovimientoRepository($this->pdo);
    }

    /**
     * Registra un movimiento manual: INGRESO, EGRESO o TRANSFERENCIA_INTERNA.
     *
     * @param array<string, mixed> $data
     * @return array{ok: bool, message: string, errors: array<string, string>, data: array<string, mixed>}
     */
    public function registrarMovimientoManual(int $empresaId, int $sucursalId, int $usuarioId, array $data): array
    {
        $idempotencyKey = !empty($data['idempotency_key']) ? (string) $data['idempotency_key'] : null;

        $this->pdo->beginTransaction();
        try {
            if ($idempotencyKey !== null) {
                $existente = $this->movimientoRepo->buscarPorIdempotencyKey($empresaId, $idempotencyKey);
                if ($existente !== null) {
                    $this->pdo->commit();
                    return [
                        'ok'      => true,
                        'message' => sprintf('Movimiento %s ya fue registrado previamente.', (string) $existente['codigo_movimiento']),
                        'errors'  => [],
                        'data'    => ['id' => (int) $existente['id'], 'codigo_movimiento' => (string) $existente['codigo_movimiento'], 'duplicado' => true],
                    ];
                }
            }

            $tipo = (string) $data['tipo_movimiento'];
            $monto = round((float) $data['monto'], 2);

            $cuentaOrigen = $this->cuentaRepo->buscarPorId((int) $data['cuenta_id'], $empresaId, true);
            if ($cuentaOrigen === null || (string) $cuentaOrigen['estado'] !== 'ACTIVO') {
                throw new DomainException('La cuenta origen no existe o está inactiva.');
            }

            $moneda = (string) $cuentaOrigen['moneda'];
            $cuentaDestino = null;
            $conceptoId = (int) ($data['concepto_id'] ?? 0);

            if ($tipo === 'TRANSFERENCIA_INTERNA') {
                $cuentaDestino = $this->cuentaRepo->buscarPorId((int) $data['cuenta_destino_id'], $empresaId, true);
                if ($cuentaDestino === null || (string) $cuentaDestino['estado'] !== 'ACTIVO') {
                    throw new DomainException('La cuenta destino no existe o está inactiva.');
                }
                if ((string) $cuentaDestino['moneda'] !== $moneda) {
                    throw new DomainException('La transferencia interna requiere que ambas cuentas tengan la misma moneda.');
                }
                $conceptoTransf = $this->conceptoRepo->buscarPorCodigo($empresaId, 'TRANSFERENCIA_INTERNA');
                if ($conceptoTransf === null) {
                    throw new DomainException('No existe el concepto de sistema TRANSFERENCIA_INTERNA.');
                }
                $conceptoId = (int) $conceptoTransf['id'];
            } else {
                $concepto = $this->conceptoRepo->buscarPorId($conceptoId, $empresaId);
                if ($concepto === null) {
                    throw new DomainException('El concepto seleccionado no existe o está inactivo.');
                }
                if ((string) $concepto['tipo_flujo'] !== 'AMBOS' && (string) $concepto['tipo_flujo'] !== $tipo) {
                    throw new DomainException('El concepto seleccionado no corresponde al tipo de movimiento.');
                }
            }

            if (!empty($data['numero_operacion'])) {
                if ($this->movimientoRepo->existeNumeroOperacion($empresaId, (int) $cuentaOrigen['id'], (string) $data['numero_operacion'])) {
                    throw new DomainException('El número de operación ' . (string) $data['numero_operacion'] . ' ya fue registrado en esta cuenta.');
                }
            }

            $this->validarMetodoPagoEnCuenta((string) $data['metodo_pago'], $cuentaOrigen, $cuentaDestino);

            $voucherPath = !empty($data['voucher_path']) ? (string) $data['voucher_path'] : null;
            if (self::voucherEsObligatorio((string) $data['metodo_pago']) && $voucherPath === null) {
                throw new DomainException('Debes adjuntar el voucher o comprobante de pago para este método.');
            }

            $saldoOrigen = (float) $cuentaOrigen['saldo_actual'];
            if (in_array($tipo, ['EGRESO', 'TRANSFERENCIA_INTERNA'], true)) {
                if ((string) $cuentaOrigen['tipo'] === 'CAJA_EFECTIVO' && $saldoOrigen < $monto) {
                    throw new DomainException(
                        sprintf('Saldo insuficiente en %s (disponible: %s %s).', (string) $cuentaOrigen['nombre'], $moneda, number_format($saldoOrigen, 2))
                    );
                }
                $nuevoSaldoOrigen = round($saldoOrigen - $monto, 2);
            } else {
                $nuevoSaldoOrigen = round($saldoOrigen + $monto, 2);
            }

            $this->cuentaRepo->actualizarSaldo((int) $cuentaOrigen['id'], $empresaId, number_format($nuevoSaldoOrigen, 2, '.', ''), $usuarioId);

            if ($cuentaDestino !== null) {
                $nuevoSaldoDestino = round((float) $cuentaDestino['saldo_actual'] + $monto, 2);
                $this->cuentaRepo->actualizarSaldo((int) $cuentaDestino['id'], $empresaId, number_format($nuevoSaldoDestino, 2, '.', ''), $usuarioId);
            }

            $anio = substr((string) $data['fecha_movimiento'], 0, 4);
            $codigoMov = $this->movimientoRepo->generarSiguienteCodigo($empresaId, $anio);

            $movId = $this->movimientoRepo->crearMovimiento([
                'empresa_id'        => $empresaId,
                'sucursal_id'       => $sucursalId,
                'codigo_movimiento' => $codigoMov,
                'idempotency_key'   => $idempotencyKey,
                'cuenta_id'         => (int) $cuentaOrigen['id'],
                'cuenta_destino_id' => $cuentaDestino !== null ? (int) $cuentaDestino['id'] : null,
                'concepto_id'       => $conceptoId,
                'tercero_id'        => $data['tercero_id'] ?? null,
                'tipo_movimiento'   => $tipo,
                'metodo_pago'       => $data['metodo_pago'],
                'moneda'            => $moneda,
                'monto'             => number_format($monto, 2, '.', ''),
                'fecha_movimiento'  => $data['fecha_movimiento'],
                'numero_operacion'  => $data['numero_operacion'] ?? null,
                'voucher_path'      => $voucherPath,
                'observaciones'     => $data['observaciones'] ?? null,
                'origen'            => $data['origen'] ?? 'MANUAL',
                'estado'            => 'CONFIRMADO',
                'created_by'        => $usuarioId,
            ]);

            $this->pdo->commit();

            $this->auditLogger->registrar(
                'REGISTRAR_MOVIMIENTO_TESORERIA',
                'tesoreria_movimientos',
                $movId,
                null,
                [
                    'codigo_movimiento' => $codigoMov,
                    'tipo_movimiento'   => $tipo,
                    'cuenta_id'         => (int) $cuentaOrigen['id'],
                    'cuenta_destino_id' => $cuentaDestino !== null ? (int) $cuentaDestino['id'] : null,
                    'moneda'            => $moneda,
                    'monto'             => $monto,
                ],
                $usuarioId,
                $empresaId
            );

            return [
                'ok'      => true,
                'message' => sprintf('Movimiento %s registrado correctamente.', $codigoMov),
                'errors'  => [],
                'data'    => ['id' => $movId, 'codigo_movimiento' => $codigoMov],
            ];
        } catch (DomainException $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            $campoError = str_contains(mb_strtolower($e->getMessage(), 'UTF-8'), 'método de pago')
                ? 'metodo_pago'
                : 'monto';
            return [
                'ok'      => false,
                'message' => $e->getMessage(),
                'errors'  => [$campoError => $e->getMessage()],
                'data'    => [],
            ];
        } catch (PDOException $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            if ($idempotencyKey !== null && $e->getCode() === '23000') {
                $existente = $this->movimientoRepo->buscarPorIdempotencyKey($empresaId, $idempotencyKey);
                if ($existente !== null) {
                    return [
                        'ok'      => true,
                        'message' => sprintf('Movimiento %s ya fue registrado previamente.', (string) $existente['codigo_movimiento']),
                        'errors'  => [],
                        'data'    => ['id' => (int) $existente['id'], 'codigo_movimiento' => (string) $existente['codigo_movimiento'], 'duplicado' => true],
                    ];
                }
            }
            throw $e;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Registra un cobro (INGRESO) aplicado a 1 o más Ventas confirmadas.
     *
     * @param array<string, mixed> $data
     * @return array{ok: bool, message: string, errors: array<string, string>, data: array<string, mixed>}
     */
    public function registrarCobroVentas(int $empresaId, int $sucursalId, int $usuarioId, array $data): array
    {
        return $this->aplicarDocumentos('VENTA', $empresaId, $sucursalId, $usuarioId, $data);
    }

    /**
     * Registra un pago (EGRESO) aplicado a 1 o más Compras confirmadas.
     *
     * @param array<string, mixed> $data
     * @return array{ok: bool, message: string, errors: array<string, string>, data: array<string, mixed>}
     */
    public function registrarPagoCompras(int $empresaId, int $sucursalId, int $usuarioId, array $data): array
    {
        return $this->aplicarDocumentos('COMPRA', $empresaId, $sucursalId, $usuarioId, $data);
    }

    /**
     * Ejecuta el pago/cobro rápido desde VentaService::confirmar() o CompraService::confirmar()
     * dentro de la transacción ya abierta por el documento origen.
     *
     * @return array{id: int, codigo_movimiento: string, cuenta_id: int, cuenta_nombre: string, metodo_pago: string, moneda: string, monto: float}|null
     */
    public function registrarPagoRapidoDesdeDocumento(
        int $empresaId,
        int $sucursalId,
        int $usuarioId,
        string $documentoTipo,
        int $documentoId,
        string $moneda,
        float $monto,
        ?int $terceroId,
        string $codigoDoc,
        ?int $cuentaId = null,
        string $metodoPago = 'EFECTIVO',
        ?string $numeroOperacion = null,
        ?string $voucherPath = null
    ): ?array {
        $monto = round($monto, 2);
        if ($monto <= 0) {
            return null;
        }

        // Si ya existe una aplicación activa para este documento, no duplicar
        if ($this->movimientoRepo->sumarAplicacionesActivas($empresaId, $documentoTipo, $documentoId) > 0) {
            return null;
        }

        $metodosPermitidos = ['EFECTIVO', 'YAPE_PLIN', 'TRANSFERENCIA', 'DEPOSITO', 'TARJETA', 'CHEQUE'];
        $metodoNorm = mb_strtoupper(trim($metodoPago), 'UTF-8');
        if ($metodoNorm === '') {
            $metodoNorm = 'EFECTIVO';
        }
        if (!in_array($metodoNorm, $metodosPermitidos, true)) {
            throw new DomainException('El método de pago seleccionado no es válido.');
        }

        $numOpTrim = $numeroOperacion !== null ? mb_strtoupper(trim($numeroOperacion), 'UTF-8') : '';
        $numOpFinal = $numOpTrim !== '' ? $numOpTrim : null;
        if ($numOpFinal !== null && mb_strlen($numOpFinal, 'UTF-8') > 60) {
            throw new DomainException('El número de operación no puede exceder 60 caracteres.');
        }

        if ($cuentaId !== null && $cuentaId > 0) {
            $cuentaLock = $this->cuentaRepo->buscarPorId($cuentaId, $empresaId, true);
            if ($cuentaLock === null || (string) $cuentaLock['estado'] !== 'ACTIVO') {
                throw new DomainException('La caja o cuenta destino seleccionada no existe o está inactiva.');
            }
            if ((string) $cuentaLock['moneda'] !== $moneda) {
                throw new DomainException(
                    sprintf('La moneda de la cuenta seleccionada (%s) no coincide con la moneda de la venta (%s).', (string) $cuentaLock['moneda'], $moneda)
                );
            }
        } else {
            $cuenta = $this->cuentaRepo->buscarCuentaPorDefecto($empresaId, $moneda, $sucursalId);
            if ($cuenta === null) {
                throw new DomainException(
                    sprintf('No existe ninguna caja o cuenta activa en %s para registrar el pago rápido.', $moneda)
                );
            }

            // Bloquear cuenta para actualizar saldo con seguridad
            $cuentaLock = $this->cuentaRepo->buscarPorId((int) $cuenta['id'], $empresaId, true);
            if ($cuentaLock === null || (string) $cuentaLock['estado'] !== 'ACTIVO') {
                throw new DomainException('No se pudo bloquear la cuenta de tesorería por defecto.');
            }
        }

        if ($numOpFinal !== null && $this->movimientoRepo->existeNumeroOperacion($empresaId, (int) $cuentaLock['id'], $numOpFinal)) {
            throw new DomainException('El número de operación ' . $numOpFinal . ' ya fue registrado en esta cuenta.');
        }

        $this->validarMetodoPagoEnCuenta($metodoNorm, $cuentaLock);

        $voucherPathClean = ($voucherPath !== null && trim($voucherPath) !== '') ? trim($voucherPath) : null;
        if (self::voucherEsObligatorio($metodoNorm) && $voucherPathClean === null) {
            throw new DomainException('Debes adjuntar el voucher o comprobante de pago para este método.');
        }

        $esIngreso = $documentoTipo === 'VENTA';
        $tipoMov = $esIngreso ? 'INGRESO' : 'EGRESO';
        $conceptoCodigo = $esIngreso ? 'COBRO_VENTA' : 'PAGO_COMPRA';
        $concepto = $this->conceptoRepo->buscarPorCodigo($empresaId, $conceptoCodigo);
        if ($concepto === null) {
            throw new DomainException('No existe el concepto de sistema ' . $conceptoCodigo . '.');
        }

        $saldoActual = (float) $cuentaLock['saldo_actual'];
        if (!$esIngreso && (string) $cuentaLock['tipo'] === 'CAJA_EFECTIVO' && $saldoActual < $monto) {
            throw new DomainException(
                sprintf('Saldo insuficiente en %s para pago rápido de %s.', (string) $cuentaLock['nombre'], $codigoDoc)
            );
        }

        $nuevoSaldo = $esIngreso ? round($saldoActual + $monto, 2) : round($saldoActual - $monto, 2);
        $this->cuentaRepo->actualizarSaldo((int) $cuentaLock['id'], $empresaId, number_format($nuevoSaldo, 2, '.', ''), $usuarioId);

        $fecha = date('Y-m-d H:i:s');
        $codigoMov = $this->movimientoRepo->generarSiguienteCodigo($empresaId, date('Y'));
        $movId = $this->movimientoRepo->crearMovimiento([
            'empresa_id'        => $empresaId,
            'sucursal_id'       => $sucursalId,
            'codigo_movimiento' => $codigoMov,
            'cuenta_id'         => (int) $cuentaLock['id'],
            'cuenta_destino_id' => null,
            'concepto_id'       => (int) $concepto['id'],
            'tercero_id'        => $terceroId,
            'tipo_movimiento'   => $tipoMov,
            'metodo_pago'       => $metodoNorm,
            'moneda'            => $moneda,
            'monto'             => number_format($monto, 2, '.', ''),
            'fecha_movimiento'  => $fecha,
            'numero_operacion'  => $numOpFinal,
            'voucher_path'      => $voucherPathClean,
            'observaciones'     => sprintf('%s inmediato al confirmar %s', $esIngreso ? 'Cobro' : 'Pago', $codigoDoc),
            'origen'            => 'SISTEMA',
            'estado'            => 'CONFIRMADO',
            'created_by'        => $usuarioId,
        ]);

        $this->movimientoRepo->crearAplicacion(
            $empresaId,
            $movId,
            $documentoTipo,
            $documentoId,
            number_format($monto, 2, '.', ''),
            $fecha,
            $usuarioId
        );

        $montoFmt = number_format($monto, 2, '.', '');
        if ($esIngreso) {
            $this->movimientoRepo->actualizarPagoVenta($documentoId, $empresaId, $montoFmt, 'PAGADO', $usuarioId);
        } else {
            $this->movimientoRepo->actualizarPagoCompra($documentoId, $empresaId, $montoFmt, 'PAGADO', $usuarioId);
        }

        return [
            'id'                => $movId,
            'codigo_movimiento' => $codigoMov,
            'cuenta_id'         => (int) $cuentaLock['id'],
            'cuenta_nombre'     => (string) $cuentaLock['nombre'],
            'metodo_pago'       => $metodoNorm,
            'moneda'            => $moneda,
            'monto'             => $monto,
        ];
    }

    /**
     * Anula un movimiento confirmado: revierte saldos de cuenta(s) y recalcula pagos de Ventas/Compras.
     *
     * @return array{ok: bool, message: string, data: array<string, mixed>}
     */
    public function anularMovimiento(int $empresaId, int $usuarioId, int $movimientoId, string $motivo): array
    {
        $this->pdo->beginTransaction();
        try {
            $mov = $this->movimientoRepo->buscarPorId($movimientoId, $empresaId, true);
            if ($mov === null) {
                throw new DomainException('El movimiento solicitado no existe.');
            }
            if ((string) $mov['estado'] !== 'CONFIRMADO') {
                throw new DomainException('Solo se pueden anular movimientos en estado CONFIRMADO.');
            }

            $monto = (float) $mov['monto'];
            $tipo = (string) $mov['tipo_movimiento'];

            $cuentaOrigen = $this->cuentaRepo->buscarPorId((int) $mov['cuenta_id'], $empresaId, true);
            if ($cuentaOrigen === null) {
                throw new DomainException('La cuenta origen asociada ya no existe.');
            }

            $saldoOrigen = (float) $cuentaOrigen['saldo_actual'];
            if ($tipo === 'INGRESO') {
                if ((string) $cuentaOrigen['tipo'] === 'CAJA_EFECTIVO' && $saldoOrigen < $monto) {
                    throw new DomainException('No hay saldo suficiente en caja para revertir este ingreso.');
                }
                $nuevoSaldoOrigen = round($saldoOrigen - $monto, 2);
            } else {
                // EGRESO o TRANSFERENCIA_INTERNA: devuelve el monto a la cuenta origen
                $nuevoSaldoOrigen = round($saldoOrigen + $monto, 2);
            }
            $this->cuentaRepo->actualizarSaldo((int) $cuentaOrigen['id'], $empresaId, number_format($nuevoSaldoOrigen, 2, '.', ''), $usuarioId);

            if ($tipo === 'TRANSFERENCIA_INTERNA' && $mov['cuenta_destino_id'] !== null) {
                $cuentaDestino = $this->cuentaRepo->buscarPorId((int) $mov['cuenta_destino_id'], $empresaId, true);
                if ($cuentaDestino !== null) {
                    $saldoDestino = (float) $cuentaDestino['saldo_actual'];
                    if ((string) $cuentaDestino['tipo'] === 'CAJA_EFECTIVO' && $saldoDestino < $monto) {
                        throw new DomainException('No hay saldo suficiente en la cuenta destino para revertir la transferencia.');
                    }
                    $nuevoSaldoDestino = round($saldoDestino - $monto, 2);
                    $this->cuentaRepo->actualizarSaldo((int) $cuentaDestino['id'], $empresaId, number_format($nuevoSaldoDestino, 2, '.', ''), $usuarioId);
                }
            }

            $aplicaciones = $this->movimientoRepo->listarAplicacionesPorMovimiento($movimientoId, $empresaId);

            // Verificar si el movimiento generó un anticipo que ya fue consumido parcial o totalmente
            $anticipo = $this->movimientoRepo->buscarAnticipoPorMovimiento($empresaId, $movimientoId, true);
            if ($anticipo !== null && (string) $anticipo['estado'] !== 'ANULADO') {
                $montoOrig = round((float) $anticipo['monto_original'], 2);
                $montoDisp = round((float) $anticipo['monto_disponible'], 2);
                if ($montoDisp < $montoOrig - 0.009) {
                    throw new DomainException(
                        sprintf(
                            'No se puede anular este voucher porque parte del saldo a favor (%s %s) ya fue consumido.',
                            (string) $anticipo['moneda'],
                            number_format($montoOrig - $montoDisp, 2)
                        )
                    );
                }
            }

            $this->movimientoRepo->marcarMovimientoAnulado($movimientoId, $empresaId, $usuarioId, $motivo);

            if ($anticipo !== null && (string) $anticipo['estado'] !== 'ANULADO') {
                $this->movimientoRepo->anularAnticipoPorMovimiento($empresaId, $movimientoId, $usuarioId, $motivo);
            }

            foreach ($aplicaciones as $apl) {
                if ((string) $apl['estado'] !== 'ACTIVO') {
                    continue;
                }
                $this->recalcularDocumento($empresaId, (string) $apl['documento_tipo'], (int) $apl['documento_id'], $usuarioId);
            }

            $this->pdo->commit();

            $this->auditLogger->registrar(
                'ANULAR_MOVIMIENTO_TESORERIA',
                'tesoreria_movimientos',
                $movimientoId,
                ['estado' => 'CONFIRMADO', 'monto' => $monto],
                ['estado' => 'ANULADO', 'motivo' => $motivo],
                $usuarioId,
                $empresaId
            );

            return [
                'ok'      => true,
                'message' => sprintf('Movimiento %s anulado y saldos revertidos correctamente.', (string) $mov['codigo_movimiento']),
                'data'    => ['id' => $movimientoId],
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

    /**
     * Simula cómo se repartiría un voucher único en orden FIFO para un tercero y moneda (sin persistir cambios).
     *
     * @return array{moneda: string, monto_voucher: float, total_deuda: float, total_aplicado: float, excedente: float, aplicaciones: array<int, array<string, mixed>>}
     */
    public function previsualizarVoucherFifo(
        int $empresaId,
        string $documentoTipo,
        int $terceroId,
        string $moneda,
        float $montoVoucher
    ): array {
        $monedaNorm = strtoupper(trim($moneda));
        $montoRestante = max(0.0, round($montoVoucher, 2));
        $abiertos = $this->movimientoRepo->listarDocumentosAbiertosFifo($empresaId, $documentoTipo, $terceroId, $monedaNorm, false);

        $totalDeuda = 0.0;
        $totalAplicado = 0.0;
        $plan = [];

        foreach ($abiertos as $doc) {
            $saldo = round((float) $doc['saldo_pendiente'], 2);
            if ($saldo <= 0) {
                continue;
            }
            $totalDeuda = round($totalDeuda + $saldo, 2);
            $aplicar = $montoRestante > 0 ? min($saldo, $montoRestante) : 0.0;
            $aplicar = round($aplicar, 2);
            $montoRestante = round($montoRestante - $aplicar, 2);
            $totalAplicado = round($totalAplicado + $aplicar, 2);

            $plan[] = [
                'documento_id'       => (int) $doc['id'],
                'codigo_documento'   => (string) $doc['codigo_documento'],
                'comprobante'        => trim(implode('-', array_filter([(string) ($doc['serie_comprobante'] ?? ''), (string) ($doc['numero_comprobante'] ?? '')]))),
                'fecha_emision'      => (string) $doc['fecha_emision'],
                'fecha_vencimiento'  => $doc['fecha_vencimiento'],
                'total'              => round((float) $doc['total'], 2),
                'saldo_pendiente'    => $saldo,
                'monto_a_aplicar'    => $aplicar,
                'saldo_resultante'   => round($saldo - $aplicar, 2),
                'estado_resultante'  => ($saldo - $aplicar) <= 0.009 ? 'PAGADO' : ($aplicar > 0 ? 'PARCIAL' : (string) $doc['estado_pago']),
            ];
        }

        return [
            'moneda'         => $monedaNorm,
            'monto_voucher'  => round(max(0.0, $montoVoucher), 2),
            'total_deuda'    => $totalDeuda,
            'total_aplicado' => $totalAplicado,
            'excedente'      => max(0.0, $montoRestante),
            'aplicaciones'   => $plan,
        ];
    }

    /**
     * Registra un voucher único por tercero y moneda, repartiéndolo en orden FIFO sobre las deudas abiertas.
     * Si sobra remanente tras liquidar todo lo abierto, queda como anticipo/saldo a favor en tesoreria_anticipos.
     *
     * @param array<string, mixed> $data
     * @return array{ok: bool, message: string, errors: array<string, string>, data: array<string, mixed>}
     */
    public function registrarVoucherFifo(
        string $documentoTipo,
        int $empresaId,
        int $sucursalId,
        int $usuarioId,
        array $data
    ): array {
        $esVenta = strtoupper($documentoTipo) === 'VENTA';
        $tipoMov = $esVenta ? 'INGRESO' : 'EGRESO';
        $tipoAnticipo = $esVenta ? 'CXC' : 'CXP';
        $idempotencyKey = !empty($data['idempotency_key']) ? (string) $data['idempotency_key'] : null;

        $this->pdo->beginTransaction();
        try {
            if ($idempotencyKey !== null) {
                $existente = $this->movimientoRepo->buscarPorIdempotencyKey($empresaId, $idempotencyKey);
                if ($existente !== null) {
                    $this->pdo->commit();
                    return [
                        'ok'      => true,
                        'message' => sprintf('%s %s ya fue registrado previamente.', $esVenta ? 'Cobro' : 'Pago', (string) $existente['codigo_movimiento']),
                        'errors'  => [],
                        'data'    => ['id' => (int) $existente['id'], 'codigo_movimiento' => (string) $existente['codigo_movimiento'], 'duplicado' => true],
                    ];
                }
            }

            $terceroId = (int) $data['tercero_id'];
            $moneda = strtoupper(trim((string) $data['moneda']));
            $montoTotal = round((float) $data['monto'], 2);

            $cuenta = $this->cuentaRepo->buscarPorId((int) $data['cuenta_id'], $empresaId, true);
            if ($cuenta === null || (string) $cuenta['estado'] !== 'ACTIVO') {
                throw new DomainException('La caja o cuenta seleccionada no existe o está inactiva.');
            }
            if ((string) $cuenta['moneda'] !== $moneda) {
                throw new DomainException(
                    sprintf('La moneda de la cuenta (%s) no coincide con la moneda del voucher (%s).', (string) $cuenta['moneda'], $moneda)
                );
            }

            if (!empty($data['numero_operacion'])) {
                if ($this->movimientoRepo->existeNumeroOperacion($empresaId, (int) $cuenta['id'], (string) $data['numero_operacion'])) {
                    throw new DomainException('El número de operación ' . (string) $data['numero_operacion'] . ' ya fue registrado en esta cuenta.');
                }
            }

            $this->validarMetodoPagoEnCuenta((string) $data['metodo_pago'], $cuenta);

            $voucherPath = !empty($data['voucher_path']) ? (string) $data['voucher_path'] : null;
            if (self::voucherEsObligatorio((string) $data['metodo_pago']) && $voucherPath === null) {
                throw new DomainException('Debes adjuntar el voucher o comprobante de pago para este método.');
            }

            $saldoCuenta = (float) $cuenta['saldo_actual'];
            if (!$esVenta && (string) $cuenta['tipo'] === 'CAJA_EFECTIVO' && $saldoCuenta < $montoTotal) {
                throw new DomainException(
                    sprintf('Saldo insuficiente en %s (disponible: %s %s).', (string) $cuenta['nombre'], $moneda, number_format($saldoCuenta, 2))
                );
            }

            // Bloquear deudas abiertas del tercero y moneda en estricto orden FIFO
            $abiertos = $this->movimientoRepo->listarDocumentosAbiertosFifo($empresaId, $documentoTipo, $terceroId, $moneda, true);
            $remanente = $montoTotal;
            $aplicacionesPlan = [];

            foreach ($abiertos as $doc) {
                if ($remanente <= 0) {
                    break;
                }
                $saldoDoc = round((float) $doc['saldo_pendiente'], 2);
                if ($saldoDoc <= 0) {
                    continue;
                }
                $aplicar = round(min($saldoDoc, $remanente), 2);
                $remanente = round($remanente - $aplicar, 2);
                $aplicacionesPlan[] = [
                    'documento_id' => (int) $doc['id'],
                    'codigo'       => (string) $doc['codigo_documento'],
                    'monto'        => $aplicar,
                ];
            }

            // Elegir concepto: si no hubo documentos abiertos, registrar como anticipo puro
            $conceptoCodigo = !empty($aplicacionesPlan)
                ? ($esVenta ? 'COBRO_VENTA' : 'PAGO_COMPRA')
                : ($esVenta ? 'ANTICIPO_CLIENTE' : 'ANTICIPO_PROVEEDOR');
            $concepto = $this->conceptoRepo->buscarPorCodigo($empresaId, $conceptoCodigo);
            if ($concepto === null) {
                $concepto = $this->conceptoRepo->buscarPorCodigo($empresaId, $esVenta ? 'COBRO_VENTA' : 'PAGO_COMPRA');
            }
            if ($concepto === null) {
                throw new DomainException('No existe el concepto de sistema ' . $conceptoCodigo . '.');
            }

            // Actualizar saldo de caja/banco UNA SOLA VEZ por el monto total del voucher
            $nuevoSaldo = $esVenta
                ? round($saldoCuenta + $montoTotal, 2)
                : round($saldoCuenta - $montoTotal, 2);
            $this->cuentaRepo->actualizarSaldo((int) $cuenta['id'], $empresaId, number_format($nuevoSaldo, 2, '.', ''), $usuarioId);

            $anio = substr((string) $data['fecha_movimiento'], 0, 4);
            $codigoMov = $this->movimientoRepo->generarSiguienteCodigo($empresaId, $anio);

            $movId = $this->movimientoRepo->crearMovimiento([
                'empresa_id'        => $empresaId,
                'sucursal_id'       => $sucursalId,
                'codigo_movimiento' => $codigoMov,
                'idempotency_key'   => $idempotencyKey,
                'cuenta_id'         => (int) $cuenta['id'],
                'cuenta_destino_id' => null,
                'concepto_id'       => (int) $concepto['id'],
                'tercero_id'        => $terceroId,
                'tipo_movimiento'   => $tipoMov,
                'metodo_pago'       => $data['metodo_pago'],
                'moneda'            => $moneda,
                'monto'             => number_format($montoTotal, 2, '.', ''),
                'fecha_movimiento'  => $data['fecha_movimiento'],
                'numero_operacion'  => $data['numero_operacion'] ?? null,
                'voucher_path'      => $voucherPath,
                'observaciones'     => $data['observaciones'] ?? null,
                'origen'            => $data['origen'] ?? 'MANUAL',
                'estado'            => 'CONFIRMADO',
                'created_by'        => $usuarioId,
            ]);

            foreach ($aplicacionesPlan as $ap) {
                $this->movimientoRepo->crearAplicacion(
                    $empresaId,
                    $movId,
                    $esVenta ? 'VENTA' : 'COMPRA',
                    $ap['documento_id'],
                    number_format($ap['monto'], 2, '.', ''),
                    (string) $data['fecha_movimiento'],
                    $usuarioId
                );
                $this->recalcularDocumento($empresaId, $esVenta ? 'VENTA' : 'COMPRA', $ap['documento_id'], $usuarioId);
            }

            $anticipoId = null;
            $montoExcedente = max(0.0, round($remanente, 2));
            if ($montoExcedente > 0) {
                $fmtExc = number_format($montoExcedente, 2, '.', '');
                $anticipoId = $this->movimientoRepo->crearAnticipo([
                    'empresa_id'           => $empresaId,
                    'sucursal_id'          => $sucursalId,
                    'tercero_id'           => $terceroId,
                    'tipo'                 => $tipoAnticipo,
                    'moneda'               => $moneda,
                    'movimiento_origen_id' => $movId,
                    'monto_original'       => $fmtExc,
                    'monto_disponible'     => $fmtExc,
                    'created_by'           => $usuarioId,
                ]);
            }

            $this->pdo->commit();

            $this->auditLogger->registrar(
                $esVenta ? 'COBRAR_VENTA_TESORERIA' : 'PAGAR_COMPRA_TESORERIA',
                'tesoreria_movimientos',
                $movId,
                null,
                [
                    'codigo_movimiento' => $codigoMov,
                    'tercero_id'        => $terceroId,
                    'cuenta_id'         => (int) $cuenta['id'],
                    'moneda'            => $moneda,
                    'monto'             => $montoTotal,
                    'documentos'        => count($aplicacionesPlan),
                    'anticipo_generado' => $montoExcedente,
                    'modo'              => 'FIFO',
                ],
                $usuarioId,
                $empresaId
            );

            $msg = sprintf(
                '%s %s registrado por %s %s (%d doc. amortizados).',
                $esVenta ? 'Cobro' : 'Pago',
                $codigoMov,
                $moneda,
                number_format($montoTotal, 2),
                count($aplicacionesPlan)
            );
            if ($montoExcedente > 0) {
                $msg .= sprintf(' Excedente guardado como saldo a favor: %s %s.', $moneda, number_format($montoExcedente, 2));
            }

            return [
                'ok'      => true,
                'message' => $msg,
                'errors'  => [],
                'data'    => [
                    'id'                => $movId,
                    'codigo_movimiento' => $codigoMov,
                    'aplicaciones'      => $aplicacionesPlan,
                    'anticipo_id'       => $anticipoId,
                    'excedente'         => $montoExcedente,
                ],
            ];
        } catch (DomainException $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            return [
                'ok'      => false,
                'message' => $e->getMessage(),
                'errors'  => ['monto' => $e->getMessage()],
                'data'    => [],
            ];
        } catch (PDOException $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            if ($idempotencyKey !== null && $e->getCode() === '23000') {
                $existente = $this->movimientoRepo->buscarPorIdempotencyKey($empresaId, $idempotencyKey);
                if ($existente !== null) {
                    return [
                        'ok'      => true,
                        'message' => sprintf('%s %s ya fue registrado previamente.', $esVenta ? 'Cobro' : 'Pago', (string) $existente['codigo_movimiento']),
                        'errors'  => [],
                        'data'    => ['id' => (int) $existente['id'], 'codigo_movimiento' => (string) $existente['codigo_movimiento'], 'duplicado' => true],
                    ];
                }
            }
            throw $e;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * @param array<string, mixed> $data
     * @return array{ok: bool, message: string, errors: array<string, string>, data: array<string, mixed>}
     */
    private function aplicarDocumentos(string $documentoTipo, int $empresaId, int $sucursalId, int $usuarioId, array $data): array
    {
        $esVenta = $documentoTipo === 'VENTA';
        $tipoMov = $esVenta ? 'INGRESO' : 'EGRESO';
        $conceptoCodigo = $esVenta ? 'COBRO_VENTA' : 'PAGO_COMPRA';
        $idempotencyKey = !empty($data['idempotency_key']) ? (string) $data['idempotency_key'] : null;

        $this->pdo->beginTransaction();
        try {
            if ($idempotencyKey !== null) {
                $existente = $this->movimientoRepo->buscarPorIdempotencyKey($empresaId, $idempotencyKey);
                if ($existente !== null) {
                    $this->pdo->commit();
                    return [
                        'ok'      => true,
                        'message' => sprintf('%s %s ya fue registrado previamente.', $esVenta ? 'Cobro' : 'Pago', (string) $existente['codigo_movimiento']),
                        'errors'  => [],
                        'data'    => ['id' => (int) $existente['id'], 'codigo_movimiento' => (string) $existente['codigo_movimiento'], 'duplicado' => true],
                    ];
                }
            }

            $cuenta = $this->cuentaRepo->buscarPorId((int) $data['cuenta_id'], $empresaId, true);
            if ($cuenta === null || (string) $cuenta['estado'] !== 'ACTIVO') {
                throw new DomainException('La caja o cuenta seleccionada no existe o está inactiva.');
            }
            $monedaCuenta = (string) $cuenta['moneda'];

            $concepto = $this->conceptoRepo->buscarPorCodigo($empresaId, $conceptoCodigo);
            if ($concepto === null) {
                throw new DomainException('No existe el concepto de sistema ' . $conceptoCodigo . '.');
            }

            if (!empty($data['numero_operacion'])) {
                if ($this->movimientoRepo->existeNumeroOperacion($empresaId, (int) $cuenta['id'], (string) $data['numero_operacion'])) {
                    throw new DomainException('El número de operación ' . (string) $data['numero_operacion'] . ' ya fue registrado en esta cuenta.');
                }
            }

            $this->validarMetodoPagoEnCuenta((string) $data['metodo_pago'], $cuenta);

            $voucherPath = !empty($data['voucher_path']) ? (string) $data['voucher_path'] : null;
            if (self::voucherEsObligatorio((string) $data['metodo_pago']) && $voucherPath === null) {
                throw new DomainException('Debes adjuntar el voucher o comprobante de pago para este método.');
            }

            $totalMovimiento = 0.0;
            $terceroIdComun = null;
            $primerDoc = true;
            $aplicacionesValidadas = [];
            $docIdsVistos = [];

            foreach ($data['aplicaciones'] as $item) {
                $docId = (int) $item['documento_id'];
                if (isset($docIdsVistos[$docId])) {
                    throw new DomainException('No se permite incluir el mismo documento más de una vez en el mismo cobro o pago.');
                }
                $docIdsVistos[$docId] = true;
                $montoAplicar = round((float) $item['monto'], 2);

                $doc = $esVenta
                    ? $this->movimientoRepo->buscarVentaParaUpdate($docId, $empresaId)
                    : $this->movimientoRepo->buscarCompraParaUpdate($docId, $empresaId);

                if ($doc === null) {
                    throw new DomainException(($esVenta ? 'La venta' : 'La compra') . ' seleccionada no existe.');
                }
                if ((string) $doc['estado'] !== 'CONFIRMADO') {
                    throw new DomainException('Solo se pueden aplicar cobros/pagos a documentos en estado CONFIRMADO.');
                }
                if ((string) $doc['moneda'] !== $monedaCuenta) {
                    throw new DomainException(
                        sprintf('La moneda del documento (%s) no coincide con la de la cuenta (%s).', (string) $doc['moneda'], $monedaCuenta)
                    );
                }

                $saldoDoc = round((float) $doc['total'] - (float) $doc['monto_pagado'], 2);
                if ($saldoDoc <= 0) {
                    $codigoDoc = (string) ($doc[$esVenta ? 'codigo_venta' : 'codigo_compra']);
                    throw new DomainException(sprintf('El documento %s ya se encuentra pagado al 100%%.', $codigoDoc));
                }
                if ($montoAplicar > $saldoDoc) {
                    $codigoDoc = (string) ($doc[$esVenta ? 'codigo_venta' : 'codigo_compra']);
                    throw new DomainException(
                        sprintf('El monto a aplicar en %s excede su saldo pendiente (%s %s).', $codigoDoc, $monedaCuenta, number_format($saldoDoc, 2))
                    );
                }

                $docTercero = (int) $doc['tercero_id'];
                if ($primerDoc) {
                    $terceroIdComun = $docTercero;
                    $primerDoc = false;
                } elseif ($terceroIdComun !== $docTercero) {
                    $terceroIdComun = null;
                }

                $totalMovimiento = round($totalMovimiento + $montoAplicar, 2);
                $aplicacionesValidadas[] = [
                    'doc'   => $doc,
                    'monto' => $montoAplicar,
                ];
            }

            $saldoCuenta = (float) $cuenta['saldo_actual'];
            if (!$esVenta && (string) $cuenta['tipo'] === 'CAJA_EFECTIVO' && $saldoCuenta < $totalMovimiento) {
                throw new DomainException(
                    sprintf('Saldo insuficiente en %s (disponible: %s %s).', (string) $cuenta['nombre'], $monedaCuenta, number_format($saldoCuenta, 2))
                );
            }

            $nuevoSaldo = $esVenta
                ? round($saldoCuenta + $totalMovimiento, 2)
                : round($saldoCuenta - $totalMovimiento, 2);
            $this->cuentaRepo->actualizarSaldo((int) $cuenta['id'], $empresaId, number_format($nuevoSaldo, 2, '.', ''), $usuarioId);

            $anio = substr((string) $data['fecha_movimiento'], 0, 4);
            $codigoMov = $this->movimientoRepo->generarSiguienteCodigo($empresaId, $anio);

            $movId = $this->movimientoRepo->crearMovimiento([
                'empresa_id'        => $empresaId,
                'sucursal_id'       => $sucursalId,
                'codigo_movimiento' => $codigoMov,
                'idempotency_key'   => $idempotencyKey,
                'cuenta_id'         => (int) $cuenta['id'],
                'cuenta_destino_id' => null,
                'concepto_id'       => (int) $concepto['id'],
                'tercero_id'        => $terceroIdComun,
                'tipo_movimiento'   => $tipoMov,
                'metodo_pago'       => $data['metodo_pago'],
                'moneda'            => $monedaCuenta,
                'monto'             => number_format($totalMovimiento, 2, '.', ''),
                'fecha_movimiento'  => $data['fecha_movimiento'],
                'numero_operacion'  => $data['numero_operacion'] ?? null,
                'voucher_path'      => $voucherPath,
                'observaciones'     => $data['observaciones'] ?? null,
                'origen'            => $data['origen'] ?? 'MANUAL',
                'estado'            => 'CONFIRMADO',
                'created_by'        => $usuarioId,
            ]);

            foreach ($aplicacionesValidadas as $ap) {
                $doc = $ap['doc'];
                $montoAp = $ap['monto'];
                $docId = (int) $doc['id'];

                $this->movimientoRepo->crearAplicacion(
                    $empresaId,
                    $movId,
                    $documentoTipo,
                    $docId,
                    number_format($montoAp, 2, '.', '')
                );

                // Recalcular desde las aplicaciones activas en BD para evitar descalces
                $this->recalcularDocumento($empresaId, $documentoTipo, $docId, $usuarioId);
            }

            $this->pdo->commit();

            $this->auditLogger->registrar(
                $esVenta ? 'COBRAR_VENTA_TESORERIA' : 'PAGAR_COMPRA_TESORERIA',
                'tesoreria_movimientos',
                $movId,
                null,
                [
                    'codigo_movimiento' => $codigoMov,
                    'cuenta_id'         => (int) $cuenta['id'],
                    'moneda'            => $monedaCuenta,
                    'monto'             => $totalMovimiento,
                    'documentos'        => count($aplicacionesValidadas),
                ],
                $usuarioId,
                $empresaId
            );

            return [
                'ok'      => true,
                'message' => sprintf('%s %s registrado correctamente por %s %s.', $esVenta ? 'Cobro' : 'Pago', $codigoMov, $monedaCuenta, number_format($totalMovimiento, 2)),
                'errors'  => [],
                'data'    => ['id' => $movId, 'codigo_movimiento' => $codigoMov],
            ];
        } catch (DomainException $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            return [
                'ok'      => false,
                'message' => $e->getMessage(),
                'errors'  => ['aplicaciones' => $e->getMessage()],
                'data'    => [],
            ];
        } catch (PDOException $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            if ($idempotencyKey !== null && $e->getCode() === '23000') {
                $existente = $this->movimientoRepo->buscarPorIdempotencyKey($empresaId, $idempotencyKey);
                if ($existente !== null) {
                    return [
                        'ok'      => true,
                        'message' => sprintf('%s %s ya fue registrado previamente.', $esVenta ? 'Cobro' : 'Pago', (string) $existente['codigo_movimiento']),
                        'errors'  => [],
                        'data'    => ['id' => (int) $existente['id'], 'codigo_movimiento' => (string) $existente['codigo_movimiento'], 'duplicado' => true],
                    ];
                }
            }
            throw $e;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public static function voucherEsObligatorio(string $metodoPago): bool
    {
        return strtoupper(trim($metodoPago)) !== 'EFECTIVO';
    }

    public static function voucherDir(): string
    {
        return dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'tesoreria';
    }

    /**
     * Valida y guarda un voucher (JPG/PNG/WEBP/PDF, máx. 4 MB) fuera de public/.
     * Si no se envió archivo (UPLOAD_ERR_NO_FILE), devuelve ok: true y filename: null.
     *
     * @param array<string, mixed> $file
     * @return array{ok: bool, filename: ?string, error: ?string}
     */
    public static function subirVoucher(array $file, string $prefix = 'voucher'): array
    {
        $errorCode = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($errorCode === UPLOAD_ERR_NO_FILE) {
            return ['ok' => true, 'filename' => null, 'error' => null];
        }

        $res = (new FileUploader())->subirDocumento(
            $file,
            self::voucherDir(),
            $prefix,
            self::VOUCHER_ALLOWED_MIMES,
            self::VOUCHER_MAX_BYTES
        );

        return [
            'ok'       => (bool) $res['ok'],
            'filename' => $res['filename'],
            'error'    => $res['error'],
        ];
    }

    public static function eliminarVoucher(?string $filename): void
    {
        if ($filename === null || trim($filename) === '') {
            return;
        }
        (new FileUploader())->eliminar(self::voucherDir(), $filename);
    }

    /**
     * Valida que el método de pago esté habilitado en la cuenta (o en origen/destino cuando es transferencia interna).
     *
     * @param array<string, mixed> $cuenta
     * @param array<string, mixed>|null $cuentaDestino
     */
    private function validarMetodoPagoEnCuenta(string $metodoPago, array $cuenta, ?array $cuentaDestino = null): void
    {
        $metodoNorm = strtoupper(trim($metodoPago));
        $permitidos = CuentaService::resolverMetodosPermitidos(
            (string) ($cuenta['tipo'] ?? 'CAJA_EFECTIVO'),
            $cuenta['metodos_pago_permitidos'] ?? null
        );

        if ($cuentaDestino !== null) {
            $permitidosDest = CuentaService::resolverMetodosPermitidos(
                (string) ($cuentaDestino['tipo'] ?? 'CAJA_EFECTIVO'),
                $cuentaDestino['metodos_pago_permitidos'] ?? null
            );
            $permitidos = array_values(array_unique(array_merge($permitidos, $permitidosDest)));
        }

        if (!in_array($metodoNorm, $permitidos, true)) {
            $etiqueta = CuentaService::METODOS_PAGO_META[$metodoNorm] ?? $metodoNorm;
            $nombreCuenta = $cuentaDestino !== null
                ? sprintf('%s / %s', (string) ($cuenta['nombre'] ?? ''), (string) ($cuentaDestino['nombre'] ?? ''))
                : (string) ($cuenta['nombre'] ?? 'seleccionada');

            throw new DomainException(
                sprintf('El método de pago %s no está permitido para la cuenta %s.', $etiqueta, $nombreCuenta)
            );
        }
    }

    private function recalcularDocumento(int $empresaId, string $documentoTipo, int $documentoId, int $usuarioId): void
    {
        $esVenta = $documentoTipo === 'VENTA';
        $doc = $esVenta
            ? $this->movimientoRepo->buscarVentaParaUpdate($documentoId, $empresaId)
            : $this->movimientoRepo->buscarCompraParaUpdate($documentoId, $empresaId);

        if ($doc === null) {
            return;
        }

        $pagadoActivo = round($this->movimientoRepo->sumarAplicacionesActivas($empresaId, $documentoTipo, $documentoId), 2);
        $totalDoc = round((float) $doc['total'], 2);
        $estadoPago = $pagadoActivo >= $totalDoc ? 'PAGADO' : ($pagadoActivo > 0 ? 'PARCIAL' : 'PENDIENTE');

        if ($esVenta) {
            $this->movimientoRepo->actualizarPagoVenta($documentoId, $empresaId, number_format($pagadoActivo, 2, '.', ''), $estadoPago, $usuarioId);
        } else {
            $this->movimientoRepo->actualizarPagoCompra($documentoId, $empresaId, number_format($pagadoActivo, 2, '.', ''), $estadoPago, $usuarioId);
        }
    }

    /**
     * @return array{moneda: string, fecha: string, tipo_cambio_compra: float, tipo_cambio_venta: float}
     */
    public function obtenerTipoCambioActual(int $empresaId, string $moneda = 'USD'): array
    {
        $mon = strtoupper(trim($moneda));
        if ($mon === 'PEN') {
            return [
                'moneda'             => 'PEN',
                'fecha'              => date('Y-m-d'),
                'tipo_cambio_compra' => 1.0,
                'tipo_cambio_venta'  => 1.0,
            ];
        }

        $repo = new \App\Repositories\Tesoreria\TipoCambioRepository($this->pdo);
        $row = $repo->obtenerActual($empresaId, 'USD');

        return [
            'moneda'             => 'USD',
            'fecha'              => $row !== null ? (string) $row['fecha'] : date('Y-m-d'),
            'tipo_cambio_compra' => $row !== null ? (float) $row['tipo_cambio_compra'] : 3.7000,
            'tipo_cambio_venta'  => $row !== null ? (float) $row['tipo_cambio_venta'] : 3.7500,
        ];
    }

    /**
     * @return array{ok: bool, message: string, data: array<string, mixed>}
     */
    public function guardarTipoCambio(int $empresaId, int $usuarioId, float $compra, float $venta, string $fecha = ''): array
    {
        $compra = round($compra, 4);
        $venta = round($venta, 4);
        if ($compra <= 0 || $venta <= 0) {
            return ['ok' => false, 'message' => 'El tipo de cambio debe ser mayor a 0.', 'data' => []];
        }
        $fechaSegura = preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) ? $fecha : date('Y-m-d');

        $repo = new \App\Repositories\Tesoreria\TipoCambioRepository($this->pdo);
        $repo->guardarPorFecha(
            $empresaId,
            'USD',
            $fechaSegura,
            number_format($compra, 4, '.', ''),
            number_format($venta, 4, '.', ''),
            $usuarioId
        );

        $this->auditLogger->registrar(
            'ACTUALIZAR_TIPO_CAMBIO',
            'tesoreria_tipos_cambio',
            $empresaId,
            null,
            ['moneda' => 'USD', 'fecha' => $fechaSegura, 'compra' => $compra, 'venta' => $venta],
            $usuarioId,
            $empresaId
        );

        return [
            'ok'      => true,
            'message' => sprintf('Tipo de cambio USD actualizado: Compra %.4f / Venta %.4f.', $compra, $venta),
            'data'    => $this->obtenerTipoCambioActual($empresaId, 'USD'),
        ];
    }
}
