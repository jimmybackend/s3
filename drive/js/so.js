class ArcadeCloudOsShell {
  constructor(win, doc) {
    this.window = win;
    this.document = doc;
    this.windows = Array.from(doc.querySelectorAll('.os-window'));
    this.desktop = doc.getElementById('osDesktop');
    this.taskButtons = doc.getElementById('osTaskButtons');
    this.launcher = doc.getElementById('osLauncher');
    this.startButton = doc.getElementById('osStart');
    this.context = doc.getElementById('fileContextMenu');
    this.contextName = doc.getElementById('fileContextName');
    this.taskContext = doc.getElementById('osTaskContext');
    this.taskContextName = doc.getElementById('osTaskContextName');
    this.activeTaskWindow = null;
    this.viewerCounter = 0;
    this.activeFile = null;
    this.mediaOverlay = null;
    this.contextPage = 0;
    this.contextPageSize = 10;
    this.explorerLoading = false;
    this.fileTapState = new WeakMap();
    this.fileSecondClickMs = 320;
  }

  init() {
    this.bindLaunchers();
    this.windows.forEach((win) => this.bindWindow(win));
    this.bindStartMenu();
    this.bindExplorerNavigation();
    this.bindHistoryNavigation();
    this.bindFiles();
    this.bindContextActions();
    this.bindFolderInfo();
    this.bindSelectionActions();
    this.bindTaskContext();
    this.bindDocumentDismiss();
    this.bindTaskRefresh();
    ['drive:move-task-progress','drive:move-task-completed','drive:move-task-failed','drive:move-task-cancelled','arcadeos:clipboard-changed'].forEach((name) => {
      this.document.addEventListener(name, () => this.updateSelectionActions());
    });
    this.updateClock();
    this.window.setInterval(() => this.updateClock(), 1000);
    this.syncTaskbar();
    return this;
  }

  bindWindow(win) {
    if (!win || win.dataset.osBound === '1') return;
    win.dataset.osBound = '1';
    win.addEventListener('pointerdown', () => this.activateWindow(win));
    // Window chrome (including drag) is owned by ArcadeCloudDesktopRuntime so
    // initial and dynamically-created windows follow exactly the same path.
  }

  // Shell launches and coordinates applications; WindowManager exclusively owns
  // registration, visibility, focus, taskbar, and lifecycle transitions.
  registerWindow(win) {
    if (!win) return;
    if (!this.windows.includes(win)) this.windows.push(win);
    this.bindWindow(win);
    const manager = this.window.ArcadeCloudWindowManager;
    if (!manager) return;
    const app = this.window.ArcadeCloudDesktop?.appFor?.(win) || 'window';
    manager.register(win, app);
    this.window.ArcadeCloudDesktop?.bindWindowChrome?.(win);
    manager.open(win);
  }

  activateWindow(win) { this.window.ArcadeCloudWindowManager?.focus(win); }

  openWindow(id) {
    const win = this.document.getElementById(id);
    const manager = this.window.ArcadeCloudWindowManager;
    if (!win || !manager) return;
    if (!manager.record(win)) {
      manager.register(win, this.window.ArcadeCloudDesktop?.appFor?.(win) || id.replace(/Window$/, ''));
      this.window.ArcadeCloudDesktop?.bindWindowChrome?.(win);
    }
    manager.open(win);
    this.closeLauncher();
  }

  async closeWindow(win) {
    const manager = this.window.ArcadeCloudWindowManager;
    const record = manager?.record(win);
    const closed = await manager?.requestClose(win);
    if (closed && record?.lifecycle === 'dynamic') this.windows = this.windows.filter((item) => item !== win);
    return Boolean(closed);
  }

  minimizeWindow(win) { this.window.ArcadeCloudWindowManager?.minimize(win); }
  toggleMaximize(win) { this.window.ArcadeCloudWindowManager?.toggleMaximize(win); }
  syncTaskbar() { this.window.ArcadeCloudWindowManager?.syncTaskbar(); }

  closeLauncher() {
    if (!this.launcher || !this.startButton) return;
    this.launcher.hidden = true;
    this.launcher.querySelectorAll('details[open]').forEach(group => { group.open = false; });
    this.startButton.classList.remove('is-open');
    this.startButton.setAttribute('aria-expanded', 'false');
  }

  hideTaskContext() {
    if (!this.taskContext) return;
    this.taskContext.hidden = true;
    this.activeTaskWindow = null;
  }

  showTaskContext(win, x, y) {
    if (!this.taskContext || !win) return;

    this.activeTaskWindow = win;
    if (this.taskContextName) {
      this.taskContextName.textContent = win.dataset.windowTitle || 'Ventana';
    }

    const minimized = win.dataset.minimized === '1' || !win.classList.contains('is-open');
    const minimize = this.taskContext.querySelector('[data-task-action="minimize"]');
    const maximize = this.taskContext.querySelector('[data-task-action="maximize"]');
    if (minimize) minimize.hidden = minimized;
    if (maximize) maximize.hidden = !minimized;

    const maximizeLabel = maximize?.querySelector('span');
    if (maximizeLabel) maximizeLabel.textContent = 'Maximizar';

    this.taskContext.hidden = false;
    const rect = this.taskContext.getBoundingClientRect();
    this.taskContext.style.left = Math.max(4, Math.min(x, this.window.innerWidth - rect.width - 4)) + 'px';
    this.taskContext.style.top = Math.max(4, Math.min(y, this.window.innerHeight - rect.height - 52)) + 'px';
  }

  bindTaskContext() {
    if (!this.taskContext) return;

    this.taskContext.querySelector('[data-task-action="minimize"]')?.addEventListener('click', () => {
      const win = this.activeTaskWindow;
      if (!win) return;
      this.minimizeWindow(win);
      this.hideTaskContext();
    });

    this.taskContext.querySelector('[data-task-action="maximize"]')?.addEventListener('click', () => {
      const win = this.activeTaskWindow;
      if (!win) return;
      const manager = this.window.ArcadeCloudWindowManager;
      manager?.open(win);
      if (!manager?.record(win)?.maximized) manager?.toggleMaximize(win);
      this.hideTaskContext();
    });

    this.taskContext.querySelector('[data-task-action="close"]')?.addEventListener('click', () => {
      const win = this.activeTaskWindow;
      if (!win) return;
      this.closeWindow(win);
      this.hideTaskContext();
    });
  }

  bindLaunchers() {
    this.document.querySelectorAll('[data-window-open]').forEach((control) => {
      control.addEventListener('click', (event) => {
        if (control.tagName === 'A') return;
        event.preventDefault();
        this.openWindow(control.dataset.windowOpen || '');
      });
    });
  }

  bindStartMenu() {
    if (!this.startButton || !this.launcher) return;

    this.startButton.addEventListener('click', () => {
      const shouldOpen = this.launcher.hidden;
      if (!shouldOpen) {
        this.closeLauncher();
        return;
      }
      this.launcher.hidden = false;
      this.launcher.scrollTop = 0;
      this.startButton.classList.toggle('is-open', shouldOpen);
      this.startButton.setAttribute('aria-expanded', shouldOpen ? 'true' : 'false');
    });

    this.window.ArcadeCloudDesktop?.bus?.on('window-focused', () => {
      if (!this.launcher.hidden) this.closeLauncher();
    });
    this.launcher.addEventListener('click', event => {
      if (event.target.closest('a[href]')) this.closeLauncher();
    });
    this.launcher.addEventListener('keydown', event => {
      if (event.key !== 'Escape') return;
      event.preventDefault();
      const group = event.target.closest('details[open]');
      if (group) {
        group.open = false;
        group.querySelector('summary').focus();
        return;
      }
      this.closeLauncher();
      this.startButton.focus();
    });

    this.launcher.querySelector('[data-os-about]')?.addEventListener('click', () => {
      this.closeLauncher();
    });
  }

  hideContext() {
    if (!this.context) return;
    this.context.hidden = true;
    this.activeFile = null;
  }

  setContextAction(action, visible) {
    if (!this.context) return;
    const control = this.context.querySelector('[data-file-action="' + action + '"]');
    if (control) control.hidden = !visible;
  }

  arrangeFileContext(entry, multi, locked) {
    const menu = this.context;
    const file = (id) => menu.querySelector('[data-file-action="' + id + '"]');
    const clip = (id) => menu.querySelector('[data-os-clipboard-action="' + id + '"][data-os-clipboard-kind="file"]');
    const ext = String(entry.dataset.ext || '').toLowerCase();
    const kind = entry.dataset.image === '1' ? 'image'
      : entry.dataset.video === '1' ? 'video'
      : entry.dataset.audio === '1' ? 'audio'
      : ext === 'pdf' ? 'pdf'
      : ['doc','docx'].includes(ext) ? 'doc'
      : ['txt','md','markdown','text','log','csv','json','xml','html','css','js'].includes(ext) ? 'text' : 'other';
    const common = ['download','zip-compress','copy','cut','share','rename','delete'];
    const matrix = {
      text:['open','edit','open-with',...common,'details','polly','comprehend','security-lock'],
      image:['open','edit-image','open-with',...common,'wallpaper','details','textract','translate','rekognition','security-lock'],
      audio:['open',...common,'details','transcribe','split-audio','security-lock'],
      video:['open','video-segment',...common,'details','transcribe','split-video','extract-mp3','security-lock'],
      pdf:['open','open-tab',...common,'details','textract','translate','security-lock'],
      doc:['open','office',...common,'details','security-lock'],
      other:['open','explore-zip','zip-extract','open-with','office','edit',...common,'details','security-lock']
    };
    const help = {
      polly:'Convierte el texto del documento en voz con Amazon Polly.',
      comprehend:'Analiza el contenido del documento con Amazon Comprehend.',
      textract:'Reconoce y extrae texto de imágenes o documentos mediante Textract.',
      translate:'Traduce texto de un documento compatible con Amazon Translate.',
      rekognition:'Identifica elementos y características de una imagen.',
      transcribe:'Convierte las palabras del audio o video en una transcripción.',
      'split-audio':'Separa el archivo de audio en segmentos.',
      'video-segment':'Previsualiza o exporta un tramo del MP4.',
      'split-video':'Divide el video en segmentos.',
      'extract-mp3':'Obtiene el audio de un video y lo guarda en MP3.',
      'security-lock':'Protege el archivo mediante una contraseña.'
    };
    const controls = new Map();
    menu.querySelectorAll('[data-file-action]').forEach(button => {
      const id = button.dataset.fileAction;
      controls.set(id,button);
      if (help[id]) button.title = help[id];
      if (id === 'classic') button.hidden = true;
    });
    if (multi) {
      const share = clip('share');
      if (share) {
        const label = share.querySelector('span');
        if (label) label.textContent = 'Compartir ' + this.selectedFileEntries().length + ' archivos seleccionados';
      }
      return;
    }
    const ordered = matrix[kind].map(id => {
      const button = ['copy','cut','share','delete'].includes(id) ? clip(id) : file(id);
      if (button && id === 'cut') {
        const label = button.querySelector('span');
        if (label) label.textContent = 'Cortar / Mover';
      }
      return button;
    }).filter(Boolean);
    // Keep protection-management controls available for already locked files.
    ['security-unlock','security-relock','security-unsecure'].forEach(id => {
      const button = file(id);
      if (button && !button.hidden) ordered.push(button);
    });
    const allowed = new Set(ordered);
    menu.querySelectorAll('[data-file-action], [data-os-clipboard-kind="file"]').forEach(button => {
      if (!allowed.has(button)) button.hidden = true;
    });
    const rename = file('rename');
    if (rename) rename.hidden = multi || locked;
    ordered.forEach(button => menu.appendChild(button));
    menu.querySelectorAll('.os-context-divider').forEach(divider => divider.hidden = true);
    const classic = file('classic');
    if (classic) classic.hidden = true;
  }

  selectedFileEntries() {
    const activeExplorer = this.document.querySelector('.os-explorer-window.is-active');
    return Array.from((activeExplorer || this.document).querySelectorAll('.os-file-entry.is-selected'));
  }

  setFileSelected(entry, selected) {
    if (!entry) return;
    const on = Boolean(selected);
    entry.classList.toggle('is-selected', on);
    entry.setAttribute('aria-pressed', on ? 'true' : 'false');
    const windowId = entry.closest('.os-window')?.dataset.windowId;
    const controller = windowId ? this.window.ArcadeCloudDesktop?.explorers?.get(windowId) : null;
    const key = String(entry.dataset.key || '');
    if (controller?.selection && key) on ? controller.selection.add(key) : controller.selection.delete(key);
    this.updateSelectionActions();
  }

  toggleFileSelection(entry) {
    if (!entry) return false;
    const selected = !entry.classList.contains('is-selected');
    this.setFileSelected(entry, selected);
    return selected;
  }

  clearFileSelection() {
    this.selectedFileEntries().forEach((entry) => this.setFileSelected(entry, false));
    this.fileTapState = new WeakMap();
  }

  prepareFileContext(entry) {
    const selected = this.selectedFileEntries();
    if (!entry.classList.contains('is-selected')) {
      selected.forEach((item) => this.setFileSelected(item, false));
      this.setFileSelected(entry, true);
    }
    return this.selectedFileEntries();
  }

  showContext(entry, x, y) {
    if (!this.context || !entry || !this.contextName) return;

    const selected = this.prepareFileContext(entry);
    const count = selected.length;
    const multi = count > 1;

    this.activeFile = entry;
    this.contextName.textContent = multi
      ? count + ' archivos seleccionados'
      : (entry.dataset.name || 'Archivo');

    const locked = entry.dataset.locked === '1';
    const ext = String(entry.dataset.ext || '').toLowerCase();

    const fileApps = this.window.ArcadeCloudFileApplications;
    const canOpenSingleFile = !multi && !locked;
    const file = canOpenSingleFile && fileApps ? fileApps.fileFromEntry(entry) : null;
    const applications = file ? fileApps.applicationsFor(file) : [];
    const hasApplication = appId => applications.some(app => app.appId === appId);
    const defaultApp = file ? fileApps.defaultApplication(file, applications) : null;

    this.setContextAction('open', canOpenSingleFile && Boolean(entry.dataset.openUrl || defaultApp));
    this.setContextAction('open-tab', !multi && !locked && ext === 'pdf' && Boolean(entry.dataset.openUrl));
    this.setContextAction('zip-compress', selected.length > 0 && selected.every(item => item.dataset.locked !== '1' && Boolean(item.dataset.key)));
    this.setContextAction('zip-extract', !multi && !locked && /\.(zip|rar|7z|tar|tar\.gz|tar\.bz2|tar\.xz|tgz|tbz2|txz)$/i.test(String(entry.dataset.name || '')) && Boolean(entry.dataset.key));
    this.setContextAction('explore-zip', !multi && !locked && ext === 'zip' && Boolean(entry.dataset.key));
    this.setContextAction('open-with', applications.length > 1);
    const openControl = this.context.querySelector('[data-file-action="open"]');
    const openLabel = openControl?.querySelector('span');
    const openIcon = openControl?.querySelector('i');
    const mediaFile = entry.dataset.audio === '1' || entry.dataset.video === '1';
    const defaultOpenLabel = mediaFile ? 'Reproducir' : 'Abrir en ventana';
    const showAppName = ['office-viewer', 'image-editor', 'text', 'pdf'].includes(defaultApp?.appId);
    if (openLabel) openLabel.textContent = showAppName ? 'Abrir con ' + defaultApp.title : defaultOpenLabel;
    if (openIcon) openIcon.className = mediaFile ? 'fas fa-play' : 'fas fa-eye';

    this.setContextAction('office', !multi && !locked && Boolean(entry.dataset.officeUrl));
    this.setContextAction('edit-image', defaultApp?.appId !== 'image-editor' && hasApplication('image-editor'));
    this.setContextAction('edit', canOpenSingleFile && (fileApps
      ? defaultApp?.appId !== 'text' && hasApplication('text')
      : Boolean(entry.dataset.editUrl)));
    this.setContextAction('download', !multi && !locked && Boolean(entry.dataset.downloadUrl));
    this.setContextAction('details', !multi);
    this.setContextAction('wallpaper', !multi && !locked && entry.dataset.image === '1' && Boolean(entry.dataset.wallpaperUrl));
    this.setContextAction('classic', !multi);

    const selectionDownload = this.context.querySelector('[data-selection-context="download"]');
    const selectionDelete = this.context.querySelector('[data-selection-context="delete"]');
    const selectionDivider = this.context.querySelector('[data-selection-context-divider]');
    const selectionHasLocked = selected.some((item) => item.dataset.locked === '1');

    if (selectionDivider) selectionDivider.hidden = !multi;
    [selectionDownload, selectionDelete].forEach((control) => {
      if (!control) return;
      control.hidden = !multi;
      control.disabled = !multi || selectionHasLocked;
    });

    this.setContextAction('textract', !multi && !locked && entry.dataset.textract === '1');
    this.setContextAction('transcribe', !multi && !locked && entry.dataset.transcribe === '1');
    this.setContextAction('polly', !multi && !locked && entry.dataset.polly === '1');
    this.setContextAction('translate', !multi && !locked && entry.dataset.translate === '1');
    this.setContextAction('rekognition', !multi && !locked && entry.dataset.rekognition === '1');
    this.setContextAction('comprehend', !multi && !locked && entry.dataset.comprehend === '1');
    this.setContextAction('video-segment', !multi && !locked && entry.dataset.ext?.toLowerCase() === 'mp4'
      && Boolean(entry.dataset.openUrl && entry.dataset.key));
    this.setContextAction('split-video', !multi && !locked && entry.dataset.video === '1');
    this.setContextAction('extract-mp3', !multi && !locked && entry.dataset.video === '1');
    this.setContextAction('split-audio', !multi && !locked && entry.dataset.audio === '1');

    const hasSecurity = entry.dataset.hasSecurity === '1';
    const unlockedSecurity = entry.dataset.unlocked === '1';
    this.setContextAction('security-unlock', !multi && locked);
    this.setContextAction('security-relock', !multi && !locked && hasSecurity);
    this.setContextAction('security-unsecure', !multi && !locked && hasSecurity && unlockedSecurity);
    this.setContextAction('security-lock', !multi && !locked && !hasSecurity);

    const copy = this.context.querySelector('[data-os-clipboard-action="copy"][data-os-clipboard-kind="file"]');
    const cut = this.context.querySelector('[data-os-clipboard-action="cut"][data-os-clipboard-kind="file"]');
    const share = this.context.querySelector('[data-os-clipboard-action="share"][data-os-clipboard-kind="file"]');
    const remove = this.context.querySelector('[data-os-clipboard-action="delete"][data-os-clipboard-kind="file"]');

    if (copy) {
      const label = copy.querySelector('span');
      if (label) label.textContent = multi ? 'Copiar ' + count + ' archivos' : 'Copiar';
    }
    if (cut) {
      const label = cut.querySelector('span');
      if (label) label.textContent = multi ? 'Cortar / mover ' + count + ' archivos' : 'Cortar / mover';
    }
    if (share) {
      share.hidden = false;
      share.disabled = selectionHasLocked;
      share.title = selectionHasLocked ? 'Desbloquea los archivos protegidos para compartirlos' : '';
      const label = share.querySelector('span');
      if (label) label.textContent = multi ? 'Compartir ' + count + ' archivos seleccionados' : 'Compartir';
    }
    if (remove) remove.hidden = multi;

    const serviceButtons = Array.from(this.context.querySelectorAll('[data-service-action]'));
    const divider = this.context.querySelector('[data-service-divider]');
    if (divider) divider.hidden = !serviceButtons.some((button) => !button.hidden);

    if (!multi) {
      if (locked) {
        this.contextName.textContent = (entry.dataset.name || 'Archivo') + ' · protegido';
      } else if (ext) {
        this.contextName.textContent = (entry.dataset.name || 'Archivo') + ' · .' + ext;
      }
    }

    this.arrangeFileContext(entry, multi, locked);
    this.context.hidden = false;
    this.contextPage = 0;
    this.applyContextPaging();
    const rect = this.context.getBoundingClientRect();
    this.context.style.left = Math.max(4, Math.min(x, this.window.innerWidth - rect.width - 4)) + 'px';
    this.context.style.top = Math.max(4, Math.min(y, this.window.innerHeight - rect.height - 52)) + 'px';
  }

  contextActionButtons() {
    if (!this.context) return [];
    return Array.from(this.context.querySelectorAll('button')).filter((button) => {
      if (button.matches('[data-context-page-up],[data-context-page-down]')) return false;
      return !button.hidden && !button.disabled;
    });
  }

  applyContextPaging() {
    if (!this.context) return;
    const mobile = this.window.matchMedia('(max-width: 700px)').matches;
    const up = this.context.querySelector('[data-context-page-up]');
    const down = this.context.querySelector('[data-context-page-down]');
    const buttons = Array.from(this.context.querySelectorAll('button')).filter((button) => !button.matches('[data-context-page-up],[data-context-page-down]'));
    const visible = buttons.filter((button) => !button.hidden);

    if (!mobile || visible.length <= this.contextPageSize) {
      buttons.forEach((button) => button.classList.remove('is-context-page-hidden'));
      this.context.querySelectorAll('.os-context-divider').forEach((divider) => divider.classList.remove('is-context-page-hidden'));
      if (up) up.hidden = true;
      if (down) down.hidden = true;
      this.context.classList.remove('is-paged-mobile');
      this.contextPage = 0;
      return;
    }

    this.context.classList.add('is-paged-mobile');
    this.context.querySelectorAll('.os-context-divider').forEach((divider) => divider.classList.add('is-context-page-hidden'));
    const pages = Math.max(1, Math.ceil(visible.length / this.contextPageSize));
    this.contextPage = Math.max(0, Math.min(this.contextPage, pages - 1));
    const start = this.contextPage * this.contextPageSize;
    const end = start + this.contextPageSize;
    let visibleIndex = 0;
    buttons.forEach((button) => {
      if (button.hidden) {
        button.classList.remove('is-context-page-hidden');
        return;
      }
      button.classList.toggle('is-context-page-hidden', visibleIndex < start || visibleIndex >= end);
      visibleIndex++;
    });
    if (up) up.hidden = this.contextPage <= 0;
    if (down) down.hidden = this.contextPage >= pages - 1;
  }

  changeContextPage(delta) {
    this.contextPage += delta;
    this.applyContextPaging();
    if (!this.context) return;
    const rect = this.context.getBoundingClientRect();
    const left = parseFloat(this.context.style.left || '4') || 4;
    const top = parseFloat(this.context.style.top || '4') || 4;
    this.context.style.left = Math.max(4, Math.min(left, this.window.innerWidth - rect.width - 4)) + 'px';
    this.context.style.top = Math.max(4, Math.min(top, this.window.innerHeight - rect.height - 52)) + 'px';
  }

  openFileDetails(entry) {
    if (!entry) return;
    const name = String(entry.dataset.name || 'Archivo');
    const ext = String(entry.dataset.ext || '').trim().toLowerCase();
    const mime = String(entry.dataset.mime || '').trim();
    const bytes = Number(entry.dataset.bytes || 0);
    const rawDate = String(entry.dataset.createdAt || entry.dataset.updatedAt || '').trim();
    let date = '—';
    if (rawDate) {
      const parsed = new Date(rawDate.includes('T') ? rawDate : rawDate.replace(' ', 'T'));
      date = Number.isNaN(parsed.getTime()) ? rawDate : parsed.toLocaleString('es-MX');
    }
    const type = mime && mime !== 'application/octet-stream'
      ? mime
      : (ext ? '.' + ext : 'Archivo');

    const overlay = this.document.createElement('div');
    overlay.className = 'os-decision-overlay';
    const dialog = this.document.createElement('section');
    dialog.className = 'os-decision-dialog os-file-details-dialog';
    dialog.setAttribute('role', 'dialog');
    dialog.setAttribute('aria-modal', 'true');
    const header = this.document.createElement('header');
    const title = this.document.createElement('h2');
    title.textContent = 'Detalles del archivo';
    header.append(title);
    const body = this.document.createElement('div');
    body.className = 'os-decision-body';
    const dl = this.document.createElement('dl');
    [['Nombre', name], ['Tipo', type], ['Peso', this.formatBytes(bytes)], ['Fecha de creación', date]].forEach(([label, value]) => {
      const dt = this.document.createElement('dt');
      const dd = this.document.createElement('dd');
      dt.textContent = label;
      dd.textContent = value;
      dl.append(dt, dd);
    });
    body.append(dl);
    const footer = this.document.createElement('footer');
    const close = this.document.createElement('button');
    close.type = 'button';
    close.textContent = 'Cerrar';
    footer.append(close);
    dialog.append(header, body, footer);
    overlay.append(dialog);
    const finish = () => overlay.remove();
    close.addEventListener('click', finish);
    overlay.addEventListener('click', (event) => { if (event.target === overlay) finish(); });
    this.document.body.append(overlay);
    close.focus();
    this.hideContext();
  }

  formatBytes(value) {
    const n = Number(value);
    if (!Number.isFinite(n) || n < 0) return '—';
    if (n === 0) return '0 B';
    const units = ['B', 'KB', 'MB', 'GB', 'TB'];
    let size = n;
    let unit = 0;
    while (size >= 1024 && unit < units.length - 1) { size /= 1024; unit++; }
    return size.toLocaleString('es-MX', { maximumFractionDigits: unit === 0 ? 0 : 2 }) + ' ' + units[unit];
  }

  bindFiles(root = this.document) {
    root.querySelectorAll('.os-file-entry').forEach((entry) => {
      if (entry.dataset.osFileBound === '1') return;
      entry.dataset.osFileBound = '1';
      entry.setAttribute('aria-pressed', entry.classList.contains('is-selected') ? 'true' : 'false');

      entry.addEventListener('contextmenu', (event) => {
        event.preventDefault();
        this.showContext(entry, event.clientX, event.clientY);
      });

      const menu = entry.parentElement.querySelector(':scope > .os-entry-menu[aria-controls="fileContextMenu"]');
      menu?.addEventListener('click', (event) => {
        if (event.detail === 0) {
          const explorer = entry.closest('.os-explorer-window');
          if (explorer) this.activateWindow(explorer);
        }
        const rect = menu.getBoundingClientRect();
        this.showContext(entry, rect.left, rect.bottom);
        if (event.detail === 0) {
          this.context?.querySelector('button:not([hidden]):not(:disabled):not(.is-context-page-hidden)')?.focus();
        }
      });

      entry.addEventListener('click', (event) => {
        event.preventDefault();

        const now = Date.now();
        const previous = Number(this.fileTapState.get(entry) || 0);
        if (previous > 0 && (now - previous) <= this.fileSecondClickMs) {
          this.fileTapState.delete(entry);
          if (!entry.classList.contains('is-selected')) this.setFileSelected(entry, true);
          this.openFileEntry(entry, false);
          return;
        }

        this.fileTapState.set(entry, now);
        this.toggleFileSelection(entry);
      });
    });
    this.updateSelectionActions();
  }

  bindExplorerNavigation() {
    this.document.addEventListener('click', (event) => {
      const link = event.target.closest('.os-explorer-window a[data-explorer-route]');
      if (!link) return;

      event.preventDefault();
      const route = String(link.dataset.explorerRoute || '').trim();
      const page = Math.max(1, parseInt(String(link.dataset.explorerPage || '1'), 10) || 1);
      if (route) this.refreshExplorer(route, { page });
    });
  }

  bindHistoryNavigation() {
    if (this.window.ARCADECLOUD_DRIVE3D_NATIVE_ACTIONS) return;
    this.window.addEventListener('popstate', () => {
      const url = new URL(this.window.location.href);
      const route = String(url.searchParams.get('ruta') || this.window.rutaActual || '').trim();
      const page = Math.max(1, parseInt(String(url.searchParams.get('pagina') || '1'), 10) || 1);
      if (route) {
        this.refreshExplorer(route, { updateHistory: false, page });
      }
    });
  }

  async refreshExplorer(route, options = {}) {
    const activeWindow = this.document.querySelector('.os-explorer-window.is-active');
    const controller = activeWindow?.dataset.windowId
      ? this.window.ArcadeCloudDesktop?.explorers?.get(activeWindow.dataset.windowId)
      : null;
    if (controller?.navigate) {
      await controller.navigate(route, {
        page: options.page,
        replace: options.replaceHistory !== false,
        preserveScroll: options.preserveScroll === true
      });
      return true;
    }
    if (this.explorerLoading) return false;

    route = String(route || '').trim();
    if (!route) return false;

    const current = this.document.querySelector('.os-explorer-window.is-active .os-explorer-live');
    if (!current) return false;

    const currentRoute = String(current.dataset.explorerRoute || '').trim();
    const currentPage = Math.max(1, parseInt(String(current.dataset.explorerPage || '1'), 10) || 1);
    const requestedPage = options.page !== undefined
      ? Math.max(1, parseInt(String(options.page), 10) || 1)
      : (route === currentRoute ? currentPage : 1);

    this.explorerLoading = true;
    current.classList.add('is-loading');

    try {
      const url = new URL('so.php', this.window.location.href);
      url.searchParams.set('ruta', route);
      url.searchParams.set('pagina', String(requestedPage));
      const search = String(options.search || '').trim();
      if (search) url.searchParams.set('buscar', search);
      url.searchParams.set('_os_fragment', 'explorer');

      const response = await fetch(url.toString(), {
        method: 'GET',
        credentials: 'same-origin',
        cache: 'no-store',
        headers: {
          'X-Requested-With': 'XMLHttpRequest',
          'X-ArcadeCloud-OS-Fragment': 'explorer'
        }
      });

      if (!response.ok) {
        throw new Error('No se pudo abrir la carpeta.');
      }

      const html = await response.text();
      const parsed = new DOMParser().parseFromString(html, 'text/html');
      const next = parsed.querySelector('.os-explorer-live');
      if (!next) {
        throw new Error('La respuesta de Mis datos no es válida.');
      }

      current.replaceWith(next);

      const nextRoute = String(next.dataset.explorerRoute || route).trim();
      const nextPage = Math.max(1, parseInt(String(next.dataset.explorerPage || requestedPage), 10) || 1);
      this.window.rutaActual = nextRoute;

      if (options.updateHistory !== false) {
        const browserUrl = new URL(this.window.location.href);
        browserUrl.searchParams.set('ruta', nextRoute);
        if (nextPage > 1) browserUrl.searchParams.set('pagina', String(nextPage));
        else browserUrl.searchParams.delete('pagina');
        browserUrl.searchParams.delete('_os_fragment');
        const state = { arcadeRoute: nextRoute, arcadePage: nextPage };
        if (options.replaceHistory === false) {
          this.window.history.pushState(state, '', browserUrl.toString());
        } else {
          this.window.history.replaceState(state, '', browserUrl.toString());
        }
      }

      this.bindFiles();

      if (
        this.window.ArcadeCloudOsFolders &&
        typeof this.window.ArcadeCloudOsFolders.rebind === 'function'
      ) {
        this.window.ArcadeCloudOsFolders.rebind();
      }

      this.document.dispatchEvent(new CustomEvent('arcadeos:explorer-updated', {
        detail: { route: nextRoute, page: nextPage }
      }));

      return true;
    } catch (error) {
      this.notify(error && error.message ? error.message : 'No se pudo actualizar Mis datos.', 'warning');
      return false;
    } finally {
      this.explorerLoading = false;
      const live = this.document.querySelector('.os-explorer-window.is-active .os-explorer-live');
      if (live) live.classList.remove('is-loading');
    }
  }

  viewerIcon(ext) {
    if (['jpg','jpeg','png','gif','webp','bmp','avif','tif','tiff','svg'].includes(ext)) return 'fa-file-image';
    if (['mp3','wav','ogg','opus','m4a','aac','flac'].includes(ext)) return 'fa-file-audio';
    if (['mp4','webm','mov','avi','mkv','m4v','mpeg','mpg'].includes(ext)) return 'fa-file-video';
    if (ext === 'pdf') return 'fa-file-pdf';
    if (['txt','md','markdown','html','htm','css','js','json','csv','sql','php','py','srt','vtt','log','xml','yaml','yml'].includes(ext)) return 'fa-file-lines';
    return 'fa-file';
  }

  openFileEntry(entry, forceEdit) {
    if (!entry) return;

    if (entry.dataset.locked === '1') {
      this.unlockFile(entry);
      return;
    }

    if (!forceEdit && String(entry.dataset.ext || '').toLowerCase() === 'zip') {
      const key = String(entry.dataset.key || '');
      if (!key) { this.notify('No se encontró la ruta del ZIP.', 'warning'); return; }
      const url = 'zip_explorer.php?archivo=' + encodeURIComponent(key);
      const win = this.createViewerWindow('ZIP · ' + String(entry.dataset.name || 'Archivo'), 'zip', url, false);
      this.registerWindow(win);
      this.hideContext();
      return;
    }

    const fileApplications = this.window.ArcadeCloudFileApplications;
    if (fileApplications) {
      try {
        const file = fileApplications.fileFromEntry(entry);
        const appId = forceEdit ? 'text' : undefined;
        fileApplications.openFile(file, { appId });
      } catch (error) { this.notify(error?.message || 'No se pudo abrir el archivo.', 'warning'); }
      this.hideContext();
      return;
    }

    const openUrl = String(entry.dataset.openUrl || '');
    const editUrl = String(entry.dataset.editUrl || '');
    const officeUrl = String(entry.dataset.officeUrl || '');
    const name = String(entry.dataset.name || 'Archivo');
    const ext = String(entry.dataset.ext || '').toLowerCase();

    if (officeUrl && !forceEdit) {
      const opened = this.window.open(officeUrl, '_blank');
      if (opened) opened.opener = null;
      else this.notify('El navegador bloqueó la nueva pestaña de Office.', 'warning');
      this.hideContext();
      return;
    }

    if (!openUrl && !editUrl) {
      this.notify('Este archivo no tiene un visor disponible todavía.', 'warning');
      return;
    }

    const useEditor = Boolean(editUrl) && (forceEdit || this.isTextExtension(ext));
    const sourceUrl = useEditor ? editUrl : openUrl;

    if (!useEditor && this.isAudioExtension(ext)) {
      this.openMediaOverlay(name, ext, sourceUrl, 'audio');
      this.hideContext();
      return;
    }

    if (!useEditor && this.isVideoExtension(ext)) {
      this.openMediaOverlay(name, ext, sourceUrl, 'video');
      this.hideContext();
      return;
    }

    const win = this.createViewerWindow(name, ext, sourceUrl, useEditor);
    this.registerWindow(win);
    const image = win.querySelector('.os-viewer-image');
    if (image) {
      const manager = this.window.ArcadeCloudWindowManager;
      this.window.ArcadeCloudImageWindowFit?.bind(this.window, win, image, manager, manager?.record(win));
    }
    this.hideContext();
  }

  isTextExtension(ext) {
    return ['txt','md','markdown','html','htm','css','js','json','csv','sql','php','py','srt','vtt','log','xml','yaml','yml'].includes(ext);
  }

  isAudioExtension(ext) {
    return ['mp3','wav','ogg','opus','m4a','aac','flac'].includes(ext);
  }

  isVideoExtension(ext) {
    return ['mp4','webm','mov','avi','mkv','m4v','mpeg','mpg'].includes(ext);
  }

  closeMediaOverlay() {
    if (!this.mediaOverlay) return;
    const media = this.mediaOverlay.querySelector('audio,video');
    if (media) {
      try { media.pause(); } catch (_) {}
      media.removeAttribute('src');
      try { media.load(); } catch (_) {}
    }
    this.mediaOverlay.remove();
    this.mediaOverlay = null;
  }

  openMediaOverlay(name, ext, sourceUrl, kind) {
    this.closeMediaOverlay();

    const overlay = this.document.createElement('section');
    overlay.className = 'os-media-overlay is-' + kind;
    overlay.setAttribute('role', 'dialog');
    overlay.setAttribute('aria-label', name);

    const header = this.document.createElement('div');
    header.className = 'os-media-overlay-header';

    const title = this.document.createElement('div');
    title.className = 'os-media-overlay-title';
    title.innerHTML = '<i class="fas ' + (kind === 'video' ? 'fa-film' : 'fa-wave-square') + '"></i><span></span>';
    const titleText = title.querySelector('span');
    if (titleText) titleText.textContent = name;

    const close = this.document.createElement('button');
    close.type = 'button';
    close.className = 'os-media-overlay-close';
    close.setAttribute('aria-label', 'Cerrar reproductor');
    close.innerHTML = '<i class="fas fa-xmark"></i>';
    close.addEventListener('click', () => this.closeMediaOverlay());

    header.appendChild(title);
    header.appendChild(close);
    overlay.appendChild(header);

    const media = this.document.createElement(kind);
    media.className = 'os-media-overlay-player';
    media.src = sourceUrl;
    media.controls = true;
    media.preload = 'metadata';

    if (kind === 'video') {
      media.playsInline = true;
    }

    overlay.appendChild(media);
    this.document.body.appendChild(overlay);
    this.mediaOverlay = overlay;
    this.bindMediaOverlayDrag(overlay, header);

    try {
      const promise = media.play();
      if (promise && typeof promise.catch === 'function') promise.catch(() => {});
    } catch (_) {}
  }

  bindMediaOverlayDrag(overlay, handle) {
    if (!overlay || !handle) return;

    handle.addEventListener('pointerdown', (event) => {
      if (event.target.closest('button')) return;
      if (this.window.matchMedia('(max-width: 700px)').matches) return;

      const rect = overlay.getBoundingClientRect();
      const startX = event.clientX;
      const startY = event.clientY;

      try { handle.setPointerCapture(event.pointerId); } catch (_) {}

      const move = (moveEvent) => {
        const left = Math.max(6, Math.min(
          this.window.innerWidth - rect.width - 6,
          rect.left + moveEvent.clientX - startX
        ));
        const top = Math.max(6, Math.min(
          this.window.innerHeight - rect.height - 54,
          rect.top + moveEvent.clientY - startY
        ));

        overlay.style.left = left + 'px';
        overlay.style.top = top + 'px';
        overlay.style.right = 'auto';
        overlay.style.bottom = 'auto';
      };

      const stop = () => {
        handle.removeEventListener('pointermove', move);
        handle.removeEventListener('pointerup', stop);
        handle.removeEventListener('pointercancel', stop);
      };

      handle.addEventListener('pointermove', move);
      handle.addEventListener('pointerup', stop);
      handle.addEventListener('pointercancel', stop);
    });
  }

  createViewerWindow(name, ext, sourceUrl, useEditor) {
    this.viewerCounter += 1;
    const id = 'documentWindow' + this.viewerCounter;
    const win = this.document.createElement('section');

    win.id = id;
    win.className = 'os-window os-document-window';
    if (ext === 'pdf') win.classList.add('os-pdf-window');
    win.dataset.windowTitle = name;
    win.dataset.dynamicWindow = '1';

    const titlebar = this.document.createElement('div');
    titlebar.className = 'os-window-titlebar';
    titlebar.setAttribute('data-window-drag-handle', '');

    const title = this.document.createElement('div');
    title.className = 'os-window-title';
    title.innerHTML = '<i class="fas ' + this.viewerIcon(ext) + '"></i><span></span>';
    const titleText = title.querySelector('span');
    if (titleText) titleText.textContent = name;

    const controls = this.document.createElement('div');
    controls.className = 'os-window-controls';
    controls.innerHTML =
      '<button type="button" data-window-minimize aria-label="Minimizar"><i class="fas fa-minus"></i></button>' +
      '<button type="button" data-window-maximize aria-label="Maximizar"><i class="far fa-square"></i></button>' +
      '<button type="button" data-window-close aria-label="Cerrar"><i class="fas fa-xmark"></i></button>';

    titlebar.appendChild(title);
    titlebar.appendChild(controls);

    const body = this.document.createElement('div');
    body.className = 'os-window-body os-viewer-body';
    body.appendChild(this.viewerContent(name, ext, sourceUrl, useEditor));

    const status = this.document.createElement('div');
    status.className = 'os-statusbar';
    status.innerHTML = '<span></span><span>ArcadeCloud OS</span>';
    const statusName = status.querySelector('span');
    if (statusName) statusName.textContent = useEditor ? 'Editor · ' + name : 'Visor · ' + name;

    win.appendChild(titlebar);
    win.appendChild(body);
    win.appendChild(status);

    if (this.desktop) this.desktop.appendChild(win);
    else this.document.body.appendChild(win);

    return win;
  }

  viewerContent(name, ext, sourceUrl, useEditor) {
    const wrapper = this.document.createElement('div');
    wrapper.className = 'os-viewer-content';

    if (useEditor) {
      const iframe = this.document.createElement('iframe');
      iframe.className = 'os-viewer-frame';
      iframe.src = sourceUrl;
      iframe.title = 'Editor de ' + name;
      wrapper.appendChild(iframe);
      return wrapper;
    }

    if (['jpg','jpeg','png','gif','webp','bmp','avif','tif','tiff','svg'].includes(ext)) {
      const img = this.document.createElement('img');
      img.className = 'os-viewer-image';
      img.src = sourceUrl;
      img.alt = name;
      wrapper.appendChild(img);
      return wrapper;
    }

    const iframe = this.document.createElement('iframe');
    iframe.className = 'os-viewer-frame';
    iframe.src = sourceUrl;
    iframe.title = 'Visor de ' + name;
    wrapper.appendChild(iframe);
    return wrapper;
  }

  bindFolderInfo() {
    this.document.addEventListener('click', (event) => {
      const target = event.target instanceof Element ? event.target : null;
      if (!target) return;

      const button = target.closest('[data-folder-info]');
      if (button) {
        event.preventDefault();
        event.stopPropagation();
        const live = button.closest('.os-explorer-live');
        const panel = live?.querySelector('[data-folder-info-panel]');
        if (!panel) return;
        const open = panel.hidden;
        panel.hidden = !open;
        button.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (open) this.loadFolderTotal(live);
        return;
      }

      const close = target.closest('[data-folder-info-close]');
      if (close) {
        const panel = close.closest('[data-folder-info-panel]');
        if (panel) panel.hidden = true;
        const live = close.closest('.os-explorer-live');
        live?.querySelector('[data-folder-info]')?.setAttribute('aria-expanded', 'false');
        return;
      }

      if (!target.closest('[data-folder-info-panel]')) {
        this.document.querySelectorAll('[data-folder-info-panel]').forEach((panel) => {
          panel.hidden = true;
        });
        this.document.querySelectorAll('[data-folder-info]').forEach((control) => {
          control.setAttribute('aria-expanded', 'false');
        });
      }
    });
  }

  async loadFolderTotal(live) {
    const output = live?.querySelector('[data-folder-total-bytes]');
    const route = live?.dataset.explorerRoute;
    if (!output || !route || output.dataset.loading === '1') return;
    output.dataset.loading = '1';
    const summary = live.querySelector('[data-folder-total-summary]');
    const show = value => {
      if (!live.isConnected || live.dataset.explorerRoute !== route) return;
      output.textContent = value;
      if (summary) summary.textContent = value;
    };
    show('Consultando…');
    try {
      const url = new URL('so.php', this.window.location.href);
      url.searchParams.set('ruta', route);
      url.searchParams.set('_os_fragment', 'explorer');
      url.searchParams.set('_folder_stats', '1');
      const response = await this.window.fetch(url, { credentials: 'same-origin', cache: 'no-store' });
      if (!response.ok) throw new Error('No disponible');
      const data = await response.json();
      if (live.isConnected && live.dataset.explorerRoute === route) show(String(data.formatted || 'No disponible'));
    } catch {
      show('No disponible');
    } finally {
      delete output.dataset.loading;
    }
  }

  bindSelectionActions() {
    this.document.addEventListener('click', async (event) => {
      const target = event.target instanceof Element ? event.target : null;
      const button = target?.closest('[data-selection-action]');
      if (!button) return;

      event.preventDefault();
      event.stopPropagation();

      const action = String(button.dataset.selectionAction || '');
      const owner = button.closest('.os-explorer-window');
      const selected = Array.from(owner?.querySelectorAll('.os-file-entry.is-selected') || []);
      const context = { sourceWindowId: owner?.dataset.windowId || '', sourceRoute: owner?.querySelector('.os-explorer-live')?.dataset.explorerRoute || '', entries: selected };
      if (action === 'copy' || action === 'cut') {
        if (selected[0]) this.window.ArcadeCloudOsClipboard?.captureFiles?.(selected[0], action, context);
      } else if (action === 'more') {
        if (selected[0]) this.showContext(selected[0], button.getBoundingClientRect().left, button.getBoundingClientRect().bottom);
      } else if (action === 'share') {
        this.window.ArcadeCloudOsShare?.openMultiple?.(selected);
        this.hideContext();
      } else if (action === 'download') {
        this.downloadSelectedFiles();
        this.hideContext();
      } else if (action === 'delete') {
        await this.deleteSelectedFiles();
        this.hideContext();
      }
    });
  }

  updateSelectionActions() {
    this.document.querySelectorAll('.os-explorer-window').forEach((owner) => {
      const host = owner.querySelector('.os-explorer-live [data-selection-actions]');
      if (!host) return;
      const selected = Array.from(owner.querySelectorAll('.os-file-entry.is-selected'));
      const hasSelection = selected.length > 0;
      host.hidden = !hasSelection;

      const count = host.querySelector('[data-selection-count]');
      if (count) count.textContent = String(selected.length);

      const hasLocked = selected.some((entry) => entry.dataset.locked === '1');
      const clipboard = this.window.ArcadeCloudOsClipboard;
      const transferBusy = Boolean(clipboard?.activeTransfer || clipboard?.clipboard?.transferPending);

      host.querySelectorAll('[data-selection-action]').forEach((button) => {
        const action = String(button.dataset.selectionAction || '');
        let disabled = !hasSelection;
        let title = '';

        if (['copy', 'cut', 'download', 'delete', 'share'].includes(action) && hasLocked) {
          disabled = true;
          title = 'Desbloquea los archivos protegidos para usar esta acción';
        }
        if (['copy', 'cut'].includes(action) && transferBusy) {
          disabled = true;
          title = 'Espera a que termine la transferencia actual';
        }
        if (action === 'more') {
          disabled = !hasSelection;
          title = hasSelection ? 'Mostrar más acciones para la selección' : '';
        }

        button.disabled = disabled;
        button.setAttribute('aria-disabled', disabled ? 'true' : 'false');
        if (title) button.title = title;
        else button.removeAttribute('title');
      });
    });
  }

  downloadSelectedFiles() {
    const selected = this.selectedFileEntries();
    if (!selected.length) return;
    if (selected.some((entry) => entry.dataset.locked === '1')) {
      this.notify('Desbloquea los archivos protegidos antes de descargarlos en grupo.', 'warning');
      return;
    }

    const form = this.document.createElement('form');
    form.method = 'POST';
    form.action = 'download_multiple.php';
    form.target = '_blank';
    form.hidden = true;

    selected.forEach((entry) => {
      const key = String(entry.dataset.key || '');
      if (!key) return;
      const input = this.document.createElement('input');
      input.type = 'hidden';
      input.name = 'archivos[]';
      input.value = key;
      form.appendChild(input);
    });

    this.document.body.appendChild(form);
    form.submit();
    form.remove();
  }

  async deleteSelectedFiles() {
    const selected = this.selectedFileEntries();
    if (!selected.length) return;
    if (selected.some((entry) => entry.dataset.locked === '1')) {
      this.notify('Desbloquea los archivos protegidos antes de eliminarlos.', 'warning');
      return;
    }

    const keys = selected.map((entry) => String(entry.dataset.key || '')).filter(Boolean);
    if (!keys.length) return;
    const operations = this.window.ArcadeCloudFilesystemOperations;
    if (!operations) {
      this.notify('El servicio de operaciones no está disponible.', 'danger');
      return;
    }
    const confirmed = await operations.confirm({
      title: 'Eliminar ' + keys.length + ' elementos',
      message: 'Los archivos seleccionados se eliminarán de forma permanente.',
      confirmLabel: 'Eliminar',
      danger: true
    });
    if (!confirmed) return;

    try {
      const owner = selected[0]?.closest('.os-explorer-window');
      const live = owner?.querySelector('.os-explorer-live');
      const route = String(live?.dataset.explorerRoute || this.window.DRIVE_INITIAL_ROUTE || '');
      await operations.run({
        type: 'delete', items: keys, sourceRoute: route,
        sourceWindowId: String(owner?.dataset.windowId || '')
      }, () => operations.request('delete_multiple.php', { archivos_json: JSON.stringify(keys) }));
      this.notify('Archivos eliminados correctamente.', 'success');
    } catch (error) {
      this.notify(error?.message || 'No se pudieron eliminar los archivos.', 'danger');
    }
  }

  async protectFile(entry) {
    const key = String(entry?.dataset?.key || '');
    if (!key) return;
    const security = this.window.ArcadeCloudFileSecurity;
    if (!security?.protect) {
      this.notify('El módulo de seguridad no está disponible.', 'warning');
      return;
    }

    try {
      const changed = await security.protect(key);
      if (changed) await this.refreshCurrentExplorer();
    } catch (error) {
      this.notify(error?.message || 'No se pudo proteger el archivo.', 'danger');
    }
  }

  async unlockFile(entry) {
    const key = String(entry?.dataset?.key || '');
    if (!key) return;
    const security = this.window.ArcadeCloudFileSecurity;
    if (!security?.unlock) {
      this.notify('El módulo de seguridad no está disponible.', 'warning');
      return;
    }

    try {
      const changed = await security.unlock(key, String(entry.dataset.hint || ''));
      if (changed) await this.refreshCurrentExplorer();
    } catch (error) {
      this.notify(error?.message || 'No se pudo desbloquear el archivo.', 'danger');
    }
  }

  async relockFile(entry) {
    const key = String(entry?.dataset?.key || '');
    if (!key) return;
    const security = this.window.ArcadeCloudFileSecurity;
    if (!security?.relock) {
      this.notify('El módulo de seguridad no está disponible.', 'warning');
      return;
    }

    try {
      const changed = await security.relock(key);
      if (changed) await this.refreshCurrentExplorer();
    } catch (error) {
      this.notify(error?.message || 'No se pudo bloquear de nuevo.', 'danger');
    }
  }

  async unsecureFile(entry) {
    const key = String(entry?.dataset?.key || '');
    if (!key) return;
    const security = this.window.ArcadeCloudFileSecurity;
    if (!security?.unsecure) {
      this.notify('El módulo de seguridad no está disponible.', 'warning');
      return;
    }

    try {
      const changed = await security.unsecure(key);
      if (changed) await this.refreshCurrentExplorer();
    } catch (error) {
      this.notify(error?.message || 'No se pudo quitar la protección.', 'danger');
    }
  }

  async refreshCurrentExplorer() {
    this.hideContext();
    const live = this.document.querySelector('.os-explorer-window.is-active .os-explorer-live');
    const route = String(live?.dataset.explorerRoute || this.window.DRIVE_INITIAL_ROUTE || '');
    const page = Math.max(1, parseInt(String(live?.dataset.explorerPage || '1'), 10) || 1);
    if (route) await this.refreshExplorer(route, { page, replaceHistory: true });
  }

  bindContextActions() {
    this.context?.querySelector('[data-context-page-up]')?.addEventListener('click', (event) => { event.preventDefault(); event.stopPropagation(); this.changeContextPage(-1); });
    this.context?.querySelector('[data-context-page-down]')?.addEventListener('click', (event) => { event.preventDefault(); event.stopPropagation(); this.changeContextPage(1); });
    this.context?.querySelectorAll('[data-file-action]').forEach((button) => {
      button.addEventListener('click', () => this.runFileAction(button.dataset.fileAction || ''));
    });
  }

  async runFileAction(action) {
    if (!this.activeFile) return;
    const entry = this.activeFile;
    const key = String(entry.dataset.key || '');
    const name = String(entry.dataset.name || key);

    if (action === 'rename') {
      this.hideContext();
      const modal = this.document.getElementById('osRenameFileModal');
      const form = this.document.getElementById('osRenameFileForm');
      const input = this.document.getElementById('osRenameFileName');
      const error = this.document.getElementById('osRenameFileError');
      if (!modal || !form || !input) return;
      input.value = name;
      if (error) { error.hidden = true; error.textContent = ''; }
      form.onsubmit = async (event) => {
        event.preventDefault();
        const nextName = input.value.trim();
        if (!nextName) return;
        const submit = form.querySelector('[type="submit"]');
        if (submit) submit.disabled = true;
        try {
          const params = new URLSearchParams({key, nombre_nuevo:nextName});
          const response = await this.window.fetch('renombrar_archivo.php',{
            method:'POST',credentials:'same-origin',
            headers:{
              'Content-Type':'application/x-www-form-urlencoded;charset=UTF-8',
              'X-Requested-With':'XMLHttpRequest',
              'X-Drive-CSRF':String(this.window.DRIVE_UPLOAD_CSRF || '')
            },
            body:params.toString()
          });
          const result = await response.json();
          if (!response.ok || (result.ok !== true && result.estado !== 'ok')) {
            throw new Error(result.mensaje || result.error || 'No se pudo cambiar el nombre.');
          }
          this.window.jQuery?.(modal).modal('hide');
          await this.refreshCurrentExplorer();
          this.notify('Nombre actualizado.', 'success');
        } catch (failure) {
          if (error) { error.textContent = failure.message || 'No se pudo cambiar el nombre.'; error.hidden = false; }
        } finally {
          if (submit) submit.disabled = false;
        }
      };
      this.window.jQuery?.(modal).modal('show');
      return;
    }

    if (action === 'zip-compress' || action === 'zip-extract') {
      const items = action === 'zip-extract' ? [entry] : this.selectedFileEntries();
      if (!items.length || items.some(item => item.dataset.locked === '1' || !item.dataset.key)) return;
      this.window.ArcadeCloudDesktop?.openZipManager({mode:action === 'zip-extract' ? 'extract' : 'compress', keys:items.map(item=>item.dataset.key)});
      this.hideContext();
      return;
    }

    if (action === 'explore-zip') {
      const url = 'zip_explorer.php?archivo=' + encodeURIComponent(String(entry.dataset.key || ''));
      const win = this.createViewerWindow('ZIP · ' + String(entry.dataset.name || 'Archivo'), 'zip', url, false);
      this.registerWindow(win);
      this.hideContext();
      return;
    }

    if (action === 'open-tab') {
      if (entry.dataset.locked === '1' || String(entry.dataset.ext || '').toLowerCase() !== 'pdf') return;
      const key = String(entry.dataset.key || '');
      if (!key) return;
      const url = 'ver_pdf.php?archivo=' + encodeURIComponent(key);
      const opened = this.window.open(url, '_blank');
      if (opened) opened.opener = null;
      else this.notify('Permite las ventanas emergentes para abrir el PDF en otra pestaña.', 'warning');
      this.hideContext();
      return;
    }

    if (action === 'open') {
      this.openFileEntry(entry, false);
      return;
    }

    if (action === 'open-with') {
      const service = this.window.ArcadeCloudFileApplications;
      const appId = await service?.chooseApplication(entry);
      if (appId) {
        try { service.openFile(entry, { appId }); } catch (error) { this.notify(error?.message || 'No se pudo abrir el archivo.', 'warning'); }
      }
      this.hideContext();
      return;
    }

    if (action === 'office' && entry.dataset.officeUrl) {
      const opened = this.window.open(entry.dataset.officeUrl, '_blank');
      if (opened) opened.opener = null;
      else this.notify('El navegador bloqueó la nueva pestaña de Office.', 'warning');
      this.hideContext();
      return;
    }

    if (action === 'edit-image') {
      try { this.window.ArcadeCloudFileApplications?.openFile(entry, { appId: 'image-editor' }); }
      catch (error) { this.notify(error.message, 'warning'); }
      this.hideContext();
      return;
    }

    if (action === 'edit') {
      this.openFileEntry(entry, true);
      return;
    }

    if (action === 'download' && entry.dataset.downloadUrl) {
      this.window.location.href = entry.dataset.downloadUrl;
      this.hideContext();
      return;
    }

    if (action === 'details') {
      this.openFileDetails(entry);
      return;
    }

    if (action === 'wallpaper' && entry.dataset.wallpaperUrl) {
      this.window.ArcadeCloudOsAppearance?.setWallpaper(entry.dataset.wallpaperUrl, name);
      this.hideContext();
      return;
    }

    if (action === 'security-lock') {
      this.protectFile(entry);
      return;
    }

    if (action === 'security-unlock') {
      this.unlockFile(entry);
      return;
    }

    if (action === 'security-relock') {
      this.relockFile(entry);
      return;
    }

    if (action === 'security-unsecure') {
      this.unsecureFile(entry);
      return;
    }

    if (action === 'classic') {
      this.window.location.href = entry.dataset.classicUrl || 's3.php';
      return;
    }

    const serviceActions = {
      textract: () => this.invokeGlobal('extraerTexto', [key]),
      transcribe: () => this.invokeGlobal('abrirModalTranscribir', [key, name]),
      polly: () => this.invokeGlobal('abrirModalPolly', [key, name]),
      translate: () => this.invokeGlobal('abrirModalTraducir', [key, name]),
      rekognition: () => this.invokeGlobal('abrirModalRekognition', [key]),
      comprehend: () => this.invokeComprehend(key, name),
      'video-segment': async () => {
        try {
          const player = this.window.ArcadeCloudMediaCloud;
          const file = this.window.ArcadeCloudFileApplications?.fileFromEntry(entry);
          if (!player || !file || file.locked || file.extension !== 'mp4') {
            throw new Error('El editor de segmentos requiere un MP4 disponible.');
          }
          await player.open(file, {type: 'video', segmentEditor: true});
        } catch (error) {
          this.notify(error.message || 'No se pudo abrir el editor de segmentos.', 'warning');
        }
      },
      'split-video': () => this.invokeMediaProcessing(entry, 'split_video'),
      'extract-mp3': () => this.invokeMediaProcessing(entry, 'extract_mp3'),
      'split-audio': () => this.invokeMediaProcessing(entry, 'split_audio')
    };

    const runner = serviceActions[action];
    if (runner) {
      runner();
      this.hideContext();
    }
  }

  invokeGlobal(name, args) {
    const fn = this.window[name];
    if (typeof fn !== 'function') {
      this.notify('La herramienta todavía no está disponible en este nodo: ' + name, 'warning');
      return false;
    }

    fn.apply(this.window, args || []);
    return true;
  }

  invokeComprehend(key, name) {
    const module = this.window.ArcadeCloudDrive &&
      this.window.ArcadeCloudDrive.modules &&
      this.window.ArcadeCloudDrive.modules['aws-comprehend'];

    if (!module || typeof module.analyze !== 'function') {
      this.notify('Amazon Comprehend todavía no está disponible.', 'warning');
      return false;
    }

    module.analyze(key, name);
    return true;
  }

  invokeMediaProcessing(entry, operation) {
    const module = this.window.ArcadeCloudDrive &&
      this.window.ArcadeCloudDrive.modules &&
      this.window.ArcadeCloudDrive.modules.mediaProcessing;

    if (!module || typeof module.openModal !== 'function') {
      this.notify('El procesamiento multimedia todavía no está disponible.', 'warning');
      return false;
    }

    module.openModal(entry, operation);
    return true;
  }

  bindDocumentDismiss() {
    this.document.addEventListener('click', (event) => {
      if (!event.target.closest('#fileContextMenu, .os-file-entry, .os-entry-menu[aria-controls="fileContextMenu"]')) {
        this.hideContext();
      }

      if (!event.target.closest('#osLauncher') && !event.target.closest('#osStart')) {
        this.closeLauncher();
      }

      if (!event.target.closest('#osTaskContext') && !event.target.closest('.os-task-more')) {
        this.hideTaskContext();
      }
    });
  }

  bindTaskRefresh() {
    [
      'drive:storage-changed',
      'drive:transcribe-completed',
      'drive:polly-task-completed',
      'drive:move-task-completed'
    ].forEach((eventName) => {
      this.document.addEventListener(eventName, () => this.markExplorerStale());
    });
  }

  markExplorerStale() {
    const refresh = this.document.querySelector('.os-explorer-toolbar a[title="Actualizar"]');
    if (!refresh) return;
    refresh.classList.add('has-update');
    refresh.title = 'Hay cambios nuevos. Actualizar carpeta';
  }

  notify(message, type) {
    let box = this.document.getElementById('osNotice');
    if (!box) {
      box = this.document.createElement('div');
      box.id = 'osNotice';
      box.className = 'os-notice';
      box.setAttribute('role', 'status');
      this.document.body.appendChild(box);
    }

    box.className = 'os-notice is-' + String(type || 'info');
    box.textContent = String(message || '');
    box.hidden = false;
    this.window.setTimeout(() => {
      if (box) box.hidden = true;
    }, 6000);
  }

  updateClock() {
    const clock = this.document.getElementById('osClock');
    if (!clock) return;

    const now = new Date();
    const time = new Intl.DateTimeFormat(undefined, {
      hour: '2-digit',
      minute: '2-digit',
      second: '2-digit'
    }).format(now);
    const date = new Intl.DateTimeFormat(undefined, {
      weekday: 'short',
      day: '2-digit',
      month: '2-digit',
      year: 'numeric'
    }).format(now);

    clock.innerHTML = '<strong></strong><small></small>';
    const timeNode = clock.querySelector('strong');
    const dateNode = clock.querySelector('small');
    if (timeNode) timeNode.textContent = time;
    if (dateNode) dateNode.textContent = date;
  }
}

window.ArcadeCloudOsShell = new ArcadeCloudOsShell(window, document).init();
