<section class="mail-panel mail-compose" data-mail-panel="compose" data-mail-submission="<?= $e($submissionCsrf) ?>"
  data-institutional-submission-status="<?= $e($institutionalSubmissionStatus) ?>" hidden>
  <h2>Redactar correo</h2>
  <form data-compose-form>
    <label>De <select name="account" required></select></label>
    <label>Para <input name="to" type="text" inputmode="email" autocapitalize="none" autocomplete="off"></label>
    <div class="mail-compose-recipients">
      <label>CC <input name="cc" type="text" inputmode="email" autocapitalize="none" autocomplete="off"></label>
      <label>CCO <input name="bcc" type="text" inputmode="email" autocapitalize="none" autocomplete="off"></label>
    </div>
    <label>Asunto <input name="subject" type="text" maxlength="180"></label>
    <label>Mensaje <textarea name="text" rows="12" maxlength="120000"></textarea></label>
    <details>
      <summary>Versión HTML opcional</summary>
      <textarea name="html" aria-label="Versión HTML opcional" rows="6" maxlength="120000"></textarea>
    </details>
    <details data-compose-preferences>
      <summary>Contactos y firma</summary>
      <label>Agregar contacto a Para
        <select data-compose-contacts><option value="">Elige un contacto</option></select>
      </label>
      <label>Correo del contacto <input name="contact_email" type="text"></label>
      <label>Nombre del contacto <input name="contact_name" type="text" maxlength="120"></label>
      <button type="button" data-compose-save-contact>Guardar contacto</button>
      <label>Firma de la cuenta <textarea name="signature" rows="4" maxlength="1024"></textarea></label>
      <button type="button" data-compose-save-signature>Guardar firma</button>
    </details>
    <label>Adjuntar archivos <input name="attachments" type="file" multiple></label>
    <details data-compose-drive>
      <summary>Adjuntar desde Drive</summary>
      <p role="status" data-compose-drive-status></p>
      <button type="button" data-compose-drive-parent hidden>Subir una carpeta</button>
      <ul data-compose-drive-folders></ul>
      <ul data-compose-drive-files></ul>
      <button type="button" data-compose-drive-more hidden>Ver más</button>
      <ul data-compose-drive-selected aria-label="Archivos de Drive seleccionados"></ul>
    </details>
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
