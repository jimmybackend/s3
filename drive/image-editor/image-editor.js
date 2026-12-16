'use strict';
class ArcadeCloudImageEditor {
  constructor(win, doc) {
    this.window = win;
    this.image = doc.getElementById('source-image');
    this.status = doc.getElementById('status');
    this.workspace = doc.getElementById('workspace');
    this.layers = doc.getElementById('layers');
    this.zoomValue = doc.getElementById('zoom-value');
    this.engine = new win.ArcadeCloudImageCanvas(doc.getElementById('base-layer'), doc.getElementById('annotation-layer'));
    this.controls = ['zoom-out','zoom-fit','zoom-in','zoom-original'].map(id => doc.getElementById(id));
    this.geometry = doc.getElementById('geometry-controls');
    this.doc = doc;
    this.zoom = 1;
    this.fitting = true;
    this.drag = null;
  }
  report(state) {
    if (this.window.parent !== this.window) this.window.parent.postMessage({ type: 'arcadecloud:image-editor:state', version: 1, state }, this.window.location.origin);
  }
  setZoom(value, fit = false) {
    if (!this.engine.width) return;
    this.fitting = fit;
    this.zoom = Math.max(0.001, Math.min(4, value));
    // CSS custom sizing uses CSSOM, not HTML style attributes.
    this.layers.style.width = Math.max(1, this.engine.width * this.zoom) + 'px';
    this.layers.style.height = Math.max(1, this.engine.height * this.zoom) + 'px';
    this.zoomValue.textContent = (this.zoom * 100).toFixed(this.zoom < 0.1 ? 1 : 0) + '%';
  }
  fit() {
    if (!this.engine.width) return;
    this.setZoom(Math.min(1, this.workspace.clientWidth / this.engine.width, this.workspace.clientHeight / this.engine.height), true);
  }
  syncGeometry() {
    for (const [id,value] of Object.entries({'crop-x':0,'crop-y':0,'crop-width':this.engine.width,'crop-height':this.engine.height,'resize-width':this.engine.width,'resize-height':this.engine.height})) {
      this.doc.getElementById(id).value=String(value);
    }
    this.status.textContent=this.engine.width+' × '+this.engine.height+' px · Vista local, sin guardado';
  }
  applyGeometry(action) {
    if (!this.engine.width) return;
    const number=id=>this.doc.getElementById(id).valueAsNumber;
    try {
      if(action==='left') this.engine.rotate(-90);
      else if(action==='right') this.engine.rotate(90);
      else if(action==='mirror-x') this.engine.mirror(true);
      else if(action==='mirror-y') this.engine.mirror(false);
      else if(action==='rotate') this.engine.rotate(number('rotate-angle'));
      else if(action==='crop') this.engine.crop(number('crop-x'),number('crop-y'),number('crop-width'),number('crop-height'));
      else if(action==='resize') this.engine.resize(number('resize-width'),number('resize-height'));
      else return;
      this.syncGeometry();
      this.fit();
    } catch(error) { this.status.textContent=error.message; }
  }
  fail(message) {
    this.engine.release();
    this.layers.hidden = true;
    this.geometry.disabled = true;
    this.controls.forEach(button => { button.disabled = true; });
    this.status.textContent = message;
    this.report('error');
  }
  start() {
    this.geometry.addEventListener('click', e => { const button=e.target.closest('button[data-transform]'); if(button) this.applyGeometry(button.dataset.transform); });
    this.controls[0].addEventListener('click', () => this.setZoom(this.zoom / 1.25));
    this.controls[1].addEventListener('click', () => this.fit());
    this.controls[2].addEventListener('click', () => this.setZoom(this.zoom * 1.25));
    this.controls[3].addEventListener('click', () => this.setZoom(1));
    this.workspace.addEventListener('pointerdown', e => {
      if (!this.engine.width || e.button !== 0) return;
      this.drag = { id: e.pointerId, x: e.clientX, y: e.clientY, left: this.workspace.scrollLeft, top: this.workspace.scrollTop };
      this.workspace.setPointerCapture(e.pointerId);
    });
    this.workspace.addEventListener('pointermove', e => {
      if (!this.drag || this.drag.id !== e.pointerId) return;
      this.workspace.scrollLeft = this.drag.left - e.clientX + this.drag.x;
      this.workspace.scrollTop = this.drag.top - e.clientY + this.drag.y;
    });
    for (const event of ['pointerup','pointercancel','lostpointercapture']) this.workspace.addEventListener(event, () => { this.drag = null; });
    this.window.addEventListener('resize', () => { if (this.fitting) this.fit(); });
    this.window.addEventListener('pagehide', e => { if (!e.persisted) this.engine.release(); });
    this.image.addEventListener('load', () => {
      try {
        this.engine.load(this.image);
        this.layers.hidden = false;
        this.controls.forEach(button => { button.disabled = false; });
        this.fit();
        this.geometry.disabled = false;
        this.syncGeometry();
        this.report('ready');
      } catch (error) { this.fail(error.message); }
      finally { this.image.removeAttribute('src'); }
    });
    this.image.addEventListener('error', () => this.fail('Imagen no disponible o formato aún no compatible.'));
    this.image.src = this.image.dataset.source;
  }
}
if (typeof module !== 'undefined') module.exports = { ArcadeCloudImageEditor };
if (typeof window !== 'undefined') new ArcadeCloudImageEditor(window, document).start();
