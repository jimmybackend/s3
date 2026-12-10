class MailArchivePreferencesForm {
  constructor(section) {
    this.section = section;
    this.fields = section.querySelector('fieldset');
    this.switches = ['received', 'sent', 'attachments', 'periodic_backup'];
    this.interval = section.querySelector('[name="backup_interval_hours"]');
    this.preferences = {};
    this.inputs = Object.fromEntries(this.switches.map(key => [key, section.querySelector('[name="' + key + '"]')]));
    this.status = section.querySelector('[data-archive-preferences-status]');
  }

  bind() {
    this.section.addEventListener('toggle', () => {
      if (this.section.open && !this.loaded) this.request(false);
    });
    this.section.querySelector('[data-archive-preferences-save]').addEventListener('click', () => this.request(true));
  }

  async request(save) {
    if (this.busy) return;
    this.busy = this.fields.disabled = true;
    this.status.textContent = save ? 'Guardando…' : 'Consultando…';
    const {account, revision, csrf} = this.section.dataset;
    const body = {action: save ? 'archive_preferences_save' : 'archive_preferences', account, revision};
    if (save) {
      for (const key of this.switches) body[key] = this.inputs[key]?.checked ?? this.preferences[key];
      if (this.interval) body.backup_interval_hours = Number(this.interval.value);
    }
    try {
      const response = await fetch('inbox.php', {
        method: 'POST', credentials: 'same-origin', cache: 'no-store', redirect: 'error',
        headers: {'Content-Type':'application/json', 'X-Mail-CSRF':csrf},
        body: JSON.stringify(body),
      });
      const result = await response.json();
      if (!response.ok || !result.ok) throw new Error(result.message || 'Solicitud de archivado no disponible.');
      this.preferences = result.data;
      for (const key of this.switches) {
        if (this.inputs[key]) this.inputs[key].checked = this.preferences[key];
      }
      if (this.interval) this.interval.value = String(this.preferences.backup_interval_hours);
      this.loaded = true;
      this.status.textContent = save ? 'Preferencias guardadas. Las copias se crearán en los próximos lotes.' : '';
    } catch (error) {
      this.status.textContent = this.loaded ? error.message : error.message + ' Cierra y vuelve a abrir esta sección.';
    } finally {
      this.busy = false;
      this.fields.disabled = !this.loaded;
    }
  }
}

document.querySelectorAll('[data-mail-archive-preferences]').forEach(section => new MailArchivePreferencesForm(section).bind());
