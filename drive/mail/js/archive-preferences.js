class MailArchivePreferencesForm {
  constructor(section) {
    this.section = section;
    this.fields = section.querySelector('fieldset');
    this.received = section.querySelector('[name="received"]');
    this.sent = section.querySelector('[name="sent"]');
    this.attachments = section.querySelector('[name="attachments"]');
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
    if (save) Object.assign(body, {received: this.received.checked, sent: this.sent.checked, attachments: this.attachments.checked});
    try {
      const response = await fetch('inbox.php', {
        method: 'POST', credentials: 'same-origin', cache: 'no-store', redirect: 'error',
        headers: {'Content-Type':'application/json', 'X-Mail-CSRF':csrf},
        body: JSON.stringify(body),
      });
      const result = await response.json();
      if (!response.ok || !result.ok) throw new Error(result.message || 'Solicitud de archivado no disponible.');
      this.received.checked = result.data.received;
      this.sent.checked = result.data.sent;
      this.attachments.checked = result.data.attachments;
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
