class MailAdminSetup {
  constructor(panel) {
    this.panel = panel;
    this.form = panel.querySelector('form');
    this.fields = this.form.elements;
    this.fieldset = panel.querySelector('fieldset');
    this.status = panel.querySelector('[role="status"]');
    this.reload = panel.querySelector('[data-reload]');
    this.saveButton = panel.querySelector('[data-save]');
    this.retry = panel.querySelector('[data-retry]');
    this.optionalSettings = {
      submission_enabled: panel.querySelector('[data-mail-submission-setting]'),
      archive_enabled: panel.querySelector('[data-mail-archive-setting]'),
      automatic_archive_enabled: panel.querySelector('[data-mail-automatic-archive-setting]'),
      backup_enabled: panel.querySelector('[data-mail-backup-setting]'),
    };
    this.diagnosticsPanel = panel.querySelector('[data-mail-diagnostics]');
    this.flags = ['enabled', 'desktop_setup_enabled', 'institutional', 'custom', 'runtime_enabled'];
  }

  bind() {
    this.panel.addEventListener('toggle', () => {
      if (this.panel.open && !this.settings && !this.busy) this.load();
    });
    this.fields.owner_id.addEventListener('change', () => this.showMailboxes());
    this.diagnosticsPanel?.addEventListener('toggle', () => {
      if (this.diagnosticsPanel.open && !this.diagnosticsLoaded) this.loadDiagnostics();
    });
    this.diagnosticsPanel?.querySelector('[data-diagnostics-refresh]').addEventListener('click', () => this.loadDiagnostics());
    this.reload.addEventListener('click', () => location.reload());
    this.retry.addEventListener('click', () => {
      if (!this.busy) this.load();
    });
    this.form.addEventListener('invalid', event => {
      if (event.target === this.fields.password) {
        this.feedback('Escribe tu contraseña actual de ArcadeCloud para confirmar el guardado.', 'error');
      }
    }, true);
    this.form.addEventListener('submit', event => {
      event.preventDefault();
      if (!this.busy && this.settings) this.save();
    });
  }

  feedback(message, state, visible = false) {
    this.status.textContent = message;
    this.status.dataset.state = state;
    if (visible) this.status.scrollIntoView({block: 'nearest'});
  }

