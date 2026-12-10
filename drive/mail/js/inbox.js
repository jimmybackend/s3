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
    this.accounts = [];
    this.initialized = false;
  }

  bind() {
    this.accountSelect.addEventListener('change', () => this.run(() => this.selectAccount()));
    this.activateButton.addEventListener('click', () => this.run(() => this.activate()));
    this.folderRefresh.addEventListener('click', () => this.run(() => this.loadFolders()));
    this.refresh.addEventListener('click', () => this.run(() => this.loadPage(true)));
    this.more.addEventListener('click', () => this.run(() => this.loadPage(false)));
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
    const response = await fetch('inbox.php', {
      method: 'POST',
      credentials: 'same-origin',
      headers: {'Content-Type': 'application/json', 'X-Mail-CSRF': this.root.dataset.mailRuntime},
      body: JSON.stringify({action, ...fields}),
    });
    if (!response.headers.get('Content-Type')?.includes('application/json')) {
      throw new Error('La sesión de correo ya no está disponible.');
    }
    const result = await response.json();
    if (!response.ok || !result.ok) throw new Error(result.message || 'No se pudo consultar el buzón.');
    return result.data;
  }

  get accountFields() {
    return {account: this.account.id, revision: this.account.revision};
  }

  async selectAccount() {
    this.account = this.accounts.find(item => item.id === this.accountSelect.value);
    this.folders.replaceChildren();
    this.resetFolder();
    this.activateButton.hidden = !this.account || this.account.status === 'ready';
    this.folderRefresh.hidden = this.account?.status !== 'ready';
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
    this.folders.replaceChildren();
    for (const folder of folders.filter(folder => folder.selectable)) {
      this.addFolderButton(folder.name, names[folder.role] || folder.name);
    }
    this.status.textContent = this.folders.childElementCount ? 'Selecciona una carpeta.' : 'No hay carpetas disponibles.';
  }

  addFolderButton(name, label) {
    const button = this.element('button', label);
    button.type = 'button';
    button.addEventListener('click', () => this.run(async () => {
      this.resetFolder();
      this.folder = name;
      this.title.textContent = label;
      this.refresh.disabled = false;
      await this.loadPage(true);
    }));
    const item = this.element('li');
    item.append(button);
    this.folders.append(item);
  }

  resetFolder() {
    this.folder = null;
    this.title.textContent = 'Mensajes';
    this.messageList.replaceChildren();
    this.reader.replaceChildren(this.element('p', 'Selecciona un mensaje para leerlo.'));
    this.refresh.disabled = true;
    this.more.hidden = true;
    this.beforeUid = null;
    this.uidValidity = null;
  }

  async loadPage(reset) {
    const result = await this.request('page', {
      ...this.accountFields,
      mailbox: this.folder,
      before_uid: reset ? null : this.beforeUid,
      uid_validity: reset ? null : this.uidValidity,
    });
    if (reset) {
      this.messageList.replaceChildren();
      this.reader.replaceChildren(this.element('p', 'Selecciona un mensaje para leerlo.'));
    }
    for (const message of result.messages) this.addMessage(message);
    this.beforeUid = result.next_before_uid;
    this.uidValidity = result.uid_validity;
    this.more.hidden = this.beforeUid === null;
    this.status.textContent = this.messageList.childElementCount
      ? this.messageList.childElementCount + ' mensajes cargados.'
      : this.more.hidden ? 'No hay mensajes en esta carpeta.' : 'Sin mensajes en esta página. Hay páginas anteriores.';
  }

  addMessage(message) {
    const button = this.element('button');
    button.type = 'button';
    button.classList.toggle('mail-unread', !message.seen);
    button.append(
      this.element('strong', message.subject || 'Sin asunto'),
      this.element('span', message.from || 'Remitente sin encabezado'),
      this.element('span', [message.date, this.fileSize(message.size), message.has_attachments ? 'Posibles adjuntos' : ''].filter(Boolean).join(' · '))
    );
    button.addEventListener('click', () => this.run(() => this.openMessage(message)));
    const item = this.element('li');
    item.append(button);
    this.messageList.append(item);
  }

  fileSize(size) {
    return size < 1024 ? size + ' B' : (size / 1024).toLocaleString('es-MX', {maximumFractionDigits: 1}) + ' kB';
  }

  async openMessage(message) {
    const preview = await this.request('preview', {
      ...this.accountFields, mailbox: this.folder, uid: message.uid, uid_validity: message.uid_validity,
    });
    this.reader.replaceChildren(this.element('h2', preview.headers.subject || message.subject || 'Sin asunto'));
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
      for (const attachment of preview.attachments) list.append(this.element('li', attachment.filename));
      this.reader.append(this.element('h3', 'Adjuntos'), list);
    }
    this.status.textContent = 'Mensaje abierto.';
  }
}

const mailInboxRoot = document.querySelector('[data-mail-runtime]');
if (mailInboxRoot) new MailInbox(mailInboxRoot, document).bind();
