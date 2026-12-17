import { MiB, byteLength, post, request } from './api.js';
import { EditorDocuments } from './documents.js';
import { mountMenus, node } from './menus.js';
import { Panels, row } from './panels.js';
import { findLine, literalMatches, normalizeLines, regexMatches, scanDocument } from './search.js';

const get = id => document.getElementById(id);
const context = document.body.dataset;
const embedded = window.parent !== window && /^[a-z\d-]{1,96}$/i.test(context.window);
const namespace = 'arcadecloud:text-editor';
const languages = 'plaintext php html css javascript typescript json xml yaml sql python shell markdown ini dockerfile makefile scss less ruby java c cpp csharp go rust swift kotlin bat powershell';
const encodings = ['auto', 'Windows-1252', 'ISO-8859-1', 'UTF-16LE', 'UTF-16BE', 'UTF-32LE', 'UTF-32BE'];
const defaults = { theme: 'vs-dark', fontSize: 14, wrap: false, numbers: true, minimap: false,
    invisible: true, spaces: false, status: true, toolbar: true };
const preferences = { ...defaults };
try {
    const saved = JSON.parse(localStorage.getItem('esforzados-text-editor-settings') || '{}') || {};
    for (const key of Object.keys(defaults)) if (typeof saved[key] === typeof defaults[key]) preferences[key] = saved[key];
} catch (_) { /* Preferences remain available during this tab's lifetime. */ }
if (!['vs-dark', 'vs', 'hc-black'].includes(preferences.theme)) preferences.theme = defaults.theme;
preferences.fontSize = Math.max(10, Math.min(32, preferences.fontSize));

const panels = new Panels();
const recents = [];
let editor;
let docs;
let mobile;
let searchState = null;
let findSession = null;
let closing = false;

function status(message, error = false) {
    get('operation').textContent = message;
    get('operation').dataset.error = String(error);
}

function sendParent(action, payload = {}) {
    if (embedded) window.parent.postMessage({ type: namespace, version: 1, windowId: context.window, action, ...payload }, location.origin);
}

function reportSave(result, fallback) {
    if (!result) return;
    sendParent('saved', { key: result.key_s3, route: result.ruta || fallback?.route || '',
        fileId: String(result.id) });
}

const bytes = size => new Intl.NumberFormat('es-MX').format(size) + ' B';

function updatePreferences() {
    document.documentElement.dataset.theme = preferences.theme;
    monaco.editor.setTheme(preferences.theme);
    editor.updateOptions({
        fontSize: preferences.fontSize, wordWrap: preferences.wrap ? 'on' : 'off',
        lineNumbers: preferences.numbers ? 'on' : 'off',
        minimap: { enabled: preferences.minimap && docs.active?.page?.total === 1 },
        renderWhitespace: preferences.spaces ? 'all' : 'none',
        // Preserve bidi/ambiguous character highlighting independently of this display option.
        unicodeHighlight: { invisibleCharacters: preferences.invisible, ambiguousCharacters: true }
    });
    get('toolbar').hidden = !preferences.toolbar;
    get('statusbar').hidden = !preferences.status;
    try { localStorage.setItem('esforzados-text-editor-settings', JSON.stringify(preferences)); } catch (_) {}
}

function renderTabs() {
    const bar = get('tabs');
    const current = new Map([...bar.children].map(tab => [tab.dataset.tab, tab]));
    for (const doc of docs.tabs) {
        let element = current.get(doc.id);
        if (!element) {
            element = node('div', '', { className: 'tab' });
            element.dataset.tab = doc.id;
            const select = node('button', '', { type: 'button' });
            select.setAttribute('role', 'tab');
            select.setAttribute('aria-controls', 'editor');
            select.append(node('span'), document.createTextNode(''));
            select.onclick = () => docs.navigate(doc, doc.lastBlock);
            const close = node('button', '×', { type: 'button' });
            close.onclick = () => docs.close(doc, panels.confirm.bind(panels));
            element.append(select, close);
            bar.append(element);
        }
        const active = doc === docs.active;
        element.classList.toggle('active', active);
        const [select, close] = element.children;
        select.classList.toggle('dirty', docs.dirty(doc));
        select.firstChild.textContent = docs.dirty(doc) ? '●' : '▤';
        select.firstChild.setAttribute('aria-hidden', 'true');
        select.lastChild.nodeValue = doc.name;
        select.title = doc.name + (docs.dirty(doc) ? ' · Cambios pendientes' : '');
        select.setAttribute('aria-selected', String(active));
        close.setAttribute('aria-label', 'Cerrar ' + doc.name);
        current.delete(doc.id);
    }
    current.forEach(element => element.remove());
}

function showCursor() {
    const position = editor?.getPosition();
    const page = docs?.active?.page;
    get('cursor').textContent = position && page
        ? (page.total > 1 ? 'Línea del bloque ' : 'Línea ') + position.lineNumber + ' · Col. ' + position.column : '';
}

