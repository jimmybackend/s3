<?php
if (!defined('APP_BOOTSTRAP_LOADED')) { http_response_code(404); exit; }
?>
<details data-mail-archive-preferences data-account="<?= $e($account['id']) ?>"
  data-revision="<?= $e($account['revision']) ?>" data-csrf="<?= $e($runtimeCsrf) ?>">
  <summary>Archivo y respaldos automáticos</summary>
  <fieldset disabled>
    <legend>Copias de correo en Drive</legend>
<?php if ($mailAutomaticArchive): ?>
    <p>Las copias incluyen el historial de la carpeta y los mensajes nuevos.</p>
    <label><input type="checkbox" name="received"> Guardar recibidos</label>
    <label><input type="checkbox" name="sent"> Guardar enviados</label>
    <label><input type="checkbox" name="attachments"> Guardar adjuntos por separado</label>
<?php endif; ?>
<?php if ($mailPeriodicBackup): ?>
    <label><input type="checkbox" name="periodic_backup"> Respaldar recibidos y enviados con cifrado</label>
    <label>Intervalo de respaldo
      <select name="backup_interval_hours">
        <option value="24">Cada 24 horas</option>
        <option value="168">Cada 7 días</option>
        <option value="720">Cada 30 días</option>
      </select>
    </label>
<?php endif; ?>
    <p>Se aplica la cuota de archivo de tu usuario.</p>
    <button type="button" data-archive-preferences-save>Guardar</button>
  </fieldset>
  <p data-archive-preferences-status role="status"></p>
</details>
