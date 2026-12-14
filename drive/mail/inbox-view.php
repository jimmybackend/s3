<main class="mail-layout mail-inbox" data-mail-panel="inbox" data-mail-runtime="<?= $e($runtimeCsrf) ?>"<?= $archivedCatalogId !== '' ? ' data-archived-catalog-id="' . $e($archivedCatalogId) . '"' : '' ?><?= !empty($mailArchiveEnabled) ? ' data-mail-archive="true"' : '' ?>>
  <nav class="mail-folders" aria-label="Cuentas y carpetas">
    <details class="mail-accounts-folders" data-inbox-sidebar open>
      <summary><span data-inbox-sidebar-label>Cuentas y carpetas</span></summary>
      <div class="mail-folder-controls">
        <label for="mail-runtime-account">Cuenta</label>
        <select id="mail-runtime-account" aria-describedby="mail-inbox-account-status" disabled></select>
        <p id="mail-inbox-account-status" data-inbox-account-status hidden></p>
        <button type="button" data-inbox-activate hidden>Verificar acceso IMAP</button>
        <div class="mail-sidebar-heading">
          <h2>Carpetas</h2>
          <button class="mail-icon-button" type="button" data-inbox-folder-refresh title="Actualizar carpetas" aria-label="Actualizar carpetas" hidden><span aria-hidden="true">↻</span></button>
        </div>
        <ul data-inbox-folders></ul>
        
        <?php if (!empty($mailArchiveEnabled)): ?>
          <button type="button" data-inbox-history aria-current="false">Historial en S3</button>
        <?php endif; ?>
      </div>
    </details>
  </nav>
  <section class="mail-list" aria-label="Mensajes">
    <div class="mail-list-heading">
      <h2 data-inbox-title>Mensajes</h2>
      <div class="mail-list-controls">
        <button class="mail-icon-button" type="button" data-inbox-refresh title="Actualizar mensajes" aria-label="Actualizar mensajes" disabled><span aria-hidden="true">↻</span></button>
        <details class="mail-message-menu" data-inbox-options data-mail-disclosure hidden>
          <summary>Opciones</summary>
          <div class="mail-message-options">
            <form data-inbox-search>
              <label>Buscar correo <input type="search" name="query" maxlength="120"></label>
              <label>Filtro
                <select name="filter">
                  <option value="all">Todos</option>
                  <option value="unread">Sin leer</option>
                  <option value="read">Leídos</option>
                  <option value="flagged">Marcados</option>
                </select>
              </label>
              <button type="submit">Buscar</button>
            </form>
            <label data-inbox-sort-label>Orden
              <select data-inbox-sort>
                <option value="newest">Más recientes</option>
                <option value="oldest">Más antiguos</option>
              </select>
            </label>
            <label class="mail-thread-option"><input type="checkbox" data-inbox-threads> Agrupar mensajes por conversación</label>
            <form data-inbox-actions hidden>
              <label><span class="mail-visually-hidden">Acción para los mensajes seleccionados</span>
                <select name="operation">
                  <option value="read">Marcar como leídos</option>
                  <option value="unread">Marcar como no leídos</option>
                  <option value="flag">Marcar</option>
                  <option value="unflag">Quitar marca</option>
                  <option value="archive">Archivar</option>
                  <option value="move">Mover a carpeta</option>
                  <option value="trash">Mover a papelera</option>
                </select>
              </label>
              <label data-inbox-destination hidden>Carpeta de destino
                <select name="destination"></select>
              </label>
              <button type="submit" data-inbox-apply disabled>Aplicar</button>
            </form>
          </div>
        </details>
      </div>
    </div>
    <p role="status" data-inbox-status></p>
    <ul data-inbox-messages></ul>
    <nav class="mail-pagination" aria-label="Paginación de mensajes">
      <button type="button" data-inbox-first title="Primero" aria-label="Primero" disabled>«</button>
      <button type="button" data-inbox-previous title="Anterior" aria-label="Anterior" disabled>‹</button>
      <span data-inbox-page-label aria-live="polite">Sin mensajes</span>
      <button type="button" data-inbox-more title="Siguiente" aria-label="Siguiente" disabled>›</button>
      <button type="button" data-inbox-last title="Último" aria-label="Último" disabled>»</button>
    </nav>
  </section>
  <section class="mail-reader" aria-label="Mensaje seleccionado">
    <button type="button" class="mail-reader-back" data-inbox-reader-back>‹ Volver a mensajes</button>
    <div data-inbox-reader tabindex="-1"><p>Selecciona un mensaje para leerlo.</p></div>
    <p role="status" data-inbox-reader-status></p>
  </section>
</main>
