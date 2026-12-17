/* File -> type -> application -> window instance orchestration for ArcadeCloud OS. */
class ArcadeCloudFileApplicationService {
  constructor(win, doc, runtime) {
    this.window = win;
    this.document = doc;
    this.runtime = runtime;
    this.manager = runtime?.manager || win.ArcadeCloudWindowManager;
    this.instances = new Map();
    this.mediaPlaying = null;
  }

  registerApplications() {
    const definitions = [
      ['image', 'Visor de imágenes', 'fa-file-image', ['image/*'], ['jpg','jpeg','png','gif','webp','bmp','avif','tif','tiff','svg']],
      ['image-editor', 'ArcadeCloud Image Editor', 'fa-file-image', ['image/jpeg','image/png','image/webp','image/gif','image/bmp','image/avif'], ['jpg','jpeg','png','webp','gif','bmp','avif']],
      ['mail-file', 'Esforzados Mail Cloud', 'fa-envelope', ['message/rfc822'], ['eml']],
      ['pdf', 'Visor PDF', 'fa-file-pdf', ['application/pdf'], ['pdf']],
      ['text', 'Esforzados Text Editor', 'fa-file-lines', ['text/*','application/json','application/xml','application/javascript','application/x-javascript','application/yaml','application/x-yaml'], ['txt','md','markdown','html','htm','css','js','json','csv','sql','php','py','srt','vtt','log','xml','yaml','yml']],
      ['text-preview', 'Visor de texto', 'fa-eye', ['text/*','application/json','application/xml','application/javascript','application/x-javascript','application/yaml','application/x-yaml'], ['txt','md','markdown','html','htm','css','js','json','csv','sql','php','py','srt','vtt','log','xml','yaml','yml']],
      ['audio', 'Reproductor de audio', 'fa-file-audio', ['audio/*'], ['mp3','wav','ogg','opus','m4a','aac','flac','amr']],
      ['video', 'Reproductor de video', 'fa-file-video', ['video/*'], ['mp4','webm','mov','avi','mkv','m4v','mpeg','mpg']],
      ['office', 'Office', 'fa-file-word', [
        'application/msword','application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/vnd.ms-excel','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'application/vnd.ms-powerpoint','application/vnd.openxmlformats-officedocument.presentationml.presentation',
        'application/vnd.oasis.opendocument.text','application/vnd.oasis.opendocument.spreadsheet','application/vnd.oasis.opendocument.presentation','application/rtf','text/rtf'
      ], ['doc','docx','odt','rtf','xls','xlsx','ods','ppt','pptx','odp']]
    ];
    definitions.forEach(([appId,title,icon,supportedTypes,supportedExtensions]) => {
      this.manager.registerApp(appId, { appId, title, icon, multiInstance: appId !== 'text', lifecycle: 'dynamic', supportedTypes, supportedExtensions });
    });
    const context = this.document.getElementById?.('fileContextMenu');
    if (context?.dataset.officeFormats) {
      const formats = JSON.parse(context.dataset.officeFormats);
      this.manager.registerApp('office-viewer', {
        appId: 'office-viewer', title: 'Esforzados Office Viewer', description: 'Visor de documentos',
        icon: 'fa-file-invoice', iconUrl: 'office-viewer/assets/document.svg',
        multiInstance: true, lifecycle: 'dynamic', readOnly: true, iframe: true, available: true,
        priority: 1, maxWindows: Number(context.dataset.officeWindows) || 4,
        supportedExtensions: Object.keys(formats), formats
      });
      if (/^[1-9][0-9]{0,18}$/.test(context.dataset.officeFile)) {
        this.window.addEventListener('DOMContentLoaded', () => this.openOfficeViewer({
          fileId: context.dataset.officeFile, name: 'Documento', key: ''
        }), { once: true });
      }
    }
    this.manager.registerCloseGuard?.('text', record => this.confirmTextEditorClose(record));
    this.document.addEventListener?.('click', event => {
      const launcher = event.target.closest?.('[data-text-editor-open], [data-office-viewer-open]');
      if (!launcher) return;
      event.preventDefault();
      this.window.ArcadeCloudOsShell?.closeLauncher();
      if (launcher.hasAttribute('data-office-viewer-open')) this.openOfficeViewer();
      else this.openTextEditor();
    });
  }

