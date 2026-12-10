class MailInbox {
  constructor(root, document) {
    this.root = root;
    this.document = document;
    this.accountSelect = root.querySelector('#mail-runtime-account');
    this.activateButton = root.querySelector('[data-inbox-activate]');
    this.folders = root.querySelector('[data-inbox-folders]');
    this.folderRefresh = root.querySelector('[data-inbox-folder-refresh]');
    this.title = root.querySelector('[data-inbox-title]');
    this.status = root.querySelector('[data-inbox-status]');
    this.messageList = root.querySelector('[data-inbox-messages]');
    this.reader = root.querySelector('[data-inbox-reader]');
    this.refresh = root.querySelector('[data-inbox-refresh]');
    this.more = root.querySelector('[data-inbox-more]');
    this.searchForm = root.querySelector('[data-inbox-search]');
    this.sort = root.querySelector('[data-inbox-sort]');
    this.sortLabel = root.querySelector('[data-inbox-sort-label]');
    this.actions = root.querySelector('[data-inbox-actions]');
    this.destination = root.querySelector('[data-inbox-destination]');
    this.applyButton = root.querySelector('[data-inbox-apply]');
    this.selectedUids = new Set();
    this.availableFolders = [];
    this.archiveDialog = root.dataset.mailArchive === 'true' ? root.querySelector('[data-inbox-archive-dialog]') : null;
    this.accounts = [];
    this.messages = [];
    this.search = '';
    this.filter = 'all';
    this.initialized = false;
  }

  bind() {
    this.accountSelect.addEventListener('change', () => this.run(() => this.selectAccount()));
    this.activateButton.addEventListener('click', () => this.run(() => this.activate()));
    this.folderRefresh.addEventListener('click', () => this.run(() => this.loadFolders()));
    this.refresh.addEventListener('click', () => this.run(() => this.loadPage(true)));
    this.more.addEventListener('click', () => this.run(() => this.loadPage(false)));
    this.sort.addEventListener('change', () => this.renderMessages());
    this.searchForm.addEventListener('submit', event => {
      event.preventDefault();
      this.run(() => {
        this.search = this.searchForm.elements.query.value.trim();
        this.filter = this.searchForm.elements.filter.value;
        return this.loadPage(true);
      });
    });
    this.actions.addEventListener('change', () => this.renderActionChoices());
    this.actions.addEventListener('submit', event => {
      event.preventDefault();
      if (!this.unified && this.selectedUids.size) this.run(() => this.updateSelected());
    });
    if (this.archiveDialog) this.bindArchive();
    this.document.querySelectorAll('[data-mail-view="inbox"]').forEach(button => {
      button.addEventListener('click', () => this.initialize());
    });
    if (!this.root.hidden) this.initialize();
  }

  initialize() {
    if (this.initialized) return;
    this.run(async () => {
      this.accounts = await this.request('accounts');
      this.accountSelect.replaceChildren(...this.accounts.map(account => {
        const option = this.element('option', account.email);
        option.value = account.id;
        return option;
      }));
      if (this.accounts.filter(account => account.status === 'ready').length > 1) {
        const combined = this.element('option', 'Bandeja unificada');
        combined.value = 'unified';
        this.accountSelect.prepend(combined);
      }
      if (!this.accounts.length) {
        this.status.textContent = 'Agrega una cuenta para consultar el correo.';
        this.accountSelect.disabled = true;
      } else {
        const ready = this.accounts.find(account => account.status === 'ready');
        if (ready) this.accountSelect.value = ready.id;
        await this.selectAccount();
      }
      this.initialized = true;
    });
  }

  element(tag, text = '') {
    const item = this.document.createElement(tag);
    item.textContent = text;
    return item;
  }

  async run(action) {
    if (this.busy) return;
    this.busy = true;
    this.root.setAttribute('aria-busy', 'true');
    this.accountSelect.disabled = true;
    this.status.textContent = 'Consultando…';
    try {
      await action();
    } catch (error) {
      this.status.textContent = error.message || 'No se pudo consultar el buzón.';
    } finally {
      this.busy = false;
      this.accountSelect.disabled = !this.accounts.length;
      this.root.removeAttribute('aria-busy');
    }
  }

  async request(action, fields = {}) {
    const response = await this.post(action, fields);
    if (!response.headers.get('Content-Type')?.includes('application/json')) {
      throw new Error('La sesión de correo ya no está disponible.');
    }
    const result = await response.json();
    if (!response.ok || !result.ok) throw new Error(result.message || 'No se pudo consultar el buzón.');
    return result.data;
  }

  post(action, fields) {
    return fetch('inbox.php', {
      method: 'POST',
      credentials: 'same-origin',
      headers: {'Content-Type': 'application/json', 'X-Mail-CSRF': this.root.dataset.mailRuntime},
      body: JSON.stringify({action, ...fields}),
    });
  }

  get accountFields() {
    return {account: this.account.id, revision: this.account.revision};
  }

  async selectAccount() {
    this.unified = this.accountSelect.value === 'unified';
    this.account = this.accounts.find(item => item.id === this.accountSelect.value);
    this.folders.replaceChildren();
    this.availableFolders = [];
    this.resetFolder();
    this.activateButton.hidden = !this.account || this.account.status === 'ready';
    this.folderRefresh.hidden = this.account?.status !== 'ready';
    if (this.unified) {
      this.openFolder('INBOX', 'Bandeja unificada');
      await this.loadPage(true);
      return;
    }
    if (!this.account) return;
    if (this.account.status === 'ready') await this.loadFolders();
    else this.status.textContent = 'Verifica el acceso IMAP de esta cuenta para abrir sus carpetas.';
  }

  async activate() {
    await this.request('activate', this.accountFields);
    this.account.status = 'ready';
    this.activateButton.hidden = true;
    this.folderRefresh.hidden = false;
    this.addFolderButton('INBOX', 'Bandeja de entrada');
    this.status.textContent = 'Acceso verificado. Selecciona la bandeja de entrada.';
  }

  async loadFolders() {
    const folders = await this.request('folders', this.accountFields);
    const names = {
      inbox: 'Bandeja de entrada', sent: 'Enviados', drafts: 'Borradores',
      trash: 'Papelera', junk: 'Correo no deseado', archive: 'Archivados',
    };
    this.availableFolders = folders.filter(folder => folder.selectable);
    this.folders.replaceChildren();
    for (const folder of this.availableFolders) {
      this.addFolderButton(folder.name, names[folder.role] || folder.name);
    }
    this.status.textContent = this.folders.childElementCount ? 'Selecciona una carpeta.' : 'No hay carpetas disponibles.';
  }

  addFolderButton(name, label) {
    const button = this.element('button', label);
    button.type = 'button';
    button.addEventListener('click', () => this.run(async () => {
      this.resetFolder();
      this.openFolder(name, label);
      await this.loadPage(true);
    }));
    const item = this.element('li');
    item.append(button);
    this.folders.append(item);
  }

  openFolder(name, label) {
    this.folder = name;
    this.title.textContent = label;
    this.refresh.disabled = false;
    this.searchForm.hidden = false;
    this.sortLabel.hidden = false;
    this.actions.hidden = this.unified;
    if (!this.unified) this.renderActionChoices();
  }

  resetFolder() {
    this.folder = null;
    this.search = '';
    this.filter = 'all';
    this.searchForm.reset();
    this.searchForm.hidden = true;
    this.sortLabel.hidden = true;
    this.actions.hidden = true;
    this.selectedUids.clear();
    this.messages = [];
    this.title.textContent = 'Mensajes';
    this.messageList.replaceChildren();
    this.reader.replaceChildren(this.element('p', 'Selecciona un mensaje para leerlo.'));
    this.refresh.disabled = true;
    this.more.hidden = true;
    this.beforeUid = null;
    this.uidValidity = null;
  }

  async loadPage(reset) {
    if (this.unified) {
      await this.loadUnified(reset);
      return;
    }
    const result = await this.requestPage(this.account, reset ? null : this.beforeUid, reset ? null : this.uidValidity);
    if (reset) this.clearMessages();
    this.retainMessages(result.messages, this.account);
    this.beforeUid = result.next_before_uid;
    this.uidValidity = result.uid_validity;
    this.more.hidden = this.beforeUid === null;
    this.renderPageStatus(0);
  }

  requestPage(account, beforeUid, uidValidity) {
    const criteria = {};
    if (this.search) criteria.search = this.search;
    if (this.filter !== 'all') criteria.filter = this.filter;
    return this.request('page', {
      account: account.id,
      revision: account.revision,
      mailbox: this.folder,
      before_uid: beforeUid,
      uid_validity: uidValidity,
      ...criteria,
    });
  }

  async loadUnified(reset) {
    if (reset) {
      this.clearMessages();
      this.unifiedUnavailable = 0;
      this.unifiedQueue = this.accounts.filter(account => account.status === 'ready')
        .map(account => ({account, beforeUid: null, uidValidity: null}));
    }
    // Advance at most three accounts per user action with independent cursors.
    const count = Math.min(3, this.unifiedQueue.length);
    for (let i = 0; i < count; i++) {
      if (i !== 0) await new Promise(resolve => setTimeout(resolve, 300));
      const next = this.unifiedQueue.shift();
      try {
        const page = await this.requestPage(next.account, next.beforeUid, next.uidValidity);
        this.retainMessages(page.messages, next.account);
        if (page.next_before_uid !== null) {
          this.unifiedQueue.push({
            account: next.account, beforeUid: page.next_before_uid, uidValidity: page.uid_validity,
          });
        }
      } catch {
        this.unifiedUnavailable++;
      }
    }
    this.more.hidden = !this.unifiedQueue.length;
    this.renderPageStatus(this.unifiedUnavailable);
  }

  clearMessages() {
    this.selectedUids.clear();
    this.applyButton.disabled = true;
    this.messages = [];
    this.reader.replaceChildren(this.element('p', 'Selecciona un mensaje para leerlo.'));
  }

  retainMessages(messages, account) {
    this.messages = [...this.messages, ...messages.map(message => ({message, account, mailbox: this.folder}))].slice(-250);
  }

  renderPageStatus(unavailable) {
    this.renderMessages();
    const message = this.messages.length
      ? this.messages.length + ' mensajes en vista.'
      : this.more.hidden ? 'No hay mensajes para mostrar.' : 'Sin mensajes en esta página. Hay páginas anteriores.';
    this.status.textContent = unavailable ? message + ' Cuentas sin respuesta: ' + unavailable + '.' : message;
  }

  renderMessages() {
    const direction = this.sort.value === 'oldest' ? -1 : 1;
    const messageDate = message => Date.parse(message.date || '') || 0;
    const entries = [...this.messages].sort((a, b) => direction * (
      messageDate(b.message) - messageDate(a.message) || b.message.uid - a.message.uid
    ));
    this.messageList.replaceChildren(...entries.map(entry => this.messageRow(entry)));
  }

  messageRow({message, account, mailbox}) {
    const button = this.element('button');
    button.type = 'button';
    button.classList.toggle('mail-unread', !message.seen);
    const summary = [message.date, this.fileSize(message.size), message.has_attachments ? 'Posibles adjuntos' : ''];
    if (this.unified) summary.unshift(account.email);
    button.append(
      this.element('strong', message.subject || 'Sin asunto'),
      this.element('span', message.from || 'Remitente sin encabezado'),
      this.element('span', summary.filter(Boolean).join(' · '))
    );
    button.addEventListener('click', () => this.run(() => this.openMessage(message, account, mailbox)));
    const item = this.element('li');
    if (!this.unified) {
      const selected = this.element('input');
      selected.type = 'checkbox';
      selected.setAttribute('aria-label', 'Seleccionar ' + (message.subject || 'correo'));
      selected.checked = this.selectedUids.has(message.uid);
      selected.addEventListener('change', () => {
        if (selected.checked && this.selectedUids.size >= 50) {
          selected.checked = false;
          this.status.textContent = 'Puedes seleccionar hasta 50 mensajes por operación.';
          return;
        }
        if (selected.checked) this.selectedUids.add(message.uid);
        else this.selectedUids.delete(message.uid);
        this.updateActionButton();
      });
      item.classList.add('mail-selectable-message');
      item.append(selected);
    }
    item.append(button);
    return item;
  }

  renderActionChoices() {
    const moving = this.actions.elements.operation.value === 'move';
    this.destination.hidden = !moving;
    if (moving) {
      const select = this.actions.elements.destination;
      const previous = select.value;
      select.replaceChildren(...this.availableFolders.filter(folder => folder.name !== this.folder).map(folder => {
        const option = this.element('option', folder.name);
        option.value = folder.name;
        return option;
      }));
      if ([...select.options].some(option => option.value === previous)) select.value = previous;
    }
    this.updateActionButton();
  }

  updateActionButton() {
    const moving = this.actions.elements.operation.value === 'move';
    this.applyButton.disabled = !this.selectedUids.size || (moving && !this.actions.elements.destination.value);
  }

  async updateSelected() {
    const operation = this.actions.elements.operation.value;
    const destination = operation === 'move' ? this.actions.elements.destination.value : null;
    const result = await this.request('update', {
      ...this.accountFields, mailbox: this.folder, uid_validity: this.uidValidity,
      uids: [...this.selectedUids], operation, destination,
    });
    this.selectedUids.clear();
    this.updateActionButton();
    await new Promise(resolve => setTimeout(resolve, 300));
    await this.loadPage(true);
    this.status.textContent = result.updated + ' mensajes actualizados.';
  }

  fileSize(size) {
    return size < 1024 ? size + ' B' : (size / 1024).toLocaleString('es-MX', {maximumFractionDigits: 1}) + ' kB';
  }

  async openMessage(message, account = this.account, mailbox = this.folder) {
    const preview = await this.request('preview', {
      account: account.id, revision: account.revision, mailbox, uid: message.uid, uid_validity: message.uid_validity,
    });
    this.reader.replaceChildren(this.element('h2', preview.headers.subject || message.subject || 'Sin asunto'));
    if (this.archiveDialog) this.reader.append(this.archiveButton('Guardar correo en Drive', account, mailbox, message, null));
    if (preview.reply && this.document.querySelector('[data-mail-view="compose"]')) {
      this.addComposeActions(account, preview);
    }
    for (const [field, label] of [['from','De'],['to','Para'],['cc','CC'],['date','Fecha']]) {
      if (preview.headers[field]) this.reader.append(this.element('p', label + ' · ' + preview.headers[field]));
    }
    if (preview.html !== null) {
      const frame = this.element('iframe');
      frame.setAttribute('sandbox', '');
      frame.title = 'Contenido del mensaje';
      frame.srcdoc = '<!doctype html><meta charset="utf-8"><meta http-equiv="Content-Security-Policy" content="default-src \'none\'">' + preview.html;
      this.reader.append(frame);
    } else if (preview.text !== null) {
      this.reader.append(this.element('pre', preview.text));
    } else {
      this.reader.append(this.element('p', 'El mensaje no tiene texto disponible para previsualizar.'));
    }
    if (preview.attachments.length) {
      const list = this.element('ul');
      for (const attachment of preview.attachments) {
        const item = this.element('li');
        const button = this.element('button', attachment.filename);
        button.type = 'button';
        button.setAttribute('aria-label', 'Descargar ' + attachment.filename);
        button.addEventListener('click', () => this.run(() => this.downloadAttachment(account, mailbox, message, attachment)));
        item.append(button);
        if (this.archiveDialog) item.append(this.archiveButton('Guardar en Drive', account, mailbox, message, attachment.part_id));
        list.append(item);
      }
      this.reader.append(this.element('h3', 'Adjuntos'), list);
    }
    this.status.textContent = 'Mensaje abierto.';
  }

  bindArchive() {
    const dialog = this.archiveDialog;
    this.archiveFolders = dialog.querySelector('[data-inbox-archive-folders]');
    this.archiveFeedback = dialog.querySelector('[data-inbox-archive-status]');
    this.archiveParent = dialog.querySelector('[data-inbox-archive-parent]');
    this.archiveMore = dialog.querySelector('[data-inbox-archive-more]');
    this.archiveDefault = dialog.querySelector('[data-inbox-archive-default]');
    this.archiveCurrent = dialog.querySelector('[data-inbox-archive-current]');
    this.archiveParent.addEventListener('click', () => this.browseArchive(this.archiveLocation.parent, 1));
    this.archiveMore.addEventListener('click', () => this.browseArchive(this.archiveLocation.route, this.archivePage + 1));
    this.archiveDefault.addEventListener('click', () => this.saveArchive(null));
    this.archiveCurrent.addEventListener('click', () => this.saveArchive(this.archiveLocation.route));
    dialog.querySelector('[data-inbox-archive-cancel]').addEventListener('click', () => dialog.close());
  }

  archiveButton(label, account, mailbox, message, part) {
    const button = this.element('button', label);
    button.type = 'button';
    button.addEventListener('click', () => {
      this.archiveSource = {
        account: account.id, revision: account.revision, mailbox, uid: message.uid,
        uid_validity: message.uid_validity, part_id: part,
      };
      this.archiveCurrent.disabled = true;
      this.archiveFolders.replaceChildren();
      this.archiveDialog.showModal();
      this.browseArchive(null, 1);
    });
    return button;
  }

  async browseArchive(destination, page) {
    if (this.archiveWorking) return;
    this.archiveWorking = true;
    this.archiveCurrent.disabled = true;
    this.archiveFeedback.textContent = 'Consultando carpetas…';
    try {
      const folders = await this.request('archive_folders', {destination, page});
      this.archiveLocation = folders;
      this.archivePage = page;
      if (page === 1) this.archiveFolders.replaceChildren();
      for (const folder of folders.folders) {
        const item = this.element('li');
        const button = this.element('button', folder.name);
        button.type = 'button';
        button.addEventListener('click', () => this.browseArchive(folder.route, 1));
        item.append(button);
        this.archiveFolders.append(item);
      }
      this.archiveMore.hidden = !folders.more;
      this.archiveParent.hidden = folders.parent === null;
      this.archiveCurrent.disabled = false;
      this.archiveFeedback.textContent = 'Elige la carpeta de destino.';
    } catch (error) {
      this.archiveFeedback.textContent = error.message;
    } finally {
      this.archiveWorking = false;
    }
  }

  async saveArchive(destination) {
    if (this.archiveWorking) return;
    this.archiveWorking = true;
    this.archiveDefault.disabled = true;
    this.archiveCurrent.disabled = true;
    this.archiveFeedback.textContent = 'Guardando en Drive…';
    try {
      const saved = await this.request('archive', {...this.archiveSource, destination});
      this.archiveDialog.close();
      this.status.textContent = 'Guardado en Drive · ' + saved.name;
    } catch (error) {
      this.archiveFeedback.textContent = error.message;
    } finally {
      this.archiveWorking = false;
      this.archiveDefault.disabled = false;
      this.archiveCurrent.disabled = !this.archiveLocation;
    }
  }

  addComposeActions(account, preview) {
    const actions = this.element('nav');
    actions.className = 'mail-compose-controls';
    actions.setAttribute('aria-label', 'Responder o reenviar');
    const include = [
      ['reply', 'Responder', preview.reply.from.length > 0],
      ['all', 'Responder a todos', preview.reply.from.length > 0],
      ['forward', 'Reenviar', true],
    ];
    for (const [action, label, available] of include) {
      if (!available) continue;
      const button = this.element('button', label);
      button.type = 'button';
      button.addEventListener('click', () => this.openCompose(action, account, preview));
      actions.append(button);
    }
    this.reader.append(actions);
  }

  openCompose(action, account, preview) {
    const forward = action === 'forward';
    const details = preview.reply;
    const to = forward ? [] : details.from;
    const cc = action === 'all' ? [...new Set([...details.to, ...details.cc])]
      .filter(address => address !== account.email && !to.includes(address)) : [];
    const subject = preview.headers.subject || '';
    const prefix = forward ? 'Fwd: ' : 'Re: ';
    const quotedHtml = this.element('template');
    if (preview.html) quotedHtml.innerHTML = preview.html;
    const quote = preview.text || quotedHtml.content.textContent || '';
    const references = details.message_id ? [...new Set([...details.references, details.message_id])] : [];
    const thread = details.message_id && !forward ? {in_reply_to: details.message_id, references} : {};
    this.document.querySelector('[data-mail-view="compose"]').click();
    this.document.dispatchEvent(new CustomEvent('mail-compose-reply', {detail: {
      account: account.id, to, cc, thread,
      subject: subject.toLowerCase().startsWith(prefix.toLowerCase().trim()) ? subject : prefix + subject,
      text: '\n\n' + (forward ? 'Mensaje reenviado' : 'Mensaje anterior') + '\n'
        + 'De · ' + (preview.headers.from || '') + '\n'
        + 'Fecha · ' + (preview.headers.date || '') + '\n\n'
        + quote.split('\n').map(line => '> ' + line).join('\n'),
    }}));
  }

  async downloadAttachment(account, mailbox, message, attachment) {
    const response = await this.post('attachment', {
      account: account.id, revision: account.revision, mailbox, uid: message.uid,
      uid_validity: message.uid_validity, part_id: attachment.part_id,
    });
    if (!response.ok || response.headers.get('Content-Type') !== 'application/octet-stream') {
      throw new Error('No se pudo descargar el adjunto.');
    }
    const url = URL.createObjectURL(await response.blob());
    const link = this.element('a');
    link.href = url;
    link.download = attachment.filename || 'adjunto';
    link.click();
    setTimeout(() => URL.revokeObjectURL(url), 10000);
    this.status.textContent = 'Adjunto entregado al navegador.';
  }
}

const mailInboxRoot = document.querySelector('[data-mail-runtime]');
if (mailInboxRoot) new MailInbox(mailInboxRoot, document).bind();
