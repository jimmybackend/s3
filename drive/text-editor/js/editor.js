import { EditorApi, MiB, byteLength } from './api.js';
import { EditorDocuments } from './documents.js';
import { EditorMenus } from './menus.js';
import { Panels } from './panels.js';
import { DocumentSearch, normalizeLines } from './search.js';
const { node } = EditorMenus;
const { row } = Panels;
const get = id => document.getElementById(id);
const context = document.body.dataset;
const embedded = window.parent !== window && /^[a-z\d-]{1,96}$/i.test(context.window);
const namespace = 'arcadecloud:text-editor';
const languages = 'plaintext php html css javascript typescript json xml yaml sql python shell markdown ini dockerfile makefile scss less ruby java c cpp csharp go rust swift kotlin bat powershell';
const encodings = ['auto', 'Windows-1252', 'ISO-8859-1', 'UTF-16LE', 'UTF-16BE', 'UTF-32LE', 'UTF-32BE'];
const defaults = { theme: 'vs-dark', fontSize: 14, wrap: false, numbers: true, minimap: false,
    invisible: true, spaces: false, status: true, toolbar: true, autosave: false };
const bytes = size => new Intl.NumberFormat('es-MX').format(size) + ' B';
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

class TextEditorApplication {
    constructor() {
        try {
            const saved = JSON.parse(localStorage.getItem('esforzados-text-editor-settings') || '{}') || {};
            for (const key of Object.keys(defaults)) if (typeof saved[key] === typeof defaults[key]) this.preferences[key] = saved[key];
        } catch (_) { /* Preferences remain available during this tab's lifetime. */ }
        if (!['vs-dark', 'vs', 'hc-black'].includes(this.preferences.theme)) this.preferences.theme = defaults.theme;
        this.preferences.fontSize = Math.max(10, Math.min(32, this.preferences.fontSize));
    }

    preferences = { ...defaults };

    panels = new Panels();

    recents = [];

    editor;

    docs;

    mobile;

    searchState = null;

    findSession = null;

    closing = false;

    status(message, error = false) {
        get('operation').textContent = message;
        get('operation').dataset.error = String(error);
    }

    sendParent(action, payload = {}) {
        if (embedded) window.parent.postMessage({ type: namespace, version: 1, windowId: context.window, action, ...payload }, location.origin);
    }

    reportSave(result, fallback) {
        if (!result) return;
        this.sendParent('saved', { key: result.key_s3, route: result.ruta || fallback?.route || '',
            fileId: String(result.id) });
    }

    updatePreferences() {
        document.documentElement.dataset.theme = this.preferences.theme;
        monaco.editor.setTheme(this.preferences.theme);
        this.editor.updateOptions({
            fontSize: this.preferences.fontSize, wordWrap: this.preferences.wrap ? 'on' : 'off',
            lineNumbers: this.preferences.numbers ? 'on' : 'off',
            minimap: { enabled: this.preferences.minimap && this.docs.active?.page?.total === 1 },
            renderWhitespace: this.preferences.spaces ? 'all' : 'none',
            // Preserve bidi/ambiguous character highlighting independently of this display option.
            unicodeHighlight: { invisibleCharacters: this.preferences.invisible, ambiguousCharacters: true }
        });
        get('toolbar').hidden = !this.preferences.toolbar;
        get('statusbar').hidden = !this.preferences.status;
        try { localStorage.setItem('esforzados-text-editor-settings', JSON.stringify(this.preferences)); } catch (_) {}
    }

    renderTabs() {
        const bar = get('tabs');
        const current = new Map([...bar.children].map(tab => [tab.dataset.tab, tab]));
        for (const doc of this.docs.tabs) {
            let element = current.get(doc.id);
            if (!element) {
                element = node('div', '', { className: 'tab' });
                element.dataset.tab = doc.id;
                const select = node('button', '', { type: 'button' });
                select.setAttribute('role', 'tab');
                select.setAttribute('aria-controls', 'editor');
                select.append(node('span'), document.createTextNode(''));
                select.onclick = () => this.docs.navigate(doc, doc.lastBlock);
                const close = node('button', '×', { type: 'button' });
                close.onclick = () => this.docs.close(doc, this.panels.confirm.bind(this.panels));
                element.append(select, close);
                bar.append(element);
            }
            const active = doc === this.docs.active;
            element.classList.toggle('active', active);
            const [select, close] = element.children;
            select.classList.toggle('dirty', this.docs.dirty(doc));
            select.firstChild.textContent = this.docs.dirty(doc) ? '●' : '▤';
            select.firstChild.setAttribute('aria-hidden', 'true');
            select.lastChild.nodeValue = doc.name;
            select.title = doc.name + (this.docs.dirty(doc) ? ' · Cambios pendientes' : '');
            select.setAttribute('aria-selected', String(active));
            close.setAttribute('aria-label', 'Cerrar ' + doc.name);
            current.delete(doc.id);
        }
        current.forEach(element => element.remove());
    }

