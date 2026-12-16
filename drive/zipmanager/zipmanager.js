'use strict';
(() => {
 const $ = id => document.getElementById(id);
 const selected = new Map();
 let mode = 'compress', origin = null, destination = null, chosen = null, search = '';
 let sourceRequest = 0, destRequest = 0;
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
 $('modes').addEventListener('click',e=>{const next=e.target.dataset.mode;if(!next||next===mode)return;mode=next;selected.clear();for(const el of $('modes').querySelectorAll('button'))el.setAttribute('aria-pressed',String(el.dataset.mode===mode));$('dest-section').hidden=mode==='browse';$('name-section').hidden=mode!=='compress';renderSelection();navigate(origin?.route||'');});
 $('search-form').addEventListener('submit',e=>{e.preventDefault();search=$('search').value;load(origin?.route||'',1,1,false);});
 $('clear').addEventListener('click',()=>{selected.clear();renderSelection();renderOrigin();});
 $('choose').addEventListener('click',()=>{if(!destination)return;chosen=destination.route;$('dest-label').textContent=destination.breadcrumbs.map(c=>c.label).join(' / ');});
 navigate('');navigate('',true);
})();
