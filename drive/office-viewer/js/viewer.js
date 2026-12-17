import { OfficeDocument } from './document.js';

class OfficeViewer {
    constructor(doc) {
        this.doc = doc;
        this.target = doc.getElementById('viewer');
        this.status = doc.getElementById('status');
        this.workspace = doc.getElementById('workspace');
        this.picker = doc.getElementById('picker');
        this.details = doc.getElementById('details');
        this.download = doc.getElementById('download');
        this.release = new URL('../dist/' + doc.body.dataset.release + '/', import.meta.url);
        this.limits = JSON.parse(doc.body.dataset.limits);
        this.documentPolicy = new OfficeDocument(this.limits);
        this.route = '';
        this.bind();
        new ResizeObserver(() => {
            this.workspace.style.setProperty('--office-stage-height', Math.max(64, this.workspace.clientHeight - 42) + 'px');
        }).observe(this.workspace);
    }

    bind() {
        const find = id => this.doc.getElementById(id);
        find('open').onclick = () => this.choose();
        this.doc.addEventListener('click', event => {
            for (const menu of this.doc.querySelectorAll('.tool-menu[open]')) {
                if (!menu.contains(event.target) || event.target.closest('button,a')) menu.open = false;
            }
        });
        this.doc.addEventListener('keydown', event => {
            if (event.key !== 'Escape') return;
            this.doc.querySelectorAll('.tool-menu[open]').forEach(menu => { menu.open = false; });
        });
        find('close').onclick = () => this.reset();
        find('picker-close').onclick = () => this.picker.close();
        this.picker.addEventListener('close', () => this.browseRequest?.abort());
        find('details-close').onclick = () => this.details.close();
        find('properties').onclick = () => this.details.showModal();
        find('fullscreen').onclick = async () => {
            try {
                if (this.doc.fullscreenElement) await this.doc.exitFullscreen();
                else await this.doc.body.requestFullscreen();
            } catch {
                this.status.textContent = 'Pantalla completa indisponible en este navegador.';
            }
        };
        find('theme').onclick = event => {
            const light = this.doc.documentElement.dataset.theme !== 'light';
            this.doc.documentElement.dataset.theme = light ? 'light' : 'dark';
            event.target.setAttribute('aria-pressed', String(light));
            event.target.textContent = light ? 'Tema oscuro' : 'Tema claro';
        };
        find('search').onsubmit = event => {
            event.preventDefault();
            void this.browse(this.route, 1, 1, find('query').value);
        };
        window.addEventListener('pagehide', () => {
            this.browseRequest?.abort();
            this.reset();
        });
    }

    reset(message = 'Selecciona un archivo de Mis datos.') {
        this.request?.abort();
        this.request = null;
        this.viewer?.destroy();
        this.viewer = null;
        this.target.replaceChildren();
        if (this.details.open) this.details.close();
        this.download.hidden = true;
        this.download.removeAttribute('href');
        for (const id of ['file-menu', 'close', 'properties', 'fullscreen', 'navigation', 'reset-zoom', 'zoom-in', 'zoom-out', 'fit-width']) this.doc.getElementById(id).hidden = true;
        this.status.textContent = message;
    }

    async open(id) {
        if (!/^[1-9][0-9]{0,18}$/.test(id)) return;
        this.reset('Cargando documento…');
        this.doc.getElementById('file-menu').hidden = false;
        this.doc.getElementById('close').hidden = false;
        const request = new AbortController();
        this.request = request;
        const timeout = setTimeout(() => request.abort(new DOMException('Se agotó el tiempo de vista previa.', 'TimeoutError')), this.limits.timeout);
        const surface = this.target;
        // An outdated asynchronous mount owns only its detached element.
        const stage = this.doc.createElement('div');
        surface.replaceChildren(stage);
        try {
            const response = await fetch('api.php?' + new URLSearchParams({ action: 'source', id }), {
                signal: request.signal, redirect: 'error', cache: 'no-store'
            });
            const header = name => decodeURIComponent(response.headers.get('X-Office-' + name) || '');
            const key = header('Download-Key');
            if (key) {
                this.download.href = '../descargar_archivo.php?' + new URLSearchParams({ archivo: key });
                this.download.hidden = false;
            }
            if (!response.ok) {
                const messages = {
                    401: 'Inicia sesión para acceder al documento.',
                    413: 'El documento supera el tamaño de vista previa. Puedes descargar el original.',
                    415: 'Usa Abrir con en Mis datos para elegir un visor compatible.',
                    423: 'Desbloquea primero el documento en Mis datos.'
                };
                throw new Error(messages[response.status] ?? 'El documento no está disponible.');
            }
            const name = header('Name');
            const bytes = await this.documentPolicy.readBytes(response);
            const size = bytes.byteLength;
            const [shrimp, image, formats] = await Promise.all([
                import(new URL('shrimp/src/index.js', this.release)),
                import(new URL('shrimp/src/image.js', this.release)),
                fetch('formats.json', { signal: request.signal, redirect: 'error' }).then(result => result.json())
            ]);
            const result = await this.documentPolicy.check({
                bytes, name, formats, shrimp, sniffImage: image.sniffImage,
                mime: header('Mime').split(';')[0].trim().toLowerCase(), signal: request.signal
            });
            request.signal.throwIfAborted();
            this.status.textContent = 'Renderizando ' + name + '…';
            // Shrimp has its own scroll container. Leave room for its in-format controls.
            const height = 'var(--office-stage-height, 45vh)';
            const viewer = await shrimp.mount(stage, result.bytes, {
                format: result.format, height,
                useWorker: true,
                embedpdfUrl: new URL('pdfium/index.js', this.release).href,
                pdfiumWasmUrl: new URL('pdfium/pdfium.wasm', this.release).href
            });
            if (this.request !== request || request.signal.aborted) {
                viewer.destroy();
                request.signal.throwIfAborted();
                return;
            }
            this.viewer = viewer;
            this.renderProperties(name, result.format, size);
            this.bindNavigation(viewer);
            this.status.textContent = name;
            this.doc.getElementById('fullscreen').hidden = !this.doc.fullscreenEnabled;
        } catch (error) {
            if (this.request !== request) return;
            stage.remove();
            const message = request.signal.reason?.name === 'TimeoutError'
                ? request.signal.reason.message : error.message;
            this.status.textContent = message?.startsWith('ShrimpDocViewer.mount')
                ? 'El motor no pudo representar el documento. Puede estar dañado, cifrado o usar funciones no compatibles.'
                : message || 'No se pudo abrir el documento.';
        } finally {
            clearTimeout(timeout);
        }
    }

