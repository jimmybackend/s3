'use strict';
class ArcadeCloudImageEditor {
  constructor(win, doc) {
    this.window = win;
    this.image = doc.getElementById('source-image');
    this.status = doc.getElementById('status');
  }
  report(state) {
    if (this.window.parent !== this.window) this.window.parent.postMessage({ type: 'arcadecloud:image-editor:state', version: 1, state }, this.window.location.origin);
  }
  start() {
    this.image.addEventListener('load', () => {
      this.status.textContent = this.image.naturalWidth + ' × ' + this.image.naturalHeight + ' px · Original';
      this.report('ready');
    });
    this.image.addEventListener('error', () => {
      this.status.textContent = 'Imagen no disponible o formato aún no compatible.';
      this.report('error');
    });
    this.image.src = this.image.dataset.source;
  }
}
if (typeof module !== 'undefined') module.exports = { ArcadeCloudImageEditor };
if (typeof window !== 'undefined') new ArcadeCloudImageEditor(window, document).start();
