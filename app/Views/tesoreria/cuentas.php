<?php

declare(strict_types=1);

/** @var array<string, string> $icons */
$icons = isset($icons) && is_array($icons) ? $icons : require dirname(__DIR__, 3) . '/config/ui_icons.php';
/** @var array<int, array<string, mixed>> $sucursales */
$sucursales = isset($sucursales) && is_array($sucursales) ? $sucursales : [];

/** @var callable(string): bool $tienePermiso */
$puedeCrear = isset($tienePermiso) ? (bool) $tienePermiso('tesoreria.cuentas.crear') : false;
$puedeEditar = isset($tienePermiso) ? (bool) $tienePermiso('tesoreria.cuentas.editar') : false;
$puedeEstado = isset($tienePermiso) ? (bool) $tienePermiso('tesoreria.cuentas.estado') : false;
$puedeEliminar = isset($tienePermiso) ? (bool) $tienePermiso('tesoreria.cuentas.eliminar') : false;

$permisosUi = [
    'crear'    => $puedeCrear,
    'editar'   => $puedeEditar,
    'estado'   => $puedeEstado,
    'eliminar' => $puedeEliminar,
];
?>

<div id="erpTesCuentasApp" data-permissions="<?= htmlspecialchars((string) json_encode($permisosUi, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>">
    <div class="erp-alm-header">
        <div>
            <h1 class="h5 fw-bold mb-1 d-flex align-items-center gap-2">
                <i class="<?= htmlspecialchars($icons['bancos'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                Cajas y Cuentas Bancarias
            </h1>
            <p class="small text-secondary mb-0">
                Administra las cajas de efectivo, cuentas bancarias (PEN/USD) y billeteras digitales de la empresa.
            </p>
        </div>
        <div class="erp-alm-header-actions">
            <?php if ($puedeEditar): ?>
                <button type="button" class="btn btn-outline-info d-inline-flex align-items-center gap-2" id="btnTipoCambioUsd">
                    <i class="<?= htmlspecialchars($icons['moneda'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    <span>TC USD: <span id="lblTcUsdActual" class="erp-mono fw-bold">—</span></span>
                </button>
            <?php endif; ?>
            <?php if ($puedeCrear): ?>
                <button type="button" class="btn btn-primary d-inline-flex align-items-center gap-2" id="btnNuevaCuenta">
                    <i class="<?= htmlspecialchars($icons['crear'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    <span>Nueva cuenta</span>
                </button>
            <?php endif; ?>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-12 col-md-4">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body py-3">
                    <div class="small text-secondary">Saldo Total Soles (PEN)</div>
                    <div class="h4 fw-bold erp-mono text-success mb-0" id="kpiSaldoPen">S/ 0.00</div>
                </div>
            </div>
        </div>
        <div class="col-12 col-md-4">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body py-3">
                    <div class="small text-secondary">Saldo Total Dólares (USD)</div>
                    <div class="h4 fw-bold erp-mono text-primary mb-0" id="kpiSaldoUsd">US$ 0.00</div>
                </div>
            </div>
        </div>
        <div class="col-12 col-md-4">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body py-3">
                    <div class="small text-secondary">Cuentas Activas</div>
                    <div class="h4 fw-bold erp-mono mb-0" id="kpiCuentasActivas">0</div>
                </div>
            </div>
        </div>
    </div>

    <div class="erp-table-card">
        <div class="erp-table-toolbar">
            <div class="row g-2 align-items-center w-100">
                <div class="col-12 col-md-4">
                    <div class="input-group input-group-sm">
                        <span class="input-group-text"><i class="<?= htmlspecialchars($icons['buscar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i></span>
                        <input type="search" class="form-control" id="cuentasSearch" placeholder="Buscar por código, nombre, banco o N° cuenta...">
                    </div>
                </div>
                <div class="col-6 col-md-2">
                    <select class="form-select form-select-sm" id="cuentasFilterTipo">
                        <option value="">Todos los tipos</option>
                        <option value="CAJA_EFECTIVO">Caja Efectivo</option>
                        <option value="CUENTA_BANCARIA">Cuenta Bancaria</option>
                        <option value="BILLETERA_DIGITAL">Yape / Plin</option>
                        <option value="POS_TARJETA">POS Tarjeta</option>
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <select class="form-select form-select-sm" id="cuentasFilterMoneda">
                        <option value="">Moneda</option>
                        <option value="PEN">PEN (S/)</option>
                        <option value="USD">USD (US$)</option>
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <select class="form-select form-select-sm" id="cuentasFilterEstado">
                        <option value="">Todos los estados</option>
                        <option value="ACTIVO">ACTIVO</option>
                        <option value="INACTIVO">INACTIVO</option>
                    </select>
                </div>
                <div class="col-6 col-md-2 text-end">
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="btnLimpiarCuentas">
                        <i class="<?= htmlspecialchars($icons['limpiar'] ?? '', ENT_QUOTES, 'UTF-8') ?> me-1" aria-hidden="true"></i>Limpiar filtros
                    </button>
                </div>
            </div>
        </div>

        <div id="cuentasTableState" class="erp-table-state d-none"></div>
        <div class="table-responsive" id="cuentasTableWrapper">
            <table class="table erp-table align-middle mb-0">
                <thead>
                    <tr>
                        <th>Código</th>
                        <th>Nombre</th>
                        <th>Tipo</th>
                        <th>Banco / N° Cuenta</th>
                        <th>Sucursal</th>
                        <th class="text-center">Moneda</th>
                        <th class="text-end">Saldo Actual</th>
                        <th class="text-center">Estado</th>
                        <th class="text-end">Acciones</th>
                    </tr>
                </thead>
                <tbody id="cuentasTableBody"></tbody>
            </table>
        </div>

        <div class="erp-table-footer">
            <div class="d-flex align-items-center gap-2">
                <select class="form-select form-select-sm w-auto" id="cuentasPerPage">
                    <option value="10">10</option>
                    <option value="25" selected>25</option>
                    <option value="50">50</option>
                    <option value="100">100</option>
                </select>
                <span class="small text-secondary" id="cuentasSummary">Mostrando 0–0 de 0 registros</span>
            </div>
            <nav aria-label="Paginación de cuentas">
                <ul class="pagination pagination-sm mb-0" id="cuentasPagination"></ul>
            </nav>
        </div>
    </div>
