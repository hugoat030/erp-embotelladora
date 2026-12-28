/**
 * Asistente IA de Compras — Solo sugerencias en modal de Nueva Compra (Human-in-the-Loop).
 * Nunca guarda, no confirma compras ni modifica Kardex/Tesorería.
 */
import { apiFetch } from '../core/api.js';
import { renderIcon } from '../core/icons.js';
import { escapeHtml } from '../core/table.js';
import { mostrarToast } from '../core/ui.js';

/**
 * @param {{
 *   baseUrl: string,
 *   onApplySuggestion: (data: Record<string, any>) => Promise<void>
 * }} options
 */
export function createCompraIAController({ baseUrl, onApplySuggestion }) {
    const wrap = document.getElementById('cmpIaPanelWrap');
    const toggleBtn = document.getElementById('btnToggleCompraIA');
    const collapseEl = document.getElementById('cmpIaCollapse');
    const textoInput = document.getElementById('cmpIaTexto');
    const btnDictar = document.getElementById('btnDictarCompraIA');
    const imagenInput = document.getElementById('cmpIaImagen');
    const dropzone = document.getElementById('cmpIaDropzone');
    const dropPrompt = document.getElementById('cmpIaDropPrompt');
    const previewWrap = document.getElementById('cmpIaPreviewWrap');
    const previewImg = document.getElementById('cmpIaPreviewImg');
    const previewIcon = document.getElementById('cmpIaPreviewPdf');
    const previewName = document.getElementById('cmpIaImgName');
    const previewSize = document.getElementById('cmpIaImgSize');
    const btnQuitarImg = document.getElementById('btnQuitarCompraIaImg');
    const btnLimpiar = document.getElementById('btnLimpiarCompraIA');
    const btnExtraer = document.getElementById('btnExtraerCompraIA');
    const statusBox = document.getElementById('cmpIaStatusBox');
    const avisoBox = document.getElementById('cmpIaAvisoBox');

    if (!wrap) {
        return {
            setVisible: () => {},
            reset: () => {},
        };
    }

    const maxImageMb = Number(wrap.dataset.iaMaxMb || 4);
    const maxBytes = maxImageMb * 1024 * 1024;
    const iaEnabled = wrap.dataset.iaEnabled === '1';
    const allowedMimes = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];

    let objectUrl = null;
    let selectedFile = null;
    let usoDictado = false;
    let busy = false;

    const SpeechRecognitionCtor = window.SpeechRecognition || window.webkitSpeechRecognition || null;
    let recognition = null;
    let dictando = false;
    let textoBaseDictado = '';
    let textoFinalDictado = '';

    function formatSize(bytes) {
        if (bytes < 1024) return `${bytes} B`;
        if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
        return `${(bytes / (1024 * 1024)).toFixed(2)} MB`;
    }

    function setStatus(html, cls = 'text-secondary') {
        if (!statusBox) return;
        statusBox.className = `small mt-2 ${cls}`;
        statusBox.innerHTML = html;
        statusBox.classList.remove('d-none');
    }

    function clearStatus() {
        if (!statusBox) return;
        statusBox.classList.add('d-none');
        statusBox.innerHTML = '';
    }

    function setAviso(items = []) {
        if (!avisoBox) return;
        if (!items || items.length === 0) {
            avisoBox.classList.add('d-none');
            avisoBox.innerHTML = '';
            return;
        }
        avisoBox.innerHTML = `<div class="fw-semibold mb-1">${renderIcon('advertencia', 'me-1')}Revisa estas sugerencias antes de guardar:</div><ul class="mb-0 ps-3">${items.map((x) => `<li>${escapeHtml(String(x))}</li>`).join('')}</ul>`;
        avisoBox.classList.remove('d-none');
    }

    function actualizarUiDictado(activo) {
        dictando = activo;
        if (!btnDictar) return;
        btnDictar.setAttribute('aria-pressed', activo ? 'true' : 'false');
        btnDictar.classList.toggle('btn-outline-secondary', !activo);
        btnDictar.classList.toggle('btn-danger', activo);
        btnDictar.title = activo ? 'Detener dictado' : 'Dictar orden por voz (es-PE)';
        btnDictar.innerHTML = activo
            ? `${renderIcon('detener')}<span>Detener</span>`
            : `${renderIcon('microfono')}<span>Dictar</span>`;
    }

    function detenerDictado() {
        if (!recognition || !dictando) return;
        try { recognition.stop(); } catch { actualizarUiDictado(false); }
    }

    if (btnDictar) {
        if (!SpeechRecognitionCtor) {
            btnDictar.disabled = true;
            btnDictar.title = 'Tu navegador no soporta dictado por voz. Escribe o pega la orden manualmente.';
            btnDictar.classList.add('opacity-50');
        } else {
            btnDictar.addEventListener('click', () => {
                if (dictando) {
                    detenerDictado();
                    return;
                }
                if (!recognition) {
                    recognition = new SpeechRecognitionCtor();
                    recognition.lang = 'es-PE';
                    recognition.continuous = true;
                    recognition.interimResults = true;
                    recognition.onstart = () => {
                        textoBaseDictado = textoInput?.value ? `${textoInput.value.trim()} ` : '';
                        textoFinalDictado = '';
                        usoDictado = true;
                        actualizarUiDictado(true);
                    };
                    recognition.onresult = (event) => {
                        let interim = '';
                        for (let i = event.resultIndex; i < event.results.length; i++) {
                            const chunk = event.results[i][0].transcript;
                            if (event.results[i].isFinal) {
                                textoFinalDictado += chunk;
                            } else {
                                interim += chunk;
                            }
                        }
                        if (textoInput) {
                            textoInput.value = (textoBaseDictado + textoFinalDictado + interim).trim();
                        }
                    };
                    recognition.onerror = () => {
                        actualizarUiDictado(false);
                        mostrarToast({ mensaje: 'No se pudo capturar voz. Verifica permisos de micrófono.', tipo: 'advertencia' });
                    };
                    recognition.onend = () => actualizarUiDictado(false);
                }
                try { recognition.start(); } catch { actualizarUiDictado(false); }
            });
        }
    }

    function limpiarArchivo() {
        if (objectUrl) {
            URL.revokeObjectURL(objectUrl);
            objectUrl = null;
        }
        selectedFile = null;
        if (imagenInput) imagenInput.value = '';
        dropPrompt?.classList.remove('d-none');
        previewWrap?.classList.add('d-none');
        previewWrap?.classList.remove('d-flex');
        previewImg?.classList.add('d-none');
        previewIcon?.classList.add('d-none');
    }

    function asignarArchivo(file) {
        if (!file) return;
        if (!allowedMimes.includes(file.type)) {
            mostrarToast({ mensaje: 'Formato no permitido. Usa JPG, PNG, WEBP o PDF.', tipo: 'error' });
            return;
        }
        if (file.size <= 0 || file.size > maxBytes) {
            mostrarToast({ mensaje: `El archivo no debe superar ${maxImageMb} MB.`, tipo: 'error' });
            return;
        }
        limpiarArchivo();
        selectedFile = file;
        const esPdf = file.type === 'application/pdf';
        if (esPdf) {
            previewIcon?.classList.remove('d-none');
            previewImg?.classList.add('d-none');
        } else {
            objectUrl = URL.createObjectURL(file);
            if (previewImg) previewImg.src = objectUrl;
            previewImg?.classList.remove('d-none');
            previewIcon?.classList.add('d-none');
        }
        if (previewName) previewName.textContent = file.name || (esPdf ? 'comprobante.pdf' : 'captura.png');
        if (previewSize) previewSize.textContent = formatSize(file.size);
        dropPrompt?.classList.add('d-none');
        previewWrap?.classList.remove('d-none');
        previewWrap?.classList.add('d-flex');
        clearStatus();
    }

    dropzone?.addEventListener('click', (ev) => {
        if (ev.target.closest('#btnQuitarCompraIaImg')) return;
        imagenInput?.click();
    });
    dropzone?.addEventListener('keydown', (ev) => {
        if (ev.key === 'Enter' || ev.key === ' ') {
            ev.preventDefault();
            imagenInput?.click();
        }
    });
    imagenInput?.addEventListener('change', () => {
        const f = imagenInput.files?.[0];
        if (f) asignarArchivo(f);
    });
    dropzone?.addEventListener('dragover', (ev) => {
        ev.preventDefault();
        dropzone.classList.add('border-primary', 'bg-light');
    });
    dropzone?.addEventListener('dragleave', () => {
        dropzone.classList.remove('border-primary', 'bg-light');
    });
    dropzone?.addEventListener('drop', (ev) => {
        ev.preventDefault();
        dropzone.classList.remove('border-primary', 'bg-light');
        const f = ev.dataTransfer?.files?.[0];
        if (f) asignarArchivo(f);
    });

    // Permitir Ctrl+V con el panel abierto
    document.addEventListener('paste', (ev) => {
        if (!collapseEl?.classList.contains('show')) return;
        if (wrap.classList.contains('d-none')) return;
        const items = ev.clipboardData?.items;
        if (!items) return;
        for (const item of items) {
            if (item.kind === 'file' && allowedMimes.includes(item.type)) {
                const file = item.getAsFile();
                if (file) {
                    ev.preventDefault();
                    asignarArchivo(file);
                    break;
                }
            }
        }
    });

    btnQuitarImg?.addEventListener('click', (ev) => {
        ev.stopPropagation();
        limpiarArchivo();
    });

    function reset() {
        detenerDictado();
        usoDictado = false;
        if (textoInput) textoInput.value = '';
        limpiarArchivo();
        clearStatus();
        setAviso([]);
        if (collapseEl && window.bootstrap?.Collapse) {
            const inst = window.bootstrap.Collapse.getInstance(collapseEl);
            inst?.hide();
        }
    }

    btnLimpiar?.addEventListener('click', reset);

    btnExtraer?.addEventListener('click', async () => {
        if (!iaEnabled || busy) return;
        detenerDictado();
        const texto = (textoInput?.value || '').trim();
        if (!texto && !selectedFile) {
            setStatus(`${renderIcon('advertencia', 'me-1')}Pega texto de la orden/factura o adjunta una imagen o PDF.`, 'text-warning-emphasis');
            return;
        }

        busy = true;
        const origHtml = btnExtraer.innerHTML;
        btnExtraer.disabled = true;
        btnExtraer.innerHTML = `${renderIcon('cargando', 'erp-spin')}<span>Analizando...</span>`;
        setStatus(`${renderIcon('cargando', 'erp-spin me-1')}Interpretando documento y cruzando contra proveedores e ítems comprables...`, 'text-primary');
        setAviso([]);

        try {
            const fd = new FormData();
            fd.append('texto', texto);
            if (selectedFile) fd.append('imagen', selectedFile);

            const res = await apiFetch(`${baseUrl}/compras/ia/extraer`, {
                method: 'POST',
                body: fd,
            });

            if (!res.ok || !res.data) {
                setStatus(`${renderIcon('error', 'me-1')}${escapeHtml(res.message || 'No se pudo extraer sugerencia.')}`, 'text-danger');
                mostrarToast({ mensaje: res.message || 'No se pudo interpretar con IA.', tipo: 'advertencia' });
                return;
            }

            const origen = selectedFile ? 'IA_IMAGEN' : (usoDictado ? 'IA_VOZ' : 'IA_CHAT');
            const payload = { ...res.data, origen_ia: origen };
            await onApplySuggestion(payload);

            const avisos = [];
            if (res.data.notas_ia) avisos.push(String(res.data.notas_ia));
            if (Array.isArray(res.data.advertencias)) avisos.push(...res.data.advertencias);
            setAviso(avisos);
            setStatus(`${renderIcon('confirmar', 'me-1')}Sugerencia precargada. Revisa los datos antes de guardar.`, 'text-success');
            mostrarToast({ mensaje: res.message || 'Sugerencia precargada.', tipo: 'exito' });
        } catch {
            setStatus(`${renderIcon('error', 'me-1')}Error de conexión con el asistente IA. Continúa manualmente.`, 'text-danger');
        } finally {
            busy = false;
            btnExtraer.disabled = false;
            btnExtraer.innerHTML = origHtml;
        }
    });

    return {
        setVisible: (visible) => {
            wrap.classList.toggle('d-none', !visible);
            if (!visible) setAviso([]);
            if (toggleBtn) toggleBtn.disabled = !visible;
        },
        reset,
    };
}