function render() {
    const doc = docs.active;
    const page = doc?.page;
    const editable = docs.canEdit();
    const occupied = Boolean(docs.loading || docs.saving);
    get('editor').hidden = !doc;
    get('empty').hidden = Boolean(doc);
    get('navigation').hidden = !page || page.total === 1;
    get('mobileSelectionBar').hidden = !docs.view;
    document.querySelectorAll('[data-write]').forEach(button => { button.disabled = !editable; });
    editor.updateOptions({ readOnly: !editable, minimap: { enabled: preferences.minimap && page?.total === 1 } });
    if (page) {
        const number = get('block-number');
        if (document.activeElement !== number) number.value = page.bloque;
        number.max = page.total;
        get('block-total').textContent = 'de ' + page.total;
        get('block-progress').max = page.total;
        get('block-progress').value = page.bloque;
        ['first', 'previous', 'next', 'last'].forEach((action, i) => {
            document.querySelector(`#navigation [data-action="${action}"]`).disabled =
                docs.saving || (i < 2 ? page.bloque === 1 : page.bloque === page.total);
        });
        const newlineInfo = { '\r\n': 'CRLF', '\n': 'LF', '\r': 'CR' };
        const firstBreak = newlineInfo[docs.view?.newline];
        get('metadata').textContent = [
            doc.name, bytes(page.bytes), `Bloque ${page.bloque}/${page.total} · ${bytes(page.bytesBloque)}/bloque`,
            `Bytes ${page.inicioByte}–${page.finByte}`, doc.language, page.codificacion,
            firstBreak ? `Primer salto del bloque ${firstBreak}` : 'Bloque sin saltos',
            doc.unsafe ? 'Solo lectura' : occupied ? 'En curso' : 'Editable'
        ].join(' · ');
    } else {
        get('metadata').textContent = '';
    }
    showCursor();
    renderTabs();
    const open = Boolean(docs.view && !occupied);
    const dirty = docs.dirty(doc);
    if (mobile?.bar) mobile.bar.dataset.scope = page?.total > 1 ? 'block' : 'document';
    document.querySelectorAll('[data-action]').forEach(button => {
        const action = button.dataset.action;
        if (button.closest('#navigation')) return;
        if (writeActions.has(action)) button.disabled = !open || !editable;
        if (docActions.has(action)) button.disabled = !open;
        if (action === 'save') button.disabled = !open || !dirty || !editable;
        if (action === 'retry-replace') button.disabled = !open || !doc?.pendingReplacement || dirty;
        if (action === 'save-all') button.disabled = occupied || !docs.anyDirty();
        if (['new', 'open', 'open-other', 'import-draft'].includes(action)) button.disabled = docs.saving;
        if (action === 'export-draft') button.disabled = !open || !dirty;
        if (action === 'close-all') button.disabled = occupied || !docs.tabs.length;
    });
    document.title = doc ? doc.name + ' · Esforzados Text Editor' : 'Esforzados Text Editor';
    sendParent('state', { dirty: docs.anyDirty(), saving: docs.saving });
}

async function openFile(key) {
    await docs.open(key);
    if (docs.active?.key !== key) return;
    const position = recents.findIndex(item => item.key === key);
    if (position >= 0) recents.splice(position, 1);
    recents.unshift({ key, name: docs.active.name });
    if (recents.length > 12) recents.pop();
}

async function pick(mode) {
    const doc = docs.active;
    const selection = await panels.picker(mode, doc?.route || context.route);
    if (!selection) return;
    if (mode === 'open') return openFile(selection.key);
    return publish(doc, selection, 'nuevo');
}

async function publish(doc, selection, mode) {
    // Reuse the same reserved object for a retry within this editor session.
    const identity = JSON.stringify({ ...selection, mode, source: mode === 'copia' ? doc.key : '' });
    const copying = mode === 'copia';
    let operation = copying ? doc.pendingOperation : newFileOperation;
    if (operation?.identity !== identity) operation = { identity, id: crypto.randomUUID().replace(/-/g, '') };
    if (copying) doc.pendingOperation = operation;
    else newFileOperation = operation;
    const result = await docs.save(mode === 'copia' ? doc : null, { ...selection, modo: mode, operacion: operation.id });
    if (!result) return;
    if (copying) doc.pendingOperation = null;
    else newFileOperation = null;
    reportSave(result);
    await openFile(result.key_s3);
    if (docs.active?.key === result.key_s3) status(mode === 'copia' ? 'Copia guardada correctamente' : 'Archivo creado');
}

let newFileOperation = null;
async function saveAs() {
    const doc = docs.active;
    if (!doc) return;
    const selection = await panels.picker('copy', doc.route, 'copia-' + doc.name);
    if (selection) await publish(doc, selection, 'copia');
}

async function save(doc = docs.active, patches = null) {
    const result = await docs.save(doc, null, patches);
    if (!result) {
        if (patches) doc.pendingReplacement = { patches, etag: doc.page?.etag };
        return false;
    }
    doc.pendingReplacement = null;
    reportSave(result, doc);
    if (doc === docs.active) {
        await docs.navigate(doc, doc.lastBlock, { force: true });
        if (docs.view) status(result.aviso || 'Guardado correctamente');
    }
    return true;
}

async function reload() {
    const doc = docs.active;
    if (!doc) return;
    if ((docs.dirty(doc) || doc.pendingReplacement) && !await panels.confirm('Recargar desde almacenamiento', 'Se descartarán los cambios pendientes si se puede abrir la versión actual.')) return;
    await docs.navigate(doc, 1, { reload: true });
}

