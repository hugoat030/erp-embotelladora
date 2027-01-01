<?php

declare(strict_types=1);

/** @var array<string, string> $icons */
$icons = isset($icons) && is_array($icons) ? $icons : require dirname(__DIR__, 4) . '/config/ui_icons.php';
/** @var array<int, array<string, mixed>> $almacenesPermitidos */
$almacenesPermitidos = isset($almacenesPermitidos) && is_array($almacenesPermitidos) ? $almacenesPermitidos : [];
/** @var array<string, array{etiqueta: string, badge: string}> $eventosMeta */
$eventosMeta = isset($eventosMeta) && is_array($eventosMeta) ? $eventosMeta : [];
/** @var callable(string): bool $tienePermiso */
$puedeCrearEnvase = isset($tienePermiso) ? (bool) $tienePermiso('almacen.envases.crear') : false;
$puedeEditarEnvase = isset($tienePermiso) ? (bool) $tienePermiso('almacen.envases.editar') : false;
$eventosAjusteEstado = \App\Controllers\Almacen\EnvaseRetornableController::EVENTOS_AJUSTE_ESTADO;
?>
<div class="modal fade" id="modalEnvaseEvento" tabindex="-1" aria-labelledby="modalEnvaseEventoTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title h6 fw-bold d-flex align-items-center gap-2" id="modalEnvaseEventoTitle">
                    <i class="<?= htmlspecialchars($icons['envases'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                    <span>Registrar Operación de Envases Retornables</span>
                </h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <form id="formEnvaseEvento" novalidate>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-12 col-md-6">
                            <label for="env_tipo_evento" class="form-label small fw-semibold">
                                Operación <span class="text-danger">*</span>
                            </label>
                            <select class="form-select" id="env_tipo_evento" name="tipo_evento" required>
                                <?php foreach ($eventosMeta as $clave => $meta): ?>
                                    <?php
                                    $esAjusteEstado = in_array($clave, $eventosAjusteEstado, true);
                                    if ($esAjusteEstado && !$puedeEditarEnvase) {
                                        continue;
                                    }
                                    if (!$esAjusteEstado && !$puedeCrearEnvase) {
                                        continue;
                                    }
                                    ?>
                                    <option value="<?= htmlspecialchars($clave, ENT_QUOTES, 'UTF-8') ?>">
                                        <?= htmlspecialchars((string) $meta['etiqueta'], ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="invalid-feedback" data-error-for="tipo_evento"></div>
                        </div>

                        <div class="col-12 col-md-6">
                            <label for="env_almacen_id" class="form-label small fw-semibold">
                                Almacén <span class="text-danger">*</span>
                            </label>
                            <select class="form-select" id="env_almacen_id" name="almacen_id" required>
                                <option value="">Selecciona un almacén...</option>
                                <?php foreach ($almacenesPermitidos as $alm): ?>
                                    <option value="<?= (int) $alm['id'] ?>">
                                        <?= htmlspecialchars((string) $alm['codigo'] . ' — ' . (string) $alm['nombre'], ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="invalid-feedback" data-error-for="almacen_id"></div>
                        </div>

                        <div class="col-12 col-md-8">
                            <label for="env_item_id" class="form-label small fw-semibold">
                                Envase retornable <span class="text-danger">*</span>
                            </label>
                            <select class="form-select" id="env_item_id" name="item_id" required></select>
                            <div class="form-text small">Solo se listan ítems marcados como "Envase retornable" en el catálogo.</div>
                            <div class="invalid-feedback" data-error-for="item_id"></div>
                        </div>

                        <div class="col-12 col-md-4">
                            <label for="env_cantidad" class="form-label small fw-semibold">
                                Cantidad <span class="text-danger">*</span>
                            </label>
                            <input type="number" step="1" min="1" class="form-control erp-mono text-end" id="env_cantidad" name="cantidad" placeholder="Ej. 20" required>
                            <div class="invalid-feedback" data-error-for="cantidad"></div>
                        </div>

                        <div class="col-12 d-none" id="envColTercero">
                            <label for="env_tercero_id" class="form-label small fw-semibold">
                                Cliente / Distribuidor <span class="text-danger">*</span>
                            </label>
                            <select class="form-select" id="env_tercero_id" name="tercero_id"></select>
                            <div class="invalid-feedback" data-error-for="tercero_id"></div>
                        </div>

                        <div class="col-12 d-none" id="envColEstadoOrigen">
                            <label for="env_estado_origen" class="form-label small fw-semibold">
                                Estado actual de los envases dañados <span class="text-danger">*</span>
                            </label>
                            <select class="form-select" id="env_estado_origen" name="estado_origen">
                                <option value="VACIO_POR_LAVAR">Vacíos por lavar</option>
                                <option value="VACIO_DISPONIBLE">Vacíos disponibles</option>
                                <option value="LLENO">Llenos</option>
                            </select>
                            <div class="invalid-feedback" data-error-for="estado_origen"></div>
                        </div>

                        <div class="col-12 col-md-4">
                            <label for="env_doc_ref" class="form-label small fw-semibold">Doc. Referencia (opc.)</label>
                            <input type="text" class="form-control erp-mono text-uppercase" id="env_doc_ref" name="documento_referencia" maxlength="60" placeholder="Ej. GUIA-0012">
                        </div>

                        <div class="col-12 col-md-8">
                            <label for="env_motivo" class="form-label small fw-semibold">
                                Motivo / Observación <span class="text-danger">*</span>
                            </label>
                            <input type="text" class="form-control" id="env_motivo" name="motivo" maxlength="255" placeholder="Ej. Despacho ruta norte / Retorno de bidones vacíos" required>
                            <div class="invalid-feedback" data-error-for="motivo"></div>
                        </div>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary d-inline-flex align-items-center gap-2" id="btnGuardarEnvaseEvento">
                        <i class="<?= htmlspecialchars($icons['guardar'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                        <span>Registrar operación</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