  fileFromEntry(entry) {
    const data = entry?.dataset || {};
    const rawFileId = String(data.fileId || '').trim();
    return {
      fileId: /^\d+$/.test(rawFileId) && Number(rawFileId) > 0 ? rawFileId : '', name: String(data.name || 'Archivo'),
      key: String(data.key || ''), mime: String(data.mime || '').toLowerCase().split(';')[0],
      extension: String(data.ext || '').toLowerCase(), openUrl: String(data.openUrl || ''),
      editUrl: String(data.editUrl || ''), officeUrl: String(data.officeUrl || ''),
      downloadUrl: String(data.downloadUrl || ''), wallpaperUrl: String(data.wallpaperUrl || ''),
      route: String(entry?.closest?.('.os-explorer-live')?.dataset?.explorerRoute || ''),
      updatedAt: String(data.updatedAt || ''), locked: data.locked === '1'
    };
  }

  supports(definition, file) {
    if (!definition || !file || file.locked) return false;
    if (definition.appId === 'office-viewer') {
      const ext = String(file.extension || '').toLowerCase();
      const types = Object.hasOwn(definition.formats, ext) ? definition.formats[ext] : null;
      const mime = String(file.mime || '').toLowerCase().split(';')[0].trim();
      return Boolean(types && /^[1-9][0-9]{0,18}$/.test(file.fileId)
        && (!mime || ['application/octet-stream', 'binary/octet-stream'].includes(mime)
          || (mime === 'application/zip' && /^(docx|xlsx|pptx|odt|ods|odp)$/.test(ext))
          || types.includes(mime)));
    }
    if (definition.appId === 'image-editor' && !file.key) return false;
    if (definition.appId === 'office' && !file.officeUrl) return false;
    if (definition.appId === 'text') return Boolean(file.editUrl && file.key);
    if (definition.appId === 'text-preview' && !file.openUrl) return false;
    if (definition.appId !== 'office' && !file.openUrl && !file.editUrl) return false;
    const mime = String(file.mime || '').toLowerCase();
    if (definition.appId === 'mail-file') {
      return /^[1-9][0-9]{0,18}$/.test(file.fileId) && (file.extension === 'eml' || mime === 'message/rfc822');
    }
    const reliableMime = mime && mime !== 'application/octet-stream' && mime !== 'binary/octet-stream';
    const mimeMatch = reliableMime && (definition.supportedTypes || []).some(type => type.endsWith('/*') ? mime.startsWith(type.slice(0, -1)) : mime === type);
    if (reliableMime) return Boolean(mimeMatch);
    return (definition.supportedExtensions || []).includes(String(file.extension || '').toLowerCase());
  }

  applicationsFor(file) {
    return [...this.manager.apps.entries()].map(([appId, definition]) => ({ appId, ...definition }))
      .filter(definition => this.supports(definition, file));
  }

  defaultApplication(file) {
    const apps = this.applicationsFor(file);
    const prioritized = apps.filter(app => Number.isFinite(app.priority)).sort((a, b) => a.priority - b.priority);
    const order = ['mail-file', ...prioritized.map(app => app.appId), 'image','pdf','text','audio','video','office'];
    return order.map(id => apps.find(app => app.appId === id)).find(Boolean) || apps[0] || null;
  }

  identity(appId, file) {
    return `${appId}:${file.fileId ? `id:${file.fileId}` : `key:${file.key}`}`;
  }

