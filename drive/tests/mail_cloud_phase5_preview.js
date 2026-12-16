const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
const make=(dataset)=>({dataset,hidden:false,attrs:{},setAttribute(k,v){this.attrs[k]=v},addEventListener(type,fn){this.click=fn}});
const views=['inbox','accounts','tools','compose'].map(v=>make({mailPanel:v}));
const viewButtons=['inbox','accounts','tools','compose'].map(v=>make({mailView:v}));
const providers=['institutional','gmail','microsoft','custom'].map(v=>make({mailProviderPanel:v}));
const providerButtons=['institutional','gmail','microsoft','custom'].map(v=>make({mailProvider:v}));
const groups={'[data-mail-panel]':views,'[data-mail-view]':viewButtons,'[data-mail-view][aria-pressed]':viewButtons,'[data-mail-provider-panel]':providers,'[data-mail-provider]':providerButtons};
const document={querySelectorAll:(q)=>groups[q]||[]};
vm.runInNewContext(fs.readFileSync('drive/mail/js/mail.js','utf8'),{document});
viewButtons[1].click();assert.deepEqual(views.map(x=>x.hidden),[true,false,true,true]);
providerButtons[3].click();assert.deepEqual(providers.map(x=>x.hidden),[true,true,true,false]);
assert.equal(providerButtons[3].attrs['aria-pressed'],'true');
viewButtons[2].click();assert.deepEqual(views.map(x=>x.hidden),[true,true,false,true]);
viewButtons[3].click();assert.deepEqual(views.map(x=>x.hidden),[true,true,true,false]);
const html=fs.readFileSync('drive/mail/index.php','utf8');
assert.ok(!html.includes('type="password"')&&!html.includes('<form'));
assert.ok(html.includes('if ($customSetup)') && html.includes('custom-setup-view.php'));
assert.ok(html.includes('mail-new-message') && html.includes('data-mail-open-admin'));
assert.ok(html.includes('Cuentas registradas') && html.includes('¿Quieres agregar otra cuenta?'));
assert.ok(html.includes('array_diff($institutionalMailboxes, $registeredInstitutional)'));
assert.ok(html.includes('data-mail-add-account') && !html.includes('data-mail-panel="setup"'));
assert.ok(html.includes('data-mail-remove-dialog') && html.includes('data-mail-remove-confirm'));
const form=fs.readFileSync('drive/mail/custom-setup-view.php','utf8');
assert.ok(form.includes('type="password"') && form.includes('data-csrf') && form.includes('type="submit" disabled'));
const removal = new Map();
const button = make({mailRemove:'7', mailAddress:'fixture@example.org'});
const dialog = {
  dataset:{csrf:'fixture'}, addEventListener() {}, showModal() {}, close() {},
  querySelector(selector) {
    if (!removal.has(selector)) removal.set(selector, make({}));
    return removal.get(selector);
  }
};
vm.runInNewContext(fs.readFileSync('drive/mail/js/mail.js','utf8'), {
  document: {
    querySelector: selector => selector === '[data-mail-remove-dialog]' ? dialog : null,
    querySelectorAll: selector => selector === '[data-mail-remove]' ? [button] : [],
  },
  fetch: async (url, options) => {
    calls.push([url, JSON.parse(options.body)]);
    return {ok: false, json: async () => ({ok: false})};
  },
});
const calls = [];
(async () => {
  const confirm = dialog.querySelector('[data-mail-remove-confirm]');
  const acknowledge = dialog.querySelector('[data-mail-remove-acknowledge]');
  button.click();
  assert.equal(confirm.disabled, true);
  await confirm.click();
  assert.deepEqual(calls, []);
  acknowledge.checked = true;
  acknowledge.click();
  await confirm.click();
  assert.deepEqual(calls, [['remove-account.php', {account:'7', acknowledge:true}]]);
  button.click();
  assert.equal(acknowledge.checked, false);
  assert.equal(confirm.disabled, true);
  console.log('Mail navigation and explicit account removal confirmation passed');
})().catch(error => { console.error(error); process.exitCode = 1; });

const inboxView = fs.readFileSync('drive/mail/inbox-view.php','utf8');
const header = html.slice(html.indexOf('<header'),html.indexOf('</header>'));
assert.ok(!header.includes('data-mail-view="drafts"'));
assert.ok(!inboxView.includes('data-mail-view="drafts"') && inboxView.includes('data-inbox-first') && inboxView.includes('data-inbox-last'));
assert.ok(fs.readFileSync('drive/mail/css/mail.css','utf8').includes(':is(#mail-custom-setup,[data-mail-custom-edit])'));
