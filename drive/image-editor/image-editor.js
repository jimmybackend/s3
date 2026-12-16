'use strict';
(() => {
  const image = document.getElementById('source-image');
  const status = document.getElementById('status');
  const report = (state) => {
    if (window.parent !== window) window.parent.postMessage({ type: 'arcadecloud:image-editor:state', version: 1, state }, window.location.origin);
  };
  image.addEventListener('load', () => {
    status.textContent = image.naturalWidth + ' × ' + image.naturalHeight + ' px · Original';
    report('ready');
  });
  image.addEventListener('error', () => {
    status.textContent = 'Imagen no disponible o formato aún no compatible.';
    report('error');
  });
  image.src = image.dataset.source;
})();
