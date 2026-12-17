'use strict';

class RecycleBinApp {
  items = this.byId('items');
  status = this.byId('status');
  selected = new Set();
  dates = new Intl.DateTimeFormat('es-MX', {
    dateStyle: 'medium', timeStyle: 'short', timeZone: 'America/Mexico_City'
  });
  dayKey = new Intl.DateTimeFormat('en-CA', {
    year: 'numeric', month: '2-digit', day: '2-digit', timeZone: 'America/Mexico_City'
  });
  labels = {
    deleting: 'Eliminación en progreso', available: 'Disponible',
    restoring: 'Restauración en progreso', partial: 'Resultado parcial',
    review: 'Requiere revisión', restored: 'Restaurado', expired: 'Expirado'
  };
  page = 1;
  refreshId = 0;
  restoreId = '';
  restoreItem = '';
  destinationPath = '';
  destinationParent = null;
  timer;

  searchDebounce;

  constructor() {
    this.syncTheme();
    this.bindEvents();
    this.update();
  }

  byId(id) { return document.getElementById(id); }

  syncTheme() {
    if (window.parent === window) return;
    document.body.classList.add('is-embedded');
    try {
      const parentBody = window.parent.document.body;
      if (!parentBody) return;
      const apply = () => {
        const light = parentBody.classList.contains('os-theme-light');
        document.body.classList.toggle('os-theme-light', light);
        document.body.classList.toggle('os-theme-dark', !light);
      };
      apply();
      const observer = new MutationObserver(apply);
      observer.observe(parentBody, { attributes: true, attributeFilter: ['class'] });
      window.addEventListener('pagehide', () => observer.disconnect(), { once: true });
    } catch (_) {
      // Keep ArcadeCloud's dark default when the parent is inaccessible.
    }
  }

  setPanel(id = '') {
    document.querySelectorAll('[data-recycle-panel]').forEach(button => {
      const open = button.dataset.recyclePanel === id;
      button.setAttribute('aria-expanded', String(open));
      this.byId(button.dataset.recyclePanel).hidden = !open;
    });
  }

  bindToolbar() {
    document.querySelectorAll('[data-recycle-panel]').forEach(button => {
      button.addEventListener('click', () => {
        const id = button.getAttribute('aria-expanded') === 'true' ? '' : button.dataset.recyclePanel;
        this.setPanel(id);
        if (id === 'search-panel') this.byId('query').focus();
        if (id === 'view-panel') this.byId('kind').focus();
        if (id === 'file-panel') this.byId('select-page').focus();
      });
    });
    document.addEventListener('click', event => {
      if (!event.target.closest('.recycle-controls')) this.setPanel();
    });
    document.addEventListener('keydown', event => {
      const openButton = document.querySelector('[data-recycle-panel][aria-expanded="true"]');
      if (event.key === 'Escape' && openButton) {
        this.setPanel();
        openButton.focus();
      }
    });
  }

  updateFilterIndicators() {
    document.querySelector('[data-recycle-panel="search-panel"]').classList.toggle('has-filter',
      this.byId('query').value.trim() !== '');
    document.querySelector('[data-recycle-panel="view-panel"]').classList.toggle('has-filter',
      Boolean(this.byId('kind').value || this.byId('period').value || this.byId('sort').value !== 'date'));
  }

  date(value) {
    return new Date(value.replace(' ', 'T') + 'Z');
  }

  group(value) {
    if (!value) return 'Operaciones pendientes';
    const days = (Date.parse(this.dayKey.format(new Date())) - Date.parse(this.dayKey.format(this.date(value)))) / 86400000;
    if (days <= 0) return 'Hoy';
    if (days === 1) return 'Ayer';
    if (days <= 7) return 'Últimos 7 días';
    if (days <= 15) return 'De 8 a 15 días';
    if (days <= 30) return 'De 16 a 30 días';
    return 'Más de 30 días';
  }