  openFile(fileOrEntry, options = {}) {
    const file = fileOrEntry?.dataset ? this.fileFromEntry(fileOrEntry) : { ...fileOrEntry };
    const application = options.appId
      ? this.applicationsFor(file).find(app => app.appId === options.appId)
      : this.defaultApplication(file);
    if (!application) throw new Error('Este archivo no tiene una aplicación compatible disponible.');
    if (application.appId === 'text') return this.openTextEditor(file);
    if (application.appId === 'office-viewer') return this.openOfficeViewer(file);
    const identity = this.identity(application.appId, file);
    const existingId = this.instances.get(identity);
    const existing = existingId && this.manager.record(existingId);
    if (existing && options.forceNew !== true) { this.manager.open(existing.id); return existing; }
    if (application.appId === 'office') {
      const opened = this.window.open(file.officeUrl, '_blank');
      if (opened) opened.opener = null;
      else throw new Error('El navegador bloqueó la nueva pestaña de Office.');
      return null;
    }
    if (['audio', 'video'].includes(application.appId) && this.window.ArcadeCloudMediaCloud?.open) {
      this.window.ArcadeCloudMediaCloud.open(file, {
        type: application.appId,
        route: String(file.route || options.route || '')
      });
      return null;
    }
    return this.createInstance(application, file, identity);
  }

  openOfficeViewer(file = { name: '', fileId: '', key: '' }) {
    const application = this.manager.apps.get('office-viewer');
    if (!application) return null;
    const identity = this.identity(application.appId, file);
    const existing = this.manager.record(this.instances.get(identity));
    if (existing) { this.manager.open(existing.id); return existing; }
    const memory = this.window.navigator?.deviceMemory;
    const maxOpen = memory && memory <= 2 ? Math.min(2, application.maxWindows) : application.maxWindows;
    const count = [...this.instances.keys()].filter(key => key.startsWith('office-viewer:')).length;
    if (count >= maxOpen) {
      this.window.ArcadeCloudOsShell?.notify('Cierra un visor de documentos para abrir otro.', 'warning');
      return null;
    }
    return this.createInstance(application, file, identity);
  }

  openTextEditor(file = null) {
    const existing = this.manager.record(this.instances.get('text'));
    if (existing) {
      this.manager.open(existing.id);
      if (file?.key) {
        const bridge = existing.state.editorBridge;
        if (bridge?.ready) bridge.send('open', { key: file.key });
        else if (bridge) {
          bridge.queue.add(file.key);
          if (bridge.queue.size > 6) bridge.queue.delete(bridge.queue.values().next().value);
        }
      }
      return existing;
    }
    return this.createInstance(this.manager.apps.get('text'), file || {
      name: 'Esforzados Text Editor', fileId: '', key: '', route: this.runtime?.root || ''
    }, 'text');
  }

  bindTextEditor(record, viewer) {
    const origin = this.window.location.origin;
    const type = 'arcadecloud:text-editor';
    const send = (action, data = {}) => viewer.contentWindow?.postMessage({
      type, version: 1, windowId: record.id, action, ...data
    }, origin);
    const bridge = { send, ready: false, dirty: false, saving: false, queue: new Set(), pending: null };
    record.state.editorBridge = bridge;
    const receive = event => {
      const data = event.data;
      if (event.origin !== origin || event.source !== viewer.contentWindow || data?.type !== type
          || data.version !== 1 || data.windowId !== record.id) return;
      switch (data.action) {
        case 'ready':
          bridge.ready = true;
          bridge.queue.forEach(key => send('open', { key }));
          bridge.queue.clear();
          break;
        case 'state':
          if (typeof data.dirty === 'boolean' && typeof data.saving === 'boolean') {
            bridge.dirty = data.dirty;
            bridge.saving = data.saving;
          }
          break;
        case 'saved':
          if (!bridge.ready || typeof data.route !== 'string' || typeof data.key !== 'string'
              || data.route.length > 1024 || !data.route.endsWith('/') || data.key.length > 1024
              || !data.key.startsWith(data.route) || !/^[1-9][0-9]{0,18}$/.test(data.fileId)) break;
          this.document.dispatchEvent(new CustomEvent('drive:storage-changed', {
            detail: { route: data.route, fileId: data.fileId, items: [data.key], operation: 'save' }
          }));
          break;
        case 'exit':
          if (bridge.ready) void this.manager.requestClose(record.id);
          break;
        case 'close-result':
          if (bridge.pending && data.requestId === bridge.pending.id && typeof data.allowed === 'boolean') {
            bridge.pending.finish(data.allowed);
          }
          break;
      }
    };
    this.window.addEventListener('message', receive);
    this.manager.addCleanup(record.id, () => {
      this.window.removeEventListener('message', receive);
      bridge.pending?.finish(false);
    });
  }

