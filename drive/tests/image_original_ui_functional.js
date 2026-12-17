'use strict';
const assert=require('node:assert/strict');
const {ArcadeCloudImageEditor}=require('../image-editor/image-editor.js');
const ids=['export-original','export-restore','export-reconcile','export-reload','export-operation'];
const controls=Object.fromEntries(ids.map(id=>[id,{disabled:false,value:''}]));
const editor=Object.create(ArcadeCloudImageEditor.prototype);
Object.assign(editor,{doc:{getElementById:id=>controls[id]},engine:{width:100},exportControls:{dataset:{originalPilot:'1',csrf:'token'}},sourceVersion:{kind:'raster_candidate',mime:'image/png',etag:'"abc"',versionId:'v1'},exportBusy:false,exportPending:null,originalPending:null,originalReloadRequired:false,drawPointer:null,history:{pending:false},image:{dataset:{source:'source.php?key=Data%2Ftest.png'}},window:{location:{href:'https://example.invalid/drive/image-editor/index.php'}},exportStatus:{textContent:''}});
const check=(original,restore)=>{editor.updateOriginal();assert.equal(controls['export-original'].disabled,original);assert.equal(controls['export-restore'].disabled,restore);};
(async()=>{
  check(false,false);
  editor.exportControls.dataset.originalPilot='0';check(true,true);
  editor.exportControls.dataset.originalPilot='1';
  for(const invalid of [{versionId:'null'},{versionId:null},{kind:'animation'},{mime:'image/gif'},{etag:null}]){
    const previous=editor.sourceVersion;editor.sourceVersion={...previous,...invalid};check(true,true);editor.sourceVersion=previous;
  }
  editor.exportBusy=true;check(true,true);editor.exportBusy=false;
  editor.exportPending={};check(true,true);editor.exportPending=null;
  editor.originalPending='a'.repeat(32);check(true,true);
  assert.equal(controls['export-operation'].readOnly,true);
  controls['export-operation'].value='b'.repeat(32);
  await editor.originalAction('reconcile');
  assert.equal(editor.originalPending,'a'.repeat(32));
  assert.match(editor.exportStatus.textContent,/Consulta primero/);
  editor.originalPending=null;editor.originalReloadRequired=true;check(true,true);
  assert.equal(controls['export-reload'].disabled,false);
  editor.originalReloadRequired=false;check(false,false);
  console.log('Image original pilot UI regression tests passed.');
})().catch(error=>{console.error(error);process.exitCode=1;});
