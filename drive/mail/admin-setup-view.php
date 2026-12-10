<?php
if (!defined('APP_BOOTSTRAP_LOADED') || empty($adminSetupCsrf) || !isset($e, $owner)) {
    http_response_code(404);
    exit;
}
?>
<details id="mail-admin-setup" class="mail-provider-details" data-csrf="<?= $e($adminSetupCsrf) ?>">
  <summary><strong>Configurar el alta de correo</strong></summary>
  <form method="post" autocomplete="off">
    <fieldset disabled>
      <legend>Acceso a Correo</legend>
      <label><input type="checkbox" name="enabled"> Habilitar Mail Cloud</label>
      <label><input type="checkbox" name="desktop_setup_enabled"> Permitir registrar cuentas</label>
      <label><input type="checkbox" name="institutional"> Buzones institucionales</label>
      <label><input type="checkbox" name="custom"> Proveedores IMAP y SMTP personalizados</label>
      <label><input type="checkbox" name="runtime_enabled"> Habilitar verificación IMAP y bandeja</label>
      <label data-mail-submission-setting hidden><input type="checkbox" name="submission_enabled" disabled> Permitir redactar y enviar desde cuentas autorizadas</label>
      <label data-mail-archive-setting hidden><input type="checkbox" name="archive_enabled" disabled> Permitir guardar correos y adjuntos en Drive</label>
      <label data-mail-automatic-archive-setting hidden><input type="checkbox" name="automatic_archive_enabled" disabled> Permitir que cada usuario programe copias de recibidos y enviados</label>
      <label data-mail-backup-setting hidden><input type="checkbox" name="backup_enabled" disabled> Permitir respaldos cifrados periódicos</label>
      <label>ID del usuario de ArcadeCloud
        <input name="owner_id" type="number" min="1" max="2147483647" step="1" required value="<?= $e((string)$owner) ?>">
      </label>
      <label>Buzones institucionales asignados, uno por línea
        <textarea name="mailboxes" rows="3" maxlength="12000"></textarea>
      </label>
      <label>Contraseña actual del superusuario
        <input name="password" type="password" autocomplete="current-password" maxlength="1024" required>
      </label>
    </fieldset>
    <div class="mail-admin-setup-actions">
      <p class="mail-admin-setup-status" role="status" tabindex="-1"></p>
      <button type="submit" data-save disabled>Guardar configuración</button>
      <button type="button" data-reload hidden>Recargar Correo</button>
      <button type="button" data-retry hidden>Volver a consultar</button>
    </div>
  </form>
  <details class="mail-provider-details" data-mail-diagnostics>
    <summary>Diagnóstico de Mail Cloud</summary>
    <p role="status" data-diagnostics-status></p>
    <dl data-diagnostics-results></dl>
    <button type="button" data-diagnostics-refresh>Actualizar diagnóstico</button>
  </details>
</details>
