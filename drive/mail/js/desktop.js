/* Mail application follows the existing native window lifecycle. */
class MailDesktopFrame {
  constructor(document) { this.document = document; }
  host() { return this.document.querySelector('#mailWindow [data-mail-frame-host]'); }
  open() {
    this.closeToken = null;
    const target = this.host();
    if (!target || target.querySelector('iframe')) return;
    const frame = this.document.createElement('iframe');
    frame.title = 'Esforzados Mail Cloud';
    frame.referrerPolicy = 'no-referrer';
    frame.src = 'mail/index.php';
    target.append(frame);
  }
  close() {
    const token = this.closeToken = {};
    const host = this.host();
    const frame = host?.querySelector('iframe');
    const flush = frame?.contentWindow?.flushMailDraft;
    if (!flush) {
      host?.replaceChildren();
      return;
    }
    Promise.resolve(flush()).then(saved => {
      if (saved && this.closeToken === token && host.querySelector('iframe') === frame) host.replaceChildren();
    }).catch(() => {
      // Keep the editor available on reopening if the draft could not be saved.
    });
  }
  bind() {
    this.document.addEventListener('arcadeos:window-opened', event => {
      if (event.detail?.app === 'mail') this.open();
    });
    this.document.addEventListener('arcadeos:window-closed', event => {
      if (event.detail?.app === 'mail') this.close();
    });
  }
}
new MailDesktopFrame(document).bind();
