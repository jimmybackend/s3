<?php
if (!defined('APP_BOOTSTRAP_LOADED') || !isset($customSetup,$setupCsrf,$e) || $customSetup!==true) {http_response_code(404);exit;}
?>
<form id="mail-custom-setup" method="post" autocomplete="off" data-csrf="<?= $e($setupCsrf) ?>">
  <label>Dirección de correo <input name="email" type="email" required maxlength="254" autocomplete="off"></label>
  <fieldset><legend>Servidor entrante IMAP</legend>
    <label>Servidor <input name="imap_host" required maxlength="253" placeholder="imap.example.org"></label>
    <label>Seguridad y puerto <select name="imap_security"><option value="implicit_tls">TLS · 993</option><option value="starttls">STARTTLS · 143</option></select></label>
    <label>Usuario IMAP <input name="imap_login" required maxlength="254" autocomplete="off"></label>
    <label>Contraseña IMAP <input name="imap_password" type="password" required maxlength="16384" autocomplete="new-password"></label>
  </fieldset>
  <fieldset><legend>Servidor saliente SMTP</legend>
    <label>Servidor <input name="smtp_host" required maxlength="253" placeholder="smtp.example.org"></label>
    <label>Seguridad y puerto <select name="smtp_security"><option value="starttls">STARTTLS · 587</option><option value="implicit_tls">TLS · 465</option></select></label>
    <label>Usuario SMTP <input name="smtp_login" required maxlength="254" autocomplete="off"></label>
    <label>Contraseña SMTP <input name="smtp_password" type="password" required maxlength="16384" autocomplete="new-password"></label>
  </fieldset>
  <p>El registro guardará las credenciales cifradas. La cuenta permanecerá pendiente de verificación.</p>
  <button type="submit" disabled>Registrar cuenta</button>
  <p data-mail-setup-status role="status" aria-live="polite"></p>
</form>