function properties() {
    const doc = docs.active;
    if (!doc?.page) return;
    const p = doc.page;
    panels.information('Propiedades del archivo', [doc.name, `Tamaño ${bytes(p.bytes)}`, `Codificación ${p.codificacion}`,
        `Bloques ${p.total} de hasta ${bytes(p.bytesBloque)}`, `ETag ${p.etag}`, `Versión ${p.versionId || 'Sin VersionId'}`].join('\n'));
}

async function versions() {
    const doc = docs.active;
    if (!doc) return;
    try {
        const data = await request('api.php?' + new URLSearchParams({ accion: 'versiones', archivo: doc.key }));
        const list = node('div', '', { className: 'file-list' });
        for (const entry of data.versiones) {
            const label = [new Date(entry.fecha).toLocaleString('es-MX'), bytes(entry.bytes),
                entry.actual ? 'actual' : 'anterior', entry.version].join(' · ');
            if (!entry.actual && entry.bytes <= MiB / 4 && doc.page?.total === 1 && doc.page.bytes <= MiB / 4 && !doc.unsafe) {
                const compare = node('button', 'Comparar · ' + label, { type: 'button' });
                compare.onclick = () => void showDiff(doc, entry).catch(error => panels.information('Comparar versiones', error.message));
                list.append(compare);
            } else {
                list.append(node('div', label));
            }
        }
        const summary = data.truncado ? 'Se muestran hasta 50 entradas recientes. '
            : data.versiones.length ? '' : 'S3 no devolvió versiones para este documento. ';
        panels.show('Historial de versiones', node('p', summary + 'Comparación disponible para archivos UTF-8 de hasta 256 KiB.'), list);
    } catch (_) {
        status('S3 no devolvió el historial. Comprueba el permiso s3:ListBucketVersions.', true);
    }
}

async function showDiff(doc, entry) {
    const model = smallDocument('La comparación admite documentos completos UTF-8 de hasta 256 KiB.');
    const query = new URLSearchParams({ accion: 'comparar', archivo: doc.key, version: entry.version });
    const data = await request('api.php?' + query);
    if (docs.active !== doc || editor.getModel() !== model || !panels.dialog.open) return;
    const box = node('div', '', { className: 'version-diff' });
    panels.show('Comparar versiones', node('p', docs.dirty(doc) ? 'Versión de S3 frente al borrador actual.' : 'Versión de S3 frente al archivo abierto.'), box);
    const original = monaco.editor.createModel(normalizeLines(data.contenido.replace(/^\uFEFF/, '')), doc.language);
    const modified = monaco.editor.createModel(model.getValue(), doc.language);
    const diff = monaco.editor.createDiffEditor(box, {
        automaticLayout: true, readOnly: true, originalEditable: false, minimap: { enabled: false },
        renderSideBySide: window.innerWidth >= 700, maxComputationTime: 300, renderIndicators: true
    });
    diff.setModel({ original, modified });
    panels.onClose(() => {
        diff.dispose(); original.dispose(); modified.dispose();
    });
}

function download() {
    const doc = docs.active;
    if (!doc) return;
    const link = node('a', '', { href: '../descargar_archivo.php?' + new URLSearchParams({ archivo: doc.key, nombre: doc.name }) });
    link.download = doc.name;
    link.click();
}

function exportDraft() {
    const doc = docs.active;
    if (!docs.dirty(doc)) return;
    const { etag, versionId, bytesBloque } = doc.page;
    const payload = JSON.stringify({ format: 'esforzados-text-draft-1', key: doc.key, etag, versionId, bytesBloque,
        blocks: [...doc.patches.entries()] });
    const url = URL.createObjectURL(new Blob([payload], { type: 'application/json' }));
    node('a', '', { href: url, download: doc.name + '.esforzados-draft.json' }).click();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
    status('Borrador exportado. Contiene los cambios y la referencia del archivo.');
}

function importDraft() {
    const input = node('input', '', { type: 'file', accept: '.json,application/json' });
    input.onchange = () => void recover(input.files[0]).catch(error => status(error.message, true));
    input.click();
}