    showCursor() {
        const position = this.editor?.getPosition();
        const page = this.docs?.active?.page;
        get('cursor').textContent = position && page
            ? (page.total > 1 ? 'Línea del bloque ' : 'Línea ') + position.lineNumber + ' · Col. ' + position.column : '';
    }

    render() {
        const doc = this.docs.active;
        const page = doc?.page;
        const editable = this.docs.canEdit();
        const occupied = Boolean(this.docs.loading || this.docs.saving);
        get('editor').hidden = !doc;
        get('empty').hidden = Boolean(doc);
        get('navigation').hidden = !page || page.total === 1;
        get('mobileSelectionBar').hidden = !this.docs.view;
        document.querySelectorAll('[data-write]').forEach(button => { button.disabled = !editable; });
        this.editor.updateOptions({ readOnly: !editable, minimap: { enabled: this.preferences.minimap && page?.total === 1 } });
        if (page) {
            const number = get('block-number');
            if (document.activeElement !== number) number.value = page.bloque;
            number.max = page.total;
            get('block-total').textContent = 'de ' + page.total;
            get('block-progress').max = page.total;
            get('block-progress').value = page.bloque;
            ['first', 'previous', 'next', 'last'].forEach((action, i) => {
                document.querySelector(`#navigation [data-action="${action}"]`).disabled =
                    this.docs.saving || (i < 2 ? page.bloque === 1 : page.bloque === page.total);
            });
            const newlineInfo = { '\r\n': 'CRLF', '\n': 'LF', '\r': 'CR' };
            const firstBreak = newlineInfo[this.docs.view?.newline];
            get('metadata').textContent = [
                doc.name, bytes(page.bytes), `Bloque ${page.bloque}/${page.total} · ${bytes(page.bytesBloque)}/bloque`,
                `Bytes ${page.inicioByte}–${page.finByte}`, doc.language, page.codificacion,
                firstBreak ? `Primer salto del bloque ${firstBreak}` : 'Bloque sin saltos',
                doc.unsafe ? 'Solo lectura' : occupied ? 'En curso' : 'Editable'
            ].join(' · ');
        } else {
            get('metadata').textContent = '';
        }
        this.showCursor();
        this.renderTabs();
        const open = Boolean(this.docs.view && !occupied);
        const dirty = this.docs.dirty(doc);
        if (this.mobile?.bar) this.mobile.bar.dataset.scope = page?.total > 1 ? 'block' : 'document';
        document.querySelectorAll('[data-action]').forEach(button => {
            const action = button.dataset.action;
            if (button.closest('#navigation')) return;
            if (writeActions.has(action)) button.disabled = !open || !editable;
            if (docActions.has(action)) button.disabled = !open;
            if (action === 'save') button.disabled = !open || !dirty || !editable;
            if (action === 'retry-replace') button.disabled = !open || !doc?.pendingReplacement || dirty;
            if (action === 'save-all') button.disabled = occupied || !this.docs.anyDirty();
            if (['new', 'open', 'open-other', 'import-draft'].includes(action)) button.disabled = this.docs.saving;
            if (action === 'export-draft') button.disabled = !open || !dirty;
            if (action === 'close-all') button.disabled = occupied || !this.docs.tabs.length;
        });
        document.title = doc ? doc.name + ' · Esforzados Text Editor' : 'Esforzados Text Editor';
        this.sendParent('state', { dirty: this.docs.anyDirty(), saving: this.docs.saving });
    }

    async openFile(key) {
        await this.docs.open(key);
        if (this.docs.active?.key !== key) return;
        const position = this.recents.findIndex(item => item.key === key);
        if (position >= 0) this.recents.splice(position, 1);
        this.recents.unshift({ key, name: this.docs.active.name });
        if (this.recents.length > 12) this.recents.pop();
    }

    async pick(mode) {
        const doc = this.docs.active;
        const selection = await this.panels.picker(mode, doc?.route || context.route);
        if (!selection) return;
        if (mode === 'open') return this.openFile(selection.key);
        return this.publish(doc, selection, 'nuevo');
    }

    async publish(doc, selection, mode) {
        // Reuse the same reserved object for a retry within this editor session.
        const identity = JSON.stringify({ ...selection, mode, source: mode === 'copia' ? doc.key : '' });
        const copying = mode === 'copia';
        let operation = copying ? doc.pendingOperation : this.newFileOperation;
        if (operation?.identity !== identity) operation = { identity, id: crypto.randomUUID().replace(/-/g, '') };
        if (copying) doc.pendingOperation = operation;
        else this.newFileOperation = operation;
        const result = await this.docs.save(mode === 'copia' ? doc : null, { ...selection, modo: mode, operacion: operation.id });
        if (!result) return;
        if (copying) doc.pendingOperation = null;
        else this.newFileOperation = null;
        this.reportSave(result);
        await this.openFile(result.key_s3);
        if (this.docs.active?.key === result.key_s3) this.status(mode === 'copia' ? 'Copia guardada correctamente' : 'Archivo creado');
    }

