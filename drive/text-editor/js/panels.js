import { EditorApi } from './api.js';
import { EditorMenus } from './menus.js';

class Panels {
    constructor() {
        this.dialog = document.getElementById('dialog');
        this.title = document.getElementById('dialog-title');
        this.body = document.getElementById('dialog-body');
        this.closeCallbacks = [];
        document.getElementById('dialog-close').onclick = () => this.close();
        this.dialog.addEventListener('cancel', event => { event.preventDefault(); this.close(); });
    }

    close(result = '') {
        if (!this.dialog.open) return;
        const callbacks = this.closeCallbacks.splice(0);
        this.dialog.close(result);
        callbacks.forEach(callback => callback(result));
    }

    onClose(callback) {
        this.closeCallbacks.push(callback);
    }

    show(title, ...content) {
        if (this.dialog.open) this.close();
        this.title.textContent = title;
        this.body.replaceChildren(...content);
        this.dialog.showModal();
    }

    information(title, message) { this.show(title, EditorMenus.node('output', message)); }

    confirm(title, message) {
        const accept = EditorMenus.node('button', 'Continuar', { className: 'primary', type: 'button' });
        const cancel = EditorMenus.node('button', 'Cancelar', { type: 'button', autofocus: true });
        this.show(title, EditorMenus.node('p', message), Panels.row(cancel, accept));
        accept.onclick = () => this.close('yes');
        cancel.onclick = () => this.close();
        return new Promise(resolve => {
            this.onClose(result => resolve(result === 'yes'));
        });
    }

    number(title, label, value, max = 100000000) {
        const input = EditorMenus.node('input', '', { type: 'number', min: '1', max: String(max), value: String(value), required: true });
        const form = EditorMenus.node('form');
        form.append(EditorMenus.node('p', label), input, Panels.row(EditorMenus.node('button', 'Ir', { className: 'primary', type: 'submit' })));
        this.show(title, form);
        input.select();
        return new Promise(resolve => {
            let result = null;
            form.onsubmit = event => { event.preventDefault(); result = input.valueAsNumber; this.close(); };
            this.onClose(() => resolve(result));
        });
    }

    picker(mode, initialRoute, initialName = '') {
        const form = EditorMenus.node('form');
        const filter = EditorMenus.node('input', '', { type: 'search', placeholder: 'Buscar en esta carpeta', maxLength: 100 });
        filter.setAttribute('aria-label', 'Buscar archivos en esta carpeta');
        const fileName = EditorMenus.node('input', '', { autocomplete: 'off', placeholder: 'Nombre con extensión', value: initialName, maxLength: 180 });
        const list = EditorMenus.node('div', '', { className: 'file-list' });
        const current = EditorMenus.node('output', 'Cargando carpeta…');
        const paging = Panels.row();
        const save = EditorMenus.node('button', mode === 'new' ? 'Crear archivo' : 'Guardar como', { type: 'submit', className: 'primary', disabled: true });
        const open = mode === 'open';
        const nameLabel = EditorMenus.node('label', 'Nombre y extensión');
        nameLabel.append(fileName);
        form.append(current, open ? Panels.row(filter, EditorMenus.node('button', 'Buscar', { type: 'submit' })) : nameLabel, list, paging);
        if (!open) form.append(Panels.row(save));
        this.show(open ? 'Abrir archivo de Mis datos' : mode === 'new' ? 'Nuevo archivo en Mis datos' : 'Guardar como en Mis datos', form);
        let route = initialRoute;
        let result = null;
        let pending = null;
        const finish = choice => { result = choice; this.close(); };
        const load = async (target, page = 1, folderPage = 1) => {
            pending?.abort();
            const operation = new AbortController();
            pending = operation;
            list.replaceChildren();
            paging.replaceChildren();
            save.disabled = true;
            current.textContent = 'Cargando carpeta…';
            try {
                const data = await EditorApi.browse(target, page, folderPage, open ? filter.value.trim() : '', operation.signal);
                if (pending !== operation || operation.signal.aborted) return;
                route = data.route;
                const crumbs = Array.isArray(data.breadcrumbs) ? data.breadcrumbs : [];
                current.textContent = crumbs.map(crumb => crumb.label || crumb.name || crumb.nombre || '').filter(Boolean).join(' / ') || 'Mis datos';
                const root = EditorMenus.node('button', 'Mis datos', { type: 'button' });
                root.onclick = () => { filter.value = ''; load(''); };
                list.append(root);
                const up = crumbs.at(-2);
                const upRoute = up?.route || up?.prefix || up?.Prefix;
                if (upRoute && upRoute !== route) {
                    const button = EditorMenus.node('button', '↑ Subir de carpeta', { type: 'button' });
                    button.onclick = () => { filter.value = ''; load(upRoute); };
                    list.append(button);
                }
                data.folders.forEach(folder => {
                    const button = EditorMenus.node('button', '▸ ' + folder.name, { type: 'button' });
                    button.onclick = () => { filter.value = ''; load(folder.route); };
                    list.append(button);
                });
                if (open) data.files.forEach(file => {
                    const button = EditorMenus.node('button', file.name, { type: 'button' });
                    button.onclick = () => finish({ key: file.key });
                    list.append(button);
                });
                const turn = (label, a, b) => {
                    const button = EditorMenus.node('button', label, { type: 'button' });
                    button.onclick = () => load(route, a, b);
                    paging.append(button);
                };
                if (folderPage > 1) turn('Carpetas anteriores', page, folderPage - 1);
                if (data.more_folders) turn('Más carpetas', page, folderPage + 1);
                if (open && page > 1) turn('Archivos anteriores', page - 1, folderPage);
                if (open && page < data.pages) turn('Más archivos', page + 1, folderPage);
                if (open && !data.files.length) list.append(EditorMenus.node('p', 'Esta página no contiene archivos de texto compatibles.'));
                save.disabled = false;
            } catch (error) {
                if (error.name !== 'AbortError') current.textContent = error.message;
            }
        };
        let valid = false;
        form.onsubmit = event => {
            event.preventDefault();
            if (open) { load(route); return; }
            if (!save.disabled && fileName.value.trim()) {
                valid = true;
                finish({ nombre: fileName.value.trim(), route });
            }
        };
        void load(route);
        return new Promise(resolve => {
            this.onClose(() => {
                pending?.abort();
                resolve(open || valid ? result : null);
            });
        });
    }

    static row(...items) {
        const line = EditorMenus.node('div', '', { className: 'row' });
        line.append(...items);
        return line;
    }
}

export { Panels };
