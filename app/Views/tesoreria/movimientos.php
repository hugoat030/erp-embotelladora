<?php

declare(strict_types=1);

/** @var array<string, string> $icons */
$icons = isset($icons) && is_array($icons) ? $icons : require dirname(__DIR__, 3) . '/config/ui_icons.php';
/** @var array<int, array<string, mixed>> $cuentas */
$cuentas = isset($cuentas) && is_array($cuentas) ? $cuentas : [];
/** @var array<int, array<string, mixed>> $conceptos */
$conceptos = isset($conceptos) && is_array($conceptos) ? $conceptos : [];

/** @var callable(string): bool $tienePermiso */
$puedeCrear = isset($tienePermiso) ? (bool) $tienePermiso('tesoreria.movimientos.crear') : false;
$puedeAnular = isset($tienePermiso) ? (bool) $tienePermiso('tesoreria.movimientos.anular') : false;

$permisosUi = [
    'crear'  => $puedeCrear,
    'anular' => $puedeAnular,
];
?>

<div
    id="erpTesMovApp"
    data-permissions="<?= htmlspecialchars((string) json_encode($permisosUi, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>"
    data-cuentas="<?= htmlspecialchars((string) json_encode($cuentas, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>"
    data-conceptos="<?= htmlspecialchars((string) json_encode($conceptos, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>"
