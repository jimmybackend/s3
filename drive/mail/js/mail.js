class MailPreviewApplication {
  constructor(document) { this.document = document; }
  selectView(view, openAdd = false) {
    if (view === 'setup') {
      view = 'tools';
      openAdd = true;
    }
    const panels = [...this.document.querySelectorAll('[data-mail-panel]')];
    if (!panels.some(panel => panel.dataset.mailPanel === view)) return;
    const changed = panels.some(panel => panel.dataset.mailPanel === view && panel.hidden);
    panels.forEach(panel => { panel.hidden = panel.dataset.mailPanel !== view; });
    if (changed) this.document.defaultView?.scrollTo(0, 0);
    if (openAdd) {
      const add = this.document.querySelector('[data-mail-add-account]');
      if (add) {
        add.open = true;
        add.querySelector('summary')?.focus();
      }
    }
    this.document.querySelectorAll('[data-mail-view][aria-pressed]').forEach(button => {
      button.setAttribute('aria-pressed', String(button.dataset.mailView === view));
    });
  }
  selectProvider(provider) {
    const panels = [...this.document.querySelectorAll('[data-mail-provider-panel]')];
    if (!panels.some(panel => panel.dataset.mailProviderPanel === provider)) return;
    panels.forEach(panel => { panel.hidden = panel.dataset.mailProviderPanel !== provider; });
    this.document.querySelectorAll('[data-mail-provider]').forEach(button => {
      button.setAttribute('aria-pressed', String(button.dataset.mailProvider === provider));
    });
  }
  bind() {
    this.selectView(this.document.body?.dataset.mailInitialView || 'inbox');
    this.document.querySelectorAll('[data-mail-view]').forEach(button => {
      button.addEventListener('click', () => {
        const menu = button.closest?.('[data-mail-disclosure]');
        if (menu) {
          menu.open = false;
          menu.querySelector('summary')?.focus();
        }
        this.selectView(button.dataset.mailView, button.hasAttribute?.('data-mail-open-add'));
        if (button.hasAttribute?.('data-mail-open-admin')) {
          const setup = this.document.querySelector('#mail-admin-setup');
          if (setup) {
            setup.open = true;
            setup.querySelector('summary')?.focus();
          }
        }
      });
    });
    this.document.querySelectorAll('[data-mail-provider]').forEach(button => {
      button.addEventListener('click', () => this.selectProvider(button.dataset.mailProvider));
    });
    const menus = [...this.document.querySelectorAll('[data-mail-disclosure]')];
    this.document.addEventListener?.('click', event => {
      menus.filter(menu => menu.open && !menu.contains(event.target)).forEach(menu => { menu.open = false; });
    });
    this.document.addEventListener?.('keydown', event => {
      if (event.key !== 'Escape' || this.document.querySelector('dialog[open]')) return;
      const menu = menus.find(item => item.open);
      if (menu) {
        menu.open = false;
        menu.querySelector('summary')?.focus();
      }
    });
    this.bindAccountRemoval();
  }

  bindAccountRemoval() {
    const dialog = this.document.querySelector?.('[data-mail-remove-dialog]');
    if (!dialog) return;
    const confirm = dialog.querySelector('[data-mail-remove-confirm]');
    const acknowledge = dialog.querySelector('[data-mail-remove-acknowledge]');
    const cancel = dialog.querySelector('[data-mail-remove-cancel]');
    const status = dialog.querySelector('[data-mail-remove-status]');
    let account = '';
    let removing = false;
    this.document.querySelectorAll('[data-mail-remove]').forEach(button => {
      button.addEventListener('click', () => {
        account = button.dataset.mailRemove;
        dialog.querySelector('[data-mail-remove-address]').textContent = button.dataset.mailAddress;
        acknowledge.checked = false;
        confirm.disabled = true;
        status.textContent = '';
        dialog.showModal();
      });
    });
    acknowledge.addEventListener('change', () => { confirm.disabled = removing || !acknowledge.checked; });
    cancel.addEventListener('click', () => dialog.close());
    dialog.addEventListener('cancel', event => {
      if (removing) event.preventDefault();
    });
    confirm.addEventListener('click', async () => {
      if (removing || !acknowledge.checked) return;
      removing = true;
      cancel.disabled = confirm.disabled = acknowledge.disabled = true;
      status.textContent = 'Eliminando cuenta…';
      try {
        const response = await fetch('remove-account.php', {
          method: 'POST', credentials: 'same-origin', cache: 'no-store', redirect: 'error',
          headers: {'Content-Type':'application/json', 'X-Mail-CSRF':dialog.dataset.csrf},
          body: JSON.stringify({account, acknowledge: true}),
        });
        const result = await response.json();
        if (!response.ok || result.ok !== true) {
          status.textContent = result.message || 'No se pudo eliminar la cuenta.';
          return;
        }
        window.location.replace('index.php?vista=cuentas');
      } catch {
        status.textContent = 'No se pudo confirmar la eliminación. Recarga Mis cuentas antes de reintentar.';
      } finally {
        removing = false;
        cancel.disabled = acknowledge.disabled = false;
        confirm.disabled = !acknowledge.checked;
      }
    });
  }

}
new MailPreviewApplication(document).bind();
