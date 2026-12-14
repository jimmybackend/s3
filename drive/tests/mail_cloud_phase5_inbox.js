const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

function element() {
  return {
    children: [],
    attributes: {},
    dataset: {},
    classList: {add() {}, toggle() {}},
    focus() { this.focused = true; },
    addEventListener(type, handler) { this[type] = handler; },
    elements: {filter: {value: 'all'}, operation: {value: 'read'}},
    reset() {},
    querySelector() { return null; },
    querySelectorAll() { return []; },
    removeAttribute(key) { delete this.attributes[key]; },
    setAttribute(key, value) { this.attributes[key] = value; },
    append(...items) { this.children.push(...items); },
    replaceChildren(...items) { this.children = items; },
    get childElementCount() { return this.children.length; },
  };
}

const elements = new Map();
const root = {
  ...element(),
  dataset: {mailRuntime: 'csrf-fixture'},
  querySelector(selector) {
    if (!elements.has(selector)) elements.set(selector, element());
    return elements.get(selector);
  },
};
const document = {createElement: element, querySelector: () => null};
const requests = [];
const responses = [
  {uid_validity: 7, next_before_uid: 5000, messages: []},
  {uid_validity: 7, next_before_uid: null, messages: [{
    uid: 42, uid_validity: 7, subject: 'Correo de prueba', from: 'ci@example.org', seen: false, size: 80,
  }]},
  {headers: {subject: 'Correo de prueba'}, html: '<p>Contenido</p>', text: null, attachments: []},
];
let context = vm.createContext({
  document,
  setTimeout: callback => callback(),
  fetch: async (url, options) => {
    requests.push([url, options]);
    return {ok: true, headers: {get: () => 'application/json'}, json: async () => ({ok: true, data: responses.shift()})};
  },
});
vm.runInContext(fs.readFileSync('drive/mail/js/inbox.js', 'utf8'), context);
const Inbox = vm.runInContext('MailInbox', context);

