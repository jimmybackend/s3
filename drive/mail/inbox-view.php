<main class="mail-layout mail-inbox" data-mail-panel="inbox" data-mail-runtime="<?= $e($runtimeCsrf) ?>">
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
    <p role="status" data-inbox-status></p>
    <ul data-inbox-messages></ul>
    <button type="button" data-inbox-more hidden>Cargar más</button>
  </section>
  <section class="mail-reader" aria-label="Mensaje seleccionado" data-inbox-reader>
    <p>Selecciona un mensaje para leerlo.</p>
  </section>
</main>
