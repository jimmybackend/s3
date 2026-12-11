<?php
if (!defined('APP_BOOTSTRAP_LOADED') || !isset($customSetup,$setupCsrf,$e) || $customSetup!==true) {http_response_code(404);exit;}
?>
<?php $editing=isset($editAccount); ?>
<form <?= $editing?'data-mail-custom-edit':'id="mail-custom-setup"' ?> method="post" autocomplete="off" data-csrf="<?= $e($setupCsrf) ?>">
  <?php if ($editing): ?>
    <input type="hidden" name="account_id" value="<?= $e($editAccount['id']) ?>">
    <input type="hidden" name="revision" value="<?= $e($editAccount['revision']) ?>">
  <?php endif; ?>
  <label>Dirección de correo <input name="email" type="email" required maxlength="254" autocomplete="off" <?= $editing?'readonly':'' ?> value="<?= $e($editAccount['email']??'') ?>"></label>
  <fieldset><legend>Servidor entrante IMAP</legend>
    <label>Servidor <input name="imap_host" value="<?= $e($editEndpoints['imap']['host']??'') ?>" required maxlength="253" placeholder="imap.example.org"></label>
    <label>Seguridad y puerto <select name="imap_security"><option value="implicit_tls" <?= ($editEndpoints['imap']['security']??'')==='implicit_tls'?'selected':'' ?>>TLS · 993</option><option value="starttls" <?= ($editEndpoints['imap']['security']??'')==='starttls'?'selected':'' ?>>STARTTLS · 143</option></select></label>
    <label>Usuario IMAP <input name="imap_login" value="<?= $e($editEndpoints['imap']['login_identity']??'') ?>" required maxlength="254" autocomplete="off"></label>
    <label>Contraseña IMAP <input name="imap_password" type="password" required maxlength="16384" autocomplete="new-password"></label>
  </fieldset>
  <fieldset><legend>Servidor saliente SMTP</legend>
    <label>Servidor <input name="smtp_host" value="<?= $e($editEndpoints['smtp']['host']??'') ?>" required maxlength="253" placeholder="smtp.example.org"></label>
    <label>Seguridad y puerto <select name="smtp_security"><option value="starttls" <?= ($editEndpoints['smtp']['security']??'')==='starttls'?'selected':'' ?>>STARTTLS · 587</option><option value="implicit_tls" <?= ($editEndpoints['smtp']['security']??'')==='implicit_tls'?'selected':'' ?>>TLS · 465</option></select></label>
    <label>Usuario SMTP <input name="smtp_login" value="<?= $e($editEndpoints['smtp']['login_identity']??'') ?>" required maxlength="254" autocomplete="off"></label>
    <label>Contraseña SMTP <input name="smtp_password" type="password" required maxlength="16384" autocomplete="new-password"></label>
  </fieldset>
  <p>El registro guardará las credenciales cifradas. La cuenta permanecerá pendiente de verificación.</p>
  <?php if ($editing): ?><p>Introduce ambas contraseñas. La cuenta conservará sus archivos y deberá verificarse nuevamente.</p><?php endif; ?>
  <button type="submit" disabled><?= $editing?'Guardar cambios':'Registrar cuenta' ?></button>
  <p data-mail-setup-status role="status" aria-live="polite"></p>
</form>