>
    <div class="erp-alm-header">
        <div>
            <h1 class="h5 fw-bold mb-1 d-flex align-items-center gap-2">
                <i class="<?= htmlspecialchars($icons['billetera'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                Movimientos de Caja y Bancos
            </h1>
            <p class="small text-secondary mb-0">
                Historial inmutable de ingresos, egresos, transferencias internas y aplicaciones a Ventas/Compras.
            </p>
        </div>
        <div class="erp-alm-header-actions">
            <?php if ($puedeCrear): ?>
                <button type="button" class="btn btn-primary d-inline-flex align-items-center gap-2" id="btnNuevoMovimiento">
                    <i class="<?= htmlspecialchars($icons['crear'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    <span>Nuevo movimiento</span>
                </button>
            <?php endif; ?>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-12 col-md-4">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body py-3">
                    <div class="small text-secondary">Ingresos Filtrados (PEN)</div>
                    <div class="h4 fw-bold erp-mono text-success mb-0" id="kpiMovIngresos">S/ 0.00</div>
                </div>
            </div>
        </div>
        <div class="col-12 col-md-4">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body py-3">
                    <div class="small text-secondary">Egresos Filtrados (PEN)</div>
                    <div class="h4 fw-bold erp-mono text-danger mb-0" id="kpiMovEgresos">S/ 0.00</div>
                </div>
            </div>
        </div>
        <div class="col-12 col-md-4">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body py-3">
                    <div class="small text-secondary">Flujo Neto (PEN)</div>
                    <div class="h4 fw-bold erp-mono text-primary mb-0" id="kpiMovNeto">S/ 0.00</div>
                </div>
            </div>
        </div>
    </div>

    <div class="erp-table-card">
        <div class="erp-table-toolbar">
            <div class="row g-2 align-items-center w-100">
                <div class="col-12 col-md-3">
                    <div class="input-group input-group-sm">
                        <span class="input-group-text"><i class="<?= htmlspecialchars($icons['buscar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i></span>
                        <input type="search" class="form-control" id="movSearch" placeholder="Código, N° op., tercero...">
                    </div>
                </div>
                <div class="col-6 col-md-2">
                    <select class="form-select form-select-sm" id="movFilterCuenta">
                        <option value="">Todas las cuentas</option>
                        <?php foreach ($cuentas as $c): ?>
                            <option value="<?= (int) $c['id'] ?>"><?= htmlspecialchars((string) $c['nombre'] . ' (' . (string) $c['moneda'] . ')', ENT_QUOTES, 'UTF-8') ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <select class="form-select form-select-sm" id="movFilterTipo">
                        <option value="">Todos los tipos</option>
                        <option value="INGRESO">INGRESO</option>
                        <option value="EGRESO">EGRESO</option>
                        <option value="TRANSFERENCIA_INTERNA">TRANSFERENCIA</option>
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <select class="form-select form-select-sm" id="movFilterConcepto" aria-label="Filtrar por concepto">
                        <option value="">Todos los conceptos</option>
                        <?php foreach ($conceptos as $con): ?>
                            <option value="<?= (int) $con['id'] ?>"><?= htmlspecialchars((string) $con['nombre'], ENT_QUOTES, 'UTF-8') ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-6 col-md-1">
                    <select class="form-select form-select-sm" id="movFilterEstado">
                        <option value="">Estados</option>
                        <option value="CONFIRMADO">CONFIRMADO</option>
                        <option value="ANULADO">ANULADO</option>
                    </select>
                </div>
                <div class="col-6 col-md-2 d-flex gap-1 justify-content-end">
                    <input type="date" class="form-control form-control-sm" id="movFilterDesde" title="Desde">
                    <input type="date" class="form-control form-control-sm" id="movFilterHasta" title="Hasta">
                    <button type="button" class="btn btn-sm btn-outline-secondary text-nowrap" id="btnLimpiarMov">
                        <i class="<?= htmlspecialchars($icons['limpiar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    </button>
                </div>
            </div>
        </div>

        <div id="movTableState" class="erp-table-state d-none"></div>
        <div class="table-responsive" id="movTableWrapper">
            <table class="table erp-table align-middle mb-0">
                <thead>
                    <tr>
                        <th>Código</th>
                        <th>Fecha</th>
                        <th>Tipo</th>
                        <th>Cuenta</th>
                        <th>Concepto / Tercero</th>
                        <th>Método / N° Op.</th>
                        <th class="text-end">Monto</th>
                        <th class="text-center">Estado</th>
                        <th class="text-end">Acciones</th>
                    </tr>
                </thead>
                <tbody id="movTableBody"></tbody>
            </table>
        </div>

        <div class="erp-table-footer">
            <div class="d-flex align-items-center gap-2">
                <select class="form-select form-select-sm w-auto" id="movPerPage">
                    <option value="10">10</option>
                    <option value="25" selected>25</option>
                    <option value="50">50</option>
                    <option value="100">100</option>
                </select>
                <span class="small text-secondary" id="movSummary">Mostrando 0–0 de 0 registros</span>
            </div>
            <nav aria-label="Paginación de movimientos">
                <ul class="pagination pagination-sm mb-0" id="movPagination"></ul>
            </nav>
        </div>
    </div>
</div>

