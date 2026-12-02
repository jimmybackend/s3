class ZonePhotoUpload {
  constructor(zone) {
    this.zone = zone;
    this.dropzone = zone.querySelector('#photo-dropzone');
    this.input = zone.querySelector('#photos');
    this.start = zone.querySelector('#upload-photos');
    this.retry = zone.querySelector('#retry-photos');
    this.status = zone.querySelector('#photo-status');
    this.list = zone.querySelector('#photo-list');
    this.pending = [];
    this.failed = [];
    this.recent = [];
    this.active = 0;
    this.saved = 0;
    this.running = false;
    this.authorizationError = false;
  }

  bind() {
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
    this.start.addEventListener('click', () => this.run());
    this.retry.addEventListener('click', () => {
      this.pending.push(...this.failed.filter(item => !item.permanent));
      this.failed = this.failed.filter(item => item.permanent);
      this.run();
    });
    window.addEventListener('beforeunload', event => {
      if (this.active || this.pending.length || this.failed.some(item => !item.permanent)) {
        event.preventDefault();
        event.returnValue = '';
      }
    });
  }

  addFiles(files) {
    const maxBytes = Number(this.zone.dataset.maxBytes);
    for (const file of files) {
      if (!file.size || file.size > maxBytes) {
        this.failed.push({ file, error: 'La foto está vacía o supera el límite de tamaño.', permanent: true });
      } else {
        this.pending.push({ file });
      }
    }
    if (this.running) this.run();
    else this.render();
  }

  run() {
    this.running = !this.authorizationError;
    while (this.running && this.active < 3 && this.pending.length) {
      const item = this.pending.shift();
      this.active++;
      void this.upload(item);
    }
    if (!this.active) this.running = false;
    this.render();
  }

  async upload(item) {
    try {
      const form = new FormData();
      form.set('action', 'photo');
      form.set('csrf', this.zone.dataset.csrf);
      form.set('selection', this.zone.dataset.selection);
      form.set('photo', item.file);
      const response = await fetch('zoneup.php', {
        method: 'POST', body: form, credentials: 'same-origin',
        signal: AbortSignal.timeout(120000)
      });
      const result = await response.json().catch(() => ({}));
      if (!response.ok || !result.ok) {
        if (response.status === 403) this.authorizationError = true;
        if ([400, 409, 413].includes(response.status)) item.permanent = true;
        const detail = response.status === 413 ? 'La foto supera el tamaño aceptado por el servidor.' : 'No se pudo confirmar la subida.';
        throw new Error(result.error || detail);
      }
      this.saved++;
      this.recent.unshift(result.name);
      if (this.recent.length > 15) this.recent.pop();
    } catch (error) {
      item.error = error.name === 'TimeoutError' ? 'La subida tardó demasiado.' : error.message;
      this.failed.push(item);
    } finally {
      this.active--;
      this.run();
    }
  }

  render() {
    this.start.disabled = this.running || this.authorizationError || !this.pending.length;
    this.retry.disabled = this.running || this.authorizationError || !this.failed.some(item => !item.permanent);
    this.status.textContent = `Guardadas: ${this.saved} · Subiendo: ${this.active} · Pendientes: ${this.pending.length} · Fallidas: ${this.failed.length}`
      + (this.authorizationError ? ' Vuelve a abrir tu enlace de carga para confirmar el destinatario.' : '');
    const rows = [
      ...this.failed.slice(-15).map(item => `${item.file.name}: ${item.error}`),
      ...this.recent.map(name => `Guardada: ${name}`)
    ];
    this.list.replaceChildren(...rows.map(label => {
      const row = document.createElement('li');
      row.textContent = label;
      return row;
    }));
  }
}

const zone = document.getElementById('zoneup');
if (zone) new ZonePhotoUpload(zone).bind();