  bytes(value) {
    let size = Number(value || 0);
    let power = 0;
    while (size >= 1024 && power < 4) {
      size /= 1024;
      power++;
    }
    return `${size.toLocaleString('es-MX', { maximumFractionDigits: 1 })} ${['B', 'KiB', 'MiB', 'GiB', 'TiB'][power]}`;
  }

  element(tag, value, className) {
    const node = document.createElement(tag);
    if (value) node.textContent = value;
    if (className) node.className = className;
    return node;
  }

  async request(params, post = false) {
    const payload = new URLSearchParams(params);
    const response = await fetch(post ? 'recycle-bin-api.php' : `recycle-bin-api.php?${payload}`, post ? {
      method: 'POST', headers: { 'X-Drive-CSRF': document.body.dataset.csrf }, body: payload
    } : { cache: 'no-store' });
    const result = await response.json();
    if (!response.ok || !result.ok) throw Object.assign(new Error(result.error || 'Operación no disponible.'), { status: response.status });
    return result.data;
  }

  selectionChanged() {
    const boxes = [...this.items.querySelectorAll('input[type=checkbox]')].filter(box => !box.disabled);
    const restore = this.byId('restore-selected');
    restore.disabled = restore.hidden = this.selected.size === 0;
    restore.textContent = `Restaurar (${this.selected.size})`;
    this.byId('select-page').disabled = boxes.length === 0;
    this.byId('select-page').checked = boxes.length > 0 && boxes.every(box => box.checked);
    this.byId('select-page').indeterminate = boxes.some(box => box.checked) && !this.byId('select-page').checked;
  }

  entry(row) {
    const available = ['available', 'partial'].includes(row.state) && row.logical_bytes !== null;
    const busy = ['deleting', 'restoring'].includes(row.state);
    const wrapper = this.element('article', '', 'entry');
    const checkbox = this.element('input');
    checkbox.type = 'checkbox';
    checkbox.disabled = !available;
    checkbox.checked = this.selected.has(row.id);
    checkbox.setAttribute('aria-label', `Seleccionar ${row.name}`);
    checkbox.addEventListener('change', () => {
      if (checkbox.checked) this.selected.add(row.id); else this.selected.delete(row.id);
      this.selectionChanged();
    });
    const text = this.element('div');
    text.append(this.element('strong', row.name), this.element('small', row.location, 'meta'));
    const deleted = row.deleted_at ? this.dates.format(this.date(row.deleted_at)) : 'Fecha pendiente';
    const metadata = [deleted, this.bytes(row.logical_bytes)];
    if (row.state !== 'available') metadata.push(this.labels[row.state]);
    let expiring = false;
    if (row.estimated_expiry && available) {
      const remaining = Math.max(0, Math.ceil((this.date(row.estimated_expiry) - Date.now()) / 86400000));
      metadata.push(remaining ? `${remaining} d estimados` : 'Plazo estimado cumplido');
      expiring = remaining <= 3;
    }
    text.append(this.element('small', metadata.join(' · '), expiring ? 'meta warning' : 'meta'));
    if (busy) {
      const done = row.state === 'deleting' ? row.processed_deletion : row.processed_restore;
      text.append(this.element('small', `${done} de ${row.manifest_items} procesados`, 'meta'));
    }
    const button = this.element('button', available ? 'Restaurar' : busy ? 'Reanudar' : 'Ver estado', 'os-tool-button');
    button.type = 'button';
    button.addEventListener('click', () => available ? this.restore(row.id) : busy ? this.resume(row.id) : this.showStatus(row.id));
    const actions = this.element('div', '', 'entry-actions');
    actions.append(button);
    if (row.kind === 'selection' || row.state === 'partial') {
      const details = this.element('button', row.kind === 'selection' ? 'Ver archivos' : 'Ver estado', 'os-tool-button');
      details.type = 'button';
      details.addEventListener('click', () => row.kind === 'selection' ? this.showSelection(row.id, 1) : this.showStatus(row.id));
      actions.append(details);
    }
    wrapper.append(checkbox, text, actions);
    return wrapper;
  }