</div>

<div class="modal fade" id="modalCuenta" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-fullscreen-sm-down">
        <form class="modal-content" id="formCuenta" novalidate>
            <div class="modal-header">
                <h5 class="modal-title d-flex align-items-center gap-2">
                    <i class="<?= htmlspecialchars($icons['bancos'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                    <span id="modalCuentaTitle">Nueva Cuenta de Tesorería</span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" name="id" id="cta_id" value="">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold" for="cta_codigo">Código *</label>
                        <input type="text" class="form-control erp-mono text-uppercase" id="cta_codigo" name="codigo" maxlength="30" required placeholder="Ej. BCP-PEN-01">
                        <div class="form-text small" id="cta_codigo_help">Código único interno.</div>
                        <div class="invalid-feedback"></div>
                    </div>
                    <div class="col-md-8">
                        <label class="form-label small fw-semibold" for="cta_nombre">Nombre de la Caja / Cuenta *</label>
                        <input type="text" class="form-control text-uppercase" id="cta_nombre" name="nombre" maxlength="120" required placeholder="Ej. BCP Cuenta Corriente Soles">
                        <div class="invalid-feedback"></div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold" for="cta_tipo">Tipo *</label>
                        <select class="form-select" id="cta_tipo" name="tipo" required>
                            <option value="CAJA_EFECTIVO">Caja Efectivo</option>
                            <option value="CUENTA_BANCARIA">Cuenta Bancaria</option>
                            <option value="BILLETERA_DIGITAL">Billetera Digital (Yape / Plin)</option>
                            <option value="POS_TARJETA">POS Tarjeta</option>
                        </select>
                        <div class="invalid-feedback"></div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold" for="cta_moneda">Moneda *</label>
                        <select class="form-select" id="cta_moneda" name="moneda" required>
                            <option value="PEN">PEN (S/)</option>
                            <option value="USD">USD (US$)</option>
                        </select>
                        <div class="invalid-feedback"></div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold" for="cta_sucursal_id">Sucursal</label>
                        <select class="form-select" id="cta_sucursal_id" name="sucursal_id">
                            <option value="">Central / Todas</option>
                            <?php foreach ($sucursales as $s): ?>
                                <option value="<?= (int) $s['id'] ?>"><?= htmlspecialchars((string) $s['nombre'], ENT_QUOTES, 'UTF-8') ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div class="invalid-feedback"></div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold" for="cta_banco_nombre">Banco / Proveedor</label>
                        <input type="text" class="form-control text-uppercase" id="cta_banco_nombre" name="banco_nombre" maxlength="80" placeholder="Ej. BCP, BBVA, Yape">
                        <div class="invalid-feedback"></div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold" for="cta_numero_cuenta">N° de Cuenta / Celular</label>
                        <input type="text" class="form-control erp-mono text-uppercase" id="cta_numero_cuenta" name="numero_cuenta" maxlength="50">
                        <div class="invalid-feedback"></div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold" for="cta_cci">CCI</label>
                        <input type="text" class="form-control erp-mono text-uppercase" id="cta_cci" name="cci" maxlength="30">
                        <div class="invalid-feedback"></div>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold mb-1">Métodos de pago permitidos *</label>
                        <div class="p-2 rounded border bg-light-subtle" id="ctaMetodosWrap">
                            <div class="row g-2">
                                <div class="col-6 col-sm-4">
                                    <div class="form-check mb-0">
                                        <input class="form-check-input cta-metodo-chk" type="checkbox" name="metodos_pago_permitidos[]" id="cta_met_efectivo" value="EFECTIVO">
                                        <label class="form-check-label small" for="cta_met_efectivo">Efectivo</label>
                                    </div>
                                </div>
                                <div class="col-6 col-sm-4">
                                    <div class="form-check mb-0">
                                        <input class="form-check-input cta-metodo-chk" type="checkbox" name="metodos_pago_permitidos[]" id="cta_met_yape_plin" value="YAPE_PLIN">
                                        <label class="form-check-label small" for="cta_met_yape_plin">Yape / Plin</label>
                                    </div>
                                </div>
                                <div class="col-6 col-sm-4">
                                    <div class="form-check mb-0">
                                        <input class="form-check-input cta-metodo-chk" type="checkbox" name="metodos_pago_permitidos[]" id="cta_met_transferencia" value="TRANSFERENCIA">
                                        <label class="form-check-label small" for="cta_met_transferencia">Transferencia</label>
                                    </div>
                                </div>
                                <div class="col-6 col-sm-4">
                                    <div class="form-check mb-0">
                                        <input class="form-check-input cta-metodo-chk" type="checkbox" name="metodos_pago_permitidos[]" id="cta_met_deposito" value="DEPOSITO">
                                        <label class="form-check-label small" for="cta_met_deposito">Depósito</label>
                                    </div>
                                </div>
                                <div class="col-6 col-sm-4">
                                    <div class="form-check mb-0">
                                        <input class="form-check-input cta-metodo-chk" type="checkbox" name="metodos_pago_permitidos[]" id="cta_met_tarjeta" value="TARJETA">
                                        <label class="form-check-label small" for="cta_met_tarjeta">Tarjeta</label>
                                    </div>
                                </div>
                                <div class="col-6 col-sm-4">
                                    <div class="form-check mb-0">
                                        <input class="form-check-input cta-metodo-chk" type="checkbox" name="metodos_pago_permitidos[]" id="cta_met_cheque" value="CHEQUE">
                                        <label class="form-check-label small" for="cta_met_cheque">Cheque</label>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="text-danger small mt-1 d-none" id="ctaMetodosError"></div>
                    </div>
                    <div class="col-md-4" id="ctaSaldoInicialGroup">
                        <label class="form-label small fw-semibold" for="cta_saldo_inicial">Saldo Inicial</label>
                        <input type="number" step="0.01" min="0" class="form-control erp-mono text-end" id="cta_saldo_inicial" name="saldo_inicial" value="0.00">
                        <div class="invalid-feedback"></div>
                    </div>
                    <div class="col-md-8 d-flex align-items-end">
                        <div class="form-check form-switch mb-2">
                            <input class="form-check-input" type="checkbox" id="cta_es_principal" name="es_principal" value="1">
                            <label class="form-check-label small fw-semibold" for="cta_es_principal">
                                Marcar como cuenta principal en su moneda (usada por defecto en Pago Rápido)
                            </label>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary flex-fill flex-sm-grow-0" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary d-inline-flex align-items-center justify-content-center gap-2 flex-fill flex-sm-grow-0" id="btnGuardarCuenta">
                    <i class="<?= htmlspecialchars($icons['guardar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    <span>Guardar cuenta</span>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Tipo de Cambio USD -->