  confirmTextEditorClose(record) {
    const bridge = record.state.editorBridge;
    if (!bridge?.ready) return true;
    if (bridge.pending || bridge.saving) return false;
    return new Promise(resolve => {
      const id = this.window.crypto.randomUUID();
      const finish = allowed => {
        this.window.clearTimeout(timer);
        bridge.pending = null;
        resolve(allowed);
      };
      const timer = this.window.setTimeout(() => finish(false), 120000);
      bridge.pending = { id, finish };
      bridge.send('confirm-close', { requestId: id });
    });
  }

  createInstance(application, file, identity) {
    const element = this.document.createElement('section');
    element.className = `os-window os-document-window os-${application.appId}-window`;
    const title = application.appId === 'office-viewer'
      ? [application.title, file.name].filter(Boolean).join(' · ')
      : application.appId === 'text' ? application.title : file.name;
    element.dataset.windowTitle = title;
    element.dataset.dynamicWindow = '1';
    element.dataset.fileId = file.fileId;
    element.dataset.fileKey = file.key;
    element.innerHTML = '<div class="os-window-titlebar" data-window-drag-handle><div class="os-window-title"><i class="fas"></i><span></span></div><div class="os-window-controls"><button type="button" data-window-minimize aria-label="Minimizar"><i class="fas fa-minus"></i></button><button type="button" data-window-maximize aria-label="Maximizar"><i class="far fa-square"></i></button><button type="button" data-window-close aria-label="Cerrar"><i class="fas fa-xmark"></i></button></div></div><div class="os-window-body os-viewer-body"><div class="os-viewer-loading">Cargando…</div></div><div class="os-statusbar"><span></span><span>ArcadeCloud OS</span></div>';
    element.querySelector('.os-window-title i').className = `fas ${application.icon}`;
    element.querySelector('.os-window-title span').textContent = title;
    element.querySelector('.os-statusbar span').textContent = application.title;
    (this.document.getElementById('osDesktop') || this.document.body).append(element);
    const state = { file: { ...file }, application: application.appId, unavailable: false };
    const record = this.manager.register(element, application.appId, state);
    this.instances.set(identity, record.id);
    this.runtime.bindWindowChrome(element);
    const unsubscribe = this.runtime.bus.on('filesystem:changed', event => this.onFilesystemChanged(record.id, event.detail || {}));
    this.manager.addCleanup(record.id, () => { unsubscribe(); if (this.instances.get(identity) === record.id) this.instances.delete(identity); });
    this.render(record);
    this.manager.open(record.id);
    return record;
  }