async function recover(file) {
    if (!file || file.size > 4 * MiB + 65536) throw new Error('El borrador supera el tamaño permitido.');
    const draft = JSON.parse(await file.text());
    if (draft?.format !== 'esforzados-text-draft-1' || typeof draft.key !== 'string' || !Array.isArray(draft.blocks)) {
        throw new Error('El archivo no es un borrador compatible.');
    }
    await openFile(draft.key);
    const doc = docs.active;
    const page = doc?.page;
    if (!page || doc.key !== draft.key || page.etag !== draft.etag || page.versionId !== draft.versionId || page.bytesBloque !== draft.bytesBloque) {
        throw new Error('La versión o el tamaño de bloque del borrador difiere del archivo actual.');
    }
    if (doc.unsafe || docs.dirty(doc)) throw new Error('Abre una pestaña editable sin cambios pendientes para recuperar el borrador.');
    const restored = new Map();
    const sizes = new Map();
    let total = docs.tabs.reduce((total, tab) => total + [...tab.sizes.values()].reduce((sum, size) => sum + size, 0), 0);
    for (const entry of draft.blocks) {
        if (!Array.isArray(entry) || entry.length !== 2) throw new Error('El borrador contiene un bloque inválido.');
        const [block, changes] = entry;
        if (!Number.isInteger(block) || block < 1 || block > page.total || restored.has(block) || !Array.isArray(changes) || !changes.length) {
            throw new Error('El borrador contiene un bloque inválido.');
        }
        let previous = (block - 1) * page.bytesBloque;
        const maximum = Math.min(page.bytes, block * page.bytesBloque + 3);
        if (changes.length > 10000) throw new Error('El borrador supera el límite de cambios.');
        for (const patch of changes) {
            if (!patch || !Number.isSafeInteger(patch.inicioByte) || !Number.isSafeInteger(patch.finByte)
                || patch.inicioByte < previous || patch.finByte < patch.inicioByte || patch.finByte > maximum
                || typeof patch.texto !== 'string') throw new Error('El borrador contiene un rango inválido.');
            previous = patch.finByte;
        }
        const size = byteLength(JSON.stringify(changes));
        if ((total += size) > 4 * MiB) throw new Error('El borrador supera el presupuesto disponible.');
        restored.set(block, changes);
        sizes.set(block, size);
    }
    doc.patches = restored;
    doc.sizes = sizes;
    await docs.navigate(doc, doc.lastBlock, { force: true });
}

async function choose(title, values, current, accept) {
    const select = node('select');
    for (const value of values) select.append(node('option', value));
    select.value = current;
    const button = node('button', 'Aplicar', { className: 'primary', type: 'button' });
    panels.show(title, row(select, button));
    button.onclick = async () => { panels.close(); await accept(select.value); };
}

function useLanguage(value) {
    docs.active.language = value;
    monaco.editor.setModelLanguage(editor.getModel(), value);
    monaco.editor.setModelMarkers(editor.getModel(), 'php-lint', []);
    render();
}

async function validatePhp() {
    const doc = docs.active;
    const model = editor.getModel();
    if (!doc?.page || doc.unsafe || doc.page.total > 1 || byteLength(model.getValue()) > MiB) {
        return status('Validar PHP requiere un documento UTF-8 completo de hasta 1 MiB.', true);
    }
    if (!/\.(php|phtml|inc)$/i.test(doc.name)) return status('Selecciona un archivo PHP para validarlo.', true);
    const version = model.getVersionId();
    status('Validando sintaxis PHP…');
    const result = await post('validar_php.php', { archivo: doc.key, contenido: model.getValue() });
    if (editor.getModel() !== model || model.getVersionId() !== version) return;
    const markers = (result.errores || []).map(error => {
        const line = Math.min(model.getLineCount(), Math.max(1, Number(error.linea)));
        return { startLineNumber: line, endLineNumber: line, startColumn: 1, endColumn: model.getLineMaxColumn(line),
            message: error.mensaje, severity: monaco.MarkerSeverity.Error };
    });
    monaco.editor.setModelMarkers(model, 'php-lint', markers);
    status(result.valido ? 'Sintaxis PHP válida' : result.mensaje, !result.valido);
}

function localReplace(range, text) {
    if (!range || !docs.canEdit()) return;
    editor.pushUndoStop();
    editor.executeEdits('esforzados', [{ range, text, forceMoveMarkers: true }]);
    editor.pushUndoStop();
}

function transformSelection(fn) {
    const range = editor.getSelection();
    localReplace(range, fn(editor.getModel().getValueInRange(range)));
}

function smallDocument(message, max = MiB / 4) {
    if (docs.active?.page?.total !== 1 || !docs.view || byteLength(editor.getModel().getValue()) > max || docs.active.unsafe) {
        throw new Error(message);
    }
    return editor.getModel();
}

function validateJson() {
    const model = smallDocument('Validar JSON requiere un documento UTF-8 completo de hasta 1 MiB.', MiB);
    JSON.parse(model.getValue());
    status('JSON válido');
}

async function format(json) {
    const model = smallDocument('El formato requiere un documento completo y editable de hasta 256 KiB.');
    if (!docs.canEdit()) return;
    if (json && model.getLanguageId() !== 'json') {
        throw new Error('Selecciona JSON en el menú Lenguaje para usar su formateador.');
    }
    if (!editor.getAction('editor.action.formatDocument')?.isSupported()) {
        throw new Error('Monaco no ofrece un formateador para el lenguaje actual.');
    }
    await editor.getAction('editor.action.formatDocument').run();
}

function blockTransform(action) {
    const model = editor.getModel();
    if (!docs.canEdit() || byteLength(model.getValue()) > MiB / 2) {
        throw new Error('Esta transformación admite hasta 512 KiB por bloque.');
    }
    const pages = docs.active.page;
    const lines = model.getLinesContent();
    const edits = [];
    for (let i = 0; i < lines.length; i++) {
        const text = lines[i];
        // A partial line belongs to its neighboring block too.
        if (action === 'trim' && i === lines.length - 1 && pages.bloque < pages.total) continue;
        if (action === 'tabs' && i === 0 && pages.bloque > 1) continue;
        const transformed = action === 'trim' ? text.replace(/[\t ]+$/, '')
            : action === 'spaces' ? text.replace(/\t/g, '    ')
            : text.replace(/^ +/, spaces => '\t'.repeat(Math.floor(spaces.length / 4)) + ' '.repeat(spaces.length % 4));
        if (text !== transformed) edits.push({ range: new monaco.Range(i + 1, 1, i + 1, text.length + 1), text: transformed });
        if (edits.length > 10000) throw new Error('Hay demasiadas líneas para transformar en una sola operación.');
    }
    editor.pushUndoStop();
    editor.executeEdits('esforzados', edits);
    editor.pushUndoStop();
}

