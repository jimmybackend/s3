<main class="mail-layout mail-inbox" data-mail-panel="inbox" data-mail-runtime="<?= $e($runtimeCsrf) ?>">
  <nav class="mail-folders" aria-label="Cuentas y carpetas">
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
    <details data-inbox-options hidden>
      <summary>Buscar y filtrar</summary>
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
      <label data-inbox-sort-label hidden>Orden
        <select data-inbox-sort>
          <option value="newest">Más recientes</option>
          <option value="oldest">Más antiguos</option>
        </select>
      </label>
    </details>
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
    <p role="status" data-inbox-status></p>
    <ul data-inbox-messages></ul>
    <button type="button" data-inbox-more hidden>Cargar más</button>
  </section>
  <section class="mail-reader" aria-label="Mensaje seleccionado" data-inbox-reader tabindex="-1">
    <p>Selecciona un mensaje para leerlo.</p>
  </section>
</main>