  render(record) {
    const { file, application } = record.state;
    const body = record.element.querySelector('.os-viewer-body');
    const content = this.document.createElement('div');
    content.className = 'os-viewer-content';
    let viewer;
    const source = application === 'office-viewer'
      ? 'office-viewer/index.php?' + new URLSearchParams({ file_id: file.fileId })
      : application === 'text'
      ? 'text-editor/index.php?' + new URLSearchParams({ archivo: file.key, ruta: file.route || '', ventana: record.id })
      : application === 'pdf' && file.key
      ? 'ver_pdf.php?archivo=' + encodeURIComponent(file.key)
      : application === 'image-editor' ? 'image-editor/index.php?key=' + encodeURIComponent(file.key)
      : application === 'mail-file' ? 'mail/index.php?archivo=' + encodeURIComponent(file.fileId)
      : file.openUrl;
    let imagePreviewUrl = '';
    if (application === 'image') {
      imagePreviewUrl = 'thumb.php?key=' + encodeURIComponent(String(file.key || '')) + '&scale=50&fit=contain';
      viewer = this.document.createElement('img'); viewer.className = 'os-viewer-image'; viewer.alt = file.name;
    } else if (application === 'audio' || application === 'video') {
      viewer = this.document.createElement(application); viewer.className = `os-viewer-${application}`; viewer.controls = true; viewer.preload = 'metadata';
      if (application === 'video') viewer.playsInline = true;
      const playing = () => { if (this.mediaPlaying && this.mediaPlaying !== viewer) this.mediaPlaying.pause(); this.mediaPlaying = viewer; };
      viewer.addEventListener('play', playing);
      this.manager.addCleanup(record.id, () => { viewer.removeEventListener('play', playing); if (this.mediaPlaying === viewer) this.mediaPlaying = null; });
    } else {
      viewer = this.document.createElement('iframe'); viewer.className = 'os-viewer-frame'; viewer.title = `${application === 'text' ? 'Editor' : 'Visor'} de ${file.name}`;
    }
    const loaded = () => body.classList.remove('is-loading');
    const failed = () => this.showError(record, 'No se pudo cargar el archivo.');
    viewer.addEventListener('load', loaded);
    if (application === 'audio' || application === 'video') viewer.addEventListener('loadedmetadata', loaded, { once: true });
    viewer.addEventListener('error', failed);
    if (application === 'text') {
      viewer.title = 'Esforzados Text Editor';
      viewer.setAttribute('sandbox', 'allow-scripts allow-same-origin allow-forms allow-downloads');
      viewer.setAttribute('allow', 'fullscreen; clipboard-read; clipboard-write');
      viewer.setAttribute('allowfullscreen', '');
      viewer.setAttribute('referrerpolicy', 'no-referrer');
      record.element.querySelector('.os-statusbar').remove();
      this.bindTextEditor(record, viewer);
    }
    if (application === 'office-viewer') {
      viewer.title = 'Esforzados Office Viewer';
      viewer.setAttribute('sandbox', 'allow-scripts allow-same-origin allow-downloads');
      viewer.setAttribute('allowfullscreen', '');
      viewer.setAttribute('referrerpolicy', 'no-referrer');
      record.element.querySelector('.os-statusbar').remove();
    }
    if (application === 'text-preview') viewer.setAttribute('sandbox', '');
    if (application === 'image-editor') {
      viewer.setAttribute('sandbox', 'allow-scripts allow-same-origin allow-modals');
      viewer.setAttribute('referrerpolicy', 'no-referrer');
      const onEditorState = event => {
        if (event.origin !== this.window.location.origin || event.source !== viewer.contentWindow) return;
        const message = event.data;
        if (!message || message.type !== 'arcadecloud:image-editor:state' || message.version !== 1 || !['ready','error'].includes(message.state)) return;
        const status = record.element.querySelector('.os-statusbar > span:nth-child(2)');
        if (status) status.textContent = message.state === 'ready' ? 'Imagen original cargada' : 'Imagen no disponible';
      };
      this.window.addEventListener('message', onEditorState);
      this.manager.addCleanup(record.id, () => this.window.removeEventListener('message', onEditorState));
    }
    viewer.src = application === 'image' ? imagePreviewUrl : source; content.append(viewer); body.replaceChildren(content); body.classList.add('is-loading');
    if (application === 'text' || application === 'office-viewer') return;
    const toolbar = this.document.createElement('div'); toolbar.className = 'os-viewer-toolbar';
    if (application === 'pdf' && file.key) {
      toolbar.append(this.actionLink(source, 'fa-arrow-up-right-from-square', 'Abrir en pestaña nueva', false));
    }
    if (file.downloadUrl) toolbar.append(this.actionLink(file.downloadUrl, 'fa-download', 'Descargar', true));
    if (application === 'image' && this.applicationsFor(file).some(app => app.appId === 'image-editor')) {
      const edit = this.document.createElement('button');
      edit.type = 'button';
      edit.textContent = 'Abrir editor de imágenes';
      edit.addEventListener('click', () => this.openFile(file, { appId: 'image-editor' }));
      toolbar.append(edit);
    }
    if (application === 'image' && file.openUrl) {
      const full = this.document.createElement('button');
      full.type = 'button';
      full.title = 'Cambiar calidad de imagen';
      full.setAttribute('aria-label', 'Cambiar calidad de imagen');
      full.innerHTML = '<i class="fas fa-expand"></i><span>Ver completa</span>';
      full.dataset.fullImage = '0';
      full.addEventListener('click', () => {
        const showingFull = full.dataset.fullImage === '1';
        viewer.src = showingFull ? imagePreviewUrl : file.openUrl;
        full.dataset.fullImage = showingFull ? '0' : '1';
        full.querySelector('span').textContent = showingFull ? 'Ver completa' : 'Vista 50%';
        full.querySelector('i').className = showingFull ? 'fas fa-expand' : 'fas fa-compress';
        body.classList.add('is-loading');
      });
      toolbar.append(full);
    }
    if (application === 'image' && file.key) {
      let angle = 0;
      const rotateButton = (direction, label, symbol) => {
        const button = this.document.createElement('button');
        button.type = 'button';
        button.title = label;
        button.innerHTML = '<i class="fas ' + symbol + '"></i><span>' + label + '</span>';
        button.addEventListener('click', () => {
          angle = (angle + direction + 360) % 360;
          viewer.style.transform = 'rotate(' + angle + 'deg)';
          save.disabled = angle === 0;
        });
        toolbar.append(button);
      };
      const save = this.document.createElement('button');
      save.type = 'button';
      save.title = 'Guardar rotación en el archivo original';
      save.innerHTML = '<i class="fas fa-floppy-disk"></i><span>Guardar rotación</span>';
      save.disabled = true;
      rotateButton(-90, 'Girar izquierda', 'fa-rotate-left');
      rotateButton(90, 'Girar derecha', 'fa-rotate-right');
      save.addEventListener('click', async () => {
        const signedAngle = angle === 270 ? -90 : angle;
        const steps = [signedAngle];
        save.disabled = true;
        const previous = save.innerHTML;
        save.textContent = 'Guardando…';
        try {
          for (const degrees of steps) {
            const payload = new URLSearchParams({ key: String(file.key), degrees: String(degrees) });
            const response = await this.window.fetch('image-rotate.php', {
              method: 'POST', credentials: 'same-origin', cache: 'no-store',
              headers: {
                'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                'X-Drive-CSRF': String(this.window.DRIVE_UPLOAD_CSRF || '')
              },
              body: payload.toString()
            });
            const json = await response.json();
            if (!response.ok || !json.ok) throw new Error(json.error || 'No se pudo guardar la rotación.');
          }
          angle = 0;
          viewer.style.transform = '';
          const stamp = Date.now();
          imagePreviewUrl = 'thumb.php?key=' + encodeURIComponent(String(file.key)) + '&scale=50&fit=contain&v=' + stamp;
          viewer.src = imagePreviewUrl;
          this.document.dispatchEvent(new CustomEvent('drive:storage-changed', { detail: { route: file.route || '', fileId: file.fileId, operation: 'image-rotate' } }));
          this.window.BackgroundTaskCenter?.notify?.('Rotación guardada en la imagen original.', 'success');
        } catch (error) {
          this.window.alert(error.message || 'No se pudo guardar la rotación.');
        } finally {
          save.innerHTML = previous;
          save.disabled = angle === 0;
        }
      });
      toolbar.append(save);
    }
    if (application === 'image' && file.wallpaperUrl) {
      const wallpaper = this.document.createElement('button'); wallpaper.type = 'button'; wallpaper.title = 'Usar como fondo'; wallpaper.setAttribute('aria-label', 'Usar como fondo'); wallpaper.innerHTML = '<i class="fas fa-panorama"></i><span>Usar como fondo</span>';
      wallpaper.addEventListener('click', () => this.window.ArcadeCloudOsAppearance?.setWallpaper(file.wallpaperUrl, file.name)); toolbar.append(wallpaper);
    }
    if (toolbar.children.length) {
      if (application === 'image' || application === 'image-editor' || application === 'text' || application === 'pdf') {
        toolbar.classList.add('os-viewer-toolbar-bottom');
        const status = record.element.querySelector('.os-statusbar');
        if (status) status.append(toolbar);
        else body.append(toolbar);
      } else {
        body.prepend(toolbar);
      }
    }
    if (application === 'image') {
      this.window.ArcadeCloudImageWindowFit?.bind(this.window, record.element, viewer, this.manager, record);
    }
  }

