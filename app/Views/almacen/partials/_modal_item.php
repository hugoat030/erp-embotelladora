<?php

declare(strict_types=1);

/** @var array<string, string> $icons */
$icons = isset($icons) && is_array($icons) ? $icons : require dirname(__DIR__, 4) . '/config/ui_icons.php';
/** @var array<string, array{etiqueta: string, badge: string}> $tiposItem */
$tiposItem = isset($tiposItem) && is_array($tiposItem) ? $tiposItem : [];
/** @var array<int, array<string, mixed>> $unidadesActivas */
$unidadesActivas = isset($unidadesActivas) && is_array($unidadesActivas) ? $unidadesActivas : [];
/** @var array<int, array<string, mixed>> $categoriasActivas */
$categoriasActivas = isset($categoriasActivas) && is_array($categoriasActivas) ? $categoriasActivas : [];
?>
<div class="modal fade" id="modalItem" tabindex="-1" aria-labelledby="modalItemTitle" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <form id="formItem" class="modal-content" novalidate>
            <div class="modal-header">
                <h2 class="modal-title h6 fw-bold d-flex align-items-center gap-2" id="modalItemTitle">
                    <i class="<?= htmlspecialchars($icons['items'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                    <span id="modalItemTitleText">Nuevo ítem</span>
                </h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <div class="modal-body">
                    <input type="hidden" id="item_id" name="id" value="">

                    <div class="row g-3 mb-3">
                        <div class="col-12 col-md-3">
                            <label for="item_sku" class="form-label small fw-semibold">
                                Código SKU <span class="text-danger">*</span>
                            </label>
                            <input
                                type="text"
                                class="form-control erp-mono text-uppercase"
                                id="item_sku"
                                name="sku"
                                maxlength="40"
                                placeholder="Ej. PT-AGUA-625"
                                required
                            >
                            <div class="form-text small" id="itemSkuHelp">Editable mientras el ítem no tenga movimientos de inventario.</div>
                            <div class="invalid-feedback" data-error-for="sku"></div>
                        </div>

                        <div class="col-12 col-md-3">
                            <label for="item_codigo_barras" class="form-label small fw-semibold">Código de barras / EAN</label>
                            <input
                                type="text"
                                class="form-control erp-mono"
                                id="item_codigo_barras"
                                name="codigo_barras"
                                maxlength="60"
                                placeholder="Opcional"
                            >
                            <div class="invalid-feedback" data-error-for="codigo_barras"></div>
                        </div>

                        <div class="col-12 col-md-6">
                            <label for="item_nombre" class="form-label small fw-semibold">
                                Nombre del ítem <span class="text-danger">*</span>
                            </label>
                            <input
                                type="text"
                                class="form-control"
                                id="item_nombre"
                                name="nombre"
                                maxlength="160"
                                placeholder="Ej. Agua de Mesa Sin Gas 625 ml"
                                required
                            >
                            <div class="invalid-feedback" data-error-for="nombre"></div>
                        </div>

                        <div class="col-12 col-md-4">
                            <label for="item_tipo_item" class="form-label small fw-semibold">
                                Tipo industrial <span class="text-danger">*</span>
                            </label>
                            <select class="form-select" id="item_tipo_item" name="tipo_item" required>
                                <?php foreach ($tiposItem as $clave => $meta): ?>
                                    <option value="<?= htmlspecialchars($clave, ENT_QUOTES, 'UTF-8') ?>">
                                        <?= htmlspecialchars((string) $meta['etiqueta'], ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="invalid-feedback" data-error-for="tipo_item"></div>
                        </div>

                        <div class="col-12 col-md-4">
                            <label for="item_categoria_id" class="form-label small fw-semibold">Categoría / Familia</label>
                            <select class="form-select" id="item_categoria_id" name="categoria_id">
                                <option value="">Sin categoría</option>
                                <?php foreach ($categoriasActivas as $cat): ?>
                                    <option value="<?= (int) $cat['id'] ?>">
                                        <?= htmlspecialchars((string) $cat['nombre'], ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="invalid-feedback" data-error-for="categoria_id"></div>
                        </div>

                        <div class="col-12 col-md-4">
                            <label for="item_unidad_base_id" class="form-label small fw-semibold">
                                Unidad de medida base <span class="text-danger">*</span>
                            </label>
                            <select class="form-select" id="item_unidad_base_id" name="unidad_base_id" required>
                                <option value="">Selecciona unidad...</option>
                                <?php foreach ($unidadesActivas as $u): ?>
                                    <option value="<?= (int) $u['id'] ?>" data-abrev="<?= htmlspecialchars((string) $u['abreviatura'], ENT_QUOTES, 'UTF-8') ?>">
                                        <?= htmlspecialchars((string) $u['nombre'] . ' (' . (string) $u['codigo'] . ' / ' . (string) $u['codigo_sunat'] . ')', ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="form-text small" id="itemUnidadHelp">Unidad en la que se expresa el stock y el Kardex.</div>
                            <div class="invalid-feedback" data-error-for="unidad_base_id"></div>
                        </div>

                        <div class="col-6 col-md-4">
                            <label for="item_stock_minimo" class="form-label small fw-semibold">Stock mínimo alerta</label>
                            <input type="number" step="0.0001" min="0" class="form-control erp-mono text-end" id="item_stock_minimo" name="stock_minimo" value="0">
                            <div class="form-text small">En 0 desactiva la alerta de reposición.</div>
                            <div class="invalid-feedback" data-error-for="stock_minimo"></div>
                        </div>

                        <div class="col-6 col-md-4">
                            <label for="item_stock_maximo" class="form-label small fw-semibold">Stock máximo (opc.)</label>
                            <input type="number" step="0.0001" min="0" class="form-control erp-mono text-end" id="item_stock_maximo" name="stock_maximo" placeholder="Sin límite">
                            <div class="invalid-feedback" data-error-for="stock_maximo"></div>
                        </div>

                        <div class="col-12 col-md-4">
                            <label for="item_peso_unitario_kg" class="form-label small fw-semibold">Peso unitario (kg)</label>
                            <input type="number" step="0.0001" min="0" class="form-control erp-mono text-end" id="item_peso_unitario_kg" name="peso_unitario_kg" placeholder="Ej. 0.0240">
                            <div class="form-text small">Kg por 1 unidad base (para reportes en toneladas).</div>
                            <div class="invalid-feedback" data-error-for="peso_unitario_kg"></div>
                        </div>

                        <div class="col-6 col-md-6">
                            <label for="item_costo_referencial" class="form-label small fw-semibold">Costo ref. (S/)</label>
                            <input type="number" step="0.0001" min="0" class="form-control erp-mono text-end" id="item_costo_referencial" name="costo_referencial" value="0.0000">
                            <div class="invalid-feedback" data-error-for="costo_referencial"></div>
                        </div>

                        <div class="col-6 col-md-6">
                            <label for="item_precio_referencial" class="form-label small fw-semibold">Precio venta ref. (S/)</label>
                            <input type="number" step="0.01" min="0" class="form-control erp-mono text-end" id="item_precio_referencial" name="precio_referencial" value="0.00">
                            <div class="invalid-feedback" data-error-for="precio_referencial"></div>
                        </div>

                        <div class="col-12">
                            <label for="item_descripcion" class="form-label small fw-semibold">Descripción técnica / Especificaciones</label>
                            <textarea class="form-control" id="item_descripcion" name="descripcion" rows="2" placeholder="Ej. Gramaje de preforma, color de tapa, volumen neto, presentación..."></textarea>
                        </div>
                    </div>

                    <div class="erp-alm-section-box mb-3">
                        <div class="erp-alm-section-title">Comportamiento operativo del ítem</div>
                        <div class="row g-2">
                            <div class="col-6 col-md-4">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" id="item_controla_stock" name="controla_stock" value="1" checked>
                                    <label class="form-check-label small" for="item_controla_stock">Controla stock físico</label>
                                </div>
                            </div>
                            <div class="col-6 col-md-4">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" id="item_controla_lote" name="controla_lote" value="1">
                                    <label class="form-check-label small" for="item_controla_lote">Controla lote / vencimiento</label>
                                </div>
                            </div>
                            <div class="col-6 col-md-4">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" id="item_es_envase_retornable" name="es_envase_retornable" value="1">
                                    <label class="form-check-label small" for="item_es_envase_retornable">Es envase retornable (bidón)</label>
                                </div>
                            </div>
                            <div class="col-6 col-md-4">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" id="item_es_producido" name="es_producido" value="1">
                                    <label class="form-check-label small" for="item_es_producido">Es producido en planta</label>
                                </div>
                            </div>
                            <div class="col-6 col-md-4">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" id="item_es_comprable" name="es_comprable" value="1" checked>
                                    <label class="form-check-label small" for="item_es_comprable">Es comprable a proveedores</label>
                                </div>
                            </div>
                            <div class="col-6 col-md-4">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" id="item_es_vendible" name="es_vendible" value="1">
                                    <label class="form-check-label small" for="item_es_vendible">Es vendible a clientes</label>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="erp-alm-section-box mb-3">
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                            <div>
                                <div class="erp-alm-section-title mb-0">Conversiones de unidades (presentaciones alternas)</div>
                                <div class="small text-muted">Ej. 1 Paquete = 12 unidades base · 1 Millar = 1000 unidades base. Marca <strong>Variable</strong> si el rendimiento cambia por lote (ej. bolsas por kg).</div>
                            </div>
                            <button type="button" class="btn btn-sm btn-outline-primary d-inline-flex align-items-center gap-1" id="btnAgregarConversion">
                                <i class="<?= htmlspecialchars($icons['crear'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                                <span>Agregar conversión</span>
                            </button>
                        </div>

                        <div class="table-responsive">
                            <table class="table table-sm align-middle erp-alm-conv-table mb-0">
                                <thead>
                                    <tr class="small text-secondary">
                                        <th style="min-width: 185px;">Unidad alterna</th>
                                        <th style="min-width: 140px;">Equivale a (<span id="lblUnidadBaseConv">und base</span>)</th>
                                        <th class="text-center" title="Permite ajustar la cantidad base real contada en cada recepción de Kardex">Variable</th>
                                        <th style="min-width: 135px;">Código barras (opc.)</th>
                                        <th class="text-center">Compra</th>
                                        <th class="text-center">Venta</th>
                                        <th class="text-end" style="width: 44px;"></th>
                                    </tr>
                                </thead>
                                <tbody id="itemConversionesBody">
                                    <tr id="itemConversionesEmpty">
                                        <td colspan="7" class="text-center small text-muted py-2">
                                            Sin conversiones adicionales. Este ítem operará con su unidad base.
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <div class="small text-danger mt-1" data-error-for="conversiones"></div>
                    </div>

                    <div class="erp-alm-section-box">
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                            <div>
                                <div class="erp-alm-section-title mb-0 d-flex align-items-center gap-1">
                                    <i class="<?= htmlspecialchars($icons['proveedor'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                                    <span>Presentaciones por proveedor (opcional)</span>
                                </div>
                                <div class="small text-muted">Configura equivalencias y costos propios por proveedor (tienen prioridad en Kardex cuando seleccionas ese proveedor).</div>
                            </div>
                            <button type="button" class="btn btn-sm btn-outline-primary d-inline-flex align-items-center gap-1" id="btnAgregarConversionProveedor">
                                <i class="<?= htmlspecialchars($icons['crear'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                                <span>Agregar por proveedor</span>
                            </button>
                        </div>

                        <div class="table-responsive">
                            <table class="table table-sm align-middle erp-alm-conv-table mb-0">
                                <thead>
                                    <tr class="small text-secondary">
                                        <th style="min-width: 220px;">Proveedor</th>
                                        <th style="min-width: 150px;">Unidad alterna</th>
                                        <th style="min-width: 125px;">Equivale a (<span id="lblUnidadBaseConvProv">und base</span>)</th>
                                        <th class="text-center" title="Permite ajustar la cantidad base real contada en cada ingreso">Variable</th>
                                        <th style="min-width: 115px;">Costo ref. (S/)</th>
                                        <th style="min-width: 135px;">Cód. prov. (opc.)</th>
                                        <th class="text-end" style="width: 44px;"></th>
                                    </tr>
                                </thead>
                                <tbody id="itemConversionesProveedorBody">
                                    <tr id="itemConversionesProveedorEmpty">
                                        <td colspan="7" class="text-center small text-muted py-2">
                                            Sin presentaciones específicas por proveedor. Se aplicarán las conversiones generales del ítem.
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <div class="small text-danger mt-1" data-error-for="conversiones_proveedor"></div>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary d-inline-flex align-items-center gap-2" id="btnGuardarItem">
                        <i class="<?= htmlspecialchars($icons['guardar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                        <span>Guardar ítem</span>
                    </button>
                </div>
        </form>
    </div>
</div>
