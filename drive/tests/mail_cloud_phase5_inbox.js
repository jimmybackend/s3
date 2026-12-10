const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

function element() {
  return {
    children: [],
    attributes: {},
    classList: {toggle() {}},
    addEventListener() {},
    setAttribute(key, value) { this.attributes[key] = value; },
    append(...items) { this.children.push(...items); },
    replaceChildren(...items) { this.children = items; },
    get childElementCount() { return this.children.length; },
  };
}

const elements = new Map();
const root = {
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
  assert.equal(inbox.more.hidden, false);
  await inbox.loadPage(false);
  assert.equal(inbox.messageList.childElementCount, 1);
  assert.equal(inbox.more.hidden, true);
  assert.deepEqual(JSON.parse(requests[1][1].body), {
    action: 'page', account: '9007199254740993', revision: '2', mailbox: 'INBOX', before_uid: 5000, uid_validity: 7,
  });
  await inbox.openMessage({uid: 42, uid_validity: 7});
  const frame = inbox.reader.children[1];
  assert.equal(frame.attributes.sandbox, '');
  assert.ok(frame.srcdoc.includes("default-src 'none'"));
  assert.equal(requests[2][0], 'inbox.php');
  assert.equal(requests[2][1].headers['X-Mail-CSRF'], 'csrf-fixture');
  assert.deepEqual(JSON.parse(requests[2][1].body), {
    action: 'preview', account: '9007199254740993', revision: '2', mailbox: 'INBOX', uid: 42, uid_validity: 7,
  });
  console.log('Mail inbox cursor and sandbox rendering contracts passed');
})().catch(error => {
  console.error(error);
  process.exitCode = 1;
});