    newFileOperation = null;
    autoSaveTimer = null;

    async saveAs() {
        const doc = this.docs.active;
        if (!doc) return;
        const selection = await this.panels.picker('copy', doc.route, 'copia-' + doc.name);
        if (selection) await this.publish(doc, selection, 'copia');
    }

    async save(doc = this.docs.active, patches = null) {
        const result = await this.docs.save(doc, null, patches);
        if (!result) {
            if (patches) {
                doc.pendingReplacement = { patches, etag: doc.page?.etag };
                this.render();
            }
            return false;
        }
        doc.pendingReplacement = null;
        this.reportSave(result, doc);
        if (doc === this.docs.active) {
            await this.docs.navigate(doc, doc.lastBlock, { force: true });
            if (this.docs.view) this.status(result.aviso || 'Guardado correctamente');
        }
        return true;
    }

    scheduleAutoSave() {
        clearTimeout(this.autoSaveTimer);
        if (!this.preferences.autosave || !this.docs.tabs.some(doc => this.docs.dirty(doc))) return;
        this.autoSaveTimer = setTimeout(async () => {
            if (this.docs.loading || this.docs.saving || this.panels.dialog.open) {
                this.scheduleAutoSave();
                return;
            }
            for (const doc of this.docs.tabs) {
                if (this.docs.dirty(doc) && !await this.save(doc)) break;
            }
        }, 60000);
    }

    async reload() {
        const doc = this.docs.active;
        if (!doc) return;
        if ((this.docs.dirty(doc) || doc.pendingReplacement) && !await this.panels.confirm('Recargar desde almacenamiento', 'Se descartarán los cambios pendientes si se puede abrir la versión actual.')) return;
        await this.docs.navigate(doc, 1, { reload: true });
    }

    properties() {
        const doc = this.docs.active;
        if (!doc?.page) return;
        const p = doc.page;
        this.panels.information('Propiedades del archivo', [doc.name, `Tamaño ${bytes(p.bytes)}`, `Codificación ${p.codificacion}`,
            `Bloques ${p.total} de hasta ${bytes(p.bytesBloque)}`, `ETag ${p.etag}`, `Versión ${p.versionId || 'Sin VersionId'}`].join('\n'));
    }

    async versions() {
        const doc = this.docs.active;
        if (!doc) return;
        try {
            const data = await EditorApi.request('api.php?' + new URLSearchParams({ accion: 'versiones', archivo: doc.key }));
            const list = node('div', '', { className: 'file-list' });
            for (const entry of data.versiones) {
                const label = [new Date(entry.fecha).toLocaleString('es-MX'), bytes(entry.bytes),
                    entry.actual ? 'actual' : 'anterior', entry.version].join(' · ');
                if (!entry.actual && entry.bytes <= MiB / 4 && doc.page?.total === 1 && doc.page.bytes <= MiB / 4 && !doc.unsafe) {
                    const compare = node('button', 'Comparar · ' + label, { type: 'button' });
                    compare.onclick = () => void this.showDiff(doc, entry).catch(error => this.panels.information('Comparar versiones', error.message));
                    list.append(compare);
                } else {
                    list.append(node('div', label));
                }
            }
            const summary = data.truncado ? 'Se muestran hasta 50 entradas recientes. '
                : data.versiones.length ? '' : 'S3 no devolvió versiones para este documento. ';
            this.panels.show('Historial de versiones', node('p', summary + 'Comparación disponible para archivos UTF-8 de hasta 256 KiB.'), list);
        } catch (_) {
            this.status('S3 no devolvió el historial. Comprueba el permiso s3:ListBucketVersions.', true);
        }
    }

    async showDiff(doc, entry) {
        const model = this.smallDocument('La comparación admite documentos completos UTF-8 de hasta 256 KiB.');
        const query = new URLSearchParams({ accion: 'comparar', archivo: doc.key, version: entry.version });
        const data = await EditorApi.request('api.php?' + query);
        if (this.docs.active !== doc || this.editor.getModel() !== model || !this.panels.dialog.open) return;
        const box = node('div', '', { className: 'version-diff' });
        this.panels.show('Comparar versiones', node('p', this.docs.dirty(doc) ? 'Versión de S3 frente al borrador actual.' : 'Versión de S3 frente al archivo abierto.'), box);
        const original = monaco.editor.createModel(normalizeLines(data.contenido.replace(/^\uFEFF/, '')), doc.language);
        const modified = monaco.editor.createModel(model.getValue(), doc.language);
        const diff = monaco.editor.createDiffEditor(box, {
            automaticLayout: true, readOnly: true, originalEditable: false, minimap: { enabled: false },
            renderSideBySide: window.innerWidth >= 700, maxComputationTime: 300, renderIndicators: true
        });
        diff.setModel({ original, modified });
        this.panels.onClose(() => {
            diff.dispose(); original.dispose(); modified.dispose();
        });
    }

