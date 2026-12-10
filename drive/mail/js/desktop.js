/* Only the native window lifecycle may mount the mail application. */
(() => {
  'use strict';
  const host = () => document.querySelector('#mailWindow [data-mail-frame-host]');
  document.addEventListener('arcadeos:window-opened', event => {
    if (event.detail?.app !== 'mail') return;
    const target = host();
    if (!target || target.querySelector('iframe')) return;
    const frame = document.createElement('iframe');
    frame.title = 'Esforzados Mail Cloud';
    frame.referrerPolicy = 'no-referrer';
    frame.src = 'mail/index.php';
    target.append(frame);
  });
  document.addEventListener('arcadeos:window-closed', event => {
    if (event.detail?.app === 'mail') host()?.replaceChildren();
  });
})();
