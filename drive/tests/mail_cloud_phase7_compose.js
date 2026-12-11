const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const element = () => ({
  value: '', children: [], append(...children) { this.children.push(...children); },
  replaceChildren(...children) { this.children = children; }, addEventListener() {},
});
const items = new Map();
const form = element();
form.elements = Object.fromEntries(['account','to','cc','bcc','subject','text','html','attachments'].map(name => [name, element()]));
form.elements.attachments.files = [];
items.set('[data-compose-form]', form);
const root = {
  dataset: {mailSubmission: 'csrf-fixture'},
  querySelector(selector) {
    if (!items.has(selector)) items.set(selector, element());
    return items.get(selector);
  },
};
const document = {createElement: element, querySelector: selector =>
  selector.startsWith('[data-compose-drafts') ? root.querySelector(selector) : null};
const requests = [];
const context = vm.createContext({
  document, FormData, TextEncoder, clearTimeout, setTimeout, crypto: {randomUUID: () => '00000000-0000-4000-8000-000000000001'},
  fetch: async (url, options) => {
    requests.push([url, options]);
    if (options.body instanceof FormData) throw new Error('Fixture connection lost');
    const input = JSON.parse(options.body);
    const data = input.action === 'save_draft'
      ? {id: input.submission_id, version: input.version + 1}
      : input.action === 'drafts' ? [{id: 'fixture', subject: 'Mensaje sin enviar', email: 'ci@example.org'}]
      : {outcome: 'unknown', rejected_recipients: [{recipient: 'two@example.org', code: 550}]};
    return {ok: true, headers: {get: () => 'application/json'}, json: async () => ({ok: true, data})};
  },
});
vm.runInContext(fs.readFileSync('drive/mail/js/compose.js', 'utf8'), context);
const Compose = vm.runInContext('MailCompose', context);
(async () => {
  const compose = new Compose(root, document);
  compose.accounts = [{id: '9007199254740993', revision: '2'}];
  compose.fields.account.value = '9007199254740993';
  compose.fields.to.value = 'one@example.org; two@example.org';
  compose.fields.bcc.value = 'hidden@example.org';
  compose.fields.subject.value = 'Correo de prueba';
  compose.selectedDrive.set('Data/fixture.txt', {key: 'Data/fixture.txt', bytes: 24});
  await Promise.all([compose.flushDraft(), compose.flushDraft()]);
  assert.equal(requests.length, 1);
  assert.equal(JSON.parse(requests[0][1].body).version, 0);
  compose.fields.text.value = 'Continuación';
  await compose.loadDrafts();
  assert.equal(JSON.parse(requests[1][1].body).version, 1);
  assert.equal(JSON.parse(requests[1][1].body).fields.text, 'Continuación');
  assert.equal(compose.drafts.children[0].children[0].children[0].textContent, 'Mensaje sin enviar');
  await compose.send();
  assert.equal(compose.sendButton.disabled, true);
  assert.equal(compose.statusButton.hidden, false);
  const outgoing = JSON.parse(requests[3][1].body.get('request'));
  assert.equal(requests[3][0], 'submission.php');
  assert.equal(requests[3][1].headers['X-Mail-CSRF'], 'csrf-fixture');
  assert.deepEqual(outgoing.fields.to, ['one@example.org', 'two@example.org']);
  assert.deepEqual(outgoing.fields.bcc, ['hidden@example.org']);
  assert.equal(outgoing.account, '9007199254740993');
  assert.deepEqual(outgoing.drive_keys, ['Data/fixture.txt']);
  await compose.checkStatus();
  assert.deepEqual(JSON.parse(requests[4][1].body), {action: 'status', submission_id: outgoing.submission_id});
  assert.equal(requests.length, 5);
  assert.equal(compose.rejections.children[0].textContent, 'two@example.org · SMTP 550');
  assert.equal(compose.sendButton.disabled, true);
  console.log('Mail composition and uncertain submission status contracts passed');
})().catch(error => {
  console.error(error);
  process.exitCode = 1;
});