    bindNavigation(viewer) {
        const find = id => this.doc.getElementById(id);
        const zoom = find('reset-zoom');
        zoom.hidden = typeof viewer.setZoom !== 'function';
        zoom.onclick = () => viewer.setZoom(1);
        for (const [id, method] of [['zoom-in', 'zoomIn'], ['zoom-out', 'zoomOut'], ['fit-width', 'fitWidth']]) {
            const button = find(id);
            button.hidden = typeof viewer[method] !== 'function';
            button.onclick = () => viewer[method]();
        }

        // Paged frontends expose placeholders in 0.5.0. Slides expose goTo().
        const slides = typeof viewer.goTo === 'function';
        const pages = slides ? viewer.slideCount : viewer.pageEls?.length;
        if (!(pages > 1)) return;
        const field = find('page-number');
        field.value = '1';
        field.max = String(pages);
        const navigate = target => {
            const page = Math.max(1, Math.min(pages, Math.trunc(target || 1)));
            field.value = String(page);
            if (slides) viewer.goTo(page - 1);
            else viewer.pageEls[page - 1].scrollIntoView({ block: 'start', inline: 'nearest' });
        };
        const nav = find('navigation');
        nav.onsubmit = event => { event.preventDefault(); navigate(field.valueAsNumber); };
        find('first-page').onclick = () => navigate(1);
        find('previous-page').onclick = () => navigate(field.valueAsNumber - 1);
        find('next-page').onclick = () => navigate(field.valueAsNumber + 1);
        find('last-page').onclick = () => navigate(pages);
        nav.hidden = false;
    }

    renderProperties(name, format, size) {
        const metadata = this.doc.getElementById('metadata');
        metadata.replaceChildren();
        for (const [label, value] of [
            ['Nombre', name], ['Formato', format.toUpperCase()],
            ['Tamaño', new Intl.NumberFormat('es-MX').format(size) + ' bytes']
        ]) {
            const field = this.doc.createElement('dt');
            field.textContent = label;
            const description = this.doc.createElement('dd');
            description.textContent = value;
            metadata.append(field, description);
        }
        this.doc.getElementById('properties').hidden = false;
    }

    choose() {
        this.picker.showModal();
        void this.browse(this.route, 1, 1, this.doc.getElementById('query').value);
    }

    button(label, action) {
        const button = this.doc.createElement('button');
        button.textContent = label;
        button.type = 'button';
        button.onclick = action;
        return button;
    }

    async browse(route, page = 1, folderPage = 1, search = '') {
        this.browseRequest?.abort();
        const request = new AbortController();
        this.browseRequest = request;
        const entries = this.doc.getElementById('entries');
        const crumbs = this.doc.getElementById('breadcrumbs');
        const pages = this.doc.getElementById('pages');
        entries.textContent = 'Cargando…';
        crumbs.replaceChildren();
        pages.replaceChildren();
        try {
            const response = await fetch('api.php?' + new URLSearchParams({
                action: 'browse', route, page, folder_page: folderPage, search
            }), { signal: request.signal, redirect: 'error', cache: 'no-store' });
            if (!response.ok) throw new Error('No se pudo consultar Mis datos.');
            const files = await response.json();
            request.signal.throwIfAborted();
            this.route = files.route;
            const navigate = path => {
                this.doc.getElementById('query').value = '';
                void this.browse(path);
            };
            crumbs.append(this.button('Inicio', () => navigate('')));
            for (const crumb of files.breadcrumbs) {
                if (crumb.route) crumbs.append(this.button(crumb.label, () => navigate(crumb.route)));
            }
            entries.replaceChildren();
            for (const folder of files.folders) entries.append(this.button('Carpeta · ' + folder.name, () => navigate(folder.route)));
            for (const file of files.files) entries.append(this.button(file.name, () => {
                this.picker.close();
                void this.open(file.id);
            }));
            if (!entries.childNodes.length) entries.textContent = 'Sin documentos compatibles en esta página.';
            if (page > 1) pages.append(this.button('Archivos anteriores', () => this.browse(route, page - 1, folderPage, search)));
            if (page < files.pages) pages.append(this.button('Más archivos', () => this.browse(route, page + 1, folderPage, search)));
            if (folderPage > 1) pages.append(this.button('Carpetas anteriores', () => this.browse(route, page, folderPage - 1, search)));
            if (files.more_folders) pages.append(this.button('Más carpetas', () => this.browse(route, page, folderPage + 1, search)));
        } catch {
            if (!request.signal.aborted) entries.textContent = 'No se pudo consultar Mis datos.';
        }
    }
}

const app = new OfficeViewer(document);
if (Number(document.body.dataset.fileId) > 0) void app.open(document.body.dataset.fileId);
