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
    <div class="modal-dialog modal-xl modal-fullscreen-sm-down modal-dialog-centered modal-dialog-scrollable">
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

                <ul class="nav nav-tabs erp-alm-nav-tabs mb-3 d-none" id="itemModalTabs" role="tablist">
                    <li class="nav-item" role="presentation">
                        <button
                            class="nav-link active d-inline-flex align-items-center gap-1"
                            id="btnTabItemDatos"
                            data-bs-toggle="tab"
                            data-bs-target="#paneItemDatos"
                            type="button"
                            role="tab"
                            aria-controls="paneItemDatos"
                            aria-selected="true"
                        >
                            <i class="<?= htmlspecialchars($icons['items'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                            <span>Ficha y presentaciones</span>
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button
                            class="nav-link d-inline-flex align-items-center gap-1"
                            id="btnTabItemHistorial"
                            data-bs-toggle="tab"
                            data-bs-target="#paneItemHistorial"
                            type="button"
                            role="tab"
                            aria-controls="paneItemHistorial"
                            aria-selected="false"
                        >
                            <i class="<?= htmlspecialchars($icons['proveedor'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                            <span>Historial y Comparativo de Proveedores</span>
                        </button>
                    </li>
                </ul>

                <div class="tab-content">
                    <div class="tab-pane fade show active" id="paneItemDatos" role="tabpanel" aria-labelledby="btnTabItemDatos">
                        <div class="row g-3 mb-3">
                            <div class="col-12 col-md-4">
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
                                <div class="invalid-feedback" data-error-for="sku"></div>
                            </div>

                            <div class="col-12 col-md-8">
                                <label for="item_nombre" class="form-label small fw-semibold">
                                    Nombre del ítem <span class="text-danger">*</span>
                                </label>
                                <input
                                    type="text"
                                    class="form-control text-uppercase"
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
                                <select class="form-select" id="item_tipo_item" name="tipo_item" aria-describedby="item_tipo_item_help" required>
                                    <?php foreach ($tiposItem as $clave => $meta): ?>
                                        <option value="<?= htmlspecialchars($clave, ENT_QUOTES, 'UTF-8') ?>">
                                            <?= htmlspecialchars((string) $meta['etiqueta'], ENT_QUOTES, 'UTF-8') ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <div class="form-text small" id="item_tipo_item_help"></div>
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
                                <div class="invalid-feedback" data-error-for="unidad_base_id"></div>
                            </div>

                            <div class="col-6 col-md-4">
                                <label for="item_stock_minimo" class="form-label small fw-semibold">Stock mínimo alerta</label>
                                <input type="number" step="0.0001" min="0" class="form-control erp-mono text-end" id="item_stock_minimo" name="stock_minimo" value="0">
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
                                <div class="invalid-feedback" data-error-for="peso_unitario_kg"></div>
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
                                        <input class="form-check-input" type="checkbox" id="item_controla_stock" name="controla_stock" value="1">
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
                                        <input class="form-check-input" type="checkbox" id="item_es_comprable" name="es_comprable" value="1">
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

                        <div class="erp-alm-section-box">
                            <div class="erp-alm-section-title mb-2">Presentaciones y conversiones de unidad (generales o por proveedor)</div>

                            <div class="table-responsive">
                                <table class="table table-sm align-middle erp-alm-conv-table mb-0">
                                    <thead>
                                        <tr class="small text-secondary">
                                            <th style="width: 22%;">Unidad alterna</th>
                                            <th style="width: 16%; min-width: 120px;">Equivale a (<span id="lblUnidadBaseConv">und base</span>)</th>
                                            <th style="width: 29%;">Proveedor (opcional)</th>
                                            <th style="width: 29%;">Alias / Presentación comercial</th>
                                            <th class="text-end" style="width: 44px;"></th>
                                        </tr>
                                    </thead>
                                    <tbody id="itemConversionesBody">
                                        <tr id="itemConversionesEmpty">
                                            <td colspan="5" class="text-center small text-muted py-2">
                                                Sin presentaciones adicionales. Este ítem operará con su unidad base.
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>

                            <div class="erp-alm-conv-footer">
                                <button type="button" class="btn btn-sm btn-outline-primary d-inline-flex align-items-center gap-1" id="btnAgregarConversion">
                                    <i class="<?= htmlspecialchars($icons['crear'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                                    <span>Agregar presentación</span>
                                </button>
                                <div class="small text-danger" data-error-for="conversiones"></div>
                            </div>
                        </div>
                    </div>

                    <div class="tab-pane fade" id="paneItemHistorial" role="tabpanel" aria-labelledby="btnTabItemHistorial">
                        <div class="row g-2 mb-3" id="itemHistResumenRow">
                            <div class="col-12 col-sm-4">
                                <div class="border rounded p-2 bg-light-subtle h-100">
                                    <div class="small text-secondary">Compras confirmadas</div>
                                    <div class="fw-bold erp-mono text-dark" id="itemHistTotalCount">—</div>
                                </div>
                            </div>
                            <div class="col-6 col-sm-4">
                                <div class="border rounded p-2 bg-light-subtle h-100">
                                    <div class="small text-secondary">Último costo base (s/IGV)</div>
                                    <div class="fw-bold erp-mono text-primary" id="itemHistUltimoCosto">—</div>
                                </div>
                            </div>
                            <div class="col-6 col-sm-4">
                                <div class="border rounded p-2 bg-light-subtle h-100">
                                    <div class="small text-secondary">Mejor costo histórico (s/IGV)</div>
                                    <div class="fw-bold erp-mono text-success" id="itemHistMejorCosto">—</div>
                                    <div class="small text-muted text-truncate" id="itemHistMejorProv"></div>
                                </div>
                            </div>
                        </div>

                        <div id="itemHistState" class="text-center small text-secondary py-4">
                            Selecciona la pestaña para consultar el historial comparativo de proveedores.
                        </div>

                        <div class="table-responsive border rounded d-none" id="itemHistTableWrap">
                            <table class="table table-sm table-hover align-middle mb-0 small">
                                <thead class="table-light">
                                    <tr>
                                        <th>Fecha / Compra</th>
                                        <th>Proveedor</th>
                                        <th>Presentación comprada</th>
                                        <th class="text-end">Factor</th>
                                        <th class="text-end">Precio unit. pagado</th>
                                        <th class="text-end">Costo base s/IGV</th>
                                        <th class="text-end d-none" id="itemHistThMillar">Costo × millar (s/IGV)</th>
                                    </tr>
                                </thead>
                                <tbody id="itemHistTableBody"></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary flex-fill flex-sm-grow-0" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary flex-fill flex-sm-grow-0 d-inline-flex align-items-center justify-content-center gap-2" id="btnGuardarItem">
                    <i class="<?= htmlspecialchars($icons['guardar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                    <span>Guardar ítem</span>
                </button>
            </div>
        </form>
    </div>
</div>