function count() {
    const text = editor.getModel().getValue();
    if (text.length > 2 * MiB) throw new Error('El recuento del bloque admite hasta 2 MiB de texto.');
    let words = 0;
    let characters = 0;
    for (const match of text.matchAll(/[\p{L}\p{N}\p{M}_]+/gu)) words++;
    for (const character of text) characters++;
    const scope = docs.active.page.total > 1 ? 'Bloque actual' : 'Documento';
    panels.information('Recuento de texto', `${scope}\n${words} palabras · ${characters} caracteres Unicode · ${editor.getModel().getLineCount()} líneas`);
}

function rangeAt(start, end) {
    const model = editor.getModel();
    return monaco.Range.fromPositions(model.getPositionAt(start), model.getPositionAt(end));
}

function selectMatch(match) {
    const range = rangeAt(match.start, match.end);
    editor.setSelection(range);
    editor.revealRangeInCenter(range);
    editor.focus();
}

function repeatFind(direction) {
    if (!findSession || findSession.model !== editor.getModel()
        || findSession.version !== editor.getModel().getVersionId() || !findSession.results.length) return showSearch(false, false);
    const { results } = findSession;
    findSession.index = (findSession.index + direction + results.length) % results.length;
    selectMatch(results[findSession.index]);
    status(`Coincidencia ${findSession.index + 1} de ${results.length} en el bloque`);
}

function showSearch(global, replace) {
    const doc = docs.active;
    if (!doc?.page) return;
    const form = node('form');
    const query = node('textarea', '', { value: searchState?.query || '', rows: 2, maxLength: 512, required: true });
    query.setAttribute('aria-label', 'Texto a buscar');
    const replacement = node('textarea', '', { rows: 2, maxLength: 2048 });
    replacement.setAttribute('aria-label', 'Texto de reemplazo');
    const checkbox = label => {
        const input = node('input', '', { type: 'checkbox' });
        const field = node('label', label);
        field.prepend(input);
        return { input, field };
    };
    const sensitive = checkbox('Mayúsculas y minúsculas');
    const whole = checkbox('Palabra completa');
    const regex = checkbox('Expresión regular');
    regex.field.hidden = global;
    regex.input.onchange = () => { whole.input.disabled = regex.input.checked; };
    const submit = node('button', replace ? 'Buscar para reemplazar' : 'Buscar', { type: 'submit', className: 'primary' });
    const stop = node('button', 'Cancelar búsqueda', { type: 'button', disabled: true });
    const info = node('output', global && docs.dirty(doc)
        ? 'Guarda o exporta los cambios pendientes antes de buscar el documento completo.' : '');
    const list = node('div', '', { className: 'file-list' });
    form.append(node('p', 'Buscar'), query,
        ...(replace ? [node('p', 'Reemplazar por'), replacement] : []),
        row(sensitive.field, whole.field, regex.field), row(submit, stop), info, list);
    panels.show(global ? (replace ? 'Reemplazar en todo el documento' : 'Buscar en todo el documento')
        : (replace ? 'Reemplazar en el bloque' : 'Buscar en el bloque'), form);
    query.focus();
    let pending;
    stop.onclick = () => pending?.abort();
    panels.onClose(() => pending?.abort());
    form.onsubmit = async event => {
        event.preventDefault();
        if (global && docs.dirty(doc)) {
            info.textContent = 'Guarda los cambios pendientes para buscar sobre una versión confirmada.';
            return;
        }
        if (replace && !docs.canEdit()) {
            info.textContent = 'Este archivo está en modo de solo lectura.';
            return;
        }
        stop.disabled = false;
        submit.disabled = true;
        list.replaceChildren();
        const operation = new AbortController();
        pending = operation;
        const options = { caseSensitive: sensitive.input.checked, whole: whole.input.checked, regex: regex.input.checked };
        if (global && replace) options.replacement = replacement.value;
        searchState = { query: query.value };
        try {
            info.textContent = 'Buscando…';
            if (global) {
                const limit = replace ? 10001 : 501;
                const { results, truncated } = await scanDocument(doc, query.value, options, {
                    limit, signal: operation.signal, progress: (block, total) => { info.textContent = `Bloque ${block} de ${total}…`; }
                });
                if (operation.signal.aborted) return;
                info.textContent = truncated ? (replace ? 'El reemplazo supera el límite de 10 000 coincidencias.' : 'Se muestran las primeras 500 coincidencias.')
                    : `${results.length} coincidencias.`;
                if (replace && !truncated && results.length) {
                    const patches = results.map(({ inicioByte, finByte, texto }) => ({ inicioByte, finByte, texto }));
                    if (byteLength(JSON.stringify(patches)) > 4 * MiB) {
                        info.textContent = 'El reemplazo supera el límite de 4 MiB de cambios. Acota la búsqueda.';
                        return;
                    }
                    const apply = node('button', `Reemplazar ${patches.length} y guardar`, { type: 'button' });
                    apply.onclick = async () => {
                        panels.close();
                        if (await panels.confirm('Confirmar reemplazo en el documento',
                            `Se aplicarán ${patches.length} reemplazos a la versión que acabas de buscar.`)) {
                            await save(doc, patches);
                        }
                    };
                    list.append(apply);
                }
                if (!replace) for (const match of results.slice(0, 500)) {
                    const result = node('button', `Bloque ${match.block} · byte ${match.inicioByte}${match.crosses ? ' · continúa en el bloque siguiente' : ''}`, { type: 'button' });
                    result.onclick = async () => {
                        panels.close();
                        await docs.navigate(doc, match.block);
                        if (docs.active !== doc || doc.lastBlock !== match.block || !docs.view) return;
                        const offset = index => normalizeLines(docs.view.raw.slice(0, index).replace(/^\uFEFF/, doc.lastBlock === 1 ? '' : '\uFEFF')).length;
                        selectMatch({ start: offset(match.start), end: offset(match.end) });
                    };
                    list.append(result);
                }
            } else {
                const model = editor.getModel();
                const version = model.getVersionId();
                const text = model.getValue();
                const results = options.regex ? await regexMatches(text, query.value, options, operation.signal)
                    : literalMatches(text, query.value, options);
                if (model !== editor.getModel() || version !== model.getVersionId() || operation.signal.aborted) return;
                const offset = model.getOffsetAt(editor.getPosition());
                const next = results.findIndex(match => match.start >= offset);
                const index = next < 0 ? 0 : next;
                findSession = { model, version, results, index };
                info.textContent = results.length === 1000 ? 'Se alcanzó el límite de 1 000 resultados por bloque.' : `${results.length} coincidencias.`;
                if (!results.length) return;
                const select = node('button', 'Ir a coincidencia', { type: 'button' });
                select.onclick = () => { panels.close(); selectMatch(results[index]); };
                list.append(select);
                if (replace) {
                    const value = replacement.value;
                    const apply = node('button', 'Reemplazar coincidencia', { type: 'button' });
                    apply.onclick = () => { panels.close(); localReplace(rangeAt(results[index].start, results[index].end), value); };
                    list.append(apply);
                    if (results.length < 1000) {
                        const all = node('button', 'Reemplazar todas en el bloque', { type: 'button' });
                        all.onclick = () => {
                            panels.close();
                            if (!docs.canEdit()) return;
                            editor.pushUndoStop();
                            editor.executeEdits('replace-block', results.map(match => ({ range: rangeAt(match.start, match.end), text: value })));
                            editor.pushUndoStop();
                        };
                        list.append(all);
                    }
                }
            }
        } catch (error) {
            info.textContent = error.name === 'AbortError' ? 'Búsqueda cancelada.' : error.message;
        } finally {
            submit.disabled = false;
            stop.disabled = true;
        }
    };
}

