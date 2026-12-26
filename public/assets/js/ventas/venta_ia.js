/**
 * Asistente IA de Ventas (Fase 1) — Solo sugerencias en modal de Nueva Venta.
 * Nunca guarda, no confirma ventas ni modifica Kardex/Tesorería.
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
export function createVentaIAController({ baseUrl, onApplySuggestion }) {
    const wrap = document.getElementById('vntIaPanelWrap');
    const toggleBtn = document.getElementById('btnToggleVentaIA');
    const collapseEl = document.getElementById('vntIaCollapse');
    const textoInput = document.getElementById('vntIaTexto');
    const btnDictar = document.getElementById('btnDictarVentaIA');
    const imagenInput = document.getElementById('vntIaImagen');
    const dropzone = document.getElementById('vntIaDropzone');
    const dropPrompt = document.getElementById('vntIaDropPrompt');
    const previewWrap = document.getElementById('vntIaPreviewWrap');
    const previewImg = document.getElementById('vntIaPreviewImg');
    const previewName = document.getElementById('vntIaImgName');
    const previewSize = document.getElementById('vntIaImgSize');
    const btnQuitarImg = document.getElementById('btnQuitarVentaIaImg');
    const btnLimpiar = document.getElementById('btnLimpiarVentaIA');
    const btnExtraer = document.getElementById('btnExtraerVentaIA');
    const statusBox = document.getElementById('vntIaStatusBox');
    const avisoBox = document.getElementById('vntIaAvisoBox');

    if (!wrap) {
        return {
            setVisible: () => {},
            reset: () => {},
        };
    }

    const maxImageMb = Number(wrap.dataset.iaMaxMb || 4);
    const iaEnabled = wrap.dataset.iaEnabled === '1';
    let objectUrl = null;
    let selectedFile = null;
    let busy = false;

    // Dictado por voz (Web Speech API, es-PE) como apoyo para llenar el textarea.
    const SpeechRecognitionCtor = window.SpeechRecognition || window.webkitSpeechRecognition || null;
    let recognition = null;
    let dictando = false;
    let textoBaseDictado = '';
    let textoFinalDictado = '';

    function actualizarUiDictado(activo) {
        dictando = activo;
        if (!btnDictar) return;
        btnDictar.setAttribute('aria-pressed', activo ? 'true' : 'false');
        btnDictar.classList.toggle('btn-outline-secondary', !activo);
        btnDictar.classList.toggle('btn-danger', activo);
        btnDictar.title = activo ? 'Detener dictado' : 'Dictar pedido por voz (es-PE)';
        btnDictar.innerHTML = activo
            ? `${renderIcon('detener')}<span>Detener</span>`
            : `${renderIcon('microfono')}<span>Dictar</span>`;
    }

    function detenerDictado() {
        if (!recognition || !dictando) return;
        try {
            recognition.stop();
        } catch {
            actualizarUiDictado(false);
        }
    }

    if (btnDictar) {
        if (!SpeechRecognitionCtor) {
            btnDictar.disabled = true;
            btnDictar.title = 'Tu navegador no soporta dictado por voz. Escribe o pega el pedido manualmente.';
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

                    recognition.addEventListener('start', () => {
                        const actual = String(textoInput?.value || '').trim();
                        textoBaseDictado = actual;
                        textoFinalDictado = '';
                        actualizarUiDictado(true);
                        setStatus('Escuchando... habla claro para transcribir el pedido. Pulsa "Detener" al terminar.', 'info');
                    });

                    recognition.addEventListener('result', (event) => {
                        let interim = '';
                        for (let i = event.resultIndex; i < event.results.length; i += 1) {
                            const chunk = String(event.results[i][0]?.transcript || '').trim();
                            if (!chunk) continue;
                            if (event.results[i].isFinal) {
                                textoFinalDictado = textoFinalDictado
                                    ? `${textoFinalDictado} ${chunk}`
                                    : chunk;
                            } else {
                                interim = interim ? `${interim} ${chunk}` : chunk;
                            }
                        }

                        if (textoInput) {
                            const partes = [textoBaseDictado, textoFinalDictado, interim].filter(Boolean);
                            textoInput.value = partes.join(' ').slice(0, 4000);
                        }
                    });

                    recognition.addEventListener('error', (event) => {
                        const code = String(event?.error || '');
                        const mensajes = {
                            'not-allowed': 'Permiso de micrófono denegado. Habilítalo en tu navegador o escribe el texto manualmente.',
                            'service-not-allowed': 'El servicio de dictado no está disponible en este navegador.',
                            'no-speech': 'No se detectó voz. Intenta hablar más cerca del micrófono.',
                            'audio-capture': 'No se encontró un micrófono conectado o disponible.',
                            network: 'Error de red en el reconocimiento de voz. Puedes escribir o pegar el pedido manualmente.',
                        };
                        if (code !== 'aborted') {
                            setStatus(mensajes[code] || 'No se pudo transcribir el audio. Puedes escribir el texto manualmente.', 'warning');
                        }
                        actualizarUiDictado(false);
                    });

                    recognition.addEventListener('end', () => {
                        const habiaDictado = dictando;
                        actualizarUiDictado(false);
                        if (habiaDictado && textoInput && textoFinalDictado) {
                            const partes = [textoBaseDictado, textoFinalDictado].filter(Boolean);
                            textoInput.value = partes.join(' ').slice(0, 4000);
                            setStatus('Dictado agregado. Revisa el texto antes de extraer la sugerencia.', 'success');
                        }
                    });
                }

                try {
                    setStatus('');
                    recognition.start();
                } catch {
                    actualizarUiDictado(false);
                    setStatus('No se pudo iniciar el micrófono. Intenta nuevamente.', 'warning');
                }
            });
        }
    }

    function formatBytes(bytes) {
        if (!Number.isFinite(bytes) || bytes <= 0) return '—';
        if (bytes < 1024) return `${bytes} B`;
        if (bytes < 1024 * 1024) return `${Math.round(bytes / 1024)} KB`;
        return `${(bytes / (1024 * 1024)).toFixed(2)} MB`;
    }

    function revokePreview() {
        selectedFile = null;
        if (objectUrl) {
            URL.revokeObjectURL(objectUrl);
            objectUrl = null;
        }
        if (previewImg) previewImg.removeAttribute('src');
        if (previewName) previewName.textContent = 'Imagen adjunta';
        if (previewSize) previewSize.textContent = '—';
        previewWrap?.classList.add('d-none');
        previewWrap?.classList.remove('d-flex');
        dropPrompt?.classList.remove('d-none');
    }

    function aplicarArchivoImagen(file, origen = 'archivo') {
        if (!file) return false;
        const allowed = ['image/jpeg', 'image/png', 'image/webp'];
        if (!allowed.includes(file.type)) {
            if (imagenInput) imagenInput.value = '';
            revokePreview();
            setStatus('Formato no permitido. Usa una imagen JPG, PNG o WEBP.', 'danger');
            return false;
        }
        if (file.size > maxImageMb * 1024 * 1024) {
            if (imagenInput) imagenInput.value = '';
            revokePreview();
            setStatus(`La imagen supera el máximo permitido de ${maxImageMb} MB.`, 'danger');
            return false;
        }

        if (objectUrl) {
            URL.revokeObjectURL(objectUrl);
            objectUrl = null;
        }
        selectedFile = file;
        objectUrl = URL.createObjectURL(file);
        if (previewImg) previewImg.src = objectUrl;
        if (previewName) {
            previewName.textContent = file.name && file.name !== 'image.png'
                ? file.name
                : (origen === 'paste' ? 'Captura pegada' : 'Imagen adjunta');
        }
        if (previewSize) previewSize.textContent = formatBytes(file.size);
        dropPrompt?.classList.add('d-none');
        previewWrap?.classList.remove('d-none');
        previewWrap?.classList.add('d-flex');

        if (origen === 'paste') {
            setStatus('Imagen pegada desde el portapapeles.', 'success');
        } else {
            setStatus('');
        }
        return true;
    }

    function setStatus(mensaje = '', tipo = 'info') {
        if (!statusBox) return;
        if (!mensaje) {
            statusBox.className = 'small mt-2 d-none';
            statusBox.textContent = '';
            return;
        }
        const cls = tipo === 'danger'
            ? 'text-danger'
            : (tipo === 'warning' ? 'text-warning-emphasis' : (tipo === 'success' ? 'text-success' : 'text-secondary'));
        statusBox.className = `small mt-2 ${cls}`;
        statusBox.textContent = mensaje;
    }

    function mostrarAvisoRevision(data) {
        if (!avisoBox) return;
        const notas = String(data?.notas_ia || '').trim();
        const advs = Array.isArray(data?.advertencias) ? data.advertencias : [];
        const extras = [];

        if (notas) {
            extras.push(`<div class="mt-1"><strong>Nota IA:</strong> ${escapeHtml(notas)}</div>`);
        }
        if (advs.length > 0) {
            extras.push(`<ul class="mb-0 mt-1 ps-3">${advs.map((a) => `<li>${escapeHtml(String(a))}</li>`).join('')}</ul>`);
        }

        avisoBox.innerHTML = `
            <div class="d-flex align-items-start gap-2">
                ${renderIcon('advertencia', 'flex-shrink-0 mt-1')}
                <div>
                    <div class="fw-semibold">Datos sugeridos por IA. Revisa cliente, unidades, precios y cantidades antes de guardar.</div>
                    ${extras.join('')}
                </div>
            </div>
        `;
        avisoBox.classList.remove('d-none');
    }

    function ocultarAvisoRevision() {
        if (!avisoBox) return;
        avisoBox.classList.add('d-none');
        avisoBox.innerHTML = '';
    }

    function setBusy(estado) {
        busy = estado;
        if (!btnExtraer) return;
        if (estado) {
            if (!btnExtraer.dataset.originalHtml) {
                btnExtraer.dataset.originalHtml = btnExtraer.innerHTML;
            }
            btnExtraer.disabled = true;
            btnExtraer.innerHTML = `${renderIcon('cargando', 'erp-spin me-1')}<span>Analizando pedido...</span>`;
        } else {
            btnExtraer.disabled = !iaEnabled;
            if (btnExtraer.dataset.originalHtml) {
                btnExtraer.innerHTML = btnExtraer.dataset.originalHtml;
            }
        }
    }

    function limpiarCampos() {
        detenerDictado();
        if (textoInput) textoInput.value = '';
        if (imagenInput) imagenInput.value = '';
        revokePreview();
        setStatus('');
    }

    function reset() {
        detenerDictado();
        limpiarCampos();
        ocultarAvisoRevision();
        if (collapseEl && window.bootstrap?.Collapse) {
            const inst = window.bootstrap.Collapse.getInstance(collapseEl);
            inst?.hide();
        }
        collapseEl?.classList.remove('show');
        toggleBtn?.setAttribute('aria-expanded', 'false');
    }

    function setVisible(visible) {
        wrap.classList.toggle('d-none', !visible);
        if (!visible) {
            reset();
        }
    }

    imagenInput?.addEventListener('change', () => {
        const file = imagenInput.files?.[0];
        if (!file) {
            revokePreview();
            return;
        }
        aplicarArchivoImagen(file, 'archivo');
    });

    dropzone?.addEventListener('click', (ev) => {
        if (ev.target.closest('#btnQuitarVentaIaImg')) return;
        imagenInput?.click();
    });

    dropzone?.addEventListener('keydown', (ev) => {
        if (ev.key === 'Enter' || ev.key === ' ') {
            ev.preventDefault();
            imagenInput?.click();
        }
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
        const file = ev.dataTransfer?.files?.[0];
        if (file) {
            aplicarArchivoImagen(file, 'drop');
        }
    });

    // Pegar recortes (Ctrl + V) desde cualquier parte del panel de IA (incluyendo el textarea)
    wrap.addEventListener('paste', (ev) => {
        const items = ev.clipboardData?.items;
        if (!items) return;
        for (let i = 0; i < items.length; i += 1) {
            const item = items[i];
            if (item.type && item.type.startsWith('image/')) {
                const file = item.getAsFile();
                if (file) {
                    ev.preventDefault();
                    aplicarArchivoImagen(file, 'paste');
                    return;
                }
            }
        }
    });

    btnQuitarImg?.addEventListener('click', (ev) => {
        ev.stopPropagation();
        if (imagenInput) imagenInput.value = '';
        revokePreview();
        setStatus('');
    });

    btnLimpiar?.addEventListener('click', () => {
        limpiarCampos();
    });

    btnExtraer?.addEventListener('click', async () => {
        if (busy) return;
        detenerDictado();
        if (!iaEnabled) {
            setStatus('El asistente de IA está deshabilitado. Puedes continuar registrando la venta manualmente.', 'warning');
            return;
        }

        const texto = String(textoInput?.value || '').trim();
        const file = selectedFile || imagenInput?.files?.[0] || null;
        if (!texto && !file) {
            setStatus('Pega el mensaje del cliente o adjunta una captura del pedido.', 'warning');
            textoInput?.focus();
            return;
        }

        const fd = new FormData();
        fd.append('texto', texto);
        if (file) {
            fd.append('imagen', file);
        }

        setStatus('');
        ocultarAvisoRevision();
        setBusy(true);

        try {
            const res = await apiFetch(`${baseUrl}/ventas/ia/extraer`, {
                method: 'POST',
                body: fd,
            });

            if (!res.success) {
                setStatus(res.message || 'No se pudo procesar el pedido con IA. Puedes continuar manualmente.', 'warning');
                mostrarToast({
                    mensaje: res.message || 'No se pudo consultar el asistente de IA.',
                    tipo: 'advertencia',
                });
                return;
            }

            const data = res.data || {};
            await onApplySuggestion(data);
            mostrarAvisoRevision(data);

            const cantLineas = Array.isArray(data.lineas) ? data.lineas.length : 0;
            if (cantLineas > 0 || data.tercero_id) {
                setStatus('Sugerencia aplicada al formulario. Verifica los campos antes de guardar.', 'success');
                mostrarToast({
                    mensaje: 'Formulario prellenado con sugerencias de IA. Revisa antes de guardar.',
                    tipo: 'info',
                });
                if (collapseEl && window.bootstrap?.Collapse) {
                    const inst = window.bootstrap.Collapse.getOrCreateInstance(collapseEl, { toggle: false });
                    inst.hide();
                }
            } else {
                setStatus('La IA analizó el pedido pero no encontró coincidencias seguras en el catálogo.', 'warning');
            }
        } catch {
            setStatus('Error de conexión con el servidor. El flujo manual sigue funcionando normalmente.', 'warning');
            mostrarToast({
                mensaje: 'No se pudo conectar con el asistente IA. Continúa manualmente.',
                tipo: 'advertencia',
            });
        } finally {
            setBusy(false);
        }
    });

    if (btnExtraer) {
        btnExtraer.disabled = !iaEnabled;
    }

    return {
        setVisible,
        reset,
    };
}
