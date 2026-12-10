const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
(async()=>{
let payload, handler, reloads=0;
const button={disabled:true},status={textContent:''};
const fields={email:'ci@example.org',imap_host:'imap.example.org',imap_security:'implicit_tls',imap_login:'incoming',imap_password:'synthetic-a',smtp_host:'smtp.example.org',smtp_security:'starttls',smtp_login:'outgoing',smtp_password:'synthetic-b'};
const form={dataset:{csrf:'synthetic-csrf'},elements:{imap_password:{value:'synthetic-a'},smtp_password:{value:'synthetic-b'}},reportValidity:()=>true,querySelector:q=>q.includes('button')?button:status,addEventListener:(t,fn)=>{handler=fn},reset:()=>{}};
const context={document:{getElementById:id=>id==='mail-custom-setup'?form:null},FormData:class{constructor(){return Object.entries(fields)}},fetch:async(url,opts)=>{assert.equal(url,'setup.php');assert.equal(opts.headers['X-Mail-CSRF'],'synthetic-csrf');assert.equal(opts.redirect,'error');payload=JSON.parse(opts.body);return {ok:true,json:async()=>({ok:true,status:'pending'})}},window:{location:{reload:()=>{reloads++}}}};
vm.runInNewContext(fs.readFileSync('drive/mail/js/custom-setup.js','utf8'),context);
assert.equal(button.disabled,false);
await handler({preventDefault(){}});
assert.equal(payload.imap_port,993);assert.equal(payload.smtp_port,587);assert.equal(reloads,1);
assert.equal(form.elements.imap_password.value,'');assert.equal(form.elements.smtp_password.value,'');
context.fetch=async()=>{throw Error('connection lost')};
await handler({preventDefault(){}});
assert.match(status.textContent,/No se confirmó/);assert.equal(reloads,1);
console.log('Mail custom form AJAX contract passed');
})().catch(e=>{console.error(e);process.exitCode=1});
