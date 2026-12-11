class MailCustomSetupForm {
  constructor(form) { this.form=form; this.busy=false; }
  async submit(event) {
    event.preventDefault();
    if(this.busy || !this.form.reportValidity()) return;
    const button=this.form.querySelector('button[type="submit"]');
    const status=this.form.querySelector('[data-mail-setup-status]');
    const data=Object.fromEntries(new FormData(this.form));
    if(this.form.hasAttribute('data-mail-custom-edit')) {
      data.account_id=Number(data.account_id);data.revision=Number(data.revision);
      if(!Number.isSafeInteger(data.account_id)||!Number.isSafeInteger(data.revision)) return;
    }
    if(data.provider!=='institutional') {
      data.imap_port=data.imap_security==='implicit_tls'?993:143;
      data.smtp_port=data.smtp_security==='implicit_tls'?465:587;
    }
    this.busy=true;button.disabled=true;status.textContent='Registrando cuenta…';
    try {
      const response=await fetch('setup.php',{method:'POST',credentials:'same-origin',redirect:'error',cache:'no-store',headers:{'Content-Type':'application/json','X-Mail-CSRF':this.form.dataset.csrf},body:JSON.stringify(data)});
      const result=await response.json();
      if(!response.ok || result.ok!==true || result.status!=='pending') {
        status.textContent=typeof result.message==='string'?result.message:'No fue posible registrar la cuenta.';
        return;
      }
      this.form.reset();
      status.textContent='Cuenta registrada. Verificación pendiente.';
      // Refresh only the iframe, never the desktop.
      window.location.reload();
    } catch (_) {status.textContent='No se confirmó el registro. Consulta Mis cuentas antes de reintentar.';}
    finally {
      delete data.imap_password;delete data.smtp_password;
      this.form.elements.imap_password.value='';
      if(this.form.elements.smtp_password) this.form.elements.smtp_password.value='';
      this.busy=false;button.disabled=false;
    }
  }
  bind() {
    this.form.addEventListener('submit',event=>this.submit(event));
    this.form.querySelector('button[type="submit"]').disabled=false;
  }
}
const mailCustomSetupForm=document.getElementById('mail-custom-setup');
if(mailCustomSetupForm) new MailCustomSetupForm(mailCustomSetupForm).bind();

const mailInstitutionalSetupForm=document.getElementById('mail-institutional-setup');
if(mailInstitutionalSetupForm) new MailCustomSetupForm(mailInstitutionalSetupForm).bind();

for (const form of document.querySelectorAll('[data-mail-custom-edit]')) new MailCustomSetupForm(form).bind();
