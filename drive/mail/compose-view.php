<section class="mail-panel mail-compose" data-mail-panel="compose" data-mail-submission="<?= $e($submissionCsrf) ?>"
  data-institutional-submission-status="<?= $e($institutionalSubmissionStatus) ?>" hidden>
  <h2>Redactar correo</h2>
  <form data-compose-form>
    <div class="mail-compose-recipients">
      <label>De <select name="account" required></select></label>
      <label>Para <input name="to" type="text" inputmode="email" autocapitalize="none" autocomplete="off"></label>
    </div>
    <div class="mail-compose-recipients">
      <label>CC <input name="cc" type="text" inputmode="email" autocapitalize="none" autocomplete="off"></label>
      <label>CCO <input name="bcc" type="text" inputmode="email" autocapitalize="none" autocomplete="off"></label>
    </div>
    <label>Asunto <input name="subject" type="text" maxlength="180"></label>
    <label>Mensaje <textarea name="text" rows="7" maxlength="120000"></textarea></label>
    <details>
      <summary>Versión HTML opcional</summary>
      <textarea name="html" aria-label="Versión HTML opcional" rows="6" maxlength="120000"></textarea>
    </details>
    <details data-compose-preferences>
      <summary>Contactos y firma</summary>
      <label>Agregar contacto a Para
        <select data-compose-contacts><option value="">Elige un contacto</option></select>
      </label>
      <label>Administrar contactos
        <select data-compose-manage-contact><option value="">Selecciona un contacto</option></select>
      </label>
      <div class="mail-compose-controls">
        <button type="button" data-compose-edit-contact disabled>Editar</button>
        <button type="button" data-compose-delete-contact disabled>Eliminar</button>
        <button type="button" data-compose-cancel-contact hidden>Cancelar edición</button>
      </div>
      <p role="status" data-compose-contact-status></p>
      <label>Correo del contacto <input name="contact_email" type="text"></label>
      <label>Nombre del contacto <input name="contact_name" type="text" maxlength="120"></label>
      <button type="button" data-compose-save-contact>Guardar contacto</button>
      <label>Firma de la cuenta <textarea name="signature" rows="4" maxlength="1024"></textarea></label>
      <button type="button" data-compose-save-signature>Guardar firma</button>
    </details>
    <label>Adjuntar archivos <input name="attachments" type="file" multiple></label>
    <div class="mail-compose-attachment-tools">
      <button type="button" data-compose-drive-open>Adjuntar desde Drive</button>
      <span data-compose-drive-count aria-live="polite"></span>
    </div>
    <details class="mail-selected-attachments" data-compose-drive-summary hidden open>
      <summary>Adjuntos de Drive <span data-compose-drive-summary-count></span></summary>
      <ul data-compose-drive-selected aria-label="Archivos de Drive seleccionados"></ul>
    </details>
    <dialog class="mail-drive-explorer" data-compose-drive aria-labelledby="mail-drive-explorer-title">
      <header class="mail-drive-explorer-header">
        <strong id="mail-drive-explorer-title">Explorador de Drive</strong>
        <button type="button" data-compose-drive-close aria-label="Cerrar explorador" title="Cerrar">×</button>
      </header>
      <div class="mail-drive-toolbar">
        <button type="button" data-compose-drive-home title="Ir a la raíz">⌂ Inicio</button>
        <button type="button" data-compose-drive-parent hidden>↑ Subir</button>
        <span data-compose-drive-location>Mis datos</span>
      </div>
      <label>Filtrar esta carpeta <input type="search" data-compose-drive-filter placeholder="Nombre del archivo o carpeta"></label>
      <p role="status" data-compose-drive-status></p>
      <div class="mail-drive-contents">
        <ul data-compose-drive-folders aria-label="Carpetas"></ul>
        <ul data-compose-drive-files aria-label="Archivos"></ul>
        <button type="button" data-compose-drive-more hidden>Ver más</button>
      </div>
      <details class="mail-selected-attachments" data-compose-drive-dialog-summary hidden open>
        <summary>Archivos seleccionados</summary>
        <ul data-compose-drive-dialog-selected aria-label="Archivos seleccionados en el explorador"></ul>
      </details>
      <footer class="mail-drive-footer">
        <span data-compose-drive-dialog-count aria-live="polite">0 seleccionados</span>
        <button type="button" data-compose-drive-done>Listo</button>
      </footer>
    </dialog>
    <div class="mail-compose-controls">
      <button type="submit" data-compose-send disabled>Enviar</button>
      <button type="button" data-compose-save disabled>Guardar borrador</button>
      <button type="button" data-compose-status hidden>Consultar resultado</button>
      <button type="button" data-compose-reset>Nuevo mensaje</button>
    </div>
    <p role="status" data-compose-feedback></p>
    <ul data-compose-rejections hidden></ul>
  </form>
</section>
<section class="mail-panel" data-mail-panel="drafts" hidden>
  <button type="button" data-mail-view="inbox">‹ Volver a bandeja de entrada</button>
  <h2>Borradores</h2>
  <p role="status" data-compose-drafts-status></p>
  <ul class="mail-account-list mail-draft-list" data-compose-drafts></ul>
</section>
