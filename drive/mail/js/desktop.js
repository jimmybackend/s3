/* Mail application follows the existing native window lifecycle. */
class MailDesktopFrame {
  constructor(document) { this.document = document; }
  host() { return this.document.querySelector('#mailWindow [data-mail-frame-host]'); }
  open() {
    const target = this.host();
    if (!target || target.querySelector('iframe')) return;
    const frame = this.document.createElement('iframe');
    frame.title = 'Esforzados Mail Cloud';
    frame.referrerPolicy = 'no-referrer';
    frame.src = 'mail/index.php';
    target.append(frame);
  }
  close() { this.host()?.replaceChildren(); }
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
