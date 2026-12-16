class MailInbox {
  constructor(root, document) {
    this.root = root;
    this.document = document;
    this.accountSelect = root.querySelector('#mail-runtime-account');
    this.accountStatus = root.querySelector('[data-inbox-account-status]');
    this.activateButton = root.querySelector('[data-inbox-activate]');
    this.folders = root.querySelector('[data-inbox-folders]');
    this.folderRefresh = root.querySelector('[data-inbox-folder-refresh]');
    this.title = root.querySelector('[data-inbox-title]');
    this.status = root.querySelector('[data-inbox-status]');
    this.messageList = root.querySelector('[data-inbox-messages]');
    this.reader = root.querySelector('[data-inbox-reader]');
    this.refresh = root.querySelector('[data-inbox-refresh]');
    this.more = root.querySelector('[data-inbox-more]');
    this.options = root.querySelector('[data-inbox-options]');
    this.searchForm = root.querySelector('[data-inbox-search]');
    this.sort = root.querySelector('[data-inbox-sort]');
    this.threads = root.querySelector('[data-inbox-threads]');
    this.actions = root.querySelector('[data-inbox-actions]');
    this.destination = root.querySelector('[data-inbox-destination]');
    this.applyButton = root.querySelector('[data-inbox-apply]');
    this.selectedUids = new Set();
    this.availableFolders = [];
    this.history = root.querySelector('[data-inbox-history]');
    this.readerStatus = root.querySelector('[data-inbox-reader-status]');
    this.archiveEnabled = root.dataset.mailArchive === 'true';
    this.accounts = [];
    this.messages = [];
    this.search = '';
    this.filter = 'all';
    this.initialized = false;
    this.pageIndex = 0;
    this.historyRows = [];
    this.draftRows = [];
  }

  bind() {
    const narrow = this.document.defaultView?.matchMedia('(max-width: 720px)');
    const sidebar = this.root.querySelector('[data-inbox-sidebar]');
    if (narrow && sidebar) {
      const setSidebar = () => { sidebar.open = !narrow.matches; };
      narrow.addEventListener('change', setSidebar);
      setSidebar();
    }
    this.root.querySelector('[data-inbox-reader-back]')?.addEventListener('click', () => this.returnToMessages());
    this.accountSelect.addEventListener('change', () => this.run(() => this.selectAccount()));
    this.activateButton.addEventListener('click', () => this.run(() => this.activate()));
    this.folderRefresh.addEventListener('click', () => this.run(() => this.loadFolders()));
    this.refresh.addEventListener('click', () => this.run(() => this.currentView?.source === 'drafts' ? this.loadLocalDrafts() : this.historyMode ? this.loadHistory(true) : this.loadPage(true)));
    this.more.addEventListener('click', () => this.run(() => this.navigatePage('next')));
    for (const action of ['first','previous','last']) {
      this.root.querySelector('[data-inbox-' + action + ']')?.addEventListener('click', () => this.run(() => this.navigatePage(action)));
    }
    this.history?.addEventListener('click', () => this.run(() => {
      this.collapseSidebar();
      return this.loadHistory(true, null);
    }));
    this.sort.addEventListener('change', () => {
      this.renderMessages();
      this.closeOptions();
    });
    this.threads.addEventListener('change', () => {
      this.renderMessages();
      this.closeOptions();
    });
    this.searchForm.addEventListener('submit', event => {
      event.preventDefault();
      this.closeOptions();
      this.run(() => {
        this.search = this.searchForm.elements.query.value.trim();
        this.filter = this.searchForm.elements.filter.value;
        return this.loadPage(true);
      });
    });
    this.actions.addEventListener('change', () => this.renderActionChoices());
    this.actions.addEventListener('submit', event => {
      event.preventDefault();
      if (!this.unified && this.selectedUids.size) {
        this.closeOptions();
        this.run(() => this.updateSelected());
      }
    });
    this.document.querySelectorAll('[data-mail-view="inbox"]').forEach(button => {
      button.addEventListener('click', () => this.initialize());
    });
    if (!this.root.hidden) this.initialize();
  }

  initialize() {
    if (this.initialized) return;
    this.run(async () => {
      const archivedCatalogId = this.root.dataset.archivedCatalogId;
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
      if (archivedCatalogId) {
        this.title.textContent = 'Copia de Drive';
        await this.openArchivedMessage({catalog_id: archivedCatalogId});
      } else if (!this.accounts.length) {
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
    if (this.readerStatus) this.readerStatus.textContent = '';
    this.busy = true;
    this.root.setAttribute('aria-busy', 'true');
    this.accountSelect.disabled = true;
    this.status.textContent = 'Consultando…';
    try {
      await action();
    } catch (error) {
      const message = error.message || 'No se pudo consultar el buzón.';
      this.status.textContent = message;
      if (this.readerStatus && this.root.dataset.mailReading) this.readerStatus.textContent = message;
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
    this.showAccountStatus();
    if (this.unified) {
      this.availableFolders = [{name: 'INBOX', role: 'inbox'}];
      const views = this.renderFolderViews();
      await this.openFolderView(views[0]);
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
    this.showAccountStatus();
    await this.waitBetweenRequests();
    await this.loadFolders();
  }

  async loadFolders() {
    const folders = await this.request('folders', this.accountFields);
    const aliases = new Map([
      ['inbox', 'inbox'], ['sent', 'sent'], ['sent items', 'sent'], ['sent mail', 'sent'], ['enviados', 'sent'],
      ['drafts', 'drafts'], ['borradores', 'drafts'],
      ['archive', 'archive'], ['archived', 'archive'], ['archivados', 'archive'],
      ['junk', 'junk'], ['junk email', 'junk'], ['spam', 'junk'], ['correo no deseado', 'junk'],
      ['trash', 'trash'], ['deleted items', 'trash'], ['papelera', 'trash'],
      ['scheduled', 'scheduled'], ['scheduled send', 'scheduled'], ['programados', 'scheduled'],
    ]);
    this.availableFolders = folders.filter(folder => folder.selectable).map(folder => {
      const leaf = (folder.delimiter ? folder.name.split(folder.delimiter).at(-1) : folder.name).trim().toLowerCase();
      return {...folder, role: folder.role || aliases.get(leaf)};
    });
    const current = this.currentView;
    const views = this.renderFolderViews();
    if (current) {
      const updated = views.find(view => view.id === current.id);
      if (updated && (updated.mailbox || updated.source !== 'unavailable')) {
        if (updated.source === current.source && updated.mailbox === current.mailbox) {
          this.status.textContent = 'Carpetas actualizadas.';
          return;
        }
        await this.waitBetweenRequests();
        await this.openFolderView(updated);
        return;
      }
    }
    if (this.historyMode && !this.historyView) {
      this.status.textContent = 'Carpetas actualizadas.';
      return;
    }
    await this.waitBetweenRequests();
    await this.openFolderView(views.find(view => view.id === 'inbox'));
  }

  renderFolderViews() {
    const inbox = this.availableFolders.find(folder => folder.role === 'inbox')?.name;
    const standard = [
      ['inbox', this.unified ? 'Bandeja unificada' : 'Bandeja de entrada'],
      ['unread', 'Sin leer'], ['read', 'Leídos'], ['flagged', 'Marcados'], ['drafts', 'Borradores'],
      ['sent', 'Enviados'], ['scheduled', 'Programados'], ['archive', 'Archivados'],
      ['junk', 'Spam'], ['trash', 'Papelera'],
    ];
    const used = new Set();
    const hasDrafts = Boolean(this.document.querySelector('[data-mail-submission]'));
    const views = standard
      .filter(([id]) => (!this.unified || ['inbox','unread','read','flagged','drafts'].includes(id)))
      .map(([id, label]) => {
        if (id === 'drafts' && hasDrafts) return {id, label, source: 'drafts'};
        const filter = ['read','unread','flagged'].includes(id) ? id : 'all';
        const mailbox = filter === 'all' ? this.availableFolders.find(folder => folder.role === id)?.name : inbox;
        if (mailbox) {
          used.add(mailbox);
          return {id, label, mailbox, filter, source: 'imap'};
        }
        if (id === 'sent' && this.archiveEnabled && this.account) {
          return {id, label, source: 's3', account: this.account.id};
        }
        return {id, label, source: 'unavailable'};
      });
    for (const folder of this.availableFolders) {
      if (used.has(folder.name)) continue;
      const label = folder.role === 'drafts' && hasDrafts ? 'Borradores del buzón' : folder.name;
      views.push({id: 'imap:' + folder.name, label, mailbox: folder.name, filter: 'all', source: 'imap'});
    }
    this.folders.replaceChildren();
    views.forEach(view => this.addFolderButton(view));
    return views;
  }

  collapseSidebar() {
    if (this.document.defaultView?.matchMedia('(max-width: 720px)').matches) {
      this.root.querySelector('[data-inbox-sidebar]').open = false;
    }
  }

  showAccountStatus() {
    const labels = {ready:'Configurada', pending:'Pendiente de verificación', reauth_required:'Requiere autorización'};
    this.accountStatus.hidden = !this.account && !this.unified;
    this.accountStatus.textContent = this.unified
      ? this.accounts.filter(account => account.status === 'ready').length + ' cuentas configuradas'
      : this.account ? this.account.email + ' · ' + (labels[this.account.status] || 'Revisa el estado de la cuenta') : '';
    this.accountStatus.dataset.state = this.account?.status || '';
  }

  waitBetweenRequests() {
    return new Promise(resolve => setTimeout(resolve, 300));
  }

  closeOptions() {
    this.options.open = false;
    this.options.querySelector('summary')?.focus();
  }

  addFolderButton(view) {
    const button = this.element('button', view.label);
    button.type = 'button';
    button.dataset.folderView = view.id;
    button.setAttribute('aria-current', String(view.id === this.currentView?.id));
    button.addEventListener('click', () => {
      this.collapseSidebar();
      this.run(() => this.openFolderView(view));
    });
    const item = this.element('li');
    item.append(button);
    this.folders.append(item);
  }

  async openFolderView(view) {
    if (view.source === 's3') return this.loadHistory(true, view);
    this.resetFolder();
    this.setFolderView(view);
    if (view.source === 'drafts') { this.refresh.disabled = false; await this.loadLocalDrafts(); return; }
    if (view.source === 'unavailable') {
      this.status.textContent = view.id === 'scheduled'
        ? 'Este buzón no ofrece una carpeta de mensajes programados.'
        : 'El proveedor no ofrece esta carpeta para la cuenta seleccionada.';
      return;
    }
    this.folder = view.mailbox;
    this.filter = view.filter;
    this.searchForm.elements.filter.value = this.filter;
    this.refresh.disabled = false;
    this.options.hidden = false;
    if (!this.unified) this.renderActionChoices();
    await this.loadPage(true);
  }

  setFolderView(view) {
    this.currentView = view;
    this.title.textContent = view?.label || 'Historial en S3';
    this.folders.querySelectorAll('[data-folder-view]').forEach(button => {
      button.setAttribute('aria-current', String(button.dataset.folderView === view?.id));
    });
    this.history?.setAttribute('aria-current', String(!view));
  }

  resetFolder() {
    delete this.root.dataset.mailReading;
    this.historyMode = false;
    this.historyView = null;
    this.currentView = null;
    this.history?.setAttribute('aria-current', 'false');
    this.folder = null;
    this.activeIdentity = this.activeMessage = null;
    this.search = '';
    this.filter = 'all';
    this.searchForm.reset();
    this.options.hidden = true;
    this.options.open = false;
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
    this.pageIndex = 0;
    this.historyRows = [];
    this.draftRows = [];
    this.remoteMore = false;
    this.updatePagination(0);
  }

  async loadPage(reset) {
    if (this.unified) {
      await this.loadUnified(reset);
      return;
    }
    const result = await this.requestPage(this.account, reset ? null : this.beforeUid, reset ? null : this.uidValidity);
    if (reset) { this.clearMessages(); this.pageIndex = 0; }
    this.retainMessages(result.messages, this.account);
    this.beforeUid = result.next_before_uid;
    this.uidValidity = result.uid_validity;
    this.remoteMore = this.beforeUid !== null;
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
      this.pageIndex = 0;
      this.unifiedUnavailable = 0;
      this.unifiedQueue = this.accounts.filter(account => account.status === 'ready')
        .map(account => ({account, beforeUid: null, uidValidity: null}));
    }
    // Advance at most three accounts per user action with independent cursors.
    const count = Math.min(3, this.unifiedQueue.length);
    for (let i = 0; i < count; i++) {
      if (i !== 0) await this.waitBetweenRequests();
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
    this.remoteMore = Boolean(this.unifiedQueue.length);
    this.renderPageStatus(this.unifiedUnavailable);
  }

  clearMessages() {
    this.activeIdentity = this.activeMessage = null;
    this.selectedUids.clear();
    this.actions.hidden = true;
    this.applyButton.disabled = true;
    this.messages = [];
    this.reader.replaceChildren(this.element('p', 'Selecciona un mensaje para leerlo.'));
  }

  retainMessages(messages, account) {
    this.messages = [...this.messages, ...messages.map(message => ({message, account, mailbox: this.folder}))];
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
    this.updatePagination(entries.length);
    const visible = entries.slice(this.pageIndex * 5, this.pageIndex * 5 + 5);
    const rows = this.threads.checked
      ? this.threadGroups(visible).map(group => group.length === 1 ? this.messageRow(group[0]) : this.threadRow(group))
      : visible.map(entry => this.messageRow(entry));
    this.messageList.replaceChildren(...rows);
  }

  updatePagination(total) {
    this.pageIndex = Math.max(0, Math.min(this.pageIndex, Math.max(0, Math.ceil(total / 5) - 1)));
    const next = this.remoteMore || (this.pageIndex + 1) * 5 < total;
    this.more.hidden = false;
    this.more.disabled = !next;
    for (const action of ['first','previous','last']) {
      const button = this.root.querySelector('[data-inbox-' + action + ']');
      if (button) button.disabled = action === 'last' ? !next : this.pageIndex === 0;
    }
    const label = this.root.querySelector('[data-inbox-page-label]');
    if (label) label.textContent = total ? 'Página ' + (this.pageIndex + 1) : 'Sin mensajes';
  }

  renderCachedRows() {
    const rows = this.historyMode ? this.historyRows : this.draftRows;
    this.updatePagination(rows.length);
    this.messageList.replaceChildren(...rows.slice(this.pageIndex * 5, this.pageIndex * 5 + 5));
  }

  async loadLocalDrafts() {
    const bridge = this.document.defaultView?.mailDrafts;
    if (!bridge) return;
    this.pageIndex = 0;
    this.remoteMore = false;
    const drafts = await bridge.list();
    this.draftRows = drafts.filter(draft => !this.account || this.unified || !draft.account || String(draft.account) === String(this.account.id)).map(draft => {
      const row = this.element('li');
      const button = this.element('button');
      button.type = 'button';
      button.append(this.element('strong', draft.subject || 'Sin asunto'), this.element('span', draft.email || ''));
      button.addEventListener('click', () => this.run(() => bridge.open(draft.id)));
      row.append(button);
      return row;
    });
    this.renderCachedRows();
    this.status.textContent = this.draftRows.length ? 'Borradores guardados.' : 'No hay borradores.';
  }

  async navigatePage(action) {
    const cached = () => this.historyMode ? this.historyRows.length : this.currentView?.source === 'drafts' ? this.draftRows.length : this.messages.length;
    const render = () => this.historyMode || this.currentView?.source === 'drafts' ? this.renderCachedRows() : this.renderMessages();
    const fetchNext = () => this.historyMode ? this.loadHistory(false) : this.loadPage(false);
    if (action === 'first') this.pageIndex = 0;
    else if (action === 'previous') this.pageIndex = Math.max(0, this.pageIndex - 1);
    else {
      const limit = action === 'last' ? 10 : 3;
      for (let n = 0; n < limit && this.remoteMore && (action === 'last' || cached() < (this.pageIndex + 2) * 5); n++) {
        if (n) await this.waitBetweenRequests();
        await fetchNext();
      }
      if (action === 'last') this.pageIndex = Math.max(0, Math.ceil(cached() / 5) - 1);
      else if ((this.pageIndex + 1) * 5 < cached()) this.pageIndex++;
    }
    render();
    if (action === 'last' && this.remoteMore) this.status.textContent = 'Última página cargada. Pulsa Último para continuar buscando.';
  }

  threadGroups(entries) {
    const roots = entries.map((_, index) => index);
    const find = index => {
      while (roots[index] !== index) {
        roots[index] = roots[roots[index]];
        index = roots[index];
      }
      return index;
    };
    const keys = new Map();
    for (let index = 0; index < entries.length; index++) {
      const {account, mailbox, message} = entries[index];
      for (const key of message.thread_keys || []) {
        const identity = JSON.stringify([account.id, mailbox, message.uid_validity, key]);
        const earlier = keys.get(identity);
        if (earlier === undefined) keys.set(identity, index);
        else roots[find(index)] = find(earlier);
      }
    }

    const groups = new Map();
    entries.forEach((entry, index) => {
      const root = find(index);
      if (!groups.has(root)) groups.set(root, []);
      groups.get(root).push(entry);
    });
    return [...groups.values()];
  }

  threadRow(group) {
    const item = this.element('li');
    const details = this.element('details');
    details.className = 'mail-inbox-thread';
    const title = this.element('summary', (group[0].message.subject || 'Sin asunto') + ' · ' + group.length + ' mensajes');
    if (group.some(entry => !entry.message.seen)) title.className = 'mail-unread';
    const messages = this.element('ul');
    messages.append(...group.map(entry => this.messageRow(entry)));
    details.append(title, messages);
    item.append(details);
    return item;
  }

  messageRow({message, account, mailbox}) {
    const button = this.element('button');
    button.type = 'button';
    button.classList.toggle('mail-unread', !message.seen);
    button.dataset.mailMessage = this.messageIdentity(account, mailbox, message);
    button.setAttribute('aria-current', String(button.dataset.mailMessage === this.activeIdentity));
    if (button.dataset.mailMessage === this.activeIdentity) this.activeMessage = button;
    const summary = [message.date, this.fileSize(message.size), message.has_attachments ? 'Posibles adjuntos' : '', this.isFlagged(message) ? 'Marcado' : ''];
    if (this.unified) summary.unshift(account.email);
    button.append(
      this.element('strong', message.subject || 'Sin asunto'),
      this.element('span', message.from || 'Remitente sin encabezado'),
      this.element('span', summary.filter(Boolean).join(' · '))
    );
    button.addEventListener('click', () => this.run(() => this.openMessage(message, account, mailbox, button)));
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
    this.actions.hidden = this.unified || this.selectedUids.size === 0;
    this.applyButton.disabled = !this.selectedUids.size || (moving && !this.actions.elements.destination.value);
  }

  async updateSelected() {
    const operation = this.actions.elements.operation.value;
    const destination = operation === 'move' ? this.actions.elements.destination.value : null;
    const result = await this.request('update', {
      ...this.accountFields, mailbox: this.folder, uid_validity: this.uidValidity,
      uids: [...this.selectedUids], operation, destination,
    });
    this.rememberDestination(operation, result.destination);
    delete this.root.dataset.mailReading;
    this.selectedUids.clear();
    this.updateActionButton();
    await this.waitBetweenRequests();
    await this.loadPage(true);
    this.status.textContent = result.updated + ' mensajes actualizados.';
  }

  fileSize(size) {
    return size < 1024 ? size + ' B' : (size / 1024).toLocaleString('es-MX', {maximumFractionDigits: 1}) + ' kB';
  }

  async loadHistory(reset, view = this.historyView) {
    if (reset) {
      this.resetFolder();
      this.historyMode = true;
      this.historyView = view;
      this.setFolderView(view);
      this.refresh.disabled = false;
      this.historyBefore = null;
    }
    const page = this.historyView
      ? await this.request('sent_history', {before: this.historyBefore, account: this.historyView.account})
      : await this.request('history', {before: this.historyBefore});
    this.historyBefore = page.before;
    this.remoteMore = page.before !== null;
    for (const message of page.messages) {
      const button = this.element('button');
      button.type = 'button';
      button.append(
        this.element('strong', message.subject || 'Sin asunto'),
        this.element('span', [message.email || 'Cuenta ' + message.account_id, message.direction === 'sent' ? 'Enviado' : 'Recibido'].join(' · ')),
        this.element('span', [message.sender, message.date_label].filter(Boolean).join(' · '))
      );
      button.addEventListener('click', () => this.run(() => {
        this.activeMessage = button;
        return this.openArchivedMessage(message);
      }));
      const row = this.element('li');
      row.append(button);
      this.historyRows.push(row);
    }
    this.renderCachedRows();
    this.status.textContent = this.messageList.childElementCount
      ? this.messageList.childElementCount + ' copias en vista.'
      : this.historyView ? 'Todavía no hay copias enviadas en S3 para esta cuenta.'
        : 'No hay copias disponibles en esta página.';
  }

  async openArchivedMessage(message) {
    this.showReader(this.element('p', 'Abriendo copia de Drive…'));
    try {
      const preview = await this.request('history_preview', {catalog_id: message.catalog_id});
      this.renderPreview(preview, message, null, null);
    } catch (error) {
      const retry = this.element('button', 'Reintentar');
      retry.type = 'button';
      retry.addEventListener('click', () => this.run(() => this.openArchivedMessage(message)));
      this.showReader(this.element('h2', message.subject || 'Copia de Drive'), this.element('p', error.message), retry);
      this.status.textContent = 'No se pudo abrir la copia.';
    }
  }

  async openMessage(message, account = this.account, mailbox = this.folder, button = null) {
    this.activeMessage?.removeAttribute('aria-current');
    button?.setAttribute('aria-current', 'true');
    this.activeMessage = button;
    this.activeIdentity = this.messageIdentity(account, mailbox, message);
    this.showReader(this.element('p', 'Abriendo mensaje…'));
    let preview;
    try {
      preview = await this.request('preview', {
        account: account.id, revision: account.revision, mailbox, uid: message.uid, uid_validity: message.uid_validity,
      });
    } catch (error) {
      const help = this.element('p', error.message || 'No se pudo abrir el mensaje.');
      help.setAttribute('role', 'alert');
      const retry = this.element('button', 'Reintentar');
      retry.type = 'button';
      retry.addEventListener('click', () => this.run(() => this.openMessage(message, account, mailbox, button)));
      this.showReader(this.element('h2', message.subject || 'Sin asunto'), help, retry);
      this.status.textContent = '';
      return;
    }
    if (preview.seen === true && !message.seen) {
      message.seen = true;
      this.syncMessageList(message);
    }
    this.renderPreview(preview, message, account, mailbox);
    if (preview.seen === false && !message.seen) {
      this.readerStatus.textContent = 'El mensaje se abrió, pero el servidor no confirmó la marca de leído.';
    }
  }

  messageIdentity(account, mailbox, message) {
    return JSON.stringify([account.id, mailbox, message.uid_validity, message.uid]);
  }

  isFlagged(message) {
    return (message.flags || []).some(flag => flag.toLowerCase() === '\\flagged');
  }

  syncMessageList(message, moved = false) {
    if (moved || (this.filter === 'unread' && message.seen) || (this.filter === 'read' && !message.seen)
      || (this.filter === 'flagged' && !this.isFlagged(message))) {
      this.messages = this.messages.filter(entry => entry.message !== message);
      this.selectedUids.delete(message.uid);
      this.activeIdentity = null;
      this.updateActionButton();
    }
    this.activeMessage = null;
    this.renderMessages();
  }

  rememberDestination(operation, destination) {
    if (!destination || !['archive', 'trash'].includes(operation)
      || this.availableFolders.some(folder => folder.name === destination)) return;
    this.availableFolders.push({name: destination, role: operation});
    this.renderFolderViews();
  }

  addMessageActions(preview, message, account, mailbox) {
    const actions = this.element('div');
    actions.className = 'mail-compose-controls';
    actions.setAttribute('aria-label', 'Acciones del mensaje');
    const currentRole = this.availableFolders.find(folder => folder.name === mailbox)?.role;
    const flagged = this.isFlagged(message);
    const entries = [
      [flagged ? 'unflag' : 'flag', flagged ? 'Quitar marca' : 'Marcar', true],
      [message.seen ? 'unread' : 'read', message.seen ? 'Marcar como no leído' : 'Marcar como leído', true],
      ['archive', 'Archivar', currentRole !== 'archive'],
      ['trash', 'Mover a papelera', currentRole !== 'trash'],
    ];
    for (const [operation, label, available] of entries) {
      if (!available) continue;
      const button = this.element('button', label);
      button.type = 'button';
      button.addEventListener('click', () => this.run(async () => {
        const result = await this.request('update', {
          account: account.id, revision: account.revision, mailbox, uid_validity: message.uid_validity,
          uids: [message.uid], operation, destination: null,
        });
        const moved = operation === 'archive' || operation === 'trash';
        this.rememberDestination(operation, result.destination);
        if (operation === 'read' || operation === 'unread') message.seen = operation === 'read';
        if (operation === 'flag' || operation === 'unflag') {
          message.flags = (message.flags || []).filter(flag => flag.toLowerCase() !== '\\flagged');
          if (operation === 'flag') message.flags.push('\\Flagged');
        }
        this.syncMessageList(message, moved);
        if (moved) {
          this.reader.replaceChildren(this.element('p', 'Selecciona un mensaje para leerlo.'));
          this.returnToMessages();
          this.status.textContent = operation === 'trash' ? 'Mensaje movido a Papelera.' : 'Mensaje archivado.';
        } else {
          this.renderPreview(preview, message, account, mailbox);
          this.status.textContent = 'Estado del mensaje actualizado.';
        }
      }));
      actions.append(button);
    }
    this.reader.append(actions);
  }

  showReader(...content) {
    this.root.dataset.mailReading = 'true';
    if (this.readerStatus) this.readerStatus.textContent = '';
    this.reader.replaceChildren(...content);
    this.reader.parentElement?.scrollTo(0, 0);
    if (this.document.defaultView?.matchMedia('(max-width: 720px)').matches) {
      this.reader.focus({preventScroll: true});
      this.document.defaultView.scrollTo(0, 0);
    }
  }

  returnToMessages() {
    delete this.root.dataset.mailReading;
    const selected = this.activeMessage || this.messageList.querySelector('button');
    (selected || this.refresh).focus();
  }

  renderPreview(preview, message, account, mailbox) {
    this.showReader(this.element('h2', preview.headers.subject || message.subject || 'Sin asunto'));
    if (account && preview.reply && this.document.querySelector('[data-mail-view="compose"]')) {
      this.addComposeActions(account, preview);
    }
    if (account?.status === 'ready') this.addMessageActions(preview, message, account, mailbox);
    const details = this.element('details');
    details.classList.add('mail-message-details');
    details.append(this.element('summary', 'Detalles del mensaje'));
    for (const [field, label] of [['from','De'],['to','Para'],['cc','CC'],['date','Fecha']]) {
      if (preview.headers[field]) details.append(this.element('p', label + ' · ' + preview.headers[field]));
    }
    if (details.childElementCount > 1) this.reader.append(details);
    if (preview.attachments.length) {
      const list = this.element('ul');
      for (const attachment of preview.attachments) {
        const item = this.element('li');
        const button = this.element('button', attachment.filename);
        button.type = 'button';
        button.setAttribute('aria-label', 'Descargar ' + attachment.filename);
        button.addEventListener('click', () => this.run(() => account
          ? this.downloadAttachment(account, mailbox, message, attachment)
          : this.downloadHistoryAttachment(message, attachment)));
        item.append(button);
        list.append(item);
      }
      const attachments = this.element('details');
      attachments.classList.add('mail-message-attachments');
      attachments.open = true;
      attachments.append(this.element('summary', 'Adjuntos (' + preview.attachments.length + ')'), list);
      this.reader.append(attachments);
    }
    if (preview.html !== null) {
      const frame = this.element('iframe');
      frame.setAttribute('sandbox', 'allow-popups allow-popups-to-escape-sandbox');
      frame.title = 'Contenido del mensaje';
      const textLength = (preview.text || preview.html.replace(/<[^>]*>/g, '')).trim().length;
      const media = /<(img|table)\b/i.test(preview.html);
      frame.setAttribute('height', String(media ? 520 : Math.min(720, Math.max(100, 60 + Math.ceil(textLength / 45) * 22))));
      frame.setAttribute('referrerpolicy', 'no-referrer');
      frame.srcdoc = '<!doctype html><meta charset="utf-8"><meta http-equiv="Content-Security-Policy" content="default-src \'none\'; style-src \'unsafe-inline\'; img-src https: http:; base-uri \'none\'; form-action \'none\'">' + preview.html;
      this.reader.append(frame);
    } else if (preview.text !== null) {
      this.reader.append(this.element('pre', preview.text));
    } else {
      this.reader.append(this.element('p', 'El mensaje no tiene texto disponible para previsualizar.'));
    }
    this.status.textContent = 'Mensaje abierto.';
  }

  archiveButton(label, action, fields) {
    const button = this.element('button', label);
    button.type = 'button';
    button.addEventListener('click', () => this.run(async () => {
      button.disabled = true;
      button.textContent = 'Guardando en Email…';
      try {
        const saved = await this.request(action, fields);
        this.status.textContent = 'Guardado en Email · ' + saved.name;
        button.textContent = 'Guardado en Email';
      } catch (error) {
        button.textContent = label;
        button.disabled = false;
        throw error;
      }
    }));
    return button;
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
    await this.deliverDownload(response, attachment.filename);
  }

  async downloadHistoryAttachment(message, attachment) {
    const response = await this.post('history_attachment', {catalog_id: message.catalog_id, part_id: attachment.part_id});
    await this.deliverDownload(response, attachment.filename);
  }

  async deliverDownload(response, filename) {
    if (!response.ok || response.headers.get('Content-Type') !== 'application/octet-stream') {
      throw new Error('No se pudo descargar el adjunto.');
    }
    const url = URL.createObjectURL(await response.blob());
    const link = this.element('a');
    link.href = url;
    link.download = filename || 'adjunto';
    link.click();
    setTimeout(() => URL.revokeObjectURL(url), 10000);
    this.status.textContent = 'Adjunto entregado al navegador.';
  }
}

const mailInboxRoot = document.querySelector('[data-mail-runtime]');
if (mailInboxRoot) new MailInbox(mailInboxRoot, document).bind();