<!-- Modal Nuevo Movimiento Manual -->
<div class="modal fade" id="modalMovimiento" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-fullscreen-sm-down">
        <form class="modal-content" id="formMovimiento" novalidate>
            <input type="hidden" name="idempotency_key" id="mov_idempotency_key" value="">
            <div class="modal-header">
                <h5 class="modal-title d-flex align-items-center gap-2">
                    <i class="<?= htmlspecialchars($icons['billetera'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                    <span>Registrar Movimiento de Tesorería</span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold" for="mov_tipo">Tipo de Movimiento *</label>
                        <select class="form-select" id="mov_tipo" name="tipo_movimiento" required>
                            <option value="INGRESO">INGRESO</option>
                            <option value="EGRESO">EGRESO</option>
                            <option value="TRANSFERENCIA_INTERNA">TRANSFERENCIA INTERNA</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold" for="mov_cuenta_id">Cuenta Origen *</label>
                        <select class="form-select" id="mov_cuenta_id" name="cuenta_id" required>
                            <option value="">Selecciona cuenta...</option>
                            <?php foreach ($cuentas as $c): ?>
                                <option value="<?= (int) $c['id'] ?>" data-moneda="<?= htmlspecialchars((string) $c['moneda'], ENT_QUOTES, 'UTF-8') ?>">
                                    <?= htmlspecialchars((string) $c['nombre'] . ' (' . (string) $c['moneda'] . ' ' . number_format((float) $c['saldo_actual'], 2) . ')', ENT_QUOTES, 'UTF-8') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="invalid-feedback"></div>
                    </div>
                    <div class="col-md-4 d-none" id="movCuentaDestinoGroup">
                        <label class="form-label small fw-semibold" for="mov_cuenta_destino_id">Cuenta Destino *</label>
                        <select class="form-select" id="mov_cuenta_destino_id" name="cuenta_destino_id">
                            <option value="">Selecciona destino...</option>
                            <?php foreach ($cuentas as $c): ?>
                                <option value="<?= (int) $c['id'] ?>" data-moneda="<?= htmlspecialchars((string) $c['moneda'], ENT_QUOTES, 'UTF-8') ?>">
                                    <?= htmlspecialchars((string) $c['nombre'] . ' (' . (string) $c['moneda'] . ')', ENT_QUOTES, 'UTF-8') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="invalid-feedback"></div>
                    </div>
                    <div class="col-md-4" id="movConceptoGroup">
                        <label class="form-label small fw-semibold" for="mov_concepto_id">Concepto *</label>
                        <select class="form-select" id="mov_concepto_id" name="concepto_id">
                            <option value="">Selecciona concepto...</option>
                        </select>
                        <div class="invalid-feedback"></div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold" for="mov_metodo_pago">Método de Pago *</label>
                        <select class="form-select" id="mov_metodo_pago" name="metodo_pago" required>
                            <option value="EFECTIVO">EFECTIVO</option>
                            <option value="TRANSFERENCIA">TRANSFERENCIA</option>
                            <option value="YAPE_PLIN">YAPE / PLIN</option>
                            <option value="DEPOSITO">DEPÓSITO</option>
                            <option value="TARJETA">TARJETA</option>
                            <option value="CHEQUE">CHEQUE</option>
                        </select>
                        <div class="invalid-feedback"></div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold" for="mov_monto">Monto *</label>
                        <input type="number" step="0.01" min="0.01" class="form-control erp-mono text-end" id="mov_monto" name="monto" required>
                        <div class="invalid-feedback"></div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold" for="mov_fecha">Fecha y Hora *</label>
                        <input type="datetime-local" class="form-control" id="mov_fecha" name="fecha_movimiento" value="<?= date('Y-m-d\TH:i') ?>" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold" for="mov_num_op">N° de Operación / Voucher</label>
                        <input type="text" class="form-control erp-mono text-uppercase" id="mov_num_op" name="numero_operacion" maxlength="60">
                    </div>
                    <div class="col-md-8">
                        <label class="form-label small fw-semibold" for="mov_voucher">
                            Voucher / Comprobante <span id="mov_voucher_req" class="text-secondary fw-normal">(opcional)</span>
                        </label>
                        <input type="file" class="form-control" id="mov_voucher" name="voucher" accept=".jpg,.jpeg,.png,.webp,.pdf">
                        <div class="invalid-feedback"></div>
                    </div>
                    <div class="col-md-12">
                        <label class="form-label small fw-semibold" for="mov_tercero_id">Tercero (opcional)</label>
                        <select class="form-select" id="mov_tercero_id" name="tercero_id"></select>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold" for="mov_obs">Observaciones</label>
                        <textarea class="form-control" id="mov_obs" name="observaciones" rows="2"></textarea>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary flex-fill flex-sm-grow-0" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary d-inline-flex align-items-center justify-content-center gap-2 flex-fill flex-sm-grow-0" id="btnGuardarMovimiento">
                    <i class="<?= htmlspecialchars($icons['guardar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    <span>Registrar movimiento</span>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Detalle Movimiento -->
<div class="modal fade" id="modalMovimientoDetalle" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Detalle de Movimiento</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body" id="movDetalleBody"></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>
