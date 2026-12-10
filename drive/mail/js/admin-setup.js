class MailAdminSetup {
  constructor(panel) {
    this.panel = panel;
    this.form = panel.querySelector('form');
    this.fields = this.form.elements;
    this.fieldset = panel.querySelector('fieldset');
    this.status = panel.querySelector('[role="status"]');
    this.reload = panel.querySelector('[data-reload]');
    this.flags = ['enabled', 'desktop_setup_enabled', 'institutional', 'custom', 'runtime_enabled'];
  }

  bind() {
    this.panel.addEventListener('toggle', () => {
      if (this.panel.open && !this.settings && !this.busy) this.load();
    });
    this.fields.owner_id.addEventListener('change', () => this.showMailboxes());
    this.reload.addEventListener('click', () => location.reload());
    this.form.addEventListener('submit', event => {
      event.preventDefault();
      if (!this.busy && this.settings) this.save();
    });
  }

  async request(payload) {
    const response = await fetch('admin-setup.php', {
      method: 'POST',
      credentials: 'same-origin',
      headers: {'Content-Type': 'application/json', 'X-Mail-CSRF': this.panel.dataset.csrf},
      body: JSON.stringify(payload),
    });
    const result = await response.json();
    if (!response.ok || !result.ok) throw new Error(result.error || 'No se pudo administrar la configuración.');
    return result.settings;
  }

  showMailboxes() {
    this.fields.mailboxes.value = (this.settings?.assignments?.[this.fields.owner_id.value] || []).join('\n');
  }

  async load() {
    this.busy = true;
    this.status.textContent = 'Consultando configuración…';
    try {
      this.settings = await this.request({action: 'read'});
      for (const flag of this.flags) this.fields[flag].checked = this.settings[flag];
      this.showMailboxes();
      this.status.textContent = this.settings.exists ? '' : 'Se creará la configuración al guardar.';
      this.fieldset.disabled = false;
    } catch (error) {
      this.status.textContent = error.message;
    } finally {
      this.busy = false;
    }
  }

  async save() {
    const settings = {
      revision: this.settings.revision,
      owner_id: Number(this.fields.owner_id.value),
      mailboxes: this.fields.mailboxes.value.split(/\r?\n/).map(line => line.trim()).filter(Boolean),
    };
    for (const flag of this.flags) settings[flag] = this.fields[flag].checked;
    const password = this.fields.password.value;
    this.fields.password.value = '';
    this.busy = this.fieldset.disabled = true;
    this.reload.hidden = true;
    this.status.textContent = 'Guardando configuración…';
    try {
      this.settings = await this.request({action: 'save', settings, password});
      this.showMailboxes();
      this.status.textContent = 'Configuración guardada. Recarga Correo para ver el formulario de alta.';
      this.reload.hidden = false;
    } catch (error) {
      this.status.textContent = error.message;
    } finally {
      this.busy = this.fieldset.disabled = false;
    }
  }
}

const mailAdminSetup = document.querySelector('#mail-admin-setup');
if (mailAdminSetup) new MailAdminSetup(mailAdminSetup).bind();
