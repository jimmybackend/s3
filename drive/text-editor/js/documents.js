import { EditorApi, MiB, byteLength } from './api.js';

const MAX_TABS = 6;
const DRAFT_BYTES = 4 * MiB;
const HISTORY_BYTES = 2 * MiB;
const textSize = patches => patches.length ? byteLength(JSON.stringify(patches)) : 0;

class EditorDocuments {
    constructor(editor, change, status) {
        this.editor = editor;
        this.change = change;
        this.status = status;
        this.tabs = [];
        this.active = null;
        this.loading = null;
        this.saving = false;
        this.view = null;
        this.internal = false;
        this.editor.onDidChangeModelContent(event => this.track(event));
    }

    dirty(doc = this.active) { return Boolean(doc?.patches.size); }
    anyDirty() { return this.tabs.some(doc => this.dirty(doc) || doc.pendingReplacement); }
    canEdit() { return Boolean(this.active && this.view?.draft && !this.loading && !this.saving && !this.active.unsafe); }
    newTab(key) {
        return { key, name: key.split('/').pop(), id: crypto.randomUUID(), patches: new Map(),
            sizes: new Map(), encoding: 'auto', lastBlock: 1 };
    }

    async open(key) {
        if (!key || key.length > 1024 || this.saving) return;
        const existing = this.tabs.find(doc => doc.key === key);
        if (existing) return this.navigate(existing, existing.lastBlock);
        if (this.tabs.length >= MAX_TABS) throw new Error('Hay seis documentos abiertos. Cierra una pestaña para abrir otro archivo.');
        return this.navigate(this.newTab(key), 1);
    }

    async navigate(doc, block, { reload = false, encoding = doc?.encoding, force = false } = {}) {
        if (!doc || this.saving || !Number.isInteger(block) || block < 1 || block > (doc.page?.total ?? Infinity)) return;
        if (!reload && !force && this.active === doc && doc.page?.bloque === block && encoding === doc.encoding && this.view) return;
        this.loading?.abort();
        const controller = new AbortController();
        this.loading = controller;
        this.change();
        this.status('Cargando bloque…');
        try {
            const identity = reload ? null : doc.page;
            const data = await EditorApi.readBlock({ key: doc.key, page: identity, encoding,
                detected: encoding === doc.encoding && !reload ? doc.detected : '' }, block, controller.signal);
            if (this.loading !== controller) return;
            const info = data.paginacion;
            const raw = data.contenido;
            const draft = info.soloLectura ? null : new window.EditorRangeDraft(raw, info.inicioByte);
            if (!reload) draft?.restore(doc.patches.get(block) || []);
            this.rememberView();
            if (reload) {
                doc.patches.clear(); doc.sizes.clear(); doc.unsafe = false; doc.position = null;
                doc.pendingOperation = null;
                doc.pendingReplacement = null;
            }
            doc.name = data.nombre;
            doc.fileId = data.id;
            doc.key = data.key_s3;
            doc.route = data.ruta;
            doc.encoding = encoding;
            doc.detected = info.codificacion;
            doc.page = info;
            doc.lastBlock = block;
            doc.language ??= data.lenguaje || 'plaintext';
            doc.unsafe ||= info.soloLectura;
            if (!this.tabs.includes(doc)) this.tabs.push(doc);
            this.active = doc;
            this.view = { raw, draft, history: new Map(), historyBytes: 0,
                newline: raw.match(/\r\n|\r|\n/)?.[0] };
            this.installModel(doc.position?.block === block ? doc.position.state : null);
            this.status(doc.unsafe ? (info.codificacion === 'UTF-8'
                ? 'Solo lectura. El documento contiene bytes incompatibles o utiliza una codificación de transporte. Los bytes no UTF-8 se muestran como \\xNN.'
                : 'Solo lectura · ' + info.codificacion)
                : this.dirty(doc) ? 'Cambios pendientes' : 'Archivo abierto', doc.unsafe);
        } catch (error) {
            if (error.name !== 'AbortError' && this.loading === controller) this.failure(error);
        } finally {
            if (this.loading === controller) {
                this.loading = null;
                this.change();
            }
        }
    }

    rememberView() {
        if (this.active && this.editor.getModel()) {
            this.active.position = { block: this.active.lastBlock, state: this.editor.saveViewState() };
        }
    }

    installModel(position) {
        const { draft, raw, history } = this.view;
        const doc = this.active;
        const text = draft ? draft.text() : raw.replace(/\r\n?/g, '\n');
        const previous = this.editor.getModel();
        const model = monaco.editor.createModel(text, doc.language);
        model.setEOL(monaco.editor.EndOfLineSequence.LF);
        this.internal = true;
        this.editor.setModel(model);
        previous?.dispose();
        if (position) this.editor.restoreViewState(position);
        history.clear();
        const patches = doc.patches.get(doc.lastBlock) || [];
        history.set(model.getAlternativeVersionId(), patches);
        this.view.historyBytes = textSize(patches);
        this.internal = false;
    }