async function goToLine() {
    const doc = docs.active;
    if (!doc?.page) return;
    const input = node('input', '', { type: 'number', min: '1', max: '100000000', step: '1', required: true,
        value: String(editor.getPosition()?.lineNumber || 1) });
    input.setAttribute('aria-label', 'Número de línea');
    const scope = node('select');
    scope.append(node('option', 'Dentro del bloque', { value: 'block' }), node('option', 'Documento completo', { value: 'document' }));
    scope.setAttribute('aria-label', 'Ámbito de la línea');
    const search = node('button', 'Ir', { type: 'submit', className: 'primary' });
    const result = node('output');
    const form = node('form');
    form.append(row(scope, input, search), result);
    panels.show('Ir a línea', form);
    input.select();
    const operation = new AbortController();
    panels.onClose(() => operation.abort());
    form.onsubmit = async event => {
        event.preventDefault();
        if (scope.value === 'document' && docs.dirty(doc)) {
            result.textContent = 'Guarda los cambios para calcular la numeración de la versión almacenada.';
            return;
        }
        search.disabled = true;
        try {
            const line = input.valueAsNumber;
            const target = scope.value === 'document'
                ? await findLine(doc, line, operation.signal, (page, total) => { result.textContent = `Bloque ${page} de ${total}…`; })
                : { block: doc.lastBlock, local: line };
            if (operation.signal.aborted) return;
            panels.close();
            await docs.navigate(doc, target.block);
            if (docs.active !== doc || doc.lastBlock !== target.block || !docs.view) return;
            editor.setPosition({ lineNumber: target.local, column: 1 });
            editor.revealLineInCenter(target.local);
            editor.focus();
        } catch (error) {
            if (error.name !== 'AbortError') result.textContent = error.message;
        } finally {
            search.disabled = false;
        }
    };
}

async function fullscreen() {
    if (document.fullscreenElement) return document.exitFullscreen();
    if (document.documentElement.requestFullscreen) return document.documentElement.requestFullscreen();
    throw new Error('Este navegador no permite pantalla completa en el editor.');
}

