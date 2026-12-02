class ZonePhotoUpload {
  constructor(zone) {
    this.zone = zone;
    this.dropzone = zone.querySelector('#photo-dropzone');
    this.input = zone.querySelector('#photos');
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
    this.input.addEventListener('change', () => {
      this.addFiles(this.input.files);
      this.input.value = '';
    });
    this.dropzone.addEventListener('dragover', event => {
      event.preventDefault();
      this.dropzone.classList.add('zoneup-dragging');
    });
    this.dropzone.addEventListener('dragleave', () => this.dropzone.classList.remove('zoneup-dragging'));
    this.dropzone.addEventListener('drop', event => {
      event.preventDefault();
      this.dropzone.classList.remove('zoneup-dragging');
      this.addFiles(event.dataTransfer.files);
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

  addFiles(files) {
    const maxBytes = Number(this.zone.dataset.maxBytes);
    const rows = document.createDocumentFragment();
    for (const file of files) {
      const item = this.createItem(file);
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

  createItem(file) {
    const row = document.createElement('li');
    row.className = 'zoneup-file';
    row.innerHTML = '<div class="zoneup-file-info"><strong></strong><small></small></div>'
      + '<div class="zoneup-transfer"><progress max="100" value="0"></progress><span></span></div>'
      + '<div class="zoneup-file-actions">'
      + '<button type="button" class="btn secondary" data-cancel>Cancelar</button>'
      + '<button type="button" class="btn secondary" data-retry hidden>Reintentar</button>'
      + '<button type="button" class="btn secondary" data-remove hidden>Quitar de la lista</button>'
      + '</div>';
    const name = row.querySelector('strong');
    name.textContent = file.name;
    row.querySelector('small').textContent = file.size < 1048576
      ? `${(file.size / 1024).toLocaleString('es-MX', { maximumFractionDigits: 1 })} KB`
      : `${(file.size / 1048576).toLocaleString('es-MX', { maximumFractionDigits: 1 })} MB`;

    const item = {
      file, row, label: row.querySelector('span'), progress: row.querySelector('progress'),
      cancel: row.querySelector('[data-cancel]'), retry: row.querySelector('[data-retry]'),
      remove: row.querySelector('[data-remove]')
    };
    item.cancel.setAttribute('aria-label', 'Cancelar ' + file.name);
    item.retry.setAttribute('aria-label', 'Reintentar ' + file.name);
    item.remove.setAttribute('aria-label', 'Quitar de la lista ' + file.name);
    item.progress.setAttribute('aria-label', 'Progreso de ' + file.name);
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
    item.remove.addEventListener('click', () => {
      this.failed.delete(item);
      this.removeRow(item);
      this.updateSummary();
    });
    return item;
  }

  setState(item, text, state) {
    item.label.textContent = text;
    const canCancel = state === 'pending' || state === 'uploading';
    item.cancel.hidden = !canCancel;
    item.cancel.disabled = !canCancel;
    item.retry.hidden = state !== 'failed' || item.permanent || this.authorizationError;
    item.remove.hidden = state !== 'failed' && state !== 'saved';
  }

  requeue(item) {
    if (this.authorizationError || item.permanent || !this.failed.delete(item)) return;
    item.progress.value = 0;
    this.pending.add(item);
    this.setState(item, 'En cola', 'pending');
  }

  removeRow(item) {
    item.row.remove();
    this.list.hidden = !this.list.childElementCount;
  }

  removeCancelled(item) {
    this.cancelled++;
    this.removeRow(item);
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
