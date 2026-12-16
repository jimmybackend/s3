'use strict';
class ZipManagerApp {
 init() {
 const $ = id => document.getElementById(id);
 const selected = new Map();
 let mode = 'compress', origin = null, destination = null, chosen = null, search = '';
 let sourceRequest = 0, destRequest = 0, seedGeneration = 0;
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
 function select(item){if(selected.has(item.id)){selected.delete(item.id);}else{if(mode!=='compress')selected.clear();if(selected.size>=1000){status('Máximo 1000 elementos seleccionados.');return;}selected.set(item.id,item);}renderSelection();renderOrigin();}
 function entry(container,item,open,allow){const row=document.createElement('div');row.className='entry';if(allow){const check=document.createElement('input');check.type='checkbox';check.checked=selected.has(item.id);check.setAttribute('aria-label','Seleccionar '+item.name);check.addEventListener('change',()=>select(item));row.append(check);}if(open){row.append(button('📁 '+item.name,open));}else{const label=document.createElement('span');label.textContent=item.name+(item.locked?' · Bloqueado':'');row.append(label);}container.append(row);}
 function renderOrigin(){if(!origin)return;crumbs($('crumbs'),origin,false);$('folders').replaceChildren();$('files').replaceChildren();
   for(const f of origin.folders)entry($('folders'),{id:'folder:'+f.route,name:f.name,route:f.route,kind:'folder'},()=>navigate(f.route),mode==='compress');
   for(const f of origin.files)entry($('files'),{...f,id:'file:'+f.id,kind:'file'},null,!f.locked);
   pages($('folder-pages'),origin.folder_page,origin.more_folders,n=>load(origin.route,origin.page,n,false));
   pages($('file-pages'),origin.page,origin.page<origin.pages,n=>load(origin.route,n,origin.folder_page,false));
 }
 function renderDestination(){crumbs($('dest-crumbs'),destination,true);$('dest-folders').replaceChildren();for(const f of destination.folders)entry($('dest-folders'),f,()=>navigate(f.route,true),false);pages($('dest-pages'),destination.folder_page,destination.more_folders,n=>load(destination.route,1,n,true));}
 function renderSelection(){$('selection').replaceChildren();for(const item of selected.values()){$('selection').append(button(item.name+' ×',()=>{selected.delete(item.id);renderSelection();renderOrigin();}));}
   if(mode==='browse'&&selected.size===1){const item=[...selected.values()][0];$('preview').src='../zip_explorer.php?archivo='+encodeURIComponent(item.key);$('preview').hidden=false;}else{$('preview').removeAttribute('src');$('preview').hidden=true;}
 }
 function changeMode(next){if(!['compress','extract','browse'].includes(next)||next===mode)return;seedGeneration++;mode=next;selected.clear();for(const el of $('modes').querySelectorAll('button'))el.setAttribute('aria-pressed',String(el.dataset.mode===mode));$('dest-section').hidden=mode==='browse';$('name-section').hidden=mode!=='compress';renderSelection();navigate(origin?.route||'');}
 $('modes').addEventListener('click',e=>changeMode(e.target.dataset.mode));
 $('search-form').addEventListener('submit',e=>{e.preventDefault();search=$('search').value;load(origin?.route||'',1,1,false);});
 $('clear').addEventListener('click',()=>{seedGeneration++;selected.clear();renderSelection();renderOrigin();});
 $('choose').addEventListener('click',()=>{if(!destination)return;chosen=destination.route;$('dest-label').textContent=destination.breadcrumbs.map(c=>c.label).join(' / ');});
 window.addEventListener('message',async e=>{
   if(e.origin!==window.location.origin||e.source!==window.parent||e.data?.type!=='arcadecloud:zip-selection')return;
   const input=e.data.selection;
   if(!input||!['compress','extract'].includes(input.mode))return;
   changeMode(input.mode);
   const generation=++seedGeneration;
   const keys=Array.isArray(input.keys)?input.keys.filter(k=>typeof k==='string').slice(0,input.mode==='extract'?1:1000):[];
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
 navigate('');navigate('',true);
 }
}
new ZipManagerApp().init();