    download() {
        const doc = this.docs.active;
        if (!doc) return;
        const link = node('a', '', { href: '../descargar_archivo.php?' + new URLSearchParams({ archivo: doc.key, nombre: doc.name }) });
        link.download = doc.name;
        link.click();
    }

    exportDraft() {
        const doc = this.docs.active;
        if (!this.docs.dirty(doc)) return;
        const { etag, versionId, bytesBloque } = doc.page;
        const payload = JSON.stringify({ format: 'esforzados-text-draft-1', key: doc.key, etag, versionId, bytesBloque,
            blocks: [...doc.patches.entries()] });
        const url = URL.createObjectURL(new Blob([payload], { type: 'application/json' }));
        node('a', '', { href: url, download: doc.name + '.esforzados-draft.json' }).click();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
        this.status('Borrador exportado. Contiene los cambios y la referencia del archivo.');
    }

    importDraft() {
        const input = node('input', '', { type: 'file', accept: '.json,application/json' });
        input.onchange = () => void this.recover(input.files[0]).catch(error => this.status(error.message, true));
        input.click();
    }

    async recover(file) {
        if (!file || file.size > 4 * MiB + 65536) throw new Error('El borrador supera el tamaño permitido.');
        const draft = JSON.parse(await file.text());
        if (draft?.format !== 'esforzados-text-draft-1' || typeof draft.key !== 'string' || !Array.isArray(draft.blocks)) {
            throw new Error('El archivo no es un borrador compatible.');
        }
        await this.openFile(draft.key);
        const doc = this.docs.active;
        const page = doc?.page;
        if (!page || doc.key !== draft.key || page.etag !== draft.etag || page.versionId !== draft.versionId || page.bytesBloque !== draft.bytesBloque) {
            throw new Error('La versión o el tamaño de bloque del borrador difiere del archivo actual.');
        }
        if (doc.unsafe || this.docs.dirty(doc)) throw new Error('Abre una pestaña editable sin cambios pendientes para recuperar el borrador.');
        const restored = new Map();
        const sizes = new Map();
        let total = this.docs.tabs.reduce((total, tab) => total + [...tab.sizes.values()].reduce((sum, size) => sum + size, 0), 0);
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
        await this.docs.navigate(doc, doc.lastBlock, { force: true });
    }

    async choose(title, values, current, accept) {
        const select = node('select');
        for (const value of values) select.append(node('option', value));
        select.value = current;
        const button = node('button', 'Aplicar', { className: 'primary', type: 'button' });
        this.panels.show(title, row(select, button));
        button.onclick = async () => { this.panels.close(); await accept(select.value); };
    }

    useLanguage(value) {
        this.docs.active.language = value;
        monaco.editor.setModelLanguage(this.editor.getModel(), value);
        monaco.editor.setModelMarkers(this.editor.getModel(), 'php-lint', []);
        this.render();
    }

    async validatePhp() {
        const doc = this.docs.active;
        const model = this.editor.getModel();
        if (!doc?.page || doc.unsafe || doc.page.total > 1 || byteLength(model.getValue()) > MiB) {
            return this.status('Validar PHP requiere un documento UTF-8 completo de hasta 1 MiB.', true);
        }
        if (!/\.(php|phtml|inc)$/i.test(doc.name)) return this.status('Selecciona un archivo PHP para validarlo.', true);
        const version = model.getVersionId();
        this.status('Validando sintaxis PHP…');
        const result = await EditorApi.post('validar_php.php', { archivo: doc.key, contenido: model.getValue() });
        if (this.editor.getModel() !== model || model.getVersionId() !== version) return;
        const markers = (result.errores || []).map(error => {
            const line = Math.min(model.getLineCount(), Math.max(1, Number(error.linea)));
            return { startLineNumber: line, endLineNumber: line, startColumn: 1, endColumn: model.getLineMaxColumn(line),
                message: error.mensaje, severity: monaco.MarkerSeverity.Error };
        });
        monaco.editor.setModelMarkers(model, 'php-lint', markers);
        this.status(result.valido ? 'Sintaxis PHP válida' : result.mensaje, !result.valido);
    }

    localReplace(range, text) {
        if (!range || !this.docs.canEdit()) return;
        this.editor.pushUndoStop();
        this.editor.executeEdits('esforzados', [{ range, text, forceMoveMarkers: true }]);
        this.editor.pushUndoStop();
    }

    transformSelection(fn) {
        const range = this.editor.getSelection();
        this.localReplace(range, fn(this.editor.getModel().getValueInRange(range)));
    }

    smallDocument(message, max = MiB / 4) {
        if (this.docs.active?.page?.total !== 1 || !this.docs.view || byteLength(this.editor.getModel().getValue()) > max || this.docs.active.unsafe) {
            throw new Error(message);
        }
        return this.editor.getModel();
    }

    validateJson() {
        const model = this.smallDocument('Validar JSON requiere un documento UTF-8 completo de hasta 1 MiB.', MiB);
        JSON.parse(model.getValue());
        this.status('JSON válido');
    }

