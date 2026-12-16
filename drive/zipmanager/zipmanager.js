'use strict';
class ZipManagerApp {
 init() {
 const $ = id => document.getElementById(id);
 const selected = new Map();
 let mode = 'compress', origin = null, destination = null, chosen = null, search = '';
 let sourceRequest = 0, destRequest = 0, seedGeneration = 0;
 let ready=false, submitting=false, pending=null, polling=false;
 const completed=new Set();
 const archivePattern=/\.(zip|rar|7z|tar|tar\.gz|tar\.bz2|tar\.xz|tgz|tbz2|txz)$/i;
 $('archive-format').addEventListener('change',()=>{
   const name=$('zip-name');
   name.value=(name.value.replace(archivePattern,'')||'Respaldo')+'.'+$('archive-format').value;
   updateRun();
 });
 const csrf=document.querySelector('meta[name="drive-csrf"]')?.content||'';
 const button = (label, action) => {const el=document.createElement('button');el.type='button';el.textContent=label;el.addEventListener('click',action);return el;};
 const status = text => { $('status').textContent=text; };
 async function load(route, page, folderPage, target) {
   const serial = target ? ++destRequest : ++sourceRequest;
   const params = new URLSearchParams({route, page, folder_page:folderPage, mode:target?'destination':mode,search:target?'':search});
   try {
     const response=await fetch('api.php?'+params,{credentials:'same-origin',cache:'no-store'});
     const data=await response.json();
     if (!response.ok || !data.ok) throw new Error(data.error || 'Consulta fallida');
     if (serial !== (target?destRequest:sourceRequest)) return;
     if(target){destination=data;renderDestination();}else{origin=data;renderOrigin();}
   } catch(e){if(serial===(target?destRequest:sourceRequest))status('No se pudo consultar el catálogo. Revisa tu sesión y vuelve a intentar.');}
 }
 function navigate(route,target=false){if(!target){search='';$('search').value='';}return load(route,1,1,target);}
 function crumbs(el,data,target){el.replaceChildren(...data.breadcrumbs.map(c=>button(c.label,()=>navigate(c.route,target))));}
 function pages(el,current,more,fn){el.replaceChildren();if(current>1)el.append(button('Anterior',()=>fn(current-1)));const label=document.createElement('span');label.textContent='Página '+current;el.append(label);if(more)el.append(button('Siguiente',()=>fn(current+1)));}
 function select(item){if(selected.has(item.id)){selected.delete(item.id);}else{if(mode!=='compress')selected.clear();if(selected.size>=200){status('Máximo 200 elementos seleccionados.');return;}selected.set(item.id,item);}renderSelection();renderOrigin();}
 function entry(container,item,open,allow){const row=document.createElement('div');row.className='entry';if(allow){const check=document.createElement('input');check.type='checkbox';check.checked=selected.has(item.id);check.setAttribute('aria-label','Seleccionar '+item.name);check.addEventListener('change',()=>select(item));row.append(check);}if(open){const folder=button(item.name,open);const icon=document.createElement('span');icon.setAttribute('aria-hidden','true');icon.className='archive-folder-icon';folder.prepend(icon);folder.classList.add('archive-folder-button');row.append(folder);}else{const label=document.createElement('span');label.textContent=item.name+(item.locked?' · Bloqueado':'');row.append(label);}container.append(row);}
 function renderOrigin(){if(!origin)return;crumbs($('crumbs'),origin,false);$('folders').replaceChildren();$('files').replaceChildren();
   for(const f of origin.folders)entry($('folders'),{id:'folder:'+f.route,name:f.name,route:f.route,kind:'folder'},()=>navigate(f.route),mode==='compress');
   for(const f of origin.files)entry($('files'),{...f,id:'file:'+f.id,kind:'file'},null,!f.locked&&(mode==='compress'||(mode==='browse'?/\.zip$/i.test(f.name):archivePattern.test(f.name))));
   pages($('folder-pages'),origin.folder_page,origin.more_folders,n=>load(origin.route,origin.page,n,false));
   pages($('file-pages'),origin.page,origin.page<origin.pages,n=>load(origin.route,n,origin.folder_page,false));
 }
 function renderDestination(){crumbs($('dest-crumbs'),destination,true);$('dest-folders').replaceChildren();for(const f of destination.folders)entry($('dest-folders'),f,()=>navigate(f.route,true),false);pages($('dest-pages'),destination.folder_page,destination.more_folders,n=>load(destination.route,1,n,true));}
 function renderSelection(){updateRun();$('selection').replaceChildren();for(const item of selected.values()){$('selection').append(button(item.name+' ×',()=>{selected.delete(item.id);renderSelection();renderOrigin();}));}
   if(mode==='browse'&&selected.size===1){const item=[...selected.values()][0];$('preview').src='../zip_explorer.php?archivo='+encodeURIComponent(item.key);$('preview').hidden=false;}else{$('preview').removeAttribute('src');$('preview').hidden=true;}
 }
 function changeMode(next){if(!['compress','extract','browse'].includes(next)||next===mode)return;seedGeneration++;mode=next;selected.clear();for(const el of $('modes').querySelectorAll('button'))el.setAttribute('aria-pressed',String(el.dataset.mode===mode));$('dest-section').hidden=mode==='browse';$('name-section').hidden=mode!=='compress';renderSelection();navigate(origin?.route||'');}
 $('modes').addEventListener('click',e=>changeMode(e.target.dataset.mode));
 $('search-form').addEventListener('submit',e=>{e.preventDefault();search=$('search').value;load(origin?.route||'',1,1,false);});
 $('clear').addEventListener('click',()=>{seedGeneration++;selected.clear();renderSelection();renderOrigin();});
 $('choose').addEventListener('click',()=>{if(!destination)return;chosen=destination.route;$('dest-label').textContent=destination.breadcrumbs.map(c=>c.label).join(' / ');updateRun();});
 window.addEventListener('message',async e=>{
   if(e.origin!==window.location.origin||e.source!==window.parent||e.data?.type!=='arcadecloud:zip-selection')return;
   const input=e.data.selection;
   if(!input||!['compress','extract'].includes(input.mode))return;
   changeMode(input.mode);
   const generation=++seedGeneration;
   const keys=Array.isArray(input.keys)?input.keys.filter(k=>typeof k==='string').slice(0,input.mode==='extract'?1:200):[];
   const requests=typeof input.folder==='string'?[{folder:input.folder}]:keys.map(key=>({key}));
   selected.clear();renderSelection();renderOrigin();
   let rejected=0, first=null;
   for(const request of requests){
     if(generation!==seedGeneration)return;
     try{
       const response=await fetch('api.php?'+new URLSearchParams({action:'selection',mode:input.mode,...request}),{credentials:'same-origin',cache:'no-store'});
       const data=await response.json();
       if(!response.ok||!data.ok||!data.item)throw new Error('Selección rechazada');
       if(generation!==seedGeneration)return;
       selected.set(data.item.id,data.item);first??=data.item;
     }catch(e){rejected++;}
   }
   if(generation!==seedGeneration)return;
   renderSelection();renderOrigin();
   if(first){await navigate(first.route);await navigate(first.route,true);}
   status(rejected?rejected+' elementos no disponibles.':'Selección recibida y verificada.');
 });
 function updateRun(){
   $('run').textContent=pending?'Reenviar solicitud pendiente':(mode==='extract'?'Descomprimir en S3':'Comprimir en S3');
   $('run').hidden=mode==='browse'&&!pending;
   $('run').disabled=!ready||!csrf||submitting||(!pending&&(!chosen||!selected.size));
 }
 function feedback(message){$('job-feedback').textContent=message;}
 function refreshFiles(){
   if(origin)load(origin.route,origin.page,origin.folder_page,false);
   if(destination)load(destination.route,1,destination.folder_page,true);
 }
 async function post(url,body){
   const response=await fetch(url,{method:'POST',credentials:'same-origin',cache:'no-store',headers:{'X-Drive-CSRF':csrf},body:new URLSearchParams(body)});
   const data=await response.json();
   if(!response.ok||!data.ok)throw new Error('Solicitud no confirmada.');
   return data;
 }
 async function refreshJobs(){
   if(polling)return;
   polling=true;
   try{
     const response=await fetch('jobs.php',{credentials:'same-origin',cache:'no-store'});
     const data=await response.json();
     if(!response.ok||!data.ok)throw new Error('Historial no disponible.');
     ready=data.ready===true;
     const root=$('jobs');root.replaceChildren();
     if(!data.enabled){root.textContent='Tareas de archivos comprimidos aún no habilitadas.';return;}
     if(!data.tasks.length)root.textContent='Sin trabajos registrados.';
     for(const task of data.tasks){
       const row=document.createElement('article');row.className='entry';
       const content=document.createElement('div');content.className='job-content';
       const title=document.createElement('strong');title.textContent=task.title+' · '+task.status;
       const detail=document.createElement('p');detail.textContent=task.detail;
       content.append(title,detail);
       if(task.progress!==null){
         const bar=document.createElement('progress');bar.max=100;bar.value=task.progress;bar.setAttribute('aria-label','Avance verificado');content.append(bar);
         const label=document.createElement('span');label.textContent=' '+task.progress+' % · '+task.metadata.processed_items+'/'+task.metadata.items+' objetos';content.append(label);
       }else if(['queued','running','stopping'].includes(task.status)){
         const bar=document.createElement('progress');bar.setAttribute('aria-label','Avance no disponible');content.append(bar);
       }
       for(const action of task.actions||[]){
         if(!['cancel','retry','start','dismiss'].includes(action.id))continue;
         content.append(button(action.label,async()=>{
           if(action.confirm&&!window.confirm(action.label+'?'))return;
           try{await post('../background_tasks.php',{task_id:task.control_id,task_action:action.id});await refreshJobs();}
           catch(e){feedback('No se confirmó la acción. Consulta el estado de nuevo.');}
         }));
       }
       row.append(content);root.append(row);
       if(task.status==='completed'&&!completed.has(task.id)){completed.add(task.id);refreshFiles();}
     }
   }catch(e){ready=false;feedback('No se pudo consultar el historial de archivos comprimidos.');}
   finally{polling=false;updateRun();}
 }
 $('run').addEventListener('click',async()=>{
   if(submitting||!ready||!csrf)return;
   if(!pending){
     if(!chosen||!selected.size||mode==='browse')return;
     const items=[...selected.values()];
     const payload=mode==='compress'?{destination:chosen,name:($('zip-name').value.replace(archivePattern,'')||'Respaldo')+'.'+$('archive-format').value,selection:items.map(i=>i.kind==='folder'?{kind:'folder',route:i.route}:{kind:'file',key:i.key})}:{destination:chosen,source_key:items[0].key};
     const requestId=Array.from(crypto.getRandomValues(new Uint8Array(16)),v=>v.toString(16).padStart(2,'0')).join('');
     pending={operation:mode,request_id:requestId,payload:JSON.stringify(payload)};
   }
   submitting=true;updateRun();
   try{
     const data=await post('jobs.php',pending);
     pending=null;
     feedback(data.launch_requested?'Solicitud registrada; arranque solicitado.':'Solicitud registrada; consulta Tareas.');
     await refreshJobs();
   }catch(e){feedback('No se confirmó la solicitud. Pulsa el botón de nuevo para reenviar exactamente la misma solicitud, sin duplicarla.');}
   finally{submitting=false;updateRun();}
 });
 $('refresh-jobs').addEventListener('click',refreshJobs);
 $('refresh-files').addEventListener('click',refreshFiles);
 window.setInterval(()=>{if(document.visibilityState==='visible')refreshJobs();},5000);
 navigate('');navigate('',true);refreshJobs();
 }
}
new ZipManagerApp().init();