async function confirmExit() {
    if (docs.saving) {
        status('Espera a que termine el guardado.', true);
        return false;
    }
    if (closing) return false;
    if (!docs.anyDirty()) return true;
    closing = true;
    try {
        return await panels.confirm('Cerrar Esforzados Text Editor', 'Se perderán los cambios pendientes de las pestañas abiertas.');
    } finally {
        closing = false;
    }
}

async function exit() {
    if (embedded) {
        sendParent('exit');
    } else if (await confirmExit()) {
        docs.tabs = [];
        docs.active = null;
        docs.view = null;
        docs.loading?.abort();
        docs.loading = null;
        editor.getModel()?.dispose();
        render();
        window.location.assign('../so.php');
    }
}

const nativeActions = {
    undo: 'undo', redo: 'redo', duplicate: 'editor.action.copyLinesDownAction', 'delete-line': 'editor.action.deleteLines',
    'move-up': 'editor.action.moveLinesUpAction', 'move-down': 'editor.action.moveLinesDownAction',
    uppercase: 'editor.action.transformToUppercase', lowercase: 'editor.action.transformToLowercase',
    indent: 'editor.action.indentLines', outdent: 'editor.action.outdentLines',
    comment: 'editor.action.addCommentLine', uncomment: 'editor.action.removeCommentLine'
};
const writeActions = new Set([...Object.keys(nativeActions), 'cut', 'paste', 'delete', 'date', 'replace', 'global-replace',
    'save-as', 'json-format', 'format', 'trim', 'spaces-from-tabs', 'tabs-from-spaces']);
const docActions = new Set(['copy', 'select-all', 'find', 'find-next', 'find-previous', 'global-find', 'line', 'block',
    'download', 'reload', 'versions', 'properties', 'close', 'language', 'encoding', 'lint', 'json', 'validate', 'count']);
const toggle = key => { preferences[key] = !preferences[key]; updatePreferences(); };
const theme = value => { preferences.theme = value; updatePreferences(); };
const font = size => { preferences.fontSize = Math.min(32, Math.max(10, size)); updatePreferences(); };
const actions = {
    new: () => pick('new'), open: () => pick('open'), 'open-other': () => pick('open'),
    recent: () => {
        const list = node('div', '', { className: 'file-list' });
        for (const entry of recents) {
            const button = node('button', entry.name, { type: 'button' });
            button.onclick = () => { panels.close(); void run('open-key', entry.key); };
            list.append(button);
        }
        panels.show('Archivos recientes de esta sesión', recents.length ? list : node('p', 'Todavía no has abierto archivos.'));
    },
    'open-key': openFile,
    save: () => save(), 'save-as': saveAs,
    'retry-replace': async () => {
        const doc = docs.active;
        const pending = doc?.pendingReplacement;
        if (!pending || pending.etag !== doc.page?.etag || docs.dirty(doc)) {
            throw new Error('Solo se puede reintentar sobre la misma versión y sin cambios nuevos.');
        }
        if (await panels.confirm('Reintentar reemplazo', 'Se volverá a enviar el reemplazo sobre la versión analizada.')) {
            await save(doc, pending.patches);
        }
    },
    'save-all': async () => {
        for (const doc of docs.tabs) if (docs.dirty(doc) && !await save(doc)) break;
    },
    download, reload, versions, properties, 'export-draft': exportDraft, 'import-draft': importDraft,
    close: () => docs.close(docs.active, panels.confirm.bind(panels)),
    'close-all': async () => {
        if (docs.anyDirty() && !await panels.confirm('Cerrar todos los archivos', 'Se descartarán los cambios pendientes.')) return;
        for (const doc of [...docs.tabs].filter(doc => doc !== docs.active)) await docs.close(doc, async () => true);
        await docs.close(docs.active, async () => true);
    },
    exit,
    cut: () => mobile.copy(true), copy: () => mobile.copy(false), paste: () => mobile.paste(),
    'select-all': () => mobile.selectAll(),
    delete: () => transformSelection(() => ''),
    date: () => localReplace(editor.getSelection(), new Date().toLocaleString('es-MX')),
    find: () => showSearch(false, false), 'find-next': () => repeatFind(1), 'find-previous': () => repeatFind(-1),
    replace: () => showSearch(false, true),
    'global-find': () => showSearch(true, false), 'global-replace': () => showSearch(true, true),
    line: goToLine,
    block: async () => {
        const doc = docs.active;
        const block = await panels.number('Ir a bloque', 'Número de bloque', doc.lastBlock, doc.page.total);
        if (block !== null) await docs.navigate(doc, block);
    },
    first: () => docs.navigate(docs.active, 1),
    previous: () => docs.navigate(docs.active, docs.active.lastBlock - 1),
    next: () => docs.navigate(docs.active, docs.active.lastBlock + 1),
    last: () => docs.navigate(docs.active, docs.active.page.total),
    light: () => theme('vs'), dark: () => theme('vs-dark'), contrast: () => theme('hc-black'),
    theme: () => theme(preferences.theme === 'vs' ? 'vs-dark' : 'vs'),
    bigger: () => font(preferences.fontSize + 1), smaller: () => font(preferences.fontSize - 1), 'font-reset': () => font(14),
    wrap: () => toggle('wrap'), numbers: () => toggle('numbers'), minimap: () => toggle('minimap'),
    invisible: () => toggle('invisible'), spaces: () => toggle('spaces'),
    status: () => toggle('status'), toolbar: () => toggle('toolbar'), fullscreen,
    language: () => choose('Lenguaje del documento', languages.split(' '), docs.active.language, useLanguage),
    encoding: () => {
        const doc = docs.active;
        if (docs.dirty(doc)) throw new Error('Guarda o exporta los cambios antes de cambiar la codificación de lectura.');
        return choose('Codificación de lectura', encodings, doc.encoding,
            value => docs.navigate(doc, doc.lastBlock, { encoding: value, reload: true }));
    },
    lint: validatePhp, json: validateJson, 'json-format': () => format(true), format: () => format(false),
    validate: () => docs.active?.language === 'json' ? validateJson() : validatePhp(),
    trim: () => blockTransform('trim'), 'spaces-from-tabs': () => blockTransform('spaces'),
    'tabs-from-spaces': () => blockTransform('tabs'), count,
    preferences: () => {
        const reset = node('button', 'Restablecer preferencias', { type: 'button' });
        reset.onclick = () => { Object.assign(preferences, defaults); updatePreferences(); panels.close(); };
        panels.show('Configuración del editor',
            node('p', 'Desde Ver puedes ajustar el tema, tipografía y guías. Los cambios de configuración se guardan en este navegador.'),
            row(reset));
    }
};