    async format(json) {
        const model = this.smallDocument('El formato requiere un documento completo y editable de hasta 256 KiB.');
        if (!this.docs.canEdit()) return;
        if (json && model.getLanguageId() !== 'json') {
            throw new Error('Selecciona JSON en el menú Lenguaje para usar su formateador.');
        }
        if (!this.editor.getAction('editor.action.formatDocument')?.isSupported()) {
            throw new Error('Monaco no ofrece un formateador para el lenguaje actual.');
        }
        await this.editor.getAction('editor.action.formatDocument').run();
    }

    blockTransform(action) {
        const model = this.editor.getModel();
        if (!this.docs.canEdit() || byteLength(model.getValue()) > MiB / 2) {
            throw new Error('Esta transformación admite hasta 512 KiB por bloque.');
        }
        const pages = this.docs.active.page;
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
        this.editor.pushUndoStop();
        this.editor.executeEdits('esforzados', edits);
        this.editor.pushUndoStop();
    }

    count() {
        const text = this.editor.getModel().getValue();
        if (text.length > 2 * MiB) throw new Error('El recuento del bloque admite hasta 2 MiB de texto.');
        let words = 0;
        let characters = 0;
        for (const match of text.matchAll(/[\p{L}\p{N}\p{M}_]+/gu)) words++;
        for (const character of text) characters++;
        const scope = this.docs.active.page.total > 1 ? 'Bloque actual' : 'Documento';
        this.panels.information('Recuento de texto', `${scope}\n${words} palabras · ${characters} caracteres Unicode · ${this.editor.getModel().getLineCount()} líneas`);
    }

    rangeAt(start, end) {
        const model = this.editor.getModel();
        return monaco.Range.fromPositions(model.getPositionAt(start), model.getPositionAt(end));
    }

    selectMatch(match) {
        const range = this.rangeAt(match.start, match.end);
        this.editor.setSelection(range);
        this.editor.revealRangeInCenter(range);
        this.editor.focus();
    }

    repeatFind(direction) {
        if (!this.findSession || this.findSession.model !== this.editor.getModel()
            || this.findSession.version !== this.editor.getModel().getVersionId() || !this.findSession.results.length) return this.showSearch(false, false);
        const { results } = this.findSession;
        this.findSession.index = (this.findSession.index + direction + results.length) % results.length;
        this.selectMatch(results[this.findSession.index]);
        this.status(`Coincidencia ${this.findSession.index + 1} de ${results.length} en el bloque`);
    }