<div class="modal fade" id="modalTipoCambio" tabindex="-1" aria-labelledby="modalTipoCambioTitle" aria-hidden="true">
    <div class="modal-dialog modal-sm modal-dialog-centered">
        <form id="formTipoCambio" class="modal-content" novalidate>
            <div class="modal-header">
                <h2 class="modal-title h6 fw-bold" id="modalTipoCambioTitle">Tipo de Cambio USD</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <div class="mb-2">
                    <label class="form-label small fw-semibold" for="tc_fecha">Fecha</label>
                    <input type="date" class="form-control form-control-sm erp-mono" id="tc_fecha" name="fecha" required>
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold" for="tc_compra">TC Compra (PEN)</label>
                    <input type="number" step="0.0001" min="0.0001" class="form-control form-control-sm erp-mono text-end" id="tc_compra" name="tipo_cambio_compra" required>
                </div>
                <div class="mb-0">
                    <label class="form-label small fw-semibold" for="tc_venta">TC Venta (PEN)</label>
                    <input type="number" step="0.0001" min="0.0001" class="form-control form-control-sm erp-mono text-end" id="tc_venta" name="tipo_cambio_venta" required>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-sm btn-primary" id="btnGuardarTc">Guardar TC</button>
            </div>
        </form>
    </div>
</div>