(async () => {
  const inbox = new Inbox(root, document);
  inbox.account = {id: '9007199254740993', revision: '2'};
  inbox.folder = 'INBOX';
  await inbox.loadPage(true);
  assert.equal(inbox.messageList.childElementCount, 0);
  assert.equal(inbox.more.disabled, false);
  await inbox.loadPage(false);
  assert.equal(inbox.messageList.childElementCount, 1);
  assert.equal(inbox.more.disabled, true);
  assert.deepEqual(JSON.parse(requests[1][1].body), {
    action: 'page', account: '9007199254740993', revision: '2', mailbox: 'INBOX', before_uid: 5000, uid_validity: 7,
  });
  await inbox.openMessage({uid: 42, uid_validity: 7});
  assert.equal(root.dataset.mailReading, 'true');
  inbox.activeMessage = element();
  inbox.returnToMessages();
  assert.equal(root.dataset.mailReading, undefined);
  assert.equal(inbox.activeMessage.focused, true);
  const frame = inbox.reader.children[1];
  assert.equal(frame.attributes.sandbox, 'allow-popups allow-popups-to-escape-sandbox');
  assert.ok(frame.srcdoc.includes("default-src 'none'"));
  assert.ok(frame.srcdoc.includes("img-src https: http:"));
  assert.equal(frame.attributes.referrerpolicy, 'no-referrer');
  assert.equal(requests[2][0], 'inbox.php');
  assert.equal(requests[2][1].headers['X-Mail-CSRF'], 'csrf-fixture');
  assert.deepEqual(JSON.parse(requests[2][1].body), {
    action: 'preview', account: '9007199254740993', revision: '2', mailbox: 'INBOX', uid: 42, uid_validity: 7,
  });
  inbox.request = async () => { throw new Error('El lector de correo requiere la extensión mailparse de PHP.'); };
  await inbox.openMessage({uid: 42, uid_validity: 7, subject: 'Correo de prueba'});
  assert.equal(inbox.reader.children[1].attributes.role, 'alert');
  assert.match(inbox.reader.children[1].textContent, /mailparse/);
  assert.equal(inbox.reader.children[2].textContent, 'Reintentar');
  delete inbox.request;
  inbox.unified = true;
  inbox.accounts = [inbox.account, {id: '18', revision: '1', status: 'ready', email: 'two@example.org'}];
  inbox.accounts[0].status = 'ready';
  inbox.search = 'teología';
  inbox.filter = 'unread';
  responses.push(
    {uid_validity: 7, next_before_uid: 60, messages: []},
    {uid_validity: 6, next_before_uid: null, messages: [{
      uid: 15, uid_validity: 6, subject: 'Otra cuenta', from: 'ci@example.org', seen: false, size: 80,
    }]},
    {uid_validity: 7, next_before_uid: null, messages: []},
  );
  await inbox.loadPage(true);
  assert.equal(inbox.more.disabled, false);
  assert.equal(inbox.messageList.childElementCount, 1);
  await inbox.loadPage(false);
  assert.deepEqual(JSON.parse(requests.at(-1)[1].body), {
    action: 'page', account: '9007199254740993', revision: '2', mailbox: 'INBOX',
    before_uid: 60, uid_validity: 7, search: 'teología', filter: 'unread',
  });
  assert.equal(inbox.more.disabled, true);
  const entry = (id, keys, account = '1', mailbox = 'INBOX') => ({
    message: {uid: id, uid_validity: 7, thread_keys: keys}, account: {id: account}, mailbox,
  });
  const conversation = inbox.threadGroups([
    entry(3, ['sibling']), entry(2, ['root', 'sibling']), entry(1, ['root']),
    entry(5, ['root'], '2'), entry(6, ['root'], '1', 'Sent'), entry(7, []),
  ]);
  assert.deepEqual(Array.from(conversation, group => Array.from(group, row => row.message.uid)),
    [[3, 2, 1], [5], [6], [7]]);
  inbox.archiveEnabled = true;
  inbox.renderPreview({headers: {from: 'ci@example.org', date: 'Today'}, text: 'Cuerpo', html: null, attachments: []},
    {uid: 42, uid_validity: 7}, inbox.account, 'INBOX');
  assert.ok(inbox.reader.children.every(node => node.textContent !== 'Guardar correo en Email'));
  const details = inbox.reader.children.find(node => node.children[0]?.textContent === 'Detalles del mensaje');
  assert.equal(details.children.length, 3);
  responses.push({headers: {}, text: 'Cuerpo de la copia', html: null, attachments: [{part_id: '1.2', filename: 'documento.pdf'}]});
  await inbox.openArchivedMessage({catalog_id: '95'});
  assert.deepEqual(JSON.parse(requests.at(-1)[1].body), {action: 'history_preview', catalog_id: '95'});
  const attachments = inbox.reader.children.find(node => node.children[0]?.textContent === 'Adjuntos (1)');
  assert.equal(attachments.open, true);
  assert.equal(attachments.children[1].children[0].children.length, 1);
  assert.equal(attachments.children[1].children[0].children[0].textContent, 'documento.pdf');
  inbox.unified = false;
  responses.push([
    {name: 'Spam', selectable: true}, {name: 'INBOX', selectable: true, role: 'inbox'},
    {name: 'Archive', selectable: true, role: 'archive'}, {name: 'Support', selectable: true},
  ], {uid_validity: 7, next_before_uid: null, messages: []});
  await inbox.loadFolders();
  assert.deepEqual(inbox.folders.children.map(row => row.children[0].textContent),
    ['Bandeja de entrada', 'Sin leer', 'Leídos', 'Marcados', 'Borradores', 'Enviados', 'Programados', 'Archivados', 'Spam', 'Papelera', 'Support']);
  const views = inbox.renderFolderViews();
  responses.push({uid_validity: 7, next_before_uid: null, messages: []});
  await inbox.openFolderView(views.find(view => view.id === 'read'));
  assert.equal(JSON.parse(requests.at(-1)[1].body).filter, 'read');

  responses.push({before: '21', messages: []}, {before: null, messages: []});
  await inbox.openFolderView(views.find(view => view.id === 'sent'));
  assert.deepEqual(JSON.parse(requests.at(-1)[1].body), {action: 'sent_history', before: null, account: inbox.account.id});
  await inbox.loadHistory(false);
  assert.deepEqual(JSON.parse(requests.at(-1)[1].body), {action: 'sent_history', before: '21', account: inbox.account.id});
  const count = requests.length;
  await inbox.openFolderView(views.find(view => view.id === 'scheduled'));
  assert.match(inbox.status.textContent, /no ofrece/);
  assert.equal(requests.length, count);

  inbox.account.status = 'ready';
  inbox.accounts = [inbox.account];
  const original = {uid: 42, uid_validity: 7, subject: 'Abrir', seen: false, size: 80};
  inbox.filter = 'unread';
  inbox.messages = [{message: original, account: inbox.account, mailbox: 'INBOX'}];
  responses.push({seen: true, headers: {}, text: 'Cuerpo', html: null, attachments: []});
  await inbox.openMessage(original, inbox.account, 'INBOX');
  assert.equal(original.seen, true);
  assert.equal(inbox.messages.length, 0);
  assert.equal(root.dataset.mailReading, 'true');
  const actions = () => inbox.reader.children.find(node => node.attributes['aria-label'] === 'Acciones del mensaje').children;
  responses.push({updated: 1});
  actions().find(button => button.textContent === 'Marcar').click();
  await new Promise(resolve => setImmediate(resolve));
  assert.equal(JSON.parse(requests.at(-1)[1].body).operation, 'flag');
  assert.equal(inbox.isFlagged(original), true);
  assert.ok(actions().some(button => button.textContent === 'Quitar marca'));
  responses.push({updated: 1, destination: 'Trash'});
  actions().find(button => button.textContent === 'Mover a papelera').click();
  await new Promise(resolve => setImmediate(resolve));
  assert.equal(JSON.parse(requests.at(-1)[1].body).operation, 'trash');
  assert.equal(root.dataset.mailReading, undefined);
  assert.equal(inbox.renderFolderViews().find(view => view.id === 'trash').mailbox, 'Trash');

  inbox.messages = Array.from({length: 12}, (_, i) => entry(i + 1, []));
  inbox.remoteMore = false;
  inbox.historyMode = false;
  inbox.currentView = null;
  inbox.pageIndex = 0;
  inbox.renderMessages();
  assert.equal(inbox.messageList.childElementCount, 5);
  await inbox.navigatePage('last');
  assert.equal(inbox.messageList.childElementCount, 2);
  await inbox.navigatePage('previous');
  assert.equal(inbox.messageList.childElementCount, 5);
  await inbox.navigatePage('first');
  assert.equal(inbox.pageIndex, 0);
  console.log('Mail inbox cursors, unified accounts and sandbox rendering contracts passed');
})().catch(error => {
  console.error(error);
  process.exitCode = 1;
});