  async update() {
    this.updateFilterIndicators();
    const id = ++this.refreshId;
    clearTimeout(this.timer);
    try {
      const data = await this.request({ page: this.page, q: this.byId('query').value, kind: this.byId('kind').value,
        period: this.byId('period').value, sort: this.byId('sort').value });
      if (id !== this.refreshId) return;
      const count = Number(data.totals.elements);
      this.byId('totals').textContent = `${count} ${count === 1 ? 'elemento' : 'elementos'} · ${this.bytes(data.totals.logical_bytes)}`;
      this.byId('pagination').hidden = data.page <= 1 && !data.more;
      this.byId('page').textContent = `Página ${data.page}`;
      this.byId('previous').disabled = data.page <= 1;
      this.byId('next').disabled = !data.more;
      const rows = new Map();
      const visible = new Set(data.items.map(row => row.id));
      for (const key of this.selected) if (!visible.has(key)) this.selected.delete(key);
      this.items.replaceChildren();
      for (const row of data.items) {
        const title = this.group(row.deleted_at);
        if (!rows.has(title)) {
          const section = this.element('section');
          section.append(this.element('h2', title));
          rows.set(title, section);
          this.items.append(section);
        }
        rows.get(title).append(this.entry(row));
      }
      if (!data.items.length) this.items.append(this.element('p', 'Sin elementos para estos filtros.'));
      this.selectionChanged();
      if (data.items.some(row => ['deleting', 'restoring'].includes(row.state))) {
        this.timer = setTimeout(() => this.update(), 5000);
      }
    } catch (error) {
      this.status.textContent = error.message;
    }
  }

  async showSelection(id, requestedPage) {
    try {
      const data = await this.request({ id, selection: '1', page: requestedPage });
      const dialog = this.byId('selection-dialog');
      const container = this.byId('selection-items');
      container.replaceChildren();
      for (const item of data.items) {
        const label = this.element('p', `${item.name} · ${item.parent_path} · ${this.bytes(item.size_bytes)} · ${this.labels[item.state] || item.state}`);
        if (item.state === 'available') {
          const button = this.element('button', 'Restaurar', 'os-tool-button');
          button.type = 'button';
          button.addEventListener('click', () => {
            dialog.close();
            this.restore(id, { item: item.id });
          });
          label.append(button);
        }
        container.append(label);
      }
      this.byId('selection-prev').disabled = data.page <= 1;
      this.byId('selection-next').disabled = !data.more;
      this.byId('selection-prev').onclick = () => this.showSelection(id, data.page - 1);
      this.byId('selection-next').onclick = () => this.showSelection(id, data.page + 1);
      if (!dialog.open) dialog.showModal();
    } catch (error) {
      this.status.textContent = error.message;
    }
  }

  async showStatus(id) {
    try {
      const data = await this.request({ id });
      const counts = Object.entries(data.counts).map(([state, count]) => `${this.labels[state] || state}: ${count}`);
      const issues = data.issues.map(item => `${item.name} (${this.labels[item.state]})`);
      this.status.textContent = [this.labels[data.state], ...counts, ...issues].join(' · ');
    } catch (error) {
      this.status.textContent = error.message;
    }
  }

  async restore(id, fields = {}) {
    try {
      const data = await this.request({ action: 'restore', id, ...fields }, true);
      this.selected.delete(id);
      this.status.textContent = this.labels[data.state];
      if (this.byId('restore-dialog').open) this.byId('restore-dialog').close();
      await this.update();
    } catch (error) {
      if (error.status === 409 && /conservar ambos|carpeta original|ruta original/.test(error.message)) {
        this.restoreId = id;
        this.restoreItem = fields.item || '';
        if (!this.byId('restore-dialog').open) {
          this.byId('restore-name').value = '';
          this.byId('destination-picker').hidden = true;
        }
        this.byId('restore-message').textContent = error.message;
        if (!this.byId('restore-dialog').open) this.byId('restore-dialog').showModal();
      } else {
        this.status.textContent = error.message;
        if (this.byId('restore-dialog').open) this.byId('restore-message').textContent = error.message;
      }
    }
  }

