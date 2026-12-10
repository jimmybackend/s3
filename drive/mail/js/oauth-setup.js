class MailOAuthSetupForm {
  constructor(form) { this.form=form; this.busy=false; }
  async submit(event) {
    event.preventDefault();
    if(this.busy || !this.form.reportValidity()) return;
    const button=this.form.querySelector('button[type="submit"]');
    const status=this.form.querySelector('[data-oauth-status]');
    const link=this.form.querySelector('[data-oauth-continue]');
    link.hidden=true;link.removeAttribute('href');
    this.busy=true;button.disabled=true;
    status.textContent='Preparando autorización…';
    try {
      const provider=this.form.dataset.provider;
      const response=await fetch('oauth-begin.php',{method:'POST',credentials:'same-origin',redirect:'error',cache:'no-store',headers:{'Content-Type':'application/json','X-Mail-CSRF':this.form.dataset.csrf},body:JSON.stringify({provider,email:this.form.elements.email.value})});
      const result=await response.json();
      if(!response.ok || result.ok!==true || typeof result.authorization_url!=='string') {
        status.textContent='Autorización no disponible.';
        return;
      }
      const url=new URL(result.authorization_url);
      const expected=provider==='gmail'?'https://accounts.google.com/o/oauth2/v2/auth':provider==='microsoft'?'https://login.microsoftonline.com/common/oauth2/v2.0/authorize':'';
      if(url.origin+url.pathname!==expected || url.username || url.password || url.hash) throw Error('Invalid authorization URL');
      link.href=url.href;link.hidden=false;
      status.textContent='Continúa en la ventana externa para autorizar la cuenta.';
    } catch (_) {status.textContent='No fue posible preparar la autorización.';}
    finally {this.busy=false;button.disabled=false;}
  }
  bind() {
    this.form.addEventListener('submit',event=>this.submit(event));
    this.form.querySelector('button[type="submit"]').disabled=false;
  }
}
document.querySelectorAll('.mail-oauth-setup').forEach(form=>new MailOAuthSetupForm(form).bind());
