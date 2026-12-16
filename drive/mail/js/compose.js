class MailCompose {
  constructor(root, document) {
    this.root = root;
    this.document = document;
    this.form = root.querySelector('[data-compose-form]');
    this.fields = this.form.elements;
    this.sendButton = root.querySelector('[data-compose-send]');
    this.saveButton = root.querySelector('[data-compose-save]');
    this.drafts = document.querySelector('[data-compose-drafts]');
    this.draftsStatus = document.querySelector('[data-compose-drafts-status]');
    this.contacts = root.querySelector('[data-compose-contacts]');
    this.preferences = root.querySelector('[data-compose-preferences]');
    this.drive = root.querySelector('[data-compose-drive]');
    this.driveFeedback = root.querySelector('[data-compose-drive-status]');
    this.driveFiles = root.querySelector('[data-compose-drive-files]');
    this.driveFolders = root.querySelector('[data-compose-drive-folders]');
    this.driveSelected = root.querySelector('[data-compose-drive-selected]');
    this.driveParent = root.querySelector('[data-compose-drive-parent]');
    this.driveMore = root.querySelector('[data-compose-drive-more]');
    this.selectedDrive = new Map();
    this.statusButton = root.querySelector('[data-compose-status]');
    this.resetButton = root.querySelector('[data-compose-reset]');
    this.feedback = root.querySelector('[data-compose-feedback]');
    this.rejections = root.querySelector('[data-compose-rejections]');
    this.accounts = [];
    this.thread = {};
    this.submissionId = null;
    this.draftVersion = 0;
    this.savedDraftState = '';
    this.submissionLocked = false;
  }

  bind() {
    this.document.querySelector('[data-mail-view="compose"]').addEventListener('click', () => this.loadAccounts());
    this.document.querySelector('[data-mail-view="drafts"]')?.addEventListener('click', () => this.loadDrafts());
    this.form.addEventListener('input', event => {
      if (['to','cc','bcc','subject','text','html'].includes(event.target.name)) this.scheduleDraft();
    });
    this.document.addEventListener('visibilitychange', () => {
      if (this.document.hidden) this.flushDraft();
    });
    if (this.document.defaultView) this.document.defaultView.flushMailDraft = () => this.flushDraft();
    this.form.addEventListener('submit', event => {
      event.preventDefault();
      if (!this.sendButton.disabled) this.send();
    });
    this.preferences.addEventListener('toggle', () => {
      if (this.preferences.open) {
        this.loadContacts();
        this.loadSignature();
      }
    });
    this.fields.account.addEventListener('change', () => {
      if (this.preferences.open) this.loadSignature();
      this.scheduleDraft();
    });
    this.contacts.addEventListener('change', () => {
      if (this.contacts.value && !this.fields.to.disabled) {
        const current = this.fields.to.value.trim();
        this.fields.to.value = current ? current + ', ' + this.contacts.value : this.contacts.value;
        this.scheduleDraft();
      }
      this.contacts.value = '';
    });
    this.root.querySelector('[data-compose-save-contact]').addEventListener('click', () => this.saveContact());
    const manage = this.root.querySelector('[data-compose-manage-contact]');
    manage?.addEventListener('change', () => this.syncContactControls());
    this.root.querySelector('[data-compose-edit-contact]')?.addEventListener('click', () => this.editSelectedContact());
    this.root.querySelector('[data-compose-delete-contact]')?.addEventListener('click', () => this.deleteSelectedContact());
    this.root.querySelector('[data-compose-cancel-contact]')?.addEventListener('click', () => this.resetContactEditor());
    this.root.querySelector('[data-compose-save-signature]').addEventListener('click', () => this.saveSignature());
    this.saveButton.addEventListener('click', () => this.flushDraft());
    this.root.querySelector('[data-compose-drive-open]')?.addEventListener('click', () => {
      if (this.waiting || this.fields.account.disabled) return;
      this.drive.showModal();
      if (!this.drivePage) this.browseDrive('', 1);
    });
    for (const action of ['close','done']) {
      this.root.querySelector('[data-compose-drive-' + action + ']')?.addEventListener('click', () => this.drive.close());
    }
    this.root.querySelector('[data-compose-drive-home]')?.addEventListener('click', () => this.browseDrive('', 1));
    this.root.querySelector('[data-compose-drive-filter]')?.addEventListener('input', () => this.filterDrive());
    this.driveParent.addEventListener('click', () => this.browseDrive(this.drivePage.parent, 1));
    this.driveMore.addEventListener('click', () => this.browseDrive(this.drivePage.folder, this.drivePage.page + 1));
    this.statusButton.addEventListener('click', () => this.checkStatus());
    this.resetButton.addEventListener('click', () => this.newDraft());
    this.document.addEventListener('mail-compose-reply', event => this.loadReply(event.detail));
  }

  async post(body, multipart = false) {
    const headers = {'X-Mail-CSRF': this.root.dataset.mailSubmission};
    if (!multipart) headers['Content-Type'] = 'application/json';
    const payload = multipart ? body : JSON.stringify(body);
    const result = await fetch('submission.php', {
      method: 'POST', credentials: 'same-origin', headers, body: payload,
      keepalive: !multipart && body.action === 'save_draft' && new TextEncoder().encode(payload).length < 60000,
    });
    if (!result.headers.get('Content-Type')?.includes('application/json')) throw new Error('La sesión de correo no está disponible.');
    const response = await result.json();
    if (!result.ok || !response.ok) throw new Error(response.message || 'No se pudo consultar el envío.');
    return response.data;
  }

  async loadAccounts(preferred) {
    try {
      this.loadingAccounts ??= this.fetchAccounts();
      await this.loadingAccounts;
      if (preferred && this.accounts.some(account => account.id === preferred)) this.fields.account.value = preferred;
    } catch (error) {
      this.loadingAccounts = null;
      this.feedback.textContent = error.message;
    }
  }

  async fetchAccounts() {
    this.feedback.textContent = 'Consultando cuentas…';
    this.accounts = await this.post({action: 'accounts'});
    this.fields.account.replaceChildren(...this.accounts.map(account => {
      const option = this.document.createElement('option');
      option.value = account.id;
      option.textContent = account.email;
      return option;
    }));
    this.sendButton.disabled = !this.accounts.length;
    this.saveButton.disabled = !this.accounts.length;
    this.feedback.textContent = this.accounts.length ? '' : (
      this.root.dataset.institutionalSubmissionStatus || 'Ninguna cuenta tiene un remitente SMTP autorizado.'
    );
  }

  async loadDrafts() {
    this.draftsStatus.textContent = 'Cargando borradores…';
    try {
      const saved = await this.flushDraft();
      const drafts = await this.post({action: 'drafts'});
      this.drafts.replaceChildren(...drafts.map(draft => {
        const row = this.document.createElement('li');
        const button = this.document.createElement('button');
        button.type = 'button';
        const subject = this.document.createElement('strong');
        subject.textContent = draft.subject || 'Sin asunto';
        const sender = this.document.createElement('span');
        sender.textContent = draft.email || '';
        button.append(subject, sender);
        button.addEventListener('click', () => this.openDraft(draft.id));
        row.append(button);
        return row;
      }));
      this.draftsStatus.textContent = saved
        ? (drafts.length ? '' : 'No tienes borradores guardados.')
        : 'La redacción actual sigue abierta. No se pudo guardar su última edición.';
    } catch {
      this.draftsStatus.textContent = 'No se pudieron cargar los borradores.';
    }
  }

  async openDraft(id) {
    if (this.waiting || this.openingDraft) return;
    this.openingDraft = true;
    try {
      if (!await this.flushDraft()) {
        this.draftsStatus.textContent = 'Primero guarda la redacción actual. Se conservó abierta.';
        return;
      }
      const draft = await this.post({action: 'load_draft', submission_id: id});
      await this.loadAccounts();
      if (!this.accounts.some(account => account.id === draft.account)) {
        this.draftsStatus.textContent = 'El remitente de este borrador requiere autorización.';
        return;
      }
      this.form.reset();
      this.selectedDrive.clear();
      this.renderDriveSelection();
      this.setEditable(true);
      this.fields.account.value = draft.account;
      this.submissionId = draft.id;
      this.draftVersion = draft.version;
      this.submissionLocked = false;
      this.thread = {};
      for (const name of ['in_reply_to', 'references']) if (draft.fields[name]) this.thread[name] = draft.fields[name];
      for (const name of ['to','cc','bcc']) this.fields[name].value = (draft.fields[name] || []).join(', ');
      for (const name of ['subject','text','html']) this.fields[name].value = draft.fields[name] || '';
      this.savedDraftState = JSON.stringify([draft.account, this.editableFields()]);
      this.sendButton.disabled = false;
      this.saveButton.disabled = false;
      this.statusButton.hidden = true;
      this.rejections.hidden = true;
      this.document.querySelector('[data-mail-view="compose"]').click();
      this.fields.subject.focus();
      this.feedback.textContent = 'Borrador abierto.';
    } catch (error) {
      this.draftsStatus.textContent = error.message;
    } finally {
      this.openingDraft = false;
    }
  }

  editableFields() {
    const recipients = field => this.fields[field].value.split(/[,;\n]/).map(text => text.trim()).filter(Boolean);
    const fields = {
      to: recipients('to'), cc: recipients('cc'), bcc: recipients('bcc'),
      subject: this.fields.subject.value, text: this.fields.text.value,
      ...this.thread,
    };
    if (this.fields.html.value.trim()) fields.html = this.fields.html.value;
    return fields;
  }

  scheduleDraft() {
    clearTimeout(this.draftSaveTimer);
    this.draftSaveTimer = setTimeout(() => this.flushDraft(), 650);
  }

  async flushDraft() {
    clearTimeout(this.draftSaveTimer);
    if (this.submissionLocked) return true;
    const pending = this.pendingDraftSave ??= this.persistDraftChanges();
    try {
      return await pending;
    } finally {
      if (this.pendingDraftSave === pending) this.pendingDraftSave = null;
    }
  }

  async persistDraftChanges() {
    while (!this.submissionLocked) {
      const fields = this.editableFields();
      if (!this.draftVersion && ![...fields.to, ...fields.cc, ...fields.bcc, fields.subject, fields.text, fields.html]
        .some(value => value?.trim())) return true;
      const account = this.accounts.find(item => item.id === this.fields.account.value);
      if (!account) return false;
      const state = JSON.stringify([account.id, fields]);
      if (state === this.savedDraftState) return true;
      this.submissionId ??= crypto.randomUUID().replaceAll('-', '');
      try {
        const draft = await this.post({
          action: 'save_draft', submission_id: this.submissionId, account: account.id, revision: account.revision,
          version: this.draftVersion, fields,
        });
        this.draftVersion = draft.version;
        this.savedDraftState = state;
        this.feedback.textContent = this.fields.attachments.files.length || this.selectedDrive.size
          ? 'Borrador guardado. Vuelve a seleccionar los adjuntos si lo abres en otra sesión.'
          : 'Borrador guardado.';
      } catch (error) {
        this.feedback.textContent = 'No se pudo guardar el borrador. ' + error.message;
        return false;
      }
    }
    return true;
  }

  async loadContacts() {
    try {
      this.contactItems = await this.post({action: 'contacts'});
      const items = [{email: '', display_name: 'Elige un contacto'}, ...this.contactItems];
      this.contacts.replaceChildren(...items.map(item => {
        const option = this.document.createElement('option');
        option.value = item.email;
        option.textContent = item.display_name || item.email;
        return option;
      }));
      const manage = this.root.querySelector('[data-compose-manage-contact]');
      if (manage) {
        manage.replaceChildren(...[{email:'',display_name:'Selecciona un contacto'}, ...this.contactItems].map(item => {
          const option = this.document.createElement('option');
          option.value = item.email;
          option.textContent = item.email ? [item.display_name, item.email].filter(Boolean).join(' · ') : item.display_name;
          return option;
        }));
        this.syncContactControls();
      }
    } catch (error) {
      this.contactNotice(error.message);
    }
  }

  contactNotice(message) {
    const status = this.root.querySelector('[data-compose-contact-status]');
    (status || this.feedback).textContent = message;
  }

  syncContactControls() {
    const selected = this.root.querySelector('[data-compose-manage-contact]')?.value;
    for (const action of ['edit','delete']) {
      const button = this.root.querySelector('[data-compose-' + action + '-contact]');
      if (button) button.disabled = !selected || Boolean(this.contactBusy) || Boolean(this.editingContact);
    }
  }

  editSelectedContact() {
    const email = this.root.querySelector('[data-compose-manage-contact]')?.value;
    const contact = this.contactItems?.find(item => item.email === email);
    if (!contact || this.contactBusy) return;
    this.editingContact = email;
    this.fields.contact_email.value = contact.email;
    this.fields.contact_name.value = contact.display_name || '';
    this.root.querySelector('[data-compose-save-contact]').textContent = 'Guardar cambios';
    this.root.querySelector('[data-compose-cancel-contact]').hidden = false;
    this.syncContactControls();
    this.fields.contact_email.focus();
  }

  resetContactEditor() {
    this.editingContact = null;
    this.fields.contact_email.value = '';
    this.fields.contact_name.value = '';
    this.root.querySelector('[data-compose-save-contact]').textContent = 'Guardar contacto';
    const cancel = this.root.querySelector('[data-compose-cancel-contact]');
    if (cancel) cancel.hidden = true;
    this.syncContactControls();
  }

  async deleteSelectedContact() {
    const email = this.root.querySelector('[data-compose-manage-contact]')?.value;
    if (!email || this.contactBusy || this.editingContact) return;
    if (!this.document.defaultView?.confirm('¿Eliminar el contacto ' + email + '?')) return;
    this.contactBusy = true;
    this.syncContactControls();
    try {
      const result = await this.post({action:'delete_contact', email});
      await this.loadContacts();
      this.contactNotice(result.deleted ? 'Contacto eliminado.' : 'El contacto ya no existe.');
    } catch (error) {
      this.contactNotice(error.message);
    } finally {
      this.contactBusy = false;
      this.syncContactControls();
    }
  }

  async saveContact() {
    const email = this.fields.contact_email.value.trim();
    if (!email || this.contactBusy) return;
    this.contactBusy = true;
    this.syncContactControls();
    try {
      const payload = {action: this.editingContact ? 'edit_contact' : 'save_contact', email, display_name: this.fields.contact_name.value};
      if (this.editingContact) payload.original_email = this.editingContact;
      await this.post(payload);
      this.resetContactEditor();
      await this.loadContacts();
      this.contactNotice('Contacto guardado.');
    } catch (error) {
      this.contactNotice(error.message);
    } finally {
      this.contactBusy = false;
      this.syncContactControls();
    }
  }

  async loadSignature() {
    const account = this.accounts.find(item => item.id === this.fields.account.value);
    if (!account) return;
    try {
      const result = await this.post({action: 'signature', account: account.id, revision: account.revision});
      if (this.fields.account.value === account.id) this.fields.signature.value = result.signature;
    } catch (error) {
      this.feedback.textContent = error.message;
    }
  }

  async saveSignature() {
    const account = this.accounts.find(item => item.id === this.fields.account.value);
    if (!account || this.waiting) return;
    try {
      await this.post({
        action: 'save_signature', account: account.id, revision: account.revision, signature: this.fields.signature.value,
      });
      this.feedback.textContent = 'Firma guardada para esta cuenta.';
    } catch (error) {
      this.feedback.textContent = error.message;
    }
  }

  async browseDrive(folder, page) {
    if (this.loadingDrive || this.waiting) return;
    this.loadingDrive = true;
    this.driveFeedback.textContent = 'Consultando archivos de Drive…';
    try {
      const listing = await this.post({action: 'drive_files', folder, page});
      this.drivePage = listing;
      const location = this.root.querySelector('[data-compose-drive-location]');
      if (location) location.textContent = listing.folder ? 'Mis datos / ' + listing.folder.split('/').filter(Boolean).join(' / ') : 'Mis datos';
      const filter = this.root.querySelector('[data-compose-drive-filter]');
      if (page === 1 && filter) filter.value = '';
      this.driveParent.hidden = listing.parent === null;
      this.driveMore.hidden = !listing.more;
      if (page === 1) {
        this.driveFolders.replaceChildren();
        this.driveFiles.replaceChildren();
      }
      for (const folder of listing.folders) {
        const label = this.driveButton(folder.name, () => this.browseDrive(folder.prefix, 1), 'folder');
        this.driveFolders.append(label);
      }
      for (const file of listing.files) {
        this.driveFiles.append(this.driveButton(file.name, () => {
          if (this.waiting || this.fields.account.disabled) return;
          if (this.selectedDrive.size >= 10 && !this.selectedDrive.has(file.key)) {
            this.driveFeedback.textContent = 'Puedes adjuntar hasta 10 archivos.';
            return;
          }
          this.selectedDrive.set(file.key, file);
          this.renderDriveSelection();
        }, 'file'));
      }
      this.filterDrive();
      this.driveFeedback.textContent = !listing.files.length && !listing.folders.length ? 'No hay archivos en esta página.' : '';
    } catch (error) {
      this.driveFeedback.textContent = error.message;
    } finally {
      this.loadingDrive = false;
    }
  }

  filterDrive() {
    const filter = this.root.querySelector('[data-compose-drive-filter]');
    const query = (filter?.value || '').trim().toLocaleLowerCase();
    for (const list of [this.driveFolders, this.driveFiles]) {
      for (const row of list.children) row.hidden = !String(row.dataset.driveName || '').toLocaleLowerCase().includes(query);
    }
  }

  driveButton(label, action, kind = '') {
    const row = this.document.createElement('li');
    const button = this.document.createElement('button');
    button.type = 'button';
    button.textContent = label;
    if (kind) { row.dataset.driveName = label; button.dataset.driveKind = kind; }
    button.addEventListener('click', action);
    row.append(button);
    return row;
  }

  renderDriveSelection() {
    for (const selector of ['[data-compose-drive-count]', '[data-compose-drive-dialog-count]']) {
      const count = this.root.querySelector(selector);
      if (count) count.textContent = this.selectedDrive.size + ' seleccionados';
    }
    const count = this.root.querySelector('[data-compose-drive-summary-count]');
    if (count) count.textContent = '(' + this.selectedDrive.size + ')';
    for (const selector of ['[data-compose-drive-summary]', '[data-compose-drive-dialog-summary]']) {
      const summary = this.root.querySelector(selector);
      if (summary) summary.hidden = this.selectedDrive.size === 0;
    }
    for (const list of [this.driveSelected, this.root.querySelector('[data-compose-drive-dialog-selected]')]) {
      if (!list) continue;
      list.replaceChildren(...[...this.selectedDrive.values()].map(file => {
        const row = this.document.createElement('li');
        const name = this.document.createElement('span');
        name.textContent = file.name;
        const remove = this.document.createElement('button');
        remove.type = 'button';
        remove.textContent = '×';
        remove.setAttribute('aria-label', 'Quitar ' + file.name);
        remove.title = 'Quitar adjunto';
        remove.addEventListener('click', () => {
          if (this.waiting || this.fields.account.disabled) return;
          this.selectedDrive.delete(file.key);
          this.renderDriveSelection();
        });
        row.append(name, remove);
        return row;
      }));
    }
  }

  async loadReply(reply) {
    if (this.submissionId || this.fields.subject.value || this.fields.text.value || this.fields.to.value) {
      this.feedback.textContent = 'Ya hay un mensaje en edición.';
      return;
    }
    this.fields.to.value = reply.to.join(', ');
    this.fields.cc.value = reply.cc.join(', ');
    this.fields.subject.value = reply.subject;
    this.fields.text.value = reply.text;
    this.thread = reply.thread;
    await this.loadAccounts(reply.account);
    this.scheduleDraft();
  }

  async send() {
    if (this.waiting || this.submissionLocked) return;
    const account = this.accounts.find(item => item.id === this.fields.account.value);
    if (!account) return;
    const fields = this.editableFields();
    if (fields.to.length + fields.cc.length + fields.bcc.length < 1) {
      this.feedback.textContent = 'Agrega un destinatario.';
      return;
    }
    const attachments = [...this.fields.attachments.files];
    const total = attachments.reduce((bytes, attachment) => bytes + attachment.size, 0)
      + [...this.selectedDrive.values()].reduce((bytes, file) => bytes + file.bytes, 0);
    if (attachments.length + this.selectedDrive.size > 10 || total > 18874368) {
      this.feedback.textContent = 'Puedes adjuntar hasta 10 archivos con un total de 18 MiB.';
      return;
    }
    this.waiting = true;
    this.setEditable(false);
    this.sendButton.disabled = true;
    this.saveButton.disabled = true;
    if (!await this.flushDraft()) {
      this.waiting = false;
      this.setEditable(true);
      this.sendButton.disabled = false;
      this.saveButton.disabled = false;
      return;
    }
    this.submissionLocked = true;
    this.submissionId ??= crypto.randomUUID().replaceAll('-', '');
    const multipart = new FormData();
    multipart.append('request', JSON.stringify({
      action: 'send', submission_id: this.submissionId, account: account.id, revision: account.revision, fields,
      drive_keys: [...this.selectedDrive.keys()],
    }));
    attachments.forEach(attachment => multipart.append('attachments[]', attachment));
    this.feedback.textContent = 'Enviando…';
    try {
      this.showReceipt(await this.post(multipart, true));
    } catch (error) {
      this.statusButton.hidden = false;
      this.feedback.textContent = error.message + ' Consulta el resultado antes de volver a intentarlo.';
    } finally {
      this.waiting = false;
    }
  }

  async checkStatus() {
    if (!this.submissionId) return;
    this.statusButton.disabled = true;
    try {
      this.showReceipt(await this.post({action: 'status', submission_id: this.submissionId}));
    } catch (error) {
      this.feedback.textContent = error.message;
    } finally {
      this.statusButton.disabled = false;
    }
  }

  showReceipt(receipt) {
    this.rejections.replaceChildren();
    this.rejections.hidden = !receipt.rejected_recipients?.length;
    for (const failure of receipt.rejected_recipients || []) {
      const row = this.document.createElement('li');
      row.textContent = failure.recipient + ' · SMTP ' + failure.code;
      this.rejections.append(row);
    }
    this.statusButton.hidden = !['unknown', 'submitting'].includes(receipt.outcome);
    const status = {
      accepted: receipt.rejected_recipients?.length ? 'El servidor aceptó el mensaje para parte de los destinatarios.' : 'El servidor aceptó el mensaje.',
      rejected: 'El servidor no aceptó el mensaje.',
      unknown: 'No se pudo confirmar la aceptación. Revisa Enviados antes de iniciar otro envío.',
      submitting: 'La operación sigue pendiente de un resultado confirmado.',
      unrecorded: 'Aún no hay un intento registrado para este mensaje.',
    };
    this.feedback.textContent = status[receipt.outcome] || 'Resultado no disponible.';
    if (receipt.sent_copy === 'stored' || receipt.sent_copy === 'already_stored') this.feedback.textContent += ' Copia registrada en Enviados.';
    if (receipt.sent_copy === 'unavailable' || receipt.sent_copy === 'unknown') this.feedback.textContent += ' La copia en Enviados no se pudo confirmar.';
    const archived = receipt.drive_copy?.status;
    if (archived === 'stored') this.feedback.textContent += ' Copia guardada en Email.';
    if (archived === 'unavailable') this.feedback.textContent += ' No se pudo guardar la copia en Email.';
    if (receipt.sent_copy === 'pending' || archived === 'pending') this.statusButton.hidden = false;
    if (receipt.draft_id) this.feedback.textContent += ' El mensaje quedó en Borradores.';
    if (receipt.outcome === 'unrecorded') {
      this.submissionLocked = false;
      this.setEditable(true);
      this.sendButton.disabled = false;
      this.saveButton.disabled = false;
    }
  }

  setEditable(editable) {
    for (const name of ['account', 'to', 'cc', 'bcc', 'subject', 'text', 'html', 'attachments']) {
      this.fields[name].disabled = !editable;
    }
  }

  async newDraft() {
    if (this.waiting || this.openingDraft || !await this.flushDraft()) return;
    this.reset();
    this.fields.to.focus();
  }

  reset() {
    this.form.reset();
    this.selectedDrive.clear();
    this.renderDriveSelection();
    this.setEditable(true);
    this.submissionId = null;
    this.draftVersion = 0;
    this.thread = {};
    this.savedDraftState = '';
    this.submissionLocked = false;
    this.sendButton.disabled = !this.accounts.length;
    this.saveButton.disabled = !this.accounts.length;
    this.statusButton.hidden = true;
    this.rejections.hidden = true;
    this.feedback.textContent = '';
  }
}

const composeRoot = document.querySelector('[data-mail-submission]');
if (composeRoot) {
  const composer = new MailCompose(composeRoot, document);
  composer.bind();
  if (document.defaultView) document.defaultView.mailDrafts = {
    list: async () => {
      if (!await composer.flushDraft()) throw new Error('No se pudo guardar la redacción actual.');
      return composer.post({action: 'drafts'});
    },
    open: id => composer.openDraft(id),
  };
}
