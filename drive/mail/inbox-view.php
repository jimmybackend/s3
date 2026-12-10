<main class="mail-layout mail-inbox" data-mail-panel="inbox" data-mail-runtime="<?= $e($runtimeCsrf) ?>"<?= !empty($mailArchiveEnabled) ? ' data-mail-archive="true"' : '' ?>>
  <nav class="mail-folders" aria-label="Cuentas y carpetas">
    <h2>Correo</h2>
    <label for="mail-runtime-account">Cuenta</label>
    <select id="mail-runtime-account"></select>
    <button type="button" data-inbox-activate hidden>Verificar acceso IMAP</button>
    <button type="button" data-inbox-folder-refresh hidden>Actualizar carpetas</button>
    <ul data-inbox-folders></ul>
  </nav>
  <section class="mail-list" aria-label="Mensajes">
    <div class="mail-list-heading">
      <h2 data-inbox-title>Mensajes</h2>
      <button type="button" data-inbox-refresh disabled>Actualizar</button>
    </div>
    <form data-inbox-search hidden>
      <label>Buscar correo <input type="search" name="query" maxlength="120"></label>
      <label>Filtro
        <select name="filter">
          <option value="all">Todos</option>
          <option value="unread">Sin leer</option>
          <option value="flagged">Marcados</option>
        </select>
      </label>
      <button type="submit">Buscar</button>
    </form>
    <label data-inbox-sort-label hidden>Orden de mensajes cargados
      <select data-inbox-sort>
        <option value="newest">Más recientes</option>
        <option value="oldest">Más antiguos</option>
      </select>
    </label>
    <form data-inbox-actions hidden>
      <label>Acción para los mensajes seleccionados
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
    <p role="status" data-inbox-status></p>
    <ul data-inbox-messages></ul>
    <button type="button" data-inbox-more hidden>Cargar más</button>
  </section>
  <section class="mail-reader" aria-label="Mensaje seleccionado" data-inbox-reader>
    <p>Selecciona un mensaje para leerlo.</p>
  </section>
  <?php if (!empty($mailArchiveEnabled)): ?>
  <dialog data-inbox-archive-dialog aria-label="Guardar en Drive">
    <h2>Guardar en Drive</h2>
    <p role="status" data-inbox-archive-status></p>
    <button type="button" data-inbox-archive-parent hidden>Subir una carpeta</button>
    <ul data-inbox-archive-folders></ul>
    <button type="button" data-inbox-archive-more hidden>Ver más carpetas</button>
    <button type="button" data-inbox-archive-default>Guardar en Email</button>
    <button type="button" data-inbox-archive-current disabled>Guardar en esta carpeta</button>
    <button type="button" data-inbox-archive-cancel>Cancelar</button>
  </dialog>
  <?php endif; ?>
</main>
