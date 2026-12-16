class ArcadeCloudOsFolderActions {
  constructor(win, doc) {
    this.window = win;
    this.document = doc;
    this.context = doc.getElementById('folderContextMenu');
    this.contextName = doc.getElementById('folderContextName');
    this.current = this.normalizeFolder(
      win.ARCADECLOUD_OS_CURRENT_FOLDER || {}
    );
    this.activeFolder = null;
    this.pendingMove = null;
  }

  init() {
    this.ensureTextractAction();
    this.ensureDetailsDialog();
    this.bindFolderEntries();
    this.bindCurrentFolderToolbar();
    this.bindBlankAreaContext();
    this.bindContextMenu();
    this.bindMutationEvents();
    this.bindContextClick();
    return this;
  }

  ensureTextractAction() {
    if (!this.context || this.context.querySelector('[data-folder-action="extract-text"]')) return;
    const button = this.document.createElement('button');
    button.type = 'button';
    button.dataset.folderAction = 'extract-text';
    button.innerHTML = '<i class="fas fa-file-lines"></i>Extraer texto de documentos';

    const sync = this.context.querySelector('[data-folder-action="sync"]');
    if (sync) sync.after(button);
    else this.context.appendChild(button);
  }

  ensureDetailsDialog() {
    if (!this.context || this.context.querySelector('[data-folder-action="details"]')) return;
    const action = this.document.createElement('button');
    action.type = 'button';
    action.dataset.folderAction = 'details';
    action.innerHTML = '<i class="fas fa-circle-info"></i>Detalles de la carpeta';
    this.context.querySelector('[data-folder-action="open-new"]')?.after(action);

    if (this.document.getElementById('osFolderDetailsDialog')) return;
    const dialog = this.document.createElement('dialog');
    dialog.id = 'osFolderDetailsDialog';
    dialog.setAttribute('aria-label', 'Detalles de la carpeta');
    dialog.style.cssText = 'max-width:min(520px,calc(100vw - 24px));width:100%;border:1px solid #718096;border-radius:12px;padding:20px;color:#182333;background:#fff;box-shadow:0 14px 50px #0005;overflow-wrap:anywhere';
    const heading = this.document.createElement('h3');
    heading.textContent = 'Detalles de la carpeta';
    heading.style.margin = '0 0 12px';
    const path = this.document.createElement('p');
    path.dataset.folderDetailsPath = '1';
    const message = this.document.createElement('p');
    message.dataset.folderDetailsMessage = '1';
    message.setAttribute('role', 'status');
    const buttons = this.document.createElement('div');
    buttons.style.cssText = 'display:flex;flex-wrap:wrap;gap:10px;justify-content:flex-end';
    const generate = this.document.createElement('button');
    generate.type = 'button';
    generate.textContent = 'Crear o actualizar detalle.json';
    generate.style.cssText = 'padding:10px;border:0;border-radius:8px;background:#155e75;color:white;cursor:pointer';
    const close = this.document.createElement('button');
    close.type = 'button';
    close.textContent = 'Cerrar';
    close.style.cssText = 'padding:10px;border:1px solid #aaa;border-radius:8px;background:#eee;color:#111;cursor:pointer';
    close.addEventListener('click', () => dialog.close());
    generate.addEventListener('click', () => this.generateDetails(dialog, generate));
    buttons.append(generate, close);
    dialog.append(heading, path, message, buttons);
    this.document.body.append(dialog);
  }

  showDetails(folder) {
    const dialog = this.document.getElementById('osFolderDetailsDialog');
    if (!dialog) return;
    this.detailsFolder = folder;
    dialog.querySelector('[data-folder-details-path]').textContent = 'Carpeta: ' + folder.name;
    dialog.querySelector('[data-folder-details-message]').textContent =
      'Genera una lista JSON de los archivos de esta carpeta, sin subcarpetas ni claves internas.';
    if (!dialog.open) dialog.showModal();
  }

  async generateDetails(dialog, button) {
    if (!this.detailsFolder) return;
    const folder = this.detailsFolder;
    const message = dialog.querySelector('[data-folder-details-message]');
    button.disabled = true;
    message.textContent = 'Consultando archivos y guardando detalle.json…';
    try {
      const body = new URLSearchParams({ route: folder.route });
      const response = await fetch('generate_folder_detail.php', {
        method: 'POST', credentials: 'same-origin', cache: 'no-store',
        headers: {
          'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
          'X-Requested-With': 'XMLHttpRequest',
          'X-Drive-CSRF': String(this.window.DRIVE_UPLOAD_CSRF || '')
        },
        body: body.toString()
      });
      const json = await response.json();
      if (!response.ok || json?.ok !== true) {
        throw new Error(json?.error || json?.mensaje || 'No fue posible generar el archivo.');
      }
      message.textContent = 'detalle.json ' + json.data.accion +
        ' correctamente. Ruta: ' + json.data.ruta_visible +
        ' · Archivos: ' + json.data.total_archivos + '.';
      this.document.dispatchEvent(new CustomEvent('drive:folder-document-created', {
        detail: { route: folder.route, name: 'detalle.json', data: json.data }
      }));
      this.document.dispatchEvent(new Event('drive:storage-changed'));
      if (this.sameRoute(folder.route, this.current.route)) {
        this.navigate(folder.route);
      }
    } catch (error) {
      message.textContent = error?.message || 'Error al generar el catálogo.';
    } finally {
      button.disabled = false;
    }
  }

  rebind(root = this.document) {
    this.current = this.currentFolderFromDom(root);
    this.bindFolderEntries(root);
    this.bindCurrentFolderToolbar(root);
    this.bindBlankAreaContext(root);
    return this;
  }

  normalizeRoute(value) {
    let route = String(value || '')
      .replace(/\\/g, '/')
      .replace(/\/+/g, '/')
      .replace(/^\/+/, '')
      .trim();

    if (route !== '' && !route.endsWith('/')) route += '/';
    return route;
  }

  normalizeFolder(folder) {
    const route = this.normalizeRoute(folder.route || '');
    const name = String(folder.name || 'Carpeta').trim();
    return {
      route,
      name,
      isRoot: folder.isRoot === true || folder.is_root === true || String(folder.is_root || '') === '1',
      sourceWindowId: String(folder.sourceWindowId || '')
    };
  }

  baseName(route) {
    const clean = this.normalizeRoute(route).replace(/\/$/, '');
    const parts = clean.split('/').filter(Boolean);
    return parts.length ? parts[parts.length - 1] : '';
  }

  parentRoute(route) {
    const clean = this.normalizeRoute(route).replace(/\/$/, '');
    const pos = clean.lastIndexOf('/');
    if (pos < 0) return this.normalizeRoute(this.window.ARCADECLOUD_OS_ROOT_ROUTE || '');
    return this.normalizeRoute(clean.slice(0, pos + 1));
  }

  sameRoute(a, b) {
    return this.normalizeRoute(a) === this.normalizeRoute(b);
  }

  currentFolderFromDom(root = this.document) {
    const host = root.querySelector('.os-explorer-body[data-current-folder-route]');
    if (!host) return this.current;

    const folder = this.normalizeFolder({
      route: host.dataset.currentFolderRoute || this.current.route,
      name: host.dataset.currentFolderName || this.current.name,
      is_root: host.dataset.currentFolderRoot || (this.current.isRoot ? '1' : '0')
    });
    folder.sourceWindowId = host.closest('.os-window')?.dataset.windowId || '';
    return folder;
  }

  folderFromEntry(entry) {
    const folder = this.normalizeFolder({
      route: entry?.dataset?.folderRoute || '',
      name: entry?.dataset?.folderName || '',
      is_root: entry?.dataset?.folderRoot || '0'
    });
    folder.sourceWindowId = entry?.closest?.('.os-window')?.dataset?.windowId || '';
    return folder;
  }

  bindFolderEntries(root = this.document) {
    root.querySelectorAll('.os-folder-entry').forEach((entry) => {
      if (entry.dataset.osFolderBound === '1') return;
      entry.dataset.osFolderBound = '1';

      entry.addEventListener('click', (event) => {
        event.preventDefault();
        if (this.window.matchMedia('(pointer: coarse)').matches) {
          const rect = entry.getBoundingClientRect();
          this.showContext(this.folderFromEntry(entry), rect.left + 15, rect.top + 24, false);
        } else {
          this.navigate(this.folderFromEntry(entry).route, false);
        }
      });

      entry.addEventListener('contextmenu', (event) => {
        event.preventDefault();
        event.stopPropagation();
        this.showContext(this.folderFromEntry(entry), event.clientX, event.clientY, false);
      });

      const menu = entry.parentElement.querySelector(':scope > .os-folder-entry-menu');
      menu?.addEventListener('click', (event) => {
        const rect = menu.getBoundingClientRect();
        this.showContext(this.folderFromEntry(entry), rect.left, rect.bottom, false);
        if (event.detail === 0) {
          this.context?.querySelector('button:not([hidden]):not(:disabled)')?.focus();
        }
      });
    });
  }

  bindBlankAreaContext(root = this.document) {
    const body = root.querySelector('.os-explorer-body');
    if (!body || body.dataset.osFolderBlankBound === '1') return;
    body.dataset.osFolderBlankBound = '1';

    const showCurrentFolderMenu = (event) => {
      if (event.target.closest('.os-entry')) return;

      event.preventDefault();
      event.stopPropagation();

      const folder = this.currentFolderFromDom(body.closest('.os-explorer-window') || root);
      this.showCurrentFolderContext(folder, event.clientX, event.clientY);
    };

    body.addEventListener('contextmenu', showCurrentFolderMenu);

    // Mouse: only right-click opens the blank-area menu. Touch: long press.
    // Ignore file/folder entries and interactive controls, including toolbar buttons.
    const blankTarget = (target) => target instanceof Element &&
      !target.closest('.os-entry, button, a, input, textarea, select, [contenteditable], .os-file-context');
    let pressTimer = null;
    let pressStart = null;
    let suppressClick = false;
    const cancelPress = () => {
      if (pressTimer !== null) clearTimeout(pressTimer);
      pressTimer = null;
      pressStart = null;
    };

    body.addEventListener('pointerdown', (event) => {
      cancelPress();
      if (event.pointerType === 'mouse' || !event.isPrimary || !blankTarget(event.target)) return;
      pressStart = { x: event.clientX, y: event.clientY, pointerId: event.pointerId };
      pressTimer = setTimeout(() => {
        pressTimer = null;
        if (!pressStart) return;
        suppressClick = true;
        showCurrentFolderMenu(event);
        pressStart = null;
      }, 500);
    });
    body.addEventListener('pointermove', (event) => {
      if (pressStart && (Math.abs(event.clientX - pressStart.x) > 10 ||
          Math.abs(event.clientY - pressStart.y) > 10)) cancelPress();
    });
    body.addEventListener('pointerup', cancelPress);
    body.addEventListener('pointercancel', cancelPress);
    body.addEventListener('pointerleave', cancelPress);
    body.addEventListener('scroll', cancelPress, { passive: true });
    // Prevent the synthesized tap from immediately dismissing a long-press menu.
    body.addEventListener('click', (event) => {
      if (!suppressClick) return;
      suppressClick = false;
      event.preventDefault();
      event.stopPropagation();
    }, true);

  }

  showCurrentFolderContext(folder, x, y) {
    this.window.ArcadeCloudOsShell?.clearFileSelection?.();
    this.showContext(folder, x, y, true);
  }

  bindCurrentFolderToolbar(root = this.document) {
    root.querySelectorAll('[data-current-folder-action]').forEach((button) => {
      if (button.dataset.osFolderActionBound === '1') return;
      button.dataset.osFolderActionBound = '1';

      button.addEventListener('click', async (event) => {
        event.preventDefault();
        if (button.disabled) return;

        const folder = this.currentFolderFromDom(button.closest('.os-explorer-window') || root);
        await this.runAction(
          String(button.dataset.currentFolderAction || ''),
          folder,
          true
        );
      });
    });
  }

  bindContextMenu() {
    if (!this.context) return;

    this.context.querySelectorAll('[data-folder-action]').forEach((button) => {
      button.addEventListener('click', async () => {
        if (!this.activeFolder) return;

        const action = String(button.dataset.folderAction || '');
        const folder = this.activeFolder;
        const isCurrent = button.dataset.folderCurrent === '1';

        this.hideContext();
        await this.runAction(action, folder, isCurrent);
      });
    });
  }

  showContext(folder, x, y, isCurrent) {
    if (!this.context) return;

    folder = this.normalizeFolder(folder);
    if (!folder.route) return;

    const fileContext = this.document.getElementById('fileContextMenu');
    if (fileContext) fileContext.hidden = true;

    this.activeFolder = folder;
    if (this.contextName) {
      this.contextName.textContent = folder.name + (isCurrent ? ' · carpeta actual' : '');
    }

    const open = this.context.querySelector('[data-folder-action="open"]');
    if (open) open.hidden = isCurrent;

    this.context.querySelectorAll('[data-folder-mutating]').forEach((button) => {
      button.hidden = folder.isRoot;
      button.dataset.folderCurrent = isCurrent ? '1' : '0';
    });

    this.context.querySelectorAll('[data-folder-action]').forEach((button) => {
      button.dataset.folderCurrent = isCurrent ? '1' : '0';
    });

    const divider = this.context.querySelector('[data-folder-mutating-divider]');
    if (divider) divider.hidden = folder.isRoot;

    this.arrangeContextActions(isCurrent, folder);
    this.context.hidden = false;
    const rect = this.context.getBoundingClientRect();
    this.context.style.left = Math.max(4, Math.min(x, this.window.innerWidth - rect.width - 4)) + 'px';
    this.context.style.top = Math.max(4, Math.min(y, this.window.innerHeight - rect.height - 52)) + 'px';
  }

  arrangeContextActions(isCurrent, folder) {
    const menu = this.context;
    const action = id => menu.querySelector('[data-folder-action="' + id + '"]');
    const clipboard = (id) => menu.querySelector('[data-os-clipboard-action="' + id + '"][data-os-clipboard-kind="folder"]');
    const labels = {
      details:['Detalles de la carpeta','Consulta la carpeta y crea o actualiza detalle.json.'],
      'create-document':['Crear archivo desde texto pegado','Crea un archivo nuevo con el texto que escribas o pegues.'],
      'create-folder':['Nueva carpeta','Crea una subcarpeta en esta ubicación.'],
      'record-audio':['Grabar nota de voz','Graba una nota y guárdala directamente en esta carpeta.'],
      'record-video':['Grabar video','Graba con cámara y micrófono para guardar aquí.'],
      'record-photo':['Tomar fotografía','Usa la cámara para guardar una imagen en esta carpeta.'],
      'extract-text':['Extraer texto de documentos','Extrae texto de imágenes y documentos compatibles de esta carpeta.'],
      sync:['Sincronizar desde S3','Actualiza esta carpeta con el contenido de Amazon S3.'],
      rename:['Cambiar nombre','Cambia el nombre de la carpeta seleccionada.'],
    };
    Object.entries(labels).forEach(([id, values]) => {
      const button = action(id);
      if (!button) return;
      const icon = button.querySelector('i')?.outerHTML || '';
      button.innerHTML = icon + values[0];
      button.title = values[1];
      button.setAttribute('aria-label',values[0]);
    });
    [['copy','Copiar carpeta','Prepara una copia de esta carpeta para pegarla en otro lugar.'],
     ['cut','Mover carpeta','Prepara esta carpeta para trasladarla a otra ubicación.'],
     ['paste','Pegar dentro','Coloca aquí los archivos o carpetas que hayas copiado o cortado.']]
      .forEach(([id,label,description]) => {
        const button = clipboard(id);
        if (!button) return;
        const span = button.querySelector('span');
        if (span) span.textContent = label;
        button.title = description;
      });
    let copyFolder = menu.querySelector('[data-folder-copy-alias]');
    if (!copyFolder && clipboard('copy')) {
      copyFolder = clipboard('copy').cloneNode(true);
      copyFolder.dataset.folderCopyAlias = '1';
      menu.appendChild(copyFolder);
    }
    if (clipboard('copy')?.querySelector('span')) clipboard('copy').querySelector('span').textContent = 'Copiar';
    if (copyFolder?.querySelector('span')) copyFolder.querySelector('span').textContent = 'Copiar carpeta';
    if (copyFolder) copyFolder.title = 'Prepara una copia de esta carpeta para pegarla en otro lugar.';
    const list = isCurrent
      ? [action('details'),action('open-new'),action('create-empty-file'),action('create-document'),action('create-folder'),action('record-audio'),action('record-video'),action('record-photo'),clipboard('paste'),action('zip-compress'),action('extract-text'),action('sync')]
      : [action('open'),action('details'),action('open-new'),action('create-empty-file'),action('create-document'),action('create-folder'),action('record-audio'),action('record-video'),action('record-photo'),action('move'),clipboard('copy'),action('rename'),action('delete'),copyFolder,clipboard('cut'),clipboard('paste'),action('zip-compress'),action('extract-text'),action('sync')];
    // "Copiar" and "Copiar carpeta" use the same established clipboard action.
    // Never duplicate a DOM control or issue an unexpected second copy action.
    const seen = new Set();
    list.forEach(button => {
      if (!button || seen.has(button)) return;
      seen.add(button);
      menu.appendChild(button);
    });
    menu.querySelectorAll('.os-context-divider').forEach(divider => divider.hidden = true);
    if (isCurrent) {
      [action('open'),action('move'),action('rename'),action('delete'),clipboard('copy'),copyFolder,clipboard('cut')].forEach(button => { if (button) button.hidden = true; });
    } else {
      [clipboard('copy'),copyFolder,clipboard('cut')].forEach(button => { if (button) button.hidden = folder.isRoot; });
    }
    const paste = clipboard('paste');
    if (paste) {
      const state = this.window.ArcadeCloudOsClipboard;
      paste.hidden = !(state?.clipboard);
    }
  }

  hideContext() {
    if (!this.context) return;
    this.context.hidden = true;
    this.activeFolder = null;
  }

  bindContextClick() {
    this.document.addEventListener('click', (event) => {
      const trigger = event.target.closest('[data-current-folder-menu]');
      if (trigger) {
        const folder = this.currentFolderFromDom(trigger.closest('.os-explorer-window') || this.document);
        const rect = trigger.getBoundingClientRect();
        this.showCurrentFolderContext(folder, rect.left, rect.top);
        return;
      }

      if (
        !event.target.closest('#folderContextMenu') &&
        !event.target.closest('.os-folder-entry-menu')
      ) {
        this.hideContext();
      }
    });
  }

  async runAction(action, folder, isCurrent) {
    folder = this.normalizeFolder(folder);

    if (!folder.route) {
      this.notify('No se pudo identificar la carpeta.', 'warning');
      return;
    }

    if (['move', 'rename', 'delete'].includes(action) && folder.isRoot) {
      this.notify('La carpeta raíz del usuario no permite esta acción.', 'warning');
      return;
    }

    if (action === 'zip-compress') {
      this.window.ArcadeCloudDesktop?.openZipManager({mode:'compress', folder:folder.route});
      return;
    }

    if (action === 'details') {
      this.showDetails(folder);
      return;
    }

    if (action === 'open') {
      this.navigate(folder.route, false, folder.sourceWindowId);
      return;
    }

    if (action === 'open-new') {
      this.window.ArcadeCloudDesktop?.openExplorer?.(folder.route, { forceNew: true });
      return;
    }

    if (['record-audio', 'record-video', 'record-photo'].includes(action)) {
      const recorder = this.window.ArcadeCloudFolderRecorder;
      const mode = action === 'record-photo' ? 'photo' : action === 'record-video' ? 'video' : 'audio';
      if (!recorder?.open?.(folder, mode)) {
        this.notify('No se pudo abrir la grabadora de esta carpeta.', 'warning');
      }
      return;
    }

    if (action === 'sync') {
      if (typeof this.window.triggerSyncFolderS3 !== 'function') {
        this.notify('La sincronización de carpetas no está disponible.', 'warning');
        return;
      }

      const completed = await this.window.triggerSyncFolderS3(folder.route, folder.name);
      if (completed === true && this.sameRoute(folder.route, this.current.route)) {
        this.navigate(this.current.route);
      }
      return;
    }

    if (action === 'create-empty-file') {
      if (typeof this.window.openEmptyTextFileCreator !== 'function') {
        this.notify('El creador de archivos todavía no está disponible.', 'warning');
        return;
      }
      this.window.openEmptyTextFileCreator(folder.route, folder.name);
      return;
    }

    if (action === 'create-document') {
      if (typeof this.window.openFolderDocumentCreator !== 'function') {
        this.notify('El creador de archivos todavía no está disponible.', 'warning');
        return;
      }

      this.window.openFolderDocumentCreator(folder.route, folder.name);
      return;
    }

    if (action === 'extract-text') {
      this.notify('Extrayendo texto de las imágenes de "' + folder.name + '"…', 'info');
      try {
        const body = new URLSearchParams({ ruta: folder.route, nombre: folder.name });
        const response = await fetch('procesar_textract_carpeta.php', {
          method: 'POST',
          credentials: 'same-origin',
          cache: 'no-store',
          headers: {
            'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8',
            'X-Requested-With': 'XMLHttpRequest',
            'X-Drive-CSRF': String(this.window.DRIVE_UPLOAD_CSRF || '')
          },
          body: body.toString()
        });
        const json = await response.json().catch(() => null);
        if (!response.ok || json?.ok !== true) {
          throw new Error(json?.error || json?.mensaje || ('Solicitud fallida (HTTP ' + response.status + ').'));
        }

        this.notify(json.message || 'Extracción enviada a Tareas.', 'success');
        if (this.window.BackgroundTaskCenter) {
          this.window.BackgroundTaskCenter.open = true;
          await this.window.BackgroundTaskCenter.refresh();
          this.window.BackgroundTaskCenter.render();
        }
      } catch (error) {
        this.notify(error?.message || 'No se pudo extraer el texto de la carpeta.', 'danger');
      }
      return;
    }

    const api = this.window.ArcadeFolderActions;
    if (!api) {
      this.notify('Las acciones de carpeta todavía no están disponibles.', 'warning');
      return;
    }

    if (action === 'create-folder' && typeof api.openCreateFolder === 'function') {
      api.openCreateFolder(folder.route);
      return;
    }

    if (action === 'move' && typeof api.openMove === 'function') {
      api.openMove(folder.route, folder.name);
      return;
    }

    if (action === 'rename' && typeof api.openRename === 'function') {
      api.openRename(folder.route, folder.name);
      return;
    }

    if (action === 'delete' && typeof api.openDelete === 'function') {
      api.openDelete(folder.route, folder.name);
      return;
    }

    this.notify('La acción seleccionada todavía no está disponible.', 'warning');
  }

  bindMutationEvents() {
    this.document.addEventListener('drive:folder-document-created', (event) => {
      if (this.window.ArcadeCloudDesktop) return;
      const route = event.detail && event.detail.route
        ? this.normalizeRoute(event.detail.route)
        : '';

      if (route && this.sameRoute(route, this.current.route)) {
        this.window.setTimeout(() => this.navigate(this.current.route), 750);
      }
    });

    this.document.addEventListener('drive:folder-mutated', (event) => {
      if (this.window.ArcadeCloudDesktop) return;
      const detail = event.detail || {};
      const kind = String(detail.kind || '');
      const route = this.normalizeRoute(detail.route || '');

      if (kind === 'create') {
        if (this.sameRoute(route, this.current.route)) {
          this.window.setTimeout(() => this.navigate(this.current.route), 250);
        }
        return;
      }

      if (kind === 'rename') {
        if (this.sameRoute(route, this.current.route)) {
          this.window.setTimeout(() => this.navigate(this.current.route), 200);
        } else {
          this.window.setTimeout(() => this.navigate(this.current.route), 200);
        }
        return;
      }

      if (kind === 'delete') {
        if (this.sameRoute(route, this.current.route)) {
          this.window.setTimeout(() => this.navigate(this.parentRoute(route)), 200);
        } else {
          this.window.setTimeout(() => this.navigate(this.current.route), 200);
        }
      }
    });

    this.document.addEventListener('drive:folder-move-scheduled', (event) => {
      const detail = event.detail || {};
      const route = this.normalizeRoute(detail.route || '');
      const destination = this.normalizeRoute(detail.destination || '');
      if (!route || !destination) return;

      this.pendingMove = {
        route,
        destination,
        finalRoute: this.normalizeRoute(destination + this.baseName(route))
      };
    });

    this.document.addEventListener('drive:move-task-completed', () => {
      if (this.window.ArcadeCloudDesktop) return;
      if (!this.pendingMove) return;

      const pending = this.pendingMove;
      this.pendingMove = null;

      if (this.sameRoute(pending.route, this.current.route)) {
        this.navigate(pending.finalRoute);
      } else {
        this.navigate(this.current.route);
      }
    });

    this.document.addEventListener('drive:move-task-failed', () => {
      this.pendingMove = null;
    });

    this.document.addEventListener('drive:move-task-cancelled', () => {
      this.pendingMove = null;
    });
  }

  navigate(route, replaceHistory = true, sourceWindowId = '') {
    route = this.normalizeRoute(route || this.current.route);
    if (!route) return;

    const sourceId = sourceWindowId || this.document.querySelector('.os-explorer-window.is-active')?.dataset.windowId;
    const explorer = sourceId ? this.window.ArcadeCloudDesktop?.explorers?.get(sourceId) : null;
    if (explorer?.navigate) {
      explorer.navigate(route, { replace: replaceHistory });
      return;
    }
    if (
      this.window.ArcadeCloudOsShell &&
      typeof this.window.ArcadeCloudOsShell.refreshExplorer === 'function'
    ) {
      this.window.ArcadeCloudOsShell
        .refreshExplorer(route, { replaceHistory })
        .then((ok) => {
          if (ok) this.current = this.currentFolderFromDom();
        });
      return;
    }

    this.notify('No hay una ventana de Mis datos disponible para navegar.', 'warning');
  }

  notify(message, type) {
    if (
      this.window.ArcadeCloudOsShell &&
      typeof this.window.ArcadeCloudOsShell.notify === 'function'
    ) {
      this.window.ArcadeCloudOsShell.notify(message, type || 'info');
      return;
    }

    if (this.window.console) {
      this.window.console.log('[Carpetas/' + String(type || 'info') + '] ' + String(message || ''));
    }
  }
}

window.ArcadeCloudOsFolders = new ArcadeCloudOsFolderActions(window, document).init();
