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
    this.history=new win.ArcadeCloudImageHistory(this.engine);
    this.historyControls=doc.getElementById('history-controls');
    this.annotationVisible=doc.getElementById('layer-visible');
    this.exporter=new win.ArcadeCloudImageExport(this.engine);
    this.exportControls=doc.getElementById('export-controls');
    this.exportStatus=doc.getElementById('export-status');
    this.exportPending=null;this.exportBusy=false;
    this.sourceVersion=null;this.sourceObjectUrl=null;
    this.originalPending=null;this.originalReloadRequired=false;
    this.isNew=!this.image.dataset.source;this.destination='';this.folderChoice=null;this.folderRequest=0;
    this.doc = doc;
    this.zoom = 1;
    this.fitting = true;
    this.drag = null;
  }
  confirmInside(message) {
    const dialog=this.doc.getElementById('editor-confirm');
    if(!dialog||dialog.open||typeof dialog.showModal!=='function')return Promise.resolve(false);
    const previous=this.doc.activeElement;
    this.doc.getElementById('editor-confirm-message').textContent=message;
    dialog.returnValue='cancel';
    return new Promise(resolve=>{
      dialog.addEventListener('close',()=>{
        if(previous?.isConnected)previous.focus({preventScroll:true});
        resolve(dialog.returnValue==='accept');
      },{once:true});
      try{dialog.showModal();}catch(_){resolve(false);}
    });
  }
  updateExport() {
    const pending=!!this.exportPending;
    for(const id of ['export-name','export-format','export-quality','export-annotations'])this.doc.getElementById(id).disabled=pending||this.exportBusy;
    const save=this.doc.getElementById('export-save');
    save.disabled=this.exportBusy;save.textContent=pending?'Reintentar misma copia':(this.isNew?'Guardar imagen nueva':'Guardar copia en esta carpeta');
    this.doc.getElementById('export-discard').disabled=!pending||this.exportBusy;
    const browse=this.doc.getElementById('export-browse');if(browse)browse.disabled=pending||this.exportBusy;
    this.updateOriginal();
  }
  updateOriginal() {
    const el=id=>this.doc.getElementById(id);
    if(!el('export-original'))return;
    const v=this.sourceVersion;
    const eligible=this.exportControls.dataset.originalPilot==='1'&&!!this.engine.width&&!!v&&v.kind==='raster_candidate'&&['image/png','image/jpeg','image/webp'].includes(v.mime)&&!!v.etag&&!!v.versionId&&v.versionId!=='null';
    const blocked=this.exportBusy||!!this.exportPending||!!this.originalPending||this.originalReloadRequired;
    el('export-original').disabled=!eligible||blocked;
    el('export-restore').disabled=!eligible||blocked;
    el('export-reconcile').disabled=this.exportBusy||!!this.exportPending||this.exportControls.dataset.originalPilot!=='1';
    el('export-reload').disabled=this.exportBusy||(!this.originalReloadRequired&&!this.originalPending);
    el('export-operation').readOnly=!!this.originalPending;
  }
  async originalAction(mode) {
    if(this.exportBusy||this.exportPending||!this.engine.width||this.drawPointer!==null||this.history.pending)return;
    const el=id=>this.doc.getElementById(id);
    if(this.exportControls.dataset.originalPilot!=='1'||!this.exportControls.dataset.csrf)return;
    const v=this.sourceVersion, key=new URL(this.image.dataset.source,this.window.location.href).searchParams.get('key');
    const prior=el('export-operation').value.trim();
    if(!key)return;
    if(mode==='reconcile'){
      if(this.originalPending&&prior!==this.originalPending){this.exportStatus.textContent='Consulta primero la operación pendiente: '+this.originalPending;return;}
      if(!/^[a-f0-9]{32}$/.test(prior)){this.exportStatus.textContent='Introduce el identificador de operación.';return;}
    }else{
      if(this.originalPending||this.originalReloadRequired||!v||v.kind!=='raster_candidate'||!['image/png','image/jpeg','image/webp'].includes(v.mime)||!v.etag||!v.versionId||v.versionId==='null')return;
      if(this.shapes.draft||this.photoPending){this.exportStatus.textContent='Confirma o cancela los ajustes pendientes.';return;}
      if(mode==='restore'&&!/^[a-f0-9]{32}$/.test(prior)){this.exportStatus.textContent='Introduce el identificador del respaldo.';return;}
      if(!await this.confirmInside(mode==='restore'?'¿Recuperar los bytes anteriores como una nueva versión? Se perderán las ediciones locales al recargar.':'¿Sustituir el original en el mismo formato? Se conservará una versión anterior según la retención S3; pueden perderse metadatos EXIF/ICC.'))return;
    }
    this.exportBusy=true;this.updateExport();
    let sent=false;
    try{
      const form=new FormData();
      let operation=prior;
      if(mode!=='reconcile'){
        const bytes=new Uint8Array(16);this.window.crypto.getRandomValues(bytes);
        operation=Array.from(bytes,b=>b.toString(16).padStart(2,'0')).join('');
        form.append('etag',v.etag);form.append('version_id',v.versionId);
        if(mode==='restore')form.append('prior_operation',prior);
        else form.append('image',await this.exporter.compose(v.mime,el('export-quality').valueAsNumber/100,el('export-annotations').checked),'export');
        this.originalPending=operation;
        el('export-operation').value=operation;
      }
      form.append('mode',mode);form.append('key',key);form.append('request_id',operation);
      this.exportStatus.textContent='Procesando operación '+operation+'…';
      sent=true;
      const response=await this.window.fetch('save.php',{method:'POST',credentials:'same-origin',redirect:'error',headers:{'X-Drive-CSRF':this.exportControls.dataset.csrf},body:form});
      const result=await response.json();
      if(!response.ok||result.ok!==true||result.operation!==operation)throw new Error('Operación no confirmada.');
      this.originalPending=null;this.originalReloadRequired=true;
      this.exportStatus.textContent='Operación confirmada: '+operation+'. Conserva el identificador y recarga la imagen antes de editar el original otra vez.';
    }catch(error){
      this.exportStatus.textContent=sent?'Resultado no confirmado. Conserva el identificador y consulta la operación; no repitas la escritura.':error.message;
    }finally{this.exportBusy=false;this.updateExport();}
  }
  async saveCopy() {
    if(this.exportBusy||!this.engine.width||this.drawPointer!==null||this.history.pending)return;
    const el=id=>this.doc.getElementById(id);
    this.exportBusy=true;this.updateExport();
    try{
      if(!this.exportPending){
        if(this.shapes.draft||this.photoPending)throw new Error('Confirma o cancela los ajustes y figuras pendientes.');
        if(!this.exportControls.dataset.csrf)throw new Error('Recarga el Drive para renovar la sesión.');
        if(!await this.confirmInside(this.isNew?'¿Guardar el dibujo en la carpeta seleccionada?':'¿Guardar una copia raster estática en la misma carpeta con el prefijo copia-? No se conservan animaciones, capas originales ni necesariamente EXIF/ICC. El original no cambia.'))return;
        const mime=el('export-format').value,name=el('export-name').value;
        const bytes=new Uint8Array(16);this.window.crypto.getRandomValues(bytes);
        const requestId=Array.from(bytes,b=>b.toString(16).padStart(2,'0')).join('');
        const key=this.isNew?'':new URL(this.image.dataset.source,this.window.location.href).searchParams.get('key');
        if(!this.isNew&&!key)throw new Error('Archivo de origen inválido.');
        const blob=await this.exporter.compose(mime,el('export-quality').valueAsNumber/100,el('export-annotations').checked);
        this.exportPending={blob,name,key,requestId,mode:this.isNew?'new':'copy',route:this.destination};
      }
      const p=this.exportPending,form=new FormData();
      form.append('mode',p.mode);if(p.mode==='new')form.append('route',p.route);form.append('key',p.key);form.append('name',p.name);
      form.append('request_id',p.requestId);form.append('image',p.blob,'export');
      this.exportStatus.textContent='Guardando copia…';
      const response=await this.window.fetch('save.php',{method:'POST',credentials:'same-origin',headers:{'X-Drive-CSRF':this.exportControls.dataset.csrf},body:form});
      const result=await response.json();
      if(!response.ok||result.ok!==true||typeof result.name!=='string'||typeof result.key!=='string'||!result.key)throw new Error('No se confirmó el guardado. Puedes reintentar la misma solicitud.');
      this.exportPending=null;
      this.exportStatus.textContent=(this.isNew?'Imagen guardada en la carpeta elegida: ':'Copia guardada en la carpeta de origen: ')+result.name;
    }catch(error){this.exportStatus.textContent=this.exportPending?'Guardado no confirmado. Reintenta la misma copia; no se modifica el original.':error.message;}
    finally{this.exportBusy=false;this.updateExport();}
  }
  activateCanvas() {
        this.layers.hidden = false;
        this.controls.forEach(button => { button.disabled = false; });
        this.fit();
        this.geometry.disabled = false;
        this.drawingControls.disabled = false;
        this.shapeControls.disabled = false;
        this.photoControls.disabled = false;
        this.historyControls.disabled = false;
        this.exportControls.disabled = false;
        this.updateExport();
        this.updateHistory();
        this.doc.getElementById('shape-width').value=String(Math.min(100,this.engine.width));
        this.doc.getElementById('shape-height').value=String(Math.min(100,this.engine.height));
        this.syncGeometry();
        this.report('ready');
  }
  async browseFolders(route='',page=1) {
    const id=++this.folderRequest,doc=this.doc,dialog=doc.getElementById('editor-folder-dialog'),list=doc.getElementById('editor-folder-list'),select=doc.getElementById('editor-folder-select');
    if(!dialog.open)dialog.showModal();
    this.folderChoice=null;select.disabled=true;list.textContent='Consultando carpetas…';
    try{
      const response=await this.window.fetch('folders.php?'+new URLSearchParams({route,page:String(page)}),{credentials:'same-origin',cache:'no-store',redirect:'error'});
      const data=await response.json();if(id!==this.folderRequest||!dialog.open)return;
      if(!response.ok||!data.ok)throw new Error('Carpeta no disponible.');
      this.folderChoice={route:data.route,label:data.crumbs.map((x,i)=>i===0?'Mis datos':x.label).join(' / ')};
      doc.getElementById('editor-folder-path').textContent=this.folderChoice.label;
      list.replaceChildren();
      const button=(label,callback)=>{const el=doc.createElement('button');el.type='button';el.textContent=label;el.addEventListener('click',callback);list.append(el);};
      button('⌂ Mis datos',()=>this.browseFolders(''));
      if(data.crumbs.length>1)button('↑ Subir',()=>this.browseFolders(data.crumbs.at(-2).route));
      for(const folder of data.folders)button('📁 '+folder.name,()=>this.browseFolders(folder.route));
      if(data.page>1)button('‹ Anteriores',()=>this.browseFolders(data.route,data.page-1));
      if(data.more)button('Más carpetas ›',()=>this.browseFolders(data.route,data.page+1));
      select.disabled=false;
    }catch(error){if(id===this.folderRequest)list.textContent='No se pudieron consultar las carpetas. Cierra el diálogo y vuelve a intentar.';}
  }
  releaseSourceUrl() {
    if(this.sourceObjectUrl){this.window.URL.revokeObjectURL(this.sourceObjectUrl);this.sourceObjectUrl=null;}
  }
  async loadVersionedSource() {
    try {
      const response=await this.window.fetch(this.image.dataset.source,{credentials:'same-origin',cache:'no-store',redirect:'error'});
      if(!response.ok)throw new Error('Imagen no disponible.');
      const mime=response.headers.get('Content-Type');
      if(!['image/jpeg','image/png','image/webp','image/gif','image/bmp','image/avif'].includes(mime))throw new Error('Formato no compatible.');
      const length=Number(response.headers.get('Content-Length'));
      if(!Number.isSafeInteger(length)||length<1||length>25*1024*1024)throw new Error('Tamaño de origen inválido.');
      const blob=await response.blob();
      if(blob.size!==length||blob.type!==mime)throw new Error('Respuesta de imagen incompleta.');
      this.sourceVersion=Object.freeze({etag:response.headers.get('X-ArcadeCloud-Image-ETag'),versionId:response.headers.get('X-ArcadeCloud-Image-Version'),kind:response.headers.get('X-ArcadeCloud-Image-Kind'),mime});
      this.sourceObjectUrl=this.window.URL.createObjectURL(blob);
      this.image.src=this.sourceObjectUrl;
    }catch(error){this.releaseSourceUrl();this.sourceVersion=null;this.fail(error instanceof TypeError?'No se pudo conectar o completar la descarga. Usa Abrir archivo para reintentar.':error.message);}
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
    if (!this.engine.width || !this.engine.height || this.workspace.clientWidth < 2 || this.workspace.clientHeight < 2) return;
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
  updateHistory() {
    this.doc.getElementById('history-undo').disabled=!this.history.past.length||!!this.history.pending;
    this.doc.getElementById('history-redo').disabled=!this.history.future.length||!!this.history.pending;
    this.doc.getElementById('history-state').textContent=this.history.past.length+' operaciones · '+(this.history.bytes()/1048576).toFixed(1)+' MiB';
  }
  change(label,kind,action) {
    this.history.begin(label,kind);
    try {if(action()===false){this.history.cancel();return false;}this.history.commit();return true;}
    catch(error){this.history.cancel();throw error;}
    finally{this.updateHistory();}
  }
  historyStep(undo) {
    if(!this.engine.width||this.drawPointer!==null)return;
    try{if(undo?this.history.undo():this.history.redo()){this.clearShape();this.clearPhoto(true);this.syncGeometry();this.fit();}}
    catch(error){this.status.textContent=error.message;}
    finally{this.updateHistory();}
  }
  applyPhoto() {
    if(!this.photoPending||this.drawPointer!==null)return;
    try{
      if(this.change('Ajustes fotográficos','base',()=>this.photo.apply(this.photoPending))){this.clearPhoto(true);this.clearShape();this.syncGeometry();}
    }catch(error){this.status.textContent=error.message;}
  }
  applyGeometry(action) {
    if (!this.engine.width || this.drawPointer !== null) return;
    const number=id=>this.doc.getElementById(id).valueAsNumber;
    try {
      this.change(action,'both',()=>{
      if(action==='left') this.engine.rotate(-90);
      else if(action==='right') this.engine.rotate(90);
      else if(action==='mirror-x') this.engine.mirror(true);
      else if(action==='mirror-y') this.engine.mirror(false);
      else if(action==='rotate') this.engine.rotate(number('rotate-angle'));
      else if(action==='crop') this.engine.crop(number('crop-x'),number('crop-y'),number('crop-width'),number('crop-height'));
      else if(action==='resize') this.engine.resize(number('resize-width'),number('resize-height'));
      else return false;
      return true;
      });
      this.clearShape();
      this.clearPhoto();
      this.syncGeometry();
      this.fit();
    } catch(error) { this.status.textContent=error.message; }
  }
  fail(message) {
    this.history.clear();this.historyControls.disabled=true;this.updateHistory();
    this.exportControls.disabled=true;this.exportPending=null;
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
  syncDrawingMode() {
    this.workspace.dataset.mode=this.tool.value;
    this.doc.querySelectorAll('[data-drawing-mode]').forEach(button=>button.setAttribute('aria-pressed',String(button.dataset.drawingMode===this.tool.value)));
  }
  drawingSettings() {
    return {tool:this.tool.value,color:this.doc.getElementById('drawing-color').value,
      width:this.doc.getElementById('drawing-width').valueAsNumber,
      opacity:this.doc.getElementById('drawing-opacity').valueAsNumber/100};
  }
  finishPointer(event) {
    if (this.drawPointer===event.pointerId) {this.drawing.end();this.drawPointer=null;this.history.commit();this.updateHistory();}
    if (this.drag?.id===event.pointerId) this.drag=null;
  }
  start() {
    const folderDialog=this.doc.getElementById('editor-folder-dialog');
    this.doc.getElementById('export-browse')?.addEventListener('click',()=>this.browseFolders(this.destination));
    this.doc.getElementById('editor-folder-cancel')?.addEventListener('click',()=>folderDialog.close());
    this.doc.getElementById('editor-folder-select')?.addEventListener('click',()=>{if(!this.folderChoice)return;this.destination=this.folderChoice.route;this.doc.getElementById('export-route-label').textContent=this.folderChoice.label;folderDialog.close();});
    this.doc.getElementById('editor-save-menu')?.addEventListener('click',()=>{this.exportControls.closest('details').open=true;this.doc.getElementById('export-name').focus();});
    for(const id of ['editor-new','editor-open'])this.doc.getElementById(id)?.addEventListener('click',async event=>{
      event.preventDefault();if(this.exportBusy||this.originalPending)return;
      if(this.engine.width&&!await this.confirmInside('¿Abrir otro documento? Los cambios locales no guardados se perderán.'))return;
      this.window.location.href=event.currentTarget?.href||this.doc.getElementById(id).href;
    });
    const dialog=this.doc.getElementById('editor-confirm');
    dialog?.querySelectorAll('[data-dialog-result]').forEach(button=>button.addEventListener('click',()=>dialog.close(button.dataset.dialogResult)));
    dialog?.addEventListener('cancel',event=>{event.preventDefault();dialog.close('cancel');});

    this.doc.getElementById('export-save').addEventListener('click',()=>this.saveCopy());
    for(const [id,mode] of [['export-original','original'],['export-reconcile','reconcile'],['export-restore','restore']]){
      this.doc.getElementById(id)?.addEventListener('click',()=>this.originalAction(mode));
    }
    this.doc.getElementById('export-reload')?.addEventListener('click',async()=>{
      if(!this.exportBusy&&await this.confirmInside('¿Recargar la imagen? Conserva antes el identificador de operación. Se perderán los cambios locales.'))this.window.location.reload();
    });
    this.doc.getElementById('export-discard').addEventListener('click',async()=>{
      if(this.exportBusy||!this.exportPending)return;
      if(await this.confirmInside('El servidor podría haber guardado la copia. ¿Descartar el reintento local?')){
        this.exportPending=null;this.exportStatus.textContent='Solicitud local descartada. Comprueba Mis datos antes de guardar otra copia.';this.updateExport();
      }
    });
    this.doc.getElementById('history-undo').addEventListener('click',()=>this.historyStep(true));
    this.doc.getElementById('history-redo').addEventListener('click',()=>this.historyStep(false));
    this.doc.getElementById('history-clear').addEventListener('click',()=>{
      if(this.drawPointer!==null||!this.engine.width)return;
      try{this.change('Limpiar anotaciones','annotations',()=>this.engine.annotationContext().clearRect(0,0,this.engine.width,this.engine.height));this.clearShape();this.clearPhoto();}
      catch(error){this.status.textContent=error.message;}
    });
    this.doc.getElementById('history-restore').addEventListener('click',async()=>{
      if(this.exportBusy||this.drawPointer!==null||!this.engine.width)return;
      if(await this.confirmInside('¿Descartar todos los cambios locales y volver a cargar el archivo original?'))this.window.location.reload();
    });
    this.annotationVisible.addEventListener('change',()=>{
      this.engine.annotations.hidden=!this.annotationVisible.checked;
      if(!this.annotationVisible.checked){this.tool.value='pan';this.syncDrawingMode();}
    });
    this.doc.addEventListener('keydown',e=>{
      if(dialog?.open||folderDialog?.open||e.target?.closest?.('input,textarea,select,[contenteditable]')||!(e.ctrlKey||e.metaKey)||e.altKey)return;
      const key=e.key.toLowerCase();
      if(key==='z'||key==='y'){e.preventDefault();this.historyStep(key==='z'&&!e.shiftKey);}
    });
    this.doc.getElementById('photo-preview').addEventListener('click',()=>this.previewPhoto());
    this.doc.getElementById('photo-reset').addEventListener('click',()=>this.clearPhoto(true));
    this.photoApply.addEventListener('click',()=>this.applyPhoto());
    this.photoControls.addEventListener('input',()=>this.clearPhoto());
    this.doc.getElementById('shape-preview').addEventListener('click',()=>this.previewShape());
    this.doc.getElementById('shape-cancel').addEventListener('click',()=>this.clearShape());
    this.shapeControls.addEventListener('input',()=>this.clearShape());
    this.shapeCommit.addEventListener('click',()=>{
      if(this.drawPointer!==null)return;
      try{if(this.change('Figura o texto','annotations',()=>this.shapes.commit())){this.clearShape();this.clearPhoto();this.syncGeometry();}}catch(error){this.status.textContent=error.message;}
    });
    this.tool.addEventListener('change',()=>this.syncDrawingMode());
    this.doc.querySelectorAll('[data-drawing-mode]').forEach(button=>button.addEventListener('click',()=>{
      if(this.drawPointer!==null||!this.engine.width)return;
      const mode=button.dataset.drawingMode;
      if(!['pan','pencil','eraser','marker'].includes(mode))return;
      if(mode!=='pan'&&!this.annotationVisible.checked){this.annotationVisible.checked=true;this.engine.annotations.hidden=false;}
      this.tool.value=mode;this.syncDrawingMode();
    }));
    this.syncDrawingMode();
    this.geometry.addEventListener('click', e => { const button=e.target.closest('button[data-transform]'); if(button) this.applyGeometry(button.dataset.transform); });
    this.controls[0].addEventListener('click', () => this.setZoom(this.zoom / 1.25));
    this.controls[1].addEventListener('click', () => this.fit());
    this.controls[2].addEventListener('click', () => this.setZoom(this.zoom * 1.25));
    this.controls[3].addEventListener('click', () => this.setZoom(1));
    this.workspace.addEventListener('pointerdown', e => {
      if (!this.engine.width || e.button !== 0 || this.drawPointer!==null || this.drag) return;
      if (this.tool.value!=='pan') {
        if(!this.annotationVisible.checked)return;
        const point=this.engine.point(e.clientX,e.clientY);
        if(!point||point.x<0||point.y<0||point.x>=this.engine.width||point.y>=this.engine.height)return;
        try{
          this.history.begin('Trazo','annotations');
          if(this.drawing.begin(point,this.drawingSettings())){
            this.clearPhoto();this.clearShape();this.drawPointer=e.pointerId;this.workspace.setPointerCapture(e.pointerId);
          }else this.history.cancel();
        }catch(error){this.history.cancel();this.drawing.end();this.drawPointer=null;this.status.textContent=error.message;}
        this.updateHistory();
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
    const observer = this.window.ResizeObserver ? new this.window.ResizeObserver(() => { if (this.fitting) this.fit(); }) : null;
    observer?.observe(this.workspace);
    this.window.addEventListener('pagehide', e => { if (!e.persisted) observer?.disconnect(); });
    this.window.addEventListener('pagehide', e => { if (!e.persisted) {this.releaseSourceUrl();this.drawing.end();this.history.clear();this.engine.release();} });
    this.image.addEventListener('load', () => {
      try {
        this.engine.load(this.image);
        this.activateCanvas();
      } catch (error) { this.fail(error.message); }
      finally { this.image.removeAttribute('src');this.releaseSourceUrl(); }
    });
    this.image.addEventListener('error', () => {this.releaseSourceUrl();this.sourceVersion=null;this.fail('Imagen no disponible o formato aún no compatible.');});
    if(this.isNew){try{this.engine.blank(1024,768);this.activateCanvas();this.tool.value='pencil';this.syncDrawingMode();}catch(error){this.fail(error.message);}}else this.loadVersionedSource();
  }
}
if (typeof module !== 'undefined') module.exports = { ArcadeCloudImageEditor };
if (typeof window !== 'undefined') new ArcadeCloudImageEditor(window, document).start();
