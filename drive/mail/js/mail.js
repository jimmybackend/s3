class MailPreviewApplication {
  constructor(document) { this.document = document; }
  selectView(view) {
    const panels = [...this.document.querySelectorAll('[data-mail-panel]')];
    if (!panels.some(panel => panel.dataset.mailPanel === view)) return;
    panels.forEach(panel => { panel.hidden = panel.dataset.mailPanel !== view; });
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
      button.addEventListener('click', () => this.selectView(button.dataset.mailView));
    });
    this.document.querySelectorAll('[data-mail-provider]').forEach(button => {
      button.addEventListener('click', () => this.selectProvider(button.dataset.mailProvider));
    });
  }
}
new MailPreviewApplication(document).bind();
