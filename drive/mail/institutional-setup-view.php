<?php
if (!defined('APP_BOOTSTRAP_LOADED') || empty($institutionalMailboxes) || !isset($setupCsrf,$e)) {http_response_code(404);exit;}
?>
<form id="mail-institutional-setup" method="post" autocomplete="off" data-csrf="<?= $e($setupCsrf) ?>">
<input type="hidden" name="provider" value="institutional">
<label>Buzón autorizado <select name="email" required>
<?php foreach ($institutionalMailboxes as $mailbox): ?>
<option value="<?= $e($mailbox) ?>"><?= $e($mailbox) ?></option>
<?php endforeach; ?>
</select></label>
<label>Contraseña del buzón <input name="imap_password" type="password" required maxlength="16384" autocomplete="new-password"></label>
<p>Se registrará el acceso IMAP existente, sin crear un buzón nuevo ni enviar correo.</p>
<button type="submit" disabled>Registrar buzón</button>
<p data-mail-setup-status role="status" aria-live="polite"></p>
</form>
