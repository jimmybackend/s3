<?php
if (!defined('APP_BOOTSTRAP_LOADED')) { http_response_code(404); exit; }
?>
<details data-mail-archive-preferences data-account="<?= $e($account['id']) ?>"
  data-revision="<?= $e($account['revision']) ?>" data-csrf="<?= $e($runtimeCsrf) ?>">
  <summary>Archivado automático</summary>
  <fieldset disabled>
    <legend>Copias de correo en Drive</legend>
    <p>Las copias incluyen el historial de la carpeta y los mensajes nuevos. Se aplica la cuota de archivo de tu usuario.</p>
    <label><input type="checkbox" name="received"> Guardar recibidos</label>
    <label><input type="checkbox" name="sent"> Guardar enviados</label>
    <label><input type="checkbox" name="attachments"> Guardar adjuntos por separado</label>
    <button type="button" data-archive-preferences-save>Guardar</button>
  </fieldset>
  <p data-archive-preferences-status role="status"></p>
</details>