async function run(action, value) {
    if (!docs || (writeActions.has(action) && !docs.canEdit())
        || (docActions.has(action) && !docs.view)) return;
    try {
        if (nativeActions[action]) {
            const command = editor.getAction(nativeActions[action]);
            if (command?.isSupported()) await command.run();
            else if (action === 'undo' || action === 'redo') editor.trigger('esforzados', action, null);
        } else {
            await actions[action]?.(value);
        }
    } catch (error) {
        docs.failure(error);
    }
}

function boot() {
    editor = monaco.editor.create(get('editor'), {
        model: null, automaticLayout: true, readOnly: true, scrollBeyondLastLine: false,
        tabSize: 4, insertSpaces: true, quickSuggestions: false, suggestOnTriggerCharacters: false,
        links: false, formatOnType: false, formatOnPaste: false, stickyScroll: { enabled: false },
        largeFileOptimizations: true, maxTokenizationLineLength: 12000, stopRenderingLineAfter: 20000
    });
    docs = new EditorDocuments(editor, render, status);
    mobile = new window.ArcadeCloudMobileEditorSelection(window, document, editor).init();
    editor.onDidChangeCursorPosition(showCursor);
    editor.onDidChangeModel(() => mobile.clearMarks());
    mountMenus(get('menus'), get('toolbar'));
    updatePreferences();
    render();
    status(context.key ? 'Cargando archivo…' : 'Listo');
    document.addEventListener('click', event => {
        const button = event.target.closest('[data-action]');
        if (!button?.disabled) void run(button?.dataset.action);
    });
    get('navigation').addEventListener('submit', event => {
        event.preventDefault();
        void docs.navigate(docs.active, get('block-number').valueAsNumber);
    });
    const keymap = { n: 'new', o: 'open', s: 'save', f: 'find', h: 'replace', g: 'line' };
    // Register in Monaco too so its built-in find/replace widget cannot consume these shortcuts first.
    for (const [key, action] of Object.entries(keymap)) {
        editor.addCommand(monaco.KeyMod.CtrlCmd | monaco.KeyCode['Key' + key.toUpperCase()], () => run(action));
    }
    editor.addCommand(monaco.KeyMod.CtrlCmd | monaco.KeyMod.Shift | monaco.KeyCode.KeyS, () => run('save-as'));
    document.addEventListener('keydown', event => {
        if (!(event.ctrlKey || event.metaKey) || event.altKey) return;
        const key = event.key.toLowerCase();
        const action = event.shiftKey ? (key === 's' ? 'save-as' : null) : keymap[key];
        if (!action || panels.dialog.open) return;
        event.preventDefault();
        event.stopPropagation();
        void run(action);
    }, true);
    window.addEventListener('beforeunload', event => {
        if (docs.anyDirty() || docs.saving) { event.preventDefault(); event.returnValue = ''; }
    });
    let parentOpen = context.key
        ? openFile(context.key).catch(error => docs.failure(error)) : Promise.resolve();
    window.addEventListener('message', async event => {
        const message = event.data;
        if (!embedded || event.origin !== location.origin || event.source !== window.parent
            || message?.type !== namespace || message.version !== 1 || message.windowId !== context.window) return;
        if (message.action === 'open' && typeof message.key === 'string') {
            parentOpen = parentOpen.then(() => run('open-key', message.key));
        }
        if (message.action === 'confirm-close' && /^[a-f0-9-]{36}$/i.test(message.requestId)) {
            sendParent('close-result', { requestId: message.requestId, allowed: await confirmExit() });
        }
    });
    sendParent('ready');
}

if (typeof window.require !== 'function') {
    status('No se pudo cargar Monaco. Comprueba la conexión y vuelve a abrir el editor.', true);
} else {
    window.require.config({ paths: { vs: context.monaco } });
    window.require(['vs/editor/editor.main'], boot, () => status('No se pudo iniciar Monaco. Vuelve a abrir el editor.', true));
}