  actionLink(url, icon, label, download) {
    const link = this.document.createElement('a'); link.href = url; link.title = label; link.setAttribute('aria-label', label); if (download) link.setAttribute('download', '');
    link.innerHTML = `<i class="fas ${icon}"></i><span></span>`; link.querySelector('span').textContent = label; return link;
  }

  affected(file, detail) {
    if (file.fileId && String(detail.fileId || detail.file_id || '') === file.fileId) return true;
    return (detail.items || []).map(String).includes(String(file.key || ''));
  }

  onFilesystemChanged(windowId, detail) {
    const record = this.manager.record(windowId);
    if (!record || record.app === 'text' || !this.affected(record.state.file, detail)) return;
    if (record.app === 'office-viewer') {
      if (/delete/.test(String(detail.operation || ''))) this.manager.close(record.id);
      return;
    }
    if (/delete/.test(String(detail.operation || ''))) {
      record.state.unavailable = true;
      this.showError(record, 'Este archivo ya no está disponible.');
      return;
    }
    if (/rename/.test(String(detail.operation || ''))) {
      const nextName = String(detail.name || detail.newName || detail.result?.name || '');
      if (nextName) { record.state.file.name = nextName; this.manager.setTitle(record.id, nextName); }
    }
    if (/modify|update|save/.test(String(detail.operation || ''))) record.element.querySelector('.os-statusbar > span:nth-child(2)').textContent = 'El archivo cambió; vuelve a abrirlo para actualizar.';
  }

