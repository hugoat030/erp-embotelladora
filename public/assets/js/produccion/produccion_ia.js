/**
 * Asistente IA de Producción (Entrega 3A) — Solo prellenado de borrador (Human-in-the-Loop).
 * Nunca guarda, confirma ni modifica Kardex o envases retornables.
 */
import { apiFetch } from '../core/api.js';
import { renderIcon } from '../core/icons.js';
import { escapeHtml } from '../core/table.js';
import { mostrarToast } from '../core/ui.js';

/**
 * @param {{
 *   baseUrl: string,
 *   endpoint?: string,
 *   prefix?: string,
 *   onApplySuggestion: (data: Record<string, any>, origen: string) => Promise<void>
 * }} options
 */
export function createProduccionIAController({
    baseUrl,
    endpoint = '/produccion/ordenes/ia/extraer',
    prefix = 'opIa',
    onApplySuggestion,
}) {
    const cap = prefix.charAt(0).toUpperCase() + prefix.slice(1);
    const wrap = document.getElementById(`${prefix}PanelWrap`);
    const collapseEl = document.getElementById(`${prefix}Collapse`);
    const textoInput = document.getElementById(`${prefix}Texto`);
    const btnDictar = document.getElementById(`btnDictar${cap}`);
    const btnLimpiar = document.getElementById(`btnLimpiar${cap}`);
    const btnExtraer = document.getElementById(`btnExtraer${cap}`);
    const archivoInput = document.getElementById(`${prefix}Archivo`);
    const archivoInfo = document.getElementById(`${prefix}ArchivoInfo`);
    const statusBox = document.getElementById(`${prefix}StatusBox`);
    const avisoBox = document.getElementById(`${prefix}AvisoBox`);

    if (!wrap) {
        return {
            setVisible: () => {},
            reset: () => {},
        };
    }

    const iaEnabled = wrap.dataset.iaEnabled === '1';
    const maxMb = Number(wrap.dataset.iaMaxMb || 4);
    const maxBytes = maxMb * 1024 * 1024;
    const allowedMimes = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];

    const SpeechRecognitionCtor = window.SpeechRecognition || window.webkitSpeechRecognition || null;
    let recognition = null;
    let dictando = false;
    let usoDictado = false;
    let busy = false;

    function setStatus(html, cls = 'text-secondary') {
        if (!statusBox) return;
        statusBox.className = `small mt-2 ${cls}`;
        statusBox.innerHTML = html;
        statusBox.classList.remove('d-none');
    }

    function showWarnings(advertencias = []) {
        if (!avisoBox) return;
        if (!Array.isArray(advertencias) || advertencias.length === 0) {
            avisoBox.classList.add('d-none');
            avisoBox.innerHTML = '';
            return;
        }
        avisoBox.innerHTML = `<div class="fw-semibold mb-1">Revisa antes de guardar:</div><ul class="mb-0 ps-3">${advertencias.map((a) => `<li>${escapeHtml(a)}</li>`).join('')}</ul>`;
        avisoBox.classList.remove('d-none');
    }

    function stopDictation() {
        if (recognition && dictando) {
            try { recognition.stop(); } catch { /* noop */ }
        }
        dictando = false;
        if (btnDictar) {
            btnDictar.classList.remove('btn-danger');
            btnDictar.classList.add('btn-outline-secondary');
            btnDictar.innerHTML = `${renderIcon('microfono')}<span>Dictar</span>`;
        }
    }

    if (btnDictar) {
        if (!SpeechRecognitionCtor || !iaEnabled) {
            btnDictar.disabled = true;
            btnDictar.title = !iaEnabled ? 'IA deshabilitada' : 'Dictado no disponible en este navegador';
        } else {
            btnDictar.addEventListener('click', () => {
                if (dictando) {
                    stopDictation();
                    return;
                }
                recognition = new SpeechRecognitionCtor();
                recognition.lang = 'es-PE';
                recognition.continuous = true;
                recognition.interimResults = false;
                dictando = true;
                usoDictado = true;
                btnDictar.classList.remove('btn-outline-secondary');
                btnDictar.classList.add('btn-danger');
                btnDictar.innerHTML = `${renderIcon('detener')}<span>Detener</span>`;
                setStatus('Escuchando... dicta la orden de producción.', 'text-primary');

                recognition.onresult = (ev) => {
                    for (let i = ev.resultIndex; i < ev.results.length; i++) {
                        if (ev.results[i].isFinal) {
                            const chunk = String(ev.results[i][0]?.transcript || '').trim();
                            if (chunk) {
                                textoInput.value = `${textoInput.value.trim()} ${chunk}`.trim();
                            }
                        }
                    }
                };
                recognition.onerror = () => stopDictation();
                recognition.onend = () => stopDictation();
                try { recognition.start(); } catch { stopDictation(); }
            });
        }
    }

    archivoInput?.addEventListener('change', () => {
        const file = archivoInput.files?.[0] || null;
        if (!file) {
            archivoInfo?.classList.add('d-none');
            return;
        }
        if (!allowedMimes.includes(file.type)) {
            mostrarToast({ mensaje: 'Solo se permiten imágenes JPG, PNG, WEBP o PDF.', tipo: 'advertencia' });
            archivoInput.value = '';
            archivoInfo?.classList.add('d-none');
            return;
        }
        if (file.size > maxBytes) {
            mostrarToast({ mensaje: `El archivo supera el máximo permitido (${maxMb} MB).`, tipo: 'advertencia' });
            archivoInput.value = '';
            archivoInfo?.classList.add('d-none');
            return;
        }
        if (archivoInfo) {
            archivoInfo.textContent = `Archivo listo: ${file.name} (${(file.size / 1024).toFixed(1)} KB)`;
            archivoInfo.classList.remove('d-none');
        }
    });

    function reset() {
        stopDictation();
        if (textoInput) textoInput.value = '';
        if (archivoInput) archivoInput.value = '';
        archivoInfo?.classList.add('d-none');
        statusBox?.classList.add('d-none');
        showWarnings([]);
        usoDictado = false;
        if (collapseEl && collapseEl.classList.contains('show')) {
            window.bootstrap?.Collapse?.getOrCreateInstance(collapseEl)?.hide();
        }
    }

    btnLimpiar?.addEventListener('click', () => {
        stopDictation();
        if (textoInput) textoInput.value = '';
        if (archivoInput) archivoInput.value = '';
        archivoInfo?.classList.add('d-none');
        statusBox?.classList.add('d-none');
        showWarnings([]);
        usoDictado = false;
    });

    btnExtraer?.addEventListener('click', async () => {
        if (!iaEnabled || busy) return;
        stopDictation();

        const texto = String(textoInput?.value || '').trim();
        const file = archivoInput?.files?.[0] || null;
        if (!texto && !file) {
            mostrarToast({ mensaje: 'Escribe/dicta la instrucción o adjunta una foto/PDF.', tipo: 'advertencia' });
            return;
        }

        const fd = new FormData();
        fd.append('texto', texto);
        if (file) {
            fd.append('archivo', file);
        }

        busy = true;
        const origHtml = btnExtraer.innerHTML;
        btnExtraer.disabled = true;
        btnExtraer.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span><span>Analizando...</span>';
        showWarnings([]);
        setStatus('Interpretando información contra recetas y almacenes...', 'text-primary');

        try {
            const res = await apiFetch(`${baseUrl}${endpoint}`, {
                method: 'POST',
                body: fd,
            });
            if (!res?.success) {
                setStatus(escapeHtml(res?.message || 'No se pudo extraer la sugerencia.'), 'text-danger');
                return;
            }
            const origen = file ? 'IA_IMAGEN' : (usoDictado ? 'IA_VOZ' : 'IA_CHAT');
            await onApplySuggestion(res.data || {}, origen);
            showWarnings(res.data?.advertencias || []);
            setStatus('Borrador prellenado. Verifica los datos antes de guardar.', 'text-success');
            mostrarToast({ mensaje: res.message || 'Borrador prellenado con IA.', tipo: 'exito' });
        } finally {
            busy = false;
            btnExtraer.disabled = false;
            btnExtraer.innerHTML = origHtml;
        }
    });

    return {
        setVisible: (visible) => wrap.classList.toggle('d-none', !visible),
        reset,
    };
}
