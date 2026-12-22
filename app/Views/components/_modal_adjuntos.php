<?php

declare(strict_types=1);

/** @var array<string, string> $icons */
$icons = isset($icons) && is_array($icons) ? $icons : require dirname(__DIR__, 3) . '/config/ui_icons.php';
/** @var callable(string): bool $tienePermiso */
$puedeVerAdj = isset($tienePermiso) ? (bool) $tienePermiso('adjuntos.documentos.ver') : false;
$puedeSubirAdj = isset($tienePermiso) ? (bool) $tienePermiso('adjuntos.documentos.subir') : false;
$puedeEliminarAdj = isset($tienePermiso) ? (bool) $tienePermiso('adjuntos.documentos.eliminar') : false;

$permisosAdjuntos = [
    'ver'      => $puedeVerAdj,
    'subir'    => $puedeSubirAdj,
    'eliminar' => $puedeEliminarAdj,
];
?>
<div
    class="modal fade"
    id="modalAdjuntos"
    tabindex="-1"
    aria-labelledby="modalAdjuntosTitle"
    aria-hidden="true"
    data-adj-perms="<?= htmlspecialchars((string) json_encode($permisosAdjuntos, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>"
>
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title h6 fw-bold d-flex align-items-center gap-2" id="modalAdjuntosTitle">
                    <i class="<?= htmlspecialchars($icons['adjunto'] ?? '', ENT_QUOTES, 'UTF-8') ?> text-primary" aria-hidden="true"></i>
                    <span id="adjModalTitulo">Evidencia / Documentos Adjuntos</span>
                </h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <div class="modal-body">
                <?php if ($puedeSubirAdj): ?>
                    <form id="formSubirAdjunto" class="border rounded p-3 bg-light mb-3" enctype="multipart/form-data">
                        <input type="hidden" id="adj_entidad_tipo" name="entidad_tipo" value="">
                        <input type="hidden" id="adj_entidad_id" name="entidad_id" value="">

                        <div class="row g-2 align-items-end">
                            <div class="col-12 col-md-4">
                                <label for="adj_tipo_documento" class="form-label small fw-semibold mb-1">Tipo de evidencia</label>
                                <select class="form-select form-select-sm" id="adj_tipo_documento" name="tipo_documento">
                                    <option value="FACTURA">Factura / Boleta</option>
                                    <option value="GUIA_REMISION">Guía de Remisión</option>
                                    <option value="VOUCHER_PAGO">Voucher / Constancia de Pago</option>
                                    <option value="COMPROBANTE">Comprobante / Evidencia</option>
                                    <option value="OTRO">Otro documento</option>
                                </select>
                            </div>
                            <div class="col-12 col-md-5">
                                <label for="adj_archivo" class="form-label small fw-semibold mb-1">Archivo (PDF, JPG, PNG, WEBP · máx. 5 MB)</label>
                                <input
                                    type="file"
                                    class="form-control form-control-sm"
                                    id="adj_archivo"
                                    name="archivo"
                                    accept=".pdf,.jpg,.jpeg,.png,.webp"
                                    required
                                >
                            </div>
                            <div class="col-12 col-md-3 d-grid">
                                <button type="submit" class="btn btn-sm btn-primary d-inline-flex align-items-center justify-content-center gap-1" id="btnSubirAdjunto">
                                    <i class="<?= htmlspecialchars($icons['subir'] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                                    <span>Subir archivo</span>
                                </button>
                            </div>
                        </div>
                    </form>
                <?php endif; ?>

                <div id="adjListaContainer">
                    <div class="text-center py-3 small text-secondary">Cargando adjuntos...</div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>