  async resume(id) {
    try {
      const data = await this.request({ action: 'resume', id }, true);
      this.status.textContent = this.labels[data.state];
      await this.update();
    } catch (error) {
      this.status.textContent = error.message;
    }
  }

  async showDestinations(path = '', label = 'Mis datos', page = 1) {
    try {
      const options = await this.request({ destinations: '1', parent: path, page });
      this.destinationPath = options.parent;
      this.destinationParent = options.up;
      this.byId('destination-picker').hidden = false;
      this.byId('destination-label').textContent = label;
      this.byId('destination-up').disabled = options.up === null;
      this.byId('destination-prev').disabled = page <= 1;
      this.byId('destination-next').disabled = !options.more;
      this.byId('destination-prev').onclick = () => this.showDestinations(path, label, page - 1);
      this.byId('destination-next').onclick = () => this.showDestinations(path, label, page + 1);
      const children = this.byId('destination-options');
      children.replaceChildren();
      for (const folder of options.folders) {
        const button = this.element('button', folder.name, 'os-tool-button');
        button.type = 'button';
        button.addEventListener('click', () => this.showDestinations(folder.path, folder.name));
        children.append(button);
      }
    } catch (error) {
      this.byId('restore-message').textContent = error.message;
    }
  }

  bindEvents() {
    this.bindToolbar();
    this.byId('refresh').addEventListener('click', () => this.update());
    this.byId('previous').addEventListener('click', () => { this.page--; this.update(); });
    this.byId('next').addEventListener('click', () => { this.page++; this.update(); });
    for (const field of ['kind', 'period', 'sort']) {
      this.byId(field).addEventListener('change', () => { this.page = 1; this.update(); });
    }
    this.byId('query').addEventListener('input', () => {
      clearTimeout(this.searchDebounce);
      this.searchDebounce = setTimeout(() => { this.page = 1; this.update(); }, 250);
    });
    this.byId('select-page').addEventListener('change', event => {
      const checked = event.target.checked;
      for (const checkbox of this.items.querySelectorAll('input[type=checkbox]:enabled')) {
        checkbox.checked = checked;
        checkbox.dispatchEvent(new Event('change'));
      }
      this.setPanel();
      (this.selected.size ? this.byId('restore-selected') : document.querySelector('[data-recycle-panel="file-panel"]')).focus();
    });
    this.byId('restore-selected').addEventListener('click', async () => {
      const ids = [...this.selected];
      this.byId('restore-selected').disabled = true;
      try {
        const results = await this.request({ action: 'restore_many', ids: JSON.stringify(ids) }, true);
        let queued = 0;
        const errors = [];
        for (const [id, result] of Object.entries(results)) {
          if (result.error) {
            errors.push(result.error);
          } else {
            queued++;
            this.selected.delete(id);
          }
        }
        this.status.textContent = [`${queued} operaciones aceptadas`, ...new Set(errors)].join(' · ');
        await this.update();
      } catch (error) {
        this.status.textContent = error.message;
      }
      this.selectionChanged();
    });
    this.byId('choose-destination').addEventListener('click', () => this.showDestinations());
    this.byId('destination-up').addEventListener('click', () => this.showDestinations(this.destinationParent || '', 'Carpeta superior'));
    this.byId('destination-use').addEventListener('click', () => this.restore(this.restoreId, {
      destination: this.destinationPath, name: this.byId('restore-name').value.trim(), item: this.restoreItem
    }));
    this.byId('rebuild-parent').addEventListener('click', () => this.restore(this.restoreId, { rebuild: 1, item: this.restoreItem }));
    this.byId('rename-restore').addEventListener('click', () => {
      const name = this.byId('restore-name').value.trim();
      if (name) this.restore(this.restoreId, { name, item: this.restoreItem });
    });
    this.byId('keep-both').addEventListener('click', () => this.restore(this.restoreId, { keep_both: 1, item: this.restoreItem }));
    this.byId('selection-close').addEventListener('click', () => this.byId('selection-dialog').close());
    this.byId('cancel-restore').addEventListener('click', () => this.byId('restore-dialog').close());
  }
}

new RecycleBinApp();