    track(event) {
        if (this.internal || !this.canEdit()) return;
        const doc = this.active;
        const view = this.view;
        const model = this.editor.getModel();
        const version = model.getAlternativeVersionId();
        const old = doc.patches.get(doc.lastBlock) || [];
        try {
            const known = (event.isUndoing || event.isRedoing) && view.history.get(version);
            if (known) {
                view.draft = new window.EditorRangeDraft(view.raw, doc.page.inicioByte);
                view.draft.restore(known);
            } else {
                view.draft.apply(event.changes);
            }
            const patches = known || view.draft.patches();
            const bytes = textSize(patches);
            const total = this.tabs.reduce((bytes, tab) =>
                bytes + [...tab.sizes.values()].reduce((sum, size) => sum + size, 0), 0);
            if (total - (doc.sizes.get(doc.lastBlock) || 0) + bytes > DRAFT_BYTES || patches.length > 10000) {
                throw new Error('El espacio de borrador está lleno. Guarda los cambios antes de continuar.');
            }
            if (patches.length) {
                doc.patches.set(doc.lastBlock, patches);
                doc.sizes.set(doc.lastBlock, bytes);
            } else {
                doc.patches.delete(doc.lastBlock);
                doc.sizes.delete(doc.lastBlock);
            }
            if (!known) {
                view.history.set(version, patches);
                view.historyBytes += bytes;
            }
            if (view.historyBytes > HISTORY_BYTES || view.history.size > 100 || view.draft.pieces.length > 8192) {
                view.draft = new window.EditorRangeDraft(view.raw, doc.page.inicioByte);
                view.draft.restore(patches);
                this.installModel(this.editor.saveViewState());
                this.status('Cambios pendientes · Historial local reiniciado por el límite de memoria.');
            } else {
                this.status(this.dirty(doc) ? 'Cambios pendientes' : 'Sin cambios pendientes');
            }
        } catch (error) {
            view.draft = new window.EditorRangeDraft(view.raw, doc.page.inicioByte);
            view.draft.restore(old);
            this.installModel(this.editor.saveViewState());
            this.status(error.message, true);
        }
        this.change();
    }

    allPatches(doc) {
        return [...doc.patches.entries()].sort(([a], [b]) => a - b).flatMap(([, changes]) => changes);
    }

    async save(doc = this.active, alternate = null, patches = null) {
        if (this.saving || this.loading) return null;
        if (!alternate && (!doc || (!patches && !this.dirty(doc)))) return null;
        if (doc?.unsafe) throw new Error('El documento está en modo de solo lectura.');
        this.saving = true;
        this.change();
        this.status('Guardando…');
        try {
            const result = await EditorApi.saveDocument(doc, patches || (doc ? this.allPatches(doc) : []), alternate || {});
            if (!result.id || !result.key_s3 || (!alternate && !result.etag)) {
                throw new Error('El servidor no confirmó el guardado. Verifica la versión antes de repetir la operación.');
            }
            if (!alternate && doc) {
                doc.patches.clear(); doc.sizes.clear();
                doc.lastBlock = Math.min(doc.lastBlock, Math.max(1, Math.ceil(result.bytes / doc.page.bytesBloque)));
                doc.page = null;
                if (this.active === doc) {
                    this.editor.getModel()?.dispose();
                    this.view = null;
                }
            }
            this.status(result.aviso || 'Guardado correctamente');
            return result;
        } catch (error) {
            this.failure(error, true);
            return null;
        } finally {
            this.saving = false;
            this.change();
        }
    }

    failure(error, saving = false) {
        const prefix = error.status === 409 ? 'Conflicto de versión. '
            : (!error.status && error instanceof TypeError) ? 'Conexión interrumpida. '
            : saving ? 'Error al guardar. ' : '';
        this.status(prefix + error.message, true);
    }

    async close(doc, confirm) {
        if (!doc || this.saving) return false;
        if ((this.dirty(doc) || doc.pendingReplacement) && !await confirm('Cerrar ' + doc.name, 'Se descartarán los cambios pendientes de este archivo.')) return false;
        if (this.loading) {
            this.loading.abort();
            this.loading = null;
        }
        this.tabs = this.tabs.filter(tab => tab !== doc);
        if (this.active === doc) {
            this.active = null;
            this.view = null;
            this.editor.getModel()?.dispose();
            const next = this.tabs.at(-1);
            if (next) await this.navigate(next, next.lastBlock);
        }
        this.change();
        return true;
    }
}

export { EditorDocuments };
