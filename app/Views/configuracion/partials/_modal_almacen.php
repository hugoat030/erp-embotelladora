<?php

declare(strict_types=1);

/** @var array<string, string> $icons */
$icons = isset($icons) && is_array($icons) ? $icons : require dirname(__DIR__, 4) . '/config/ui_icons.php';
/** @var array<int, array<string, mixed>> $sucursalesActivas */
$sucursalesActivas = isset($sucursalesActivas) && is_array($sucursalesActivas) ? $sucursalesActivas : [];
/** @var array<string, array{etiqueta: string, badge: string}> $tiposIndustriales */
$tiposIndustriales = isset($tiposIndustriales) && is_array($tiposIndustriales) ? $tiposIndustriales : [];
?>
<div class="modal fade" id="modalAlmacen" tabindex="-1" aria-labelledby="modalAlmacenTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title h6 fw-bold d-flex align-items-center gap-2" id="modalAlmacenTitle">
                    <i class="<?= htmlspecialchars($icons['almacenes'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                    <span id="modalAlmacenTitleText">Nuevo almacén</span>
                </h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <form id="formAlmacen" novalidate>
                <div class="modal-body">
                    <input type="hidden" id="alm_id" name="id" value="">

                    <div class="row g-3">
                        <div class="col-12 col-md-4">
                            <label for="alm_codigo" class="form-label small fw-semibold">
                                Código <span class="text-danger">*</span>
                            </label>
                            <input
                                type="text"
                                class="form-control erp-mono text-uppercase"
                                id="alm_codigo"
                                name="codigo"
                                maxlength="30"
                                placeholder="ALM-PT-02"
                                required
                            >
                            <div class="form-text small" id="almCodigoHelp">Editable únicamente mientras no tenga usuarios ni movimientos operativos vinculados.</div>
                            <div class="invalid-feedback" data-error-for="codigo"></div>
                        </div>

                        <div class="col-12 col-md-8">
                            <label for="alm_sucursal_id" class="form-label small fw-semibold">
                                Sucursal / Planta <span class="text-danger">*</span>
                            </label>
                            <select class="form-select" id="alm_sucursal_id" name="sucursal_id" required>
                                <option value="">Selecciona una sucursal...</option>
                                <?php foreach ($sucursalesActivas as $suc): ?>
                                    <option value="<?= (int) $suc['id'] ?>">
                                        <?= htmlspecialchars((string) $suc['nombre'] . ' (' . (string) $suc['codigo'] . ')', ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="invalid-feedback" data-error-for="sucursal_id"></div>
                        </div>

                        <div class="col-12 col-md-7">
                            <label for="alm_nombre" class="form-label small fw-semibold">
                                Nombre del almacén <span class="text-danger">*</span>
                            </label>
                            <input
                                type="text"
                                class="form-control"
                                id="alm_nombre"
                                name="nombre"
                                maxlength="120"
                                placeholder="Ej. Almacén de Producto Terminado"
                                required
                            >
                            <div class="invalid-feedback" data-error-for="nombre"></div>
                        </div>

                        <div class="col-12 col-md-5">
                            <label for="alm_tipo" class="form-label small fw-semibold">
                                Clasificación industrial <span class="text-danger">*</span>
                            </label>
                            <select class="form-select" id="alm_tipo" name="tipo_industrial" required>
                                <?php foreach ($tiposIndustriales as $clave => $meta): ?>
                                    <option value="<?= htmlspecialchars($clave, ENT_QUOTES, 'UTF-8') ?>">
                                        <?= htmlspecialchars((string) $meta['etiqueta'], ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="invalid-feedback" data-error-for="tipo_industrial"></div>
                        </div>

                        <div class="col-12 col-md-6">
                            <label for="alm_responsable" class="form-label small fw-semibold">Responsable / Jefatura</label>
                            <input
                                type="text"
                                class="form-control"
                                id="alm_responsable"
                                name="responsable"
                                maxlength="100"
                                placeholder="Ej. Jefatura de Almacén"
                            >
                            <div class="invalid-feedback" data-error-for="responsable"></div>
                        </div>

                        <div class="col-12 col-md-6">
                            <label for="alm_ubicacion" class="form-label small fw-semibold">Ubicación física / Nave</label>
                            <input
                                type="text"
                                class="form-control"
                                id="alm_ubicacion"
                                name="ubicacion"
                                maxlength="180"
                                placeholder="Ej. Nave A - Zona de Recepción"
                            >
                            <div class="invalid-feedback" data-error-for="ubicacion"></div>
                        </div>

                        <div class="col-12">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" id="alm_permite_despacho" name="permite_despacho" value="1">
                                <label class="form-check-label small text-secondary" for="alm_permite_despacho">
                                    Habilitado para despacho directo a clientes y distribución
                                </label>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary d-inline-flex align-items-center gap-2" id="btnGuardarAlmacen">
                        <i class="<?= htmlspecialchars($icons['guardar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                        <span>Guardar almacén</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