  showError(record, message) {
    const body = record.element.querySelector('.os-viewer-body');
    body.classList.remove('is-loading'); body.replaceChildren();
    const error = this.document.createElement('div'); error.className = 'os-viewer-error'; error.innerHTML = '<i class="fas fa-triangle-exclamation"></i><p></p>';
    error.querySelector('p').textContent = message; body.append(error);
  }

  chooseApplication(fileOrEntry) {
    const file = fileOrEntry?.dataset ? this.fileFromEntry(fileOrEntry) : { ...fileOrEntry };
    const apps = this.applicationsFor(file);
    if (apps.length < 2) return Promise.resolve(null);
    return new Promise(resolve => {
      const overlay = this.document.createElement('div'); overlay.className = 'os-decision-overlay';
      const dialog = this.document.createElement('section'); dialog.className = 'os-decision-dialog os-open-with-dialog'; dialog.setAttribute('role', 'dialog'); dialog.setAttribute('aria-modal', 'true');
      dialog.innerHTML = '<header><h2>Abrir con</h2></header><div class="os-decision-body"><p data-file-name></p><div class="os-open-with-apps"></div></div><footer><button type="button" data-cancel>Cancelar</button></footer>';
      dialog.querySelector('[data-file-name]').textContent = file.name;
      const list = dialog.querySelector('.os-open-with-apps');
      apps.forEach(app => { const button = this.document.createElement('button'); button.type = 'button'; button.dataset.appId = app.appId; button.innerHTML = `<i class="fas ${app.icon}"></i><span></span>`; button.querySelector('span').textContent = app.title; list.append(button); });
      overlay.append(dialog); this.document.body.append(overlay);
      const finish = appId => { this.document.removeEventListener('keydown', onKey); overlay.remove(); resolve(appId); };
      const onKey = event => { if (event.key === 'Escape') finish(null); };
      overlay.addEventListener('click', event => { const button = event.target.closest?.('[data-app-id]'); if (button) finish(button.dataset.appId); else if (event.target === overlay || event.target.closest?.('[data-cancel]')) finish(null); });
      this.document.addEventListener('keydown', onKey); list.querySelector('button')?.focus();
    });
  }
}

if (typeof module !== 'undefined') module.exports = { ArcadeCloudFileApplicationService };
if (typeof window !== 'undefined' && window.ArcadeCloudDesktop) {
  window.ArcadeCloudFileApplications = new ArcadeCloudFileApplicationService(window, document, window.ArcadeCloudDesktop);
  window.ArcadeCloudFileApplications.registerApplications();
}