  async request(payload) {
    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), 15000);
    try {
      const response = await fetch('admin-setup.php', {
        method: 'POST',
        credentials: 'same-origin',
        redirect: 'manual',
        cache: 'no-store',
        signal: controller.signal,
        headers: {'Content-Type': 'application/json', 'X-Mail-CSRF': this.panel.dataset.csrf},
        body: JSON.stringify(payload),
      });
      if (response.type === 'opaqueredirect' || response.status === 401) {
        throw new Error('La sesión no está disponible. Vuelve a iniciar sesión y abre Correo.');
      }
      if (!response.headers.get('Content-Type')?.includes('application/json')) {
        throw new Error('El servidor no devolvió una confirmación válida (HTTP ' + response.status + ').');
      }
      const result = await response.json().catch(() => null);
      if (!response.ok || result?.ok !== true || !result.settings) {
        throw new Error(result?.error || 'No se pudo confirmar la configuración (HTTP ' + response.status + ').');
      }
      return result.settings;
    } catch (error) {
      if (error.name === 'AbortError' || error instanceof TypeError) {
        throw new Error('No se recibió respuesta del servidor.');
      }
      throw error;
    } finally {
      clearTimeout(timer);
    }
  }

  showMailboxes() {
    this.fields.mailboxes.value = (this.settings?.assignments?.[this.fields.owner_id.value] || []).join('\n');
  }

  async load() {
    this.busy = true;
    this.retry.hidden = true;
    this.fieldset.disabled = this.saveButton.disabled = true;
    this.feedback('Consultando configuración…', 'pending');
    try {
      this.settings = await this.request({action: 'read'});
      for (const flag of this.flags) this.fields[flag].checked = this.settings[flag];
      for (const [flag, label] of Object.entries(this.optionalSettings)) {
        const supported = Boolean(label) && typeof this.settings[flag] === 'boolean';
        if (!label) continue;
        label.hidden = !supported;
        this.fields[flag].disabled = !supported;
        this.fields[flag].checked = this.settings[flag] === true;
      }
      this.showMailboxes();
      this.feedback(this.settings.exists ? '' : 'Se creará la configuración al guardar.', 'info');
      this.fieldset.disabled = this.saveButton.disabled = false;
    } catch (error) {
      this.retry.hidden = false;
      this.feedback(error.message, 'error', true);
    } finally {
      this.busy = false;
    }
  }

  async loadDiagnostics() {
    const update = this.diagnosticsPanel.querySelector('[data-diagnostics-refresh]');
    if (update.disabled) return;
    const status = this.diagnosticsPanel.querySelector('[data-diagnostics-status]');
    const results = this.diagnosticsPanel.querySelector('[data-diagnostics-results]');
    update.disabled = true;
    status.textContent = 'Consultando estado…';
    results.replaceChildren();
    try {
      const report = await this.request({action: 'diagnostics'});
      const missing = Object.entries(report.extensions).filter(([, available]) => !available).map(([name]) => name);
      const state = value => value ? 'Habilitado' : 'Deshabilitado';
      const items = [
        ['PHP de Correo', report.php_version],
        ['Extensiones de PHP', missing.length ? 'Faltan: ' + missing.join(', ') : 'Disponibles'],
        ['Esquema MariaDB', report.schema === null ? 'Sin respuesta' : report.schema ? 'Preparado' : 'Pendiente'],
        ['Configuración de Mail Cloud', report.configured ? 'Disponible' : 'Pendiente'],
        ['Archivo de claves', report.keys ? 'Disponible' : 'Pendiente'],
        ['Bandeja IMAP', state(report.inbox)],
        ['Envío SMTP', state(report.submission)],
        ['Salida institucional SES', report.institutional_smtp_configured ? 'Configurada' : 'Pendiente'],
        ['Credenciales de SES en PHP-FPM', report.institutional_smtp_credentials ? 'Disponibles' : 'Pendientes'],
        ['Guardado manual en Drive', state(report.archive)],
      ];
      for (const [label, value] of items) {
        const title = this.panel.ownerDocument.createElement('dt');
        const detail = this.panel.ownerDocument.createElement('dd');
        title.textContent = label;
        detail.textContent = value;
        results.append(title, detail);
      }
      this.diagnosticsLoaded = true;
      status.textContent = '';
    } catch (error) {
      status.textContent = error.message;
    } finally {
      update.disabled = false;
    }
  }

  async save() {
    const settings = {
      revision: this.settings.revision,
      owner_id: Number(this.fields.owner_id.value),
      mailboxes: this.fields.mailboxes.value.split(/\r?\n/).map(line => line.trim()).filter(Boolean),
    };
    for (const flag of this.flags) settings[flag] = this.fields[flag].checked;
    for (const flag of Object.keys(this.optionalSettings)) {
      if (this.fields[flag] && !this.fields[flag].disabled) settings[flag] = this.fields[flag].checked;
    }
    const password = this.fields.password.value;
    this.fields.password.value = '';
    this.busy = this.fieldset.disabled = this.saveButton.disabled = true;
    this.reload.hidden = true;
    this.feedback('Guardando configuración…', 'pending', true);
    try {
      this.settings = await this.request({action: 'save', settings, password});
      this.showMailboxes();
      this.reload.hidden = false;
      const next = this.settings.custom && this.settings.enabled && this.settings.desktop_setup_enabled
        ? 'Recarga Correo y selecciona «Otro proveedor» para registrar una cuenta IMAP y SMTP.'
        : 'Recarga Correo para aplicar los cambios al formulario de alta.';
      this.feedback('Configuración guardada. ' + next, 'success', true);
    } catch (error) {
      this.feedback(error.message + ' Si el guardado quedó sin confirmar, recarga Correo para verificarlo.', 'error', true);
    } finally {
      this.busy = this.fieldset.disabled = this.saveButton.disabled = false;
    }
  }
}

const mailAdminSetup = document.querySelector('#mail-admin-setup');
if (mailAdminSetup) new MailAdminSetup(mailAdminSetup).bind();