    showSearch(global, replace) {
        const doc = this.docs.active;
        if (!doc?.page) return;
        const form = node('form');
        const query = node('textarea', '', { value: this.searchState?.query || '', rows: 2, maxLength: 512, required: true });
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
        const info = node('output', global && this.docs.dirty(doc)
            ? 'Guarda o exporta los cambios pendientes antes de buscar el documento completo.' : '');
        const list = node('div', '', { className: 'file-list' });
        form.append(node('p', 'Buscar'), query,
            ...(replace ? [node('p', 'Reemplazar por'), replacement] : []),
            row(sensitive.field, whole.field, regex.field), row(submit, stop), info, list);
        this.panels.show(global ? (replace ? 'Reemplazar en todo el documento' : 'Buscar en todo el documento')
            : (replace ? 'Reemplazar en el bloque' : 'Buscar en el bloque'), form);
        query.focus();
        let pending;
        stop.onclick = () => pending?.abort();
        this.panels.onClose(() => pending?.abort());
        form.onsubmit = async event => {
            event.preventDefault();
            if (global && this.docs.dirty(doc)) {
                info.textContent = 'Guarda los cambios pendientes para buscar sobre una versión confirmada.';
                return;
            }
            if (replace && !this.docs.canEdit()) {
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
            this.searchState = { query: query.value };
            try {
                info.textContent = 'Buscando…';
                if (global) {
                    const limit = replace ? 10001 : 501;
                    const { results, truncated } = await DocumentSearch.scanDocument(doc, query.value, options, {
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
                            this.panels.close();
                            if (await this.panels.confirm('Confirmar reemplazo en el documento',
                                `Se aplicarán ${patches.length} reemplazos a la versión que acabas de buscar.`)) {
                                await this.save(doc, patches);
                            }
                        };
                        list.append(apply);
                    }
                    if (!replace) for (const match of results.slice(0, 500)) {
                        const result = node('button', `Bloque ${match.block} · byte ${match.inicioByte}${match.crosses ? ' · continúa en el bloque siguiente' : ''}`, { type: 'button' });
                        result.onclick = async () => {
                            this.panels.close();
                            await this.docs.navigate(doc, match.block);
                            if (this.docs.active !== doc || doc.lastBlock !== match.block || !this.docs.view) return;
                            const offset = index => normalizeLines(this.docs.view.raw.slice(0, index).replace(/^\uFEFF/, doc.lastBlock === 1 ? '' : '\uFEFF')).length;
                            this.selectMatch({ start: offset(match.start), end: offset(match.end) });
                        };
                        list.append(result);
                    }
                } else {
                    const model = this.editor.getModel();
                    const version = model.getVersionId();
                    const text = model.getValue();
                    const results = options.regex ? await DocumentSearch.regexMatches(text, query.value, options, operation.signal)
                        : DocumentSearch.literalMatches(text, query.value, options);
                    if (model !== this.editor.getModel() || version !== model.getVersionId() || operation.signal.aborted) return;
                    const offset = model.getOffsetAt(this.editor.getPosition());
                    const next = results.findIndex(match => match.start >= offset);
                    const index = next < 0 ? 0 : next;
                    this.findSession = { model, version, results, index };
                    info.textContent = results.length === 1000 ? 'Se alcanzó el límite de 1 000 resultados por bloque.' : `${results.length} coincidencias.`;
                    if (!results.length) return;
                    const select = node('button', 'Ir a coincidencia', { type: 'button' });
                    select.onclick = () => { this.panels.close(); this.selectMatch(results[index]); };
                    list.append(select);
                    if (replace) {
                        const value = replacement.value;
                        const apply = node('button', 'Reemplazar coincidencia', { type: 'button' });
                        apply.onclick = () => { this.panels.close(); this.localReplace(this.rangeAt(results[index].start, results[index].end), value); };
                        list.append(apply);
                        if (results.length < 1000) {
                            const all = node('button', 'Reemplazar todas en el bloque', { type: 'button' });
                            all.onclick = () => {
                                this.panels.close();
                                if (!this.docs.canEdit()) return;
                                this.editor.pushUndoStop();
                                this.editor.executeEdits('replace-block', results.map(match => ({ range: this.rangeAt(match.start, match.end), text: value })));
                                this.editor.pushUndoStop();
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

    async goToLine() {
        const doc = this.docs.active;
        if (!doc?.page) return;
        const input = node('input', '', { type: 'number', min: '1', max: '100000000', step: '1', required: true,
            value: String(this.editor.getPosition()?.lineNumber || 1) });
        input.setAttribute('aria-label', 'Número de línea');
        const scope = node('select');
        scope.append(node('option', 'Dentro del bloque', { value: 'block' }), node('option', 'Documento completo', { value: 'document' }));
        scope.setAttribute('aria-label', 'Ámbito de la línea');
        const search = node('button', 'Ir', { type: 'submit', className: 'primary' });
        const result = node('output');
        const form = node('form');
        form.append(row(scope, input, search), result);
        this.panels.show('Ir a línea', form);
        input.select();
        const operation = new AbortController();
        this.panels.onClose(() => operation.abort());
        form.onsubmit = async event => {
            event.preventDefault();
            if (scope.value === 'document' && this.docs.dirty(doc)) {
                result.textContent = 'Guarda los cambios para calcular la numeración de la versión almacenada.';
                return;
            }
            search.disabled = true;
            try {
                const line = input.valueAsNumber;
                const target = scope.value === 'document'
                    ? await DocumentSearch.findLine(doc, line, operation.signal, (page, total) => { result.textContent = `Bloque ${page} de ${total}…`; })
                    : { block: doc.lastBlock, local: line };
                if (operation.signal.aborted) return;
                this.panels.close();
                await this.docs.navigate(doc, target.block);
                if (this.docs.active !== doc || doc.lastBlock !== target.block || !this.docs.view) return;
                this.editor.setPosition({ lineNumber: target.local, column: 1 });
                this.editor.revealLineInCenter(target.local);
                this.editor.focus();
            } catch (error) {
                if (error.name !== 'AbortError') result.textContent = error.message;
            } finally {
                search.disabled = false;
            }
        };
    }

    async fullscreen() {
        if (document.fullscreenElement) return document.exitFullscreen();
        if (document.documentElement.requestFullscreen) return document.documentElement.requestFullscreen();
        throw new Error('Este navegador no permite pantalla completa en el editor.');
    }

    async confirmExit() {
        if (this.docs.saving) {
            this.status('Espera a que termine el guardado.', true);
            return false;
        }
        if (this.closing) return false;
        if (!this.docs.anyDirty()) return true;
        this.closing = true;
        try {
            return await this.panels.confirm('Cerrar Esforzados Text Editor', 'Se perderán los cambios pendientes de las pestañas abiertas.');
        } finally {
            this.closing = false;
        }
    }

    async exit() {
        if (embedded) {
            this.sendParent('exit');
        } else if (await this.confirmExit()) {
            this.docs.tabs = [];
            this.docs.active = null;
            this.docs.view = null;
            this.docs.loading?.abort();
            this.docs.loading = null;
            this.editor.getModel()?.dispose();
            this.render();
            window.location.assign('../so.php');
        }
    }

    toggle = key => { this.preferences[key] = !this.preferences[key]; this.updatePreferences(); };

    theme = value => { this.preferences.theme = value; this.updatePreferences(); };

    font = size => { this.preferences.fontSize = Math.min(32, Math.max(10, size)); this.updatePreferences(); };

    actions = {
        new: () => this.pick('new'), open: () => this.pick('open'), 'open-other': () => this.pick('open'),
        recent: () => {
            const list = node('div', '', { className: 'file-list' });
            for (const entry of this.recents) {
                const button = node('button', entry.name, { type: 'button' });
                button.onclick = () => { this.panels.close(); void this.run('open-key', entry.key); };
                list.append(button);
            }
            this.panels.show('Archivos recientes de esta sesión', this.recents.length ? list : node('p', 'Todavía no has abierto archivos.'));
        },
        'open-key': this.openFile.bind(this),
        save: () => this.save(), 'save-as': this.saveAs.bind(this),
        'retry-replace': async () => {
            const doc = this.docs.active;
            const pending = doc?.pendingReplacement;
            if (!pending || pending.etag !== doc.page?.etag || this.docs.dirty(doc)) {
                throw new Error('Solo se puede reintentar sobre la misma versión y sin cambios nuevos.');
            }
            if (await this.panels.confirm('Reintentar reemplazo', 'Se volverá a enviar el reemplazo sobre la versión analizada.')) {
                await this.save(doc, pending.patches);
            }
        },
        'save-all': async () => {
            for (const doc of this.docs.tabs) if (this.docs.dirty(doc) && !await this.save(doc)) break;
        },
        download: this.download.bind(this), reload: this.reload.bind(this), versions: this.versions.bind(this), properties: this.properties.bind(this), 'export-draft': this.exportDraft.bind(this), 'import-draft': this.importDraft.bind(this),
        close: () => this.docs.close(this.docs.active, this.panels.confirm.bind(this.panels)),
        'close-all': async () => {
            if (this.docs.anyDirty() && !await this.panels.confirm('Cerrar todos los archivos', 'Se descartarán los cambios pendientes.')) return;
            for (const doc of [...this.docs.tabs].filter(doc => doc !== this.docs.active)) await this.docs.close(doc, async () => true);
            await this.docs.close(this.docs.active, async () => true);
        },
        exit: this.exit.bind(this),
        cut: () => this.mobile.copy(true), copy: () => this.mobile.copy(false), paste: () => this.mobile.paste(),
        'select-all': () => this.mobile.selectAll(),
        delete: () => this.transformSelection(() => ''),
        date: () => this.localReplace(this.editor.getSelection(), new Date().toLocaleString('es-MX')),
        find: () => this.showSearch(false, false), 'find-next': () => this.repeatFind(1), 'find-previous': () => this.repeatFind(-1),
        replace: () => this.showSearch(false, true),
        'global-find': () => this.showSearch(true, false), 'global-replace': () => this.showSearch(true, true),
        line: this.goToLine.bind(this),
        block: async () => {
            const doc = this.docs.active;
            const block = await this.panels.number('Ir a bloque', 'Número de bloque', doc.lastBlock, doc.page.total);
            if (block !== null) await this.docs.navigate(doc, block);
        },
        first: () => this.docs.navigate(this.docs.active, 1),
        previous: () => this.docs.navigate(this.docs.active, this.docs.active.lastBlock - 1),
        next: () => this.docs.navigate(this.docs.active, this.docs.active.lastBlock + 1),
        last: () => this.docs.navigate(this.docs.active, this.docs.active.page.total),
        light: () => this.theme('vs'), dark: () => this.theme('vs-dark'), contrast: () => this.theme('hc-black'),
        theme: () => this.theme(this.preferences.theme === 'vs' ? 'vs-dark' : 'vs'),
        bigger: () => this.font(this.preferences.fontSize + 1), smaller: () => this.font(this.preferences.fontSize - 1), 'font-reset': () => this.font(14),
        wrap: () => this.toggle('wrap'), numbers: () => this.toggle('numbers'), minimap: () => this.toggle('minimap'),
        invisible: () => this.toggle('invisible'), spaces: () => this.toggle('spaces'),
        status: () => this.toggle('status'), toolbar: () => this.toggle('toolbar'), fullscreen: this.fullscreen.bind(this),
        language: () => this.choose('Lenguaje del documento', languages.split(' '), this.docs.active.language, this.useLanguage.bind(this)),
        encoding: () => {
            const doc = this.docs.active;
            if (this.docs.dirty(doc)) throw new Error('Guarda o exporta los cambios antes de cambiar la codificación de lectura.');
            return this.choose('Codificación de lectura', encodings, doc.encoding,
                value => this.docs.navigate(doc, doc.lastBlock, { encoding: value, reload: true }));
        },
        lint: this.validatePhp.bind(this), json: this.validateJson.bind(this), 'json-format': () => this.format(true), format: () => this.format(false),
        validate: () => this.docs.active?.language === 'json' ? this.validateJson() : this.validatePhp(),
        trim: () => this.blockTransform('trim'), 'spaces-from-tabs': () => this.blockTransform('spaces'),
        'tabs-from-spaces': () => this.blockTransform('tabs'), count: this.count.bind(this),
        preferences: () => {
            const input = node('input', '', { type: 'checkbox', checked: this.preferences.autosave });
            const label = node('label', 'Guardar automáticamente después de un minuto sin cambios');
            label.prepend(input);
            input.onchange = () => {
                this.preferences.autosave = input.checked;
                this.updatePreferences();
                this.scheduleAutoSave();
            };
            const reset = node('button', 'Restablecer preferencias', { type: 'button' });
            reset.onclick = () => {
                Object.assign(this.preferences, defaults);
                this.updatePreferences();
                this.scheduleAutoSave();
                this.panels.close();
            };
            this.panels.show('Configuración del editor', row(label), row(reset));
        }
    };

    async run(action, value) {
        if (!this.docs || (writeActions.has(action) && !this.docs.canEdit())
            || (docActions.has(action) && !this.docs.view)) return;
        try {
            if (nativeActions[action]) {
                const command = this.editor.getAction(nativeActions[action]);
                if (command?.isSupported()) await command.run();
                else if (action === 'undo' || action === 'redo') this.editor.trigger('esforzados', action, null);
            } else {
                await this.actions[action]?.(value);
            }
        } catch (error) {
            this.docs.failure(error);
        }
    }

    boot() {
        this.editor = monaco.editor.create(get('editor'), {
            model: null, automaticLayout: true, readOnly: true, scrollBeyondLastLine: false,
            tabSize: 4, insertSpaces: true, quickSuggestions: false, suggestOnTriggerCharacters: false,
            links: false, formatOnType: false, formatOnPaste: false, stickyScroll: { enabled: false },
            largeFileOptimizations: true, maxTokenizationLineLength: 12000, stopRenderingLineAfter: 20000
        });
        this.docs = new EditorDocuments(this.editor, this.render.bind(this), this.status.bind(this));
        this.editor.onDidChangeModelContent(() => {
            if (this.docs.canEdit() && !this.docs.internal) this.scheduleAutoSave();
        });
        this.mobile = new window.ArcadeCloudMobileEditorSelection(window, document, this.editor).init();
        this.editor.onDidChangeCursorPosition(this.showCursor.bind(this));
        this.editor.onDidChangeModel(() => this.mobile.clearMarks());
        EditorMenus.mountMenus(get('menus'), get('toolbar'));
        this.updatePreferences();
        this.render();
        this.status(context.key ? 'Cargando archivo…' : 'Listo');
        document.addEventListener('click', event => {
            const button = event.target.closest('[data-action]');
            if (!button?.disabled) void this.run(button?.dataset.action);
        });
        get('navigation').addEventListener('submit', event => {
            event.preventDefault();
            void this.docs.navigate(this.docs.active, get('block-number').valueAsNumber);
        });
        const keymap = { n: 'new', o: 'open', s: 'save', f: 'find', h: 'replace', g: 'line' };
        // Register in Monaco too so its built-in find/replace widget cannot consume these shortcuts first.
        for (const [key, action] of Object.entries(keymap)) {
            this.editor.addCommand(monaco.KeyMod.CtrlCmd | monaco.KeyCode['Key' + key.toUpperCase()], () => this.run(action));
        }
        this.editor.addCommand(monaco.KeyMod.CtrlCmd | monaco.KeyMod.Shift | monaco.KeyCode.KeyS, () => this.run('save-as'));
        document.addEventListener('keydown', event => {
            if (!(event.ctrlKey || event.metaKey) || event.altKey) return;
            const key = event.key.toLowerCase();
            const action = event.shiftKey ? (key === 's' ? 'save-as' : null) : keymap[key];
            if (!action || this.panels.dialog.open) return;
            event.preventDefault();
            event.stopPropagation();
            void this.run(action);
        }, true);
        window.addEventListener('beforeunload', event => {
            if (this.docs.anyDirty() || this.docs.saving) { event.preventDefault(); event.returnValue = ''; }
        });
        let parentOpen = context.key
            ? this.openFile(context.key).catch(error => this.docs.failure(error)) : Promise.resolve();
        window.addEventListener('message', async event => {
            const message = event.data;
            if (!embedded || event.origin !== location.origin || event.source !== window.parent
                || message?.type !== namespace || message.version !== 1 || message.windowId !== context.window) return;
            if (message.action === 'open' && typeof message.key === 'string') {
                parentOpen = parentOpen.then(() => this.run('open-key', message.key));
            }
            if (message.action === 'confirm-close' && /^[a-f0-9-]{36}$/i.test(message.requestId)) {
                this.sendParent('close-result', { requestId: message.requestId, allowed: await this.confirmExit() });
            }
        });
        this.sendParent('ready');
    }

    start() {
        if (typeof window.require !== 'function') {
            this.status('No se pudo cargar Monaco. Comprueba la conexión y vuelve a abrir el editor.', true);
        } else {
            window.require.config({ paths: { vs: context.monaco } });
            window.require(['vs/editor/editor.main'], this.boot.bind(this), () => this.status('No se pudo iniciar Monaco. Vuelve a abrir el editor.', true));
        }
    }
}

new TextEditorApplication().start();
