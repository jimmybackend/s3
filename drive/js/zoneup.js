class ZonePhotoUpload {
  constructor(zone) {
    this.zone = zone;
    this.dropzone = zone.querySelector('#photo-dropzone');
    this.input = zone.querySelector('#photos');
    this.folderInput = zone.querySelector('#photo-folder');
    this.chooseFolder = zone.querySelector('#choose-photo-folder');
    this.folderMessage = zone.querySelector('#photo-folder-message');
    this.retry = zone.querySelector('#retry-photos');
    this.status = zone.querySelector('#photo-status');
    this.list = zone.querySelector('#photo-list');
    this.pending = new Set();
    this.failed = new Set();
    this.active = 0;
    this.saved = 0;
    this.cancelled = 0;
    this.authorizationError = false;
  }

  bind() {
    this.dropzone.addEventListener('click', () => this.input.click());
    this.chooseFolder.hidden = !('webkitdirectory' in this.folderInput);
    this.chooseFolder.addEventListener('click', () => this.folderInput.click());
    for (const input of [this.input, this.folderInput]) {
      input.addEventListener('change', () => {
        this.showFolderMessage('');
        this.addFiles(Array.from(input.files, file => ({
          file, folder: (file.webkitRelativePath || '').split('/').slice(0, -1).join('/')
        })));
        input.value = '';
      });
    }
    this.dropzone.addEventListener('dragover', event => {
      event.preventDefault();
      this.dropzone.classList.add('zoneup-dragging');
    });
    this.dropzone.addEventListener('dragleave', () => this.dropzone.classList.remove('zoneup-dragging'));
    this.dropzone.addEventListener('drop', event => {
      event.preventDefault();
      this.dropzone.classList.remove('zoneup-dragging');
      this.addDrop(event.dataTransfer);
    });
    this.retry.addEventListener('click', () => {
      for (const item of this.failed) this.requeue(item);
      this.pump();
    });
    window.addEventListener('beforeunload', event => {
      if (this.active || this.pending.size) {
        event.preventDefault();
        event.returnValue = '';
      }
    });
  }

  async addDrop(transfer) {
    this.showFolderMessage('');
    // Capture entries while the drop event still grants access to its file list.
    const files = [];
    const entries = [];
    for (const item of Array.from(transfer.items || [])) {
      if (item.kind !== 'file') continue;
      const entry = item.webkitGetAsEntry?.();
      if (entry?.isDirectory) {
        entries.push(entry);
      } else {
        const file = item.getAsFile();
        if (file) files.push({ file, folder: '' });
      }
    }
    if (!entries.length && !files.length) {
      for (const file of transfer.files) files.push({ file, folder: '' });
    }
    this.addFiles(files);
    if (!entries.length) return;

    this.showFolderMessage('Leyendo las carpetas…');
    let unreadable = false;
    const folders = [];
    for (const entry of entries) {
      try {
        await this.readDirectory(entry, '', folders);
      } catch {
        unreadable = true;
      }
    }
    if (unreadable) {
      this.showFolderMessage('Algunas fotos de la carpeta no se pudieron leer. Puedes volver a elegir la carpeta.');
    } else if (!folders.length) {
      this.showFolderMessage('Las carpetas seleccionadas están vacías.');
    } else {
      this.showFolderMessage('');
    }
    this.addFiles(folders);
  }

  async readDirectory(entry, parent, files) {
    const folder = parent ? parent + '/' + entry.name : entry.name;
    const reader = entry.createReader();
    let failed = false;
    // A reader can return a partial batch even when more entries are available.
    while (true) {
      const batch = await new Promise((resolve, reject) => reader.readEntries(resolve, reject));
      if (!batch.length) break;
      for (const child of batch) {
        try {
          if (child.isDirectory) {
            await this.readDirectory(child, folder, files);
          } else if (child.isFile) {
            const file = await new Promise((resolve, reject) => child.file(resolve, reject));
            files.push({ file, folder });
          }
        } catch {
          failed = true;
        }
      }
    }
    if (failed) throw new Error('No se pudo leer el contenido de la carpeta.');
  }

  showFolderMessage(message) {
    this.folderMessage.textContent = message;
    this.folderMessage.hidden = !message;
  }

  addFiles(files) {
    if (!files.length) return;
    const maxBytes = Number(this.zone.dataset.maxBytes);
    const rows = document.createDocumentFragment();
    for (const { file, folder } of files) {
      const item = this.createItem(file, folder);
      rows.append(item.row);
      if (!file.size || file.size > maxBytes) {
        item.permanent = true;
        this.failed.add(item);
        this.setState(item, 'Vacía o supera el límite de tamaño', 'failed');
      } else {
        this.pending.add(item);
        this.setState(item, 'En cola', 'pending');
      }
    }
    this.list.append(rows);
    this.list.hidden = !this.list.childElementCount;
    this.pump();
  }

  createItem(file, folder) {
    const row = document.createElement('li');
    row.className = 'zoneup-file';
    row.innerHTML = '<div class="zoneup-file-info"><strong></strong><small></small></div>'
      + '<div class="zoneup-transfer"><progress max="100" value="0"></progress><span></span></div>'
      + '<div class="zoneup-file-actions">'
      + '<button type="button" class="btn secondary" data-cancel>Cancelar</button>'
      + '<button type="button" class="btn secondary" data-retry hidden>Reintentar</button>'
      + '</div>';
    const name = row.querySelector('strong');
    const displayName = folder ? folder + '/' + file.name : file.name;
    name.textContent = displayName;
    row.querySelector('small').textContent = file.size < 1048576
      ? `${(file.size / 1024).toLocaleString('es-MX', { maximumFractionDigits: 1 })} KB`
      : `${(file.size / 1048576).toLocaleString('es-MX', { maximumFractionDigits: 1 })} MB`;

    const item = {
      file, folder, row, label: row.querySelector('span'), progress: row.querySelector('progress'),
      cancel: row.querySelector('[data-cancel]'), retry: row.querySelector('[data-retry]')
    };
    item.cancel.setAttribute('aria-label', 'Cancelar ' + displayName);
    item.retry.setAttribute('aria-label', 'Reintentar ' + displayName);
    item.progress.setAttribute('aria-label', 'Progreso de ' + displayName);
    item.cancel.addEventListener('click', () => {
      if (item.request && !item.cancel.disabled) {
        item.request.abort();
      } else if (this.pending.delete(item)) {
        this.removeCancelled(item);
        this.updateSummary();
      }
    });
    item.retry.addEventListener('click', () => {
      this.requeue(item);
      this.pump();
    });
    return item;
  }

  setState(item, text, state) {
    item.label.textContent = text;
    const canCancel = state === 'pending' || state === 'uploading';
    item.cancel.hidden = !canCancel;
    item.cancel.disabled = !canCancel;
    item.retry.hidden = state !== 'failed' || item.permanent || this.authorizationError;
  }

  requeue(item) {
    if (this.authorizationError || item.permanent || !this.failed.delete(item)) return;
    item.progress.value = 0;
    this.pending.add(item);
    this.setState(item, 'En cola', 'pending');
  }

  removeCancelled(item) {
    this.cancelled++;
    item.row.remove();
    this.list.hidden = !this.list.childElementCount;
  }

  pump() {
    while (!this.authorizationError && this.active < 3 && this.pending.size) {
      const item = this.pending.values().next().value;
      this.pending.delete(item);
      this.active++;
      this.upload(item);
    }
    this.updateSummary();
  }

  upload(item) {
    const request = new XMLHttpRequest();
    item.request = request;
    let timer;
    let stalled = false;
    let sent = false;
    const watchProgress = () => {
      clearTimeout(timer);
      timer = setTimeout(() => {
        stalled = true;
        request.abort();
      }, 180000);
    };
    const finish = (state, message) => {
      clearTimeout(timer);
      item.request = null;
      if (state === 'saved') {
        this.saved++;
        item.progress.value = 100;
      } else if (state === 'cancelled') {
        this.removeCancelled(item);
      } else {
        this.failed.add(item);
      }
      if (state !== 'cancelled') this.setState(item, message, state);
      this.active--;
      this.pump();
    };

    request.upload.addEventListener('progress', event => {
      watchProgress();
      if (event.lengthComputable && event.total > 0) {
        const percent = Math.min(99, Math.floor(event.loaded * 100 / event.total));
        item.progress.value = percent;
        this.setState(item, `Subiendo · ${percent}%`, 'uploading');
      }
    });
    request.upload.addEventListener('load', () => {
      sent = true;
      watchProgress();
      item.progress.value = 100;
      this.setState(item, '100% enviado · guardando', 'saving');
    });
    request.addEventListener('load', () => {
      const result = request.response;
      if (request.status >= 200 && request.status < 300 && result?.ok) {
        finish('saved', 'Guardada · 100%');
        return;
      }
      if (request.status === 403) this.authorizationError = true;
      item.permanent = [400, 409, 413].includes(request.status);
      finish('failed', result?.error || (request.status === 413
        ? 'La foto supera el límite del servidor.'
        : 'No se pudo confirmar la subida.'));
    });
    request.addEventListener('error', () => finish('failed', 'Se interrumpió la conexión.'));
    request.addEventListener('abort', () => finish(
      stalled ? 'failed' : 'cancelled',
      stalled ? (sent ? 'El servidor aún no confirmó el guardado.' : 'La transferencia dejó de avanzar.') : 'Cancelada'
    ));

    const form = new FormData();
    form.set('action', 'photo');
    form.set('csrf', this.zone.dataset.csrf);
    form.set('selection', this.zone.dataset.selection);
    if (item.folder) form.set('relative_folder', item.folder);
    form.set('photo', item.file);
    request.open('POST', 'zoneup.php');
    request.responseType = 'json';
    this.setState(item, 'Subiendo · 0%', 'uploading');
    watchProgress();
    request.send(form);
  }

  updateSummary() {
    this.retry.hidden = this.active > 0 || this.authorizationError || ![...this.failed].some(item => !item.permanent);
    this.status.textContent = `Guardadas: ${this.saved} · Subiendo: ${this.active} · Pendientes: ${this.pending.size} · Fallidas: ${this.failed.size} · Canceladas: ${this.cancelled}`
      + (this.authorizationError ? ' Confirma de nuevo el destinatario para continuar.' : '');
  }
}

const zone = document.getElementById('zoneup');
if (zone) new ZonePhotoUpload(zone).bind();
