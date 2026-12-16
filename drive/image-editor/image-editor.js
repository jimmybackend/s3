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
    this.drawingControls = doc.getElementById('drawing-controls');
    this.drawing = new win.ArcadeCloudImageDrawing(this.engine);
    this.tool = doc.getElementById('drawing-tool');
    this.drawPointer = null;
    this.shapes = new win.ArcadeCloudImageShapes(this.engine);
    this.shapeControls = doc.getElementById('shape-controls');
    this.shapePreview = doc.getElementById('shape-preview-canvas');
    this.shapeCommit = doc.getElementById('shape-commit');
    this.photo = new win.ArcadeCloudImageAdjustments(this.engine);
    this.photoControls = doc.getElementById('photo-controls');
    this.photoPreview = doc.getElementById('photo-preview-canvas');
    this.photoApply = doc.getElementById('photo-apply');
    this.photoKeys = ['brightness','contrast','saturation','temperature','grayscale','sepia','invert','sharpness','blur'];
    this.photoPending = null;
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
  clearShape() {
    this.shapes.cancel();this.shapePreview.width=1;this.shapePreview.height=1;this.shapeCommit.disabled=true;
  }
  previewShape() {
    const el=id=>this.doc.getElementById('shape-'+id);
    const n=id=>el(id).valueAsNumber;
    try {
      const s=this.shapes.configure({type:el('type').value,x:n('x'),y:n('y'),width:n('width'),height:n('height'),
        stroke:el('stroke').value,fill:el('fill').value,filled:el('filled').checked,strokeWidth:n('stroke-width'),
        opacity:n('opacity')/100,text:el('text').value,font:el('font').value,fontSize:n('font-size')});
      const scale=Math.min(1,320/this.engine.width,180/this.engine.height);
      this.shapePreview.width=Math.max(1,Math.ceil(this.engine.width*scale));this.shapePreview.height=Math.max(1,Math.ceil(this.engine.height*scale));
      const ctx=this.shapePreview.getContext('2d');
      if(!ctx)throw new Error('Vista previa no disponible.');
      ctx.scale(scale,scale);ctx.drawImage(this.engine.base,0,0);ctx.drawImage(this.engine.annotations,0,0);
      this.shapes.paint(ctx,s);this.shapeCommit.disabled=false;
    }catch(error){this.clearShape();this.status.textContent=error.message;}
  }
  clearPhoto(reset=false) {
    this.photoPending=null;this.photoApply.disabled=true;
    this.photoPreview.width=1;this.photoPreview.height=1;
    if(reset)for(const key of this.photoKeys)this.doc.getElementById('photo-'+key).value='0';
  }
  previewPhoto() {
    if(!this.engine.width||this.drawPointer!==null)return;
    try{
      const settings=Object.fromEntries(this.photoKeys.map(key=>[key,this.doc.getElementById('photo-'+key).valueAsNumber]));
      this.photo.render(this.photoPreview,settings,true);
      this.photoPending=settings;
      this.photoApply.disabled=!Object.values(settings).some(Boolean);
    }catch(error){this.clearPhoto();this.status.textContent=error.message;}
  }
  applyPhoto() {
    if(!this.photoPending||this.drawPointer!==null)return;
    try{
      if(this.photo.apply(this.photoPending)){this.clearPhoto(true);this.clearShape();this.syncGeometry();}
    }catch(error){this.status.textContent=error.message;}
  }
  applyGeometry(action) {
    if (!this.engine.width || this.drawPointer !== null) return;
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
      this.clearShape();
      this.clearPhoto();
      this.syncGeometry();
      this.fit();
    } catch(error) { this.status.textContent=error.message; }
  }
  fail(message) {
    this.engine.release();
    this.layers.hidden = true;
    this.geometry.disabled = true;
    this.shapeControls.disabled = true;
    this.photoControls.disabled = true;
    this.clearPhoto(true);
    this.clearShape();
    this.drawingControls.disabled = true;
    this.drawing.end();
    this.drawPointer = null;
    this.controls.forEach(button => { button.disabled = true; });
    this.status.textContent = message;
    this.report('error');
  }
  drawingSettings() {
    return {tool:this.tool.value,color:this.doc.getElementById('drawing-color').value,
      width:this.doc.getElementById('drawing-width').valueAsNumber,
      opacity:this.doc.getElementById('drawing-opacity').valueAsNumber/100};
  }
  finishPointer(event) {
    if (this.drawPointer===event.pointerId) {this.drawing.end();this.drawPointer=null;}
    if (this.drag?.id===event.pointerId) this.drag=null;
  }
  start() {
    this.doc.getElementById('photo-preview').addEventListener('click',()=>this.previewPhoto());
    this.doc.getElementById('photo-reset').addEventListener('click',()=>this.clearPhoto(true));
    this.photoApply.addEventListener('click',()=>this.applyPhoto());
    this.photoControls.addEventListener('input',()=>this.clearPhoto());
    this.doc.getElementById('shape-preview').addEventListener('click',()=>this.previewShape());
    this.doc.getElementById('shape-cancel').addEventListener('click',()=>this.clearShape());
    this.shapeControls.addEventListener('input',()=>this.clearShape());
    this.shapeCommit.addEventListener('click',()=>{
      if(this.drawPointer!==null)return;
      try{if(this.shapes.commit()){this.clearShape();this.clearPhoto();this.syncGeometry();}}catch(error){this.status.textContent=error.message;}
    });
    this.tool.addEventListener('change',()=>{this.workspace.dataset.mode=this.tool.value;});
    this.geometry.addEventListener('click', e => { const button=e.target.closest('button[data-transform]'); if(button) this.applyGeometry(button.dataset.transform); });
    this.controls[0].addEventListener('click', () => this.setZoom(this.zoom / 1.25));
    this.controls[1].addEventListener('click', () => this.fit());
    this.controls[2].addEventListener('click', () => this.setZoom(this.zoom * 1.25));
    this.controls[3].addEventListener('click', () => this.setZoom(1));
    this.workspace.addEventListener('pointerdown', e => {
      if (!this.engine.width || e.button !== 0 || this.drawPointer!==null || this.drag) return;
      if (this.tool.value!=='pan') {
        if (this.drawing.begin(this.engine.point(e.clientX,e.clientY),this.drawingSettings())) {
          this.clearPhoto();this.drawPointer=e.pointerId;this.workspace.setPointerCapture(e.pointerId);
        }
        return;
      }
      this.drag = { id: e.pointerId, x: e.clientX, y: e.clientY, left: this.workspace.scrollLeft, top: this.workspace.scrollTop };
      this.workspace.setPointerCapture(e.pointerId);
    });
    this.workspace.addEventListener('pointermove', e => {
      if (this.drawPointer===e.pointerId) {
        this.drawing.paint(this.engine.point(e.clientX,e.clientY));return;
      }
      if (!this.drag || this.drag.id !== e.pointerId) return;
      this.workspace.scrollLeft = this.drag.left - e.clientX + this.drag.x;
      this.workspace.scrollTop = this.drag.top - e.clientY + this.drag.y;
    });
    for (const event of ['pointerup','pointercancel','lostpointercapture']) this.workspace.addEventListener(event, e => this.finishPointer(e));
    this.window.addEventListener('resize', () => { if (this.fitting) this.fit(); });
    this.window.addEventListener('pagehide', e => { if (!e.persisted) {this.drawing.end();this.engine.release();} });
    this.image.addEventListener('load', () => {
      try {
        this.engine.load(this.image);
        this.layers.hidden = false;
        this.controls.forEach(button => { button.disabled = false; });
        this.fit();
        this.geometry.disabled = false;
        this.drawingControls.disabled = false;
        this.shapeControls.disabled = false;
        this.photoControls.disabled = false;
        this.doc.getElementById('shape-width').value=String(Math.min(100,this.engine.width));
        this.doc.getElementById('shape-height').value=String(Math.min(100,this.engine.height));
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
