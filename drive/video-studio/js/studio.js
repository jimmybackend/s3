class ArcadeCloudVideoStudio {
  constructor() {
  'use strict';
  const $ = id => document.getElementById(id);
  const clips = [];
  let music = null, musicPage = 1, musicMore = false, musicQuery = '', musicRequest = 0;
  const musicSpec = () => music ? {key:music.key,volume:music.volume} : null;
  const video = $('preview');
  let page = 1, more = false, query = '', catalogRequest = 0, previewRequest = 0, sequence = null, node = null, busy = false, checking = false, revision = 0;
  const bytes = n => (Number(n) / 1048576).toFixed(2) + ' MB';
  const total = () => clips.reduce((sum, clip) => sum + clip.bytes, 0) + (music?.bytes || 0) + window.videoStudioVisualEditor.totalBytes();
  const status = message => { $('status').textContent = message; $('export-status').textContent = message; };
  const button = (label, fn) => {
    const b = document.createElement('button'); b.type = 'button'; b.textContent = label; b.addEventListener('click', fn); return b;
  };
  async function request(url, options = {}) {
    const response = await fetch(url, { credentials: 'same-origin', cache: 'no-store', ...options });
    const data = await response.json();
    if (!response.ok || data.ok === false) throw new Error(data.error || data.mensaje || 'No se pudo completar la solicitud.');
    return data;
  }
  function updateAvailability() {
    const seconds = Number($('seconds').value);
    const authorized = node?.state === 'stopped' && node.cost_configured === true && $('consent').checked;
    $('render').disabled = busy || checking || !!exportJob || clips.length < 2 || total() > 1073741824 ||
      !Number.isFinite(seconds) || seconds < 0.1 || seconds > 2 || !node || node.configured !== true ||
      (!['running','pending'].includes(node.state) && !authorized);
    $('check').disabled = checking || busy;
    $('start-export').disabled = busy || checking || !!exportJob;
    $('start-preview').disabled = busy || checking || !!exportJob;
    $('play').disabled = clips.length === 0;
    projectControls();
    $('music-volume').disabled = busy || !music;
    $('music-clear').disabled = busy || !music;
  }
  function invalidateNode() {
    revision++; node = null; $('consent').checked = false; $('consent-wrap').hidden = true;
    $('node').textContent = 'Consulta FastDrive antes de exportar.'; updateAvailability();
  }

  const sceneEdit = c => ({start:Number(c.start ?? 0),end:c.end == null ? null : Number(c.end),volume:Number(c.volume ?? 100),muted:c.muted === true});
  const edits = () => clips.map(sceneEdit);
  let dragged = null, activeClip = null;
  function editControls(clip, card) {
    const panel = document.createElement('div'); panel.className = 'scene-edits';
    const field = (label, type, value, min, max, step, apply) => {
      const wrap = document.createElement('label'); wrap.textContent = label;
      const input = document.createElement('input'); input.type = type; input.value = value;
      input.min = min; input.max = max; input.step = step; input.disabled = busy;
      input.addEventListener('change', () => {
        if (busy || !apply(input.value)) { status('Valor inválido. Revisa el inicio, el final y la duración.'); draw(); return; }
        stopPreview(); invalidateNode(); draw(); changed();
      });
      wrap.append(input); panel.append(wrap);
    };
    const e = sceneEdit(clip);
    field('Inicio (s)','number',e.start,0,clip.duration ?? 86400,0.1,v=>{
      if(v.trim()==='')return false; const n=Number(v); if(!Number.isFinite(n)||n<0||n>86400||n>=(e.end??clip.duration??Infinity))return false;
      clip.start=Math.round(n*1000)/1000; return true;
    });
    field('Final (s; vacío = completo)','number',e.end??'',0,clip.duration??86400,0.1,v=>{
      const n=v.trim()===''?null:Number(v);
      if(n!==null&&(!Number.isFinite(n)||n<=e.start||n>86400||n>(clip.duration??Infinity)))return false;
      clip.end=n===null?null:Math.round(n*1000)/1000; return true;
    });
    field('Volumen '+e.volume+'%','range',e.volume,0,100,1,v=>{const n=Number(v);if(!Number.isFinite(n)||n<0||n>100)return false;clip.volume=n;return true;});
    const mute=document.createElement('label'); const cb=document.createElement('input');cb.type='checkbox';cb.checked=e.muted;cb.disabled=busy;
    cb.addEventListener('change',()=>{if(busy)return;clip.muted=cb.checked;stopPreview();invalidateNode();draw();changed();});
    mute.append(cb,document.createTextNode(' Silenciar escena'));panel.append(mute);card.append(panel);
    const handle=button('↔ Arrastrar',()=>{}); handle.draggable=!busy;handle.disabled=busy;handle.setAttribute('aria-label','Arrastrar escena; también puedes usar las flechas');
    handle.addEventListener('dragstart',event=>{if(busy){event.preventDefault();return;}dragged=clip;event.dataTransfer.effectAllowed='move';event.dataTransfer.setData('text/plain','video-studio-scene');});
    handle.addEventListener('dragend',()=>{dragged=null;});
    card.addEventListener('dragover',event=>{if(dragged&&!busy){event.preventDefault();event.dataTransfer.dropEffect='move';}});
    card.addEventListener('drop',event=>{
      if(!dragged||busy)return;event.preventDefault();
      const from=clips.indexOf(dragged),to=clips.indexOf(clip);dragged=null;
      if(from<0||to<0||from===to)return;
      stopPreview();const moved=clips.splice(from,1)[0];clips.splice(to,0,moved);invalidateNode();draw();changed();
    });
    card.append(handle);
  }

  function drawMusic() {
    $('music-label').textContent = music ? music.name + ' · ' + bytes(music.bytes) : 'Sin música de fondo';
    $('music-volume').value = String(music?.volume ?? 15);
    $('music-percent').textContent = $('music-volume').value + '%';
    $('music-volume').disabled = busy || !music;
    $('music-clear').disabled = busy || !music;
  }
  async function loadMusic() {
    const token = ++musicRequest;
    const host = $('music-catalog'); host.hidden = false; host.textContent = 'Consultando archivos de audio…';
    try {
      const result = await request('catalog.php?' + new URLSearchParams({type:'audio',q:musicQuery,page:String(musicPage)}));
      if (token !== musicRequest) return;
      if (result.ok !== true || !Array.isArray(result.items)) throw new Error('Catálogo inválido.');
      host.replaceChildren(); musicMore = result.more === true;
      for (const item of result.items) {
        host.append(button('+ ' + item.name + ' · ' + bytes(item.bytes), () => {
          if (busy) return;
          if (!Number.isFinite(item.bytes) || item.bytes <= 0 || item.bytes > 52428800 || total() - (music?.bytes || 0) + item.bytes > 1073741824) { status('La pista excede el límite de 50 MB o el presupuesto del proyecto.'); return; }
          music = {key:item.key,name:item.name,bytes:item.bytes,volume:15};
          host.hidden = true; $('music-pages').hidden = true;
          invalidateNode(); draw(); changed(); status('Música agregada.');
        }));
      }
      if (!result.items.length) host.textContent = 'No hay pistas en esta página.';
      $('music-pages').hidden = false; $('music-page').textContent = 'Página ' + musicPage;
      $('music-prev').disabled = musicPage <= 1; $('music-next').disabled = !musicMore || musicPage >= 1000;
    } catch(e) { if (token === musicRequest) {host.textContent=e.message;$('music-pages').hidden=true;} }
  }
  function draw() {
    drawMusic();
    const host = $('timeline'); host.replaceChildren();
    clips.forEach((clip, i) => {
      const card = document.createElement('article'); card.className = 'scene';
      const img = document.createElement('img'); img.loading = 'lazy'; img.alt = ''; img.src = '../thumb.php?key=' + encodeURIComponent(clip.key) + '&w=160&h=120&fit=cover';
      const title = document.createElement('div'); title.textContent = (i + 1) + '. ' + clip.name;
      const meta = document.createElement('small'); meta.textContent = bytes(clip.bytes) + (clip.duration ? ' · ' + clip.duration.toFixed(1) + ' s' : '');
      const controls = document.createElement('div'); controls.className = 'tools';
      const left = button('←', () => move(i, -1)), right = button('→', () => move(i, 1));
      left.disabled = i === 0 || busy; right.disabled = i === clips.length - 1 || busy;
      const remove = button('Quitar', () => { if (busy) return; stopPreview(); clips.splice(i, 1); invalidateNode(); draw(); changed(); }); remove.disabled = busy;
      controls.append(left, right, button('Ver', () => { sequence = null; preview(clip, true); }), remove);
      card.append(img, title, meta, controls); editControls(clip, card); host.append(card);
    });
    const known = clips.length > 0 && clips.every(c => Number.isFinite(c.duration));
    const overlap = $('transition').value === 'none' ? 0 : Math.max(0, clips.length - 1) * Number($('seconds').value);
    const duration = known ? ' · ' + Math.max(0, clips.reduce((s,c) => s + Math.max(0,(c.end ?? c.duration)-(c.start ?? 0)),0) - overlap).toFixed(1) + ' s estimados' : '';
    $('summary').textContent = clips.length + '/40 escenas · ' + bytes(total()) + duration;
    $('workspace-layers').textContent = window.videoStudioTextEditor.getLayers().length + ' capas de texto · ' + window.videoStudioVisualEditor.getLayers().length + ' capas visuales · ' + (music ? 'Audio agregado' : 'Sin música');
    updateAvailability();
  }
  function move(i, delta) {
    if (busy || i + delta < 0 || i + delta >= clips.length) return;
    stopPreview(); [clips[i], clips[i+delta]] = [clips[i+delta], clips[i]]; invalidateNode(); draw(); changed();
  }
  function add(item) {
    if (busy) return;
    if (clips.length >= 40 || !Number.isFinite(item.bytes) || item.bytes <= 0 || total() + item.bytes > 1073741824) { status('Límite de 40 escenas y 1 GB con tamaño conocido.'); return; }
    clips.push({key:item.key,name:item.name,bytes:item.bytes}); invalidateNode(); draw(); changed(); status('Escena agregada. ' + (clips.length >= 2 ? 'Ya puedes unir y generar MP4.' : 'Agrega otro video.'));
  }
  async function loadCatalog() {
    const token = ++catalogRequest; $('catalog').textContent = 'Consultando catálogo…';
    try {
      const data = await request('catalog.php?' + new URLSearchParams({q:query,page:String(page)}));
      if (token !== catalogRequest) return;
      if (data.ok !== true || !Array.isArray(data.items)) throw new Error('Catálogo inválido.');
      more = data.more === true; $('catalog').replaceChildren();
      for (const item of data.items) $('catalog').append(button('+ ' + item.name + ' · ' + bytes(item.bytes), () => add(item)));
      if (!data.items.length) $('catalog').textContent = 'No hay videos disponibles en esta página.';
      $('page').textContent = 'Página ' + page;
    } catch (e) { if (token === catalogRequest) { more = false; $('catalog').textContent = e.message; } }
    if (token === catalogRequest) { $('previous').disabled = page <= 1; $('next').disabled = !more || page >= 1000; }
  }
  function stopPreview() {
    sequence = null; activeClip = null; previewRequest++; video.pause(); video.removeAttribute('src'); video.load(); $('preview-label').textContent = 'Selecciona una escena';
  }
  async function preview(clip, autoplay) {
    const token = ++previewRequest;
    activeClip = null;
    video.pause(); video.removeAttribute('src'); video.load();
    $('preview-label').textContent = 'Cargando ' + clip.name;
    try {
      const data = await request('../token_video.php', { method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded;charset=UTF-8','X-Requested-With':'XMLHttpRequest'}, body:new URLSearchParams({archivo:clip.key}) });
      if (token !== previewRequest) return;
      if (data.estado !== 'ok' || !data.url) throw new Error(data.mensaje || 'No se pudo abrir el video.');
      video.onloadedmetadata = () => {
        if (token !== previewRequest) return;
        if (Number.isFinite(video.duration)) { clip.duration = video.duration; draw(); }
        const e=sceneEdit(clip);
        if(e.start>=video.duration || (e.end!==null && e.end>video.duration+0.001)){video.pause();sequence=null;status('Recorte fuera de la duración del video.');return;}
        video.currentTime=e.start;video.volume=e.volume/100;video.muted=e.muted;activeClip=clip;
        if(autoplay) video.play().catch(error=>status(error.message));
      };
      video.onerror = () => { if (token === previewRequest) { sequence = null; status('No se pudo reproducir la escena.'); } };
      video.src = String(data.url); $('preview-label').textContent = clip.name;

    } catch (e) { if (token === previewRequest) { sequence = null; status(e.message); } }
  }
  function finishScene() {
    activeClip=null;
    if (!sequence) return;
    sequence.index++;
    if (sequence.index < sequence.clips.length) preview(sequence.clips[sequence.index], true);
    else { sequence = null; $('preview-label').textContent = 'Secuencia terminada'; }
  }
  video.addEventListener('ended', finishScene);
  video.addEventListener('timeupdate', () => { if(activeClip && activeClip.end != null && video.currentTime >= activeClip.end){video.pause();finishScene();} });
  async function checkNode() {
    if (checking || busy) return;
    const current = revision; checking = true; node = null; $('consent').checked = false; $('consent-wrap').hidden = true; updateAvailability();
    $('node').textContent = 'Consultando FastDrive…';
    try {
      const data = await request('../media_processing.php?' + new URLSearchParams({node_status:'1',source_bytes:String(total())}));
      if (current !== revision) return;
      node = data.node;
      if (!node || node.configured !== true) throw new Error(node?.message || 'Nodo no configurado.');
      let message = 'FastDrive: ' + String(node.state);
      if (node.hourly_usd != null && Number.isFinite(Number(node.hourly_usd))) message += ' · USD ' + Number(node.hourly_usd).toFixed(4) + '/hora';
      if (node.message) message += ' · ' + node.message;
      $('node').textContent = message;
      $('consent-wrap').hidden = !(node.state === 'stopped' && node.cost_configured === true);
    } catch (e) { if (current === revision) { node = null; $('node').textContent = e.message; } }
    finally { checking = false; updateAvailability(); }
  }
  let draftRender=false;
  let exportJob='', exportTimer=null, exportOutput=null, exportChecking=false;
  async function trackExport(){
    if(!exportJob||exportChecking)return;
    const id=exportJob;exportChecking=true;
    try{
      const data=await request('../media_processing.php?'+new URLSearchParams({studio_job:id}));
      if(id!==exportJob)return;
      const job=data.job;
      $('export-progress').value=Math.max(0,Math.min(100,Number(job.progress)||0));
      $('export-progress-label').textContent=job.status==='completed'?'Video generado correctamente.':job.status==='failed'?'Error: '+job.error:job.status==='cancelled'?'Tarea cancelada.':'Procesando · '+$('export-progress').value+'%';
      if(['completed','failed','cancelled'].includes(job.status)){
        clearTimeout(exportTimer);exportJob='';
        $('export-progress-title').textContent=job.status==='completed'?'Video generado': 'Procesamiento terminado';
        if(job.status==='completed'&&job.outputs?.[0]?.key){
          exportOutput=job.outputs[0];$('export-result-open').hidden=false;
          status('Video generado. Pulsa Ver video generado.');
        }else status($('export-progress-label').textContent);
        try{if(parent!==window)parent.document.dispatchEvent(new parent.CustomEvent('background-tasks:refresh'));}catch(_){}
      }
    }catch(e){$('export-progress-label').textContent='No se pudo consultar: '+e.message+' · Se reintentará.';}
    finally{exportChecking=false;if(exportJob)exportTimer=setTimeout(trackExport,5000);updateAvailability();}
  }
  async function recoverExport(){
    try{
      const data=await request('../media_processing.php?studio_job=latest');
      if(!data.job?.job_id||exportJob)return;
      exportJob=data.job.job_id;
      $('export-progress-panel').hidden=false;
      $('export-progress-title').textContent='Última exportación';
      await trackExport();
    }catch(e){status('No se pudo recuperar el seguimiento: '+e.message);}
  }
  $('export-refresh').addEventListener('click',()=>{clearTimeout(exportTimer);trackExport();});
  $('export-result-open').addEventListener('click',async()=>{
    if(!exportOutput)return;
    const output=exportOutput;
    $('result-name').textContent=output.name;
    $('result-status').textContent='Cargando video…';
    window.videoStudioWorkspace.open('result');
    try{
      const data=await request('../token_video.php',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded;charset=UTF-8','X-Requested-With':'XMLHttpRequest'},body:new URLSearchParams({archivo:output.key})});
      if(data.estado!=='ok'||!data.url)throw new Error(data.mensaje||'Video no disponible.');
      $('result-video').src=data.url;$('result-status').textContent='';
    }catch(e){$('result-status').textContent=e.message;}
  });
  $('modal-result').addEventListener('close',()=>{$('result-video').pause();$('result-video').removeAttribute('src');$('result-video').load();});
  async function render() {
    updateAvailability(); if ($('render').disabled) return;
    busy = true; draw(); status('Enviando proyecto…');
    try {
      const data = await request('../media_processing.php', {method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded;charset=UTF-8','X-Drive-CSRF':document.body.dataset.csrf},body:new URLSearchParams({
        operation:'join_video', visuals:JSON.stringify(window.videoStudioVisualEditor.getLayers()), texts:JSON.stringify(window.videoStudioTextEditor.getLayers()), clips:JSON.stringify(clips.map(c=>c.key)),edits:JSON.stringify(edits()),music:JSON.stringify(musicSpec()),quality:draftRender?'preview':$('quality').value,transition:$('transition').value,transition_seconds:$('seconds').value,authorize_node_start:$('consent').checked?'1':'0'
      })});
      if (data.ok !== true || !data.job?.job_id) throw new Error('No se confirmó la creación de la tarea.');
      exportJob=data.job.job_id;exportOutput=null;
      $('export-progress-panel').hidden=false;$('export-result-open').hidden=true;
      $('export-progress').value=0;$('export-progress-title').textContent='Generando video';
      $('export-progress-label').textContent='Tarea en cola.';
      $('modal-export').close();status('Tarea enviada. Puedes continuar editando.');
      trackExport();
      try { if (parent !== window) parent.document.dispatchEvent(new parent.CustomEvent('background-tasks:refresh')); } catch (_) {}
    } catch(e) { status(e.message); }
    finally { busy = false; invalidateNode(); draw(); }
  }

  let projectId = '', projectEtag = '', savedSnapshot = '', projectTimer = null, projectSaving = null, projectSwitching = false, autoBlocked = false;
  const projectStatus = message => { $('project-status').textContent = message; };
  const snapshot = () => JSON.stringify({name:$('project-name').value.trim(),visuals:window.videoStudioVisualEditor.getLayers(),texts:window.videoStudioTextEditor.getLayers(),keys:clips.map(c=>c.key),edits:edits(),music:musicSpec(),quality:$('quality').value,transition:$('transition').value,seconds:Number($('seconds').value)});
  const dirty = () => snapshot() !== savedSnapshot;
  function projectControls() {
    const locked = projectSwitching || busy || !!projectSaving;
    for (const id of ['project-new','project-save','project-copy','project-open','project-load']) $(id).disabled = locked;
  }
  function scheduleSave() {
    clearTimeout(projectTimer);
    if (!dirty() || !$('project-auto').checked || autoBlocked || projectSwitching || projectSaving || busy) return;
    projectTimer = setTimeout(() => saveProject(false, true), 2500);
  }
  function changed() {
    if (dirty() && !projectSaving && !projectSwitching) projectStatus(autoBlocked ? 'Cambios sin guardar. Pulsa Guardar para reintentar.' : 'Cambios pendientes de guardar.');
    scheduleSave();
  }
  async function saveProject(copy = false, automatic = false) {
    if (projectSaving || projectSwitching || busy) return false;
    clearTimeout(projectTimer);
    if (automatic && (!dirty() || !$('project-auto').checked || autoBlocked)) return true;
    let payload = JSON.parse(snapshot());
    if (copy) {
      const name = window.prompt('Nombre de la copia', payload.name + ' (copia)');
      if (name === null) return false;
      payload.name = name.trim();
    }
    if (!payload.name || !Number.isFinite(payload.seconds) || payload.seconds < 0.1 || payload.seconds > 2) {
      projectStatus('Indica un nombre y una duración de transición válidos.'); return false;
    }
    const before = snapshot();
    payload.id = copy ? '' : projectId;
    payload.etag = copy ? '' : projectEtag;
    let success = false;
    projectSaving = (async () => {
      try {
        const result = await request('projects.php',{method:'POST',headers:{'Content-Type':'application/json','X-Drive-CSRF':document.body.dataset.csrf},body:JSON.stringify(payload)});
        if (result.ok !== true || !result.project?.id || !result.etag) throw new Error('El servidor no confirmó el guardado.');
        projectId = result.project.id; projectEtag = result.etag;
        if (copy && snapshot() === before) $('project-name').value = result.project.name;
        savedSnapshot = JSON.stringify({name:result.project.name,visuals:result.project.visuals??[],texts:result.project.texts??[],keys:result.project.keys,edits:(result.project.edits||result.project.keys.map(()=>({}))).map(sceneEdit),music:result.project.music??null,quality:result.project.quality??'balanced',transition:result.project.transition,seconds:Number(result.project.seconds)});
        autoBlocked = false; success = true;
        projectStatus(dirty() ? 'Guardado; hay modificaciones más recientes pendientes.' : 'Guardado en S3.');
        return true;
      } catch(e) { autoBlocked = true; projectStatus('No guardado: ' + e.message); return false; }
    })();
    projectControls(); projectStatus('Guardando en S3…');
    try { return await projectSaving; }
    finally { projectSaving = null; projectControls(); if (success) scheduleSave(); }
  }
  async function mayReplace() {
    if (projectSaving) await projectSaving;
    if (!dirty()) return true;
    if (window.confirm('Hay cambios sin guardar. ¿Guardarlos antes de continuar?')) {
      const saved = await saveProject(); return saved && !dirty();
    }
    return window.confirm('¿Descartar los cambios sin guardar?');
  }
  function applyProject(p, etag) {
    stopPreview(); clearTimeout(projectTimer);
    projectId = p?.id || ''; projectEtag = etag || '';
    clips.splice(0, clips.length, ...(p?.clips || []));
    music = p?.music_info ? {...p.music_info} : null;
    musicRequest++; $('music-catalog').hidden=true; $('music-pages').hidden=true;
    $('project-name').value = p?.name || 'Sin título'; $('transition').value = p?.transition || 'none';
    $('seconds').value = String(p?.seconds ?? 0.5);
    $('quality').value = p?.quality ?? 'original';
    window.videoStudioTextEditor.setLayers(p?.texts??[]);
    window.videoStudioVisualEditor.setLayers(p?.visual_info??p?.visuals??[]);
    savedSnapshot = snapshot(); autoBlocked = false; $('project-picker').hidden = true;
    invalidateNode(); draw(); projectStatus(p ? 'Proyecto recuperado de S3.' : 'Proyecto nuevo, aún no guardado.');
  }
  async function openPicker() {
    if (projectSwitching || projectSaving || busy) return;
    projectSwitching = true; projectControls(); projectStatus('Consultando proyectos…');
    try {
      const result = await request('projects.php');
      const select = $('project-list'); select.replaceChildren();
      for (const p of result.projects || []) {
        const option = document.createElement('option'); option.value = p.id;
        option.textContent = (p.name || ('Proyecto ' + p.id.slice(0,8))) + ' · ' + p.updated_at;
        select.append(option);
      }
      $('project-picker').hidden = false; projectStatus(select.options.length ? 'Selecciona un proyecto guardado.' : 'Todavía no tienes proyectos guardados.');
    } catch(e) { projectStatus(e.message); }
    finally { projectSwitching = false; projectControls(); scheduleSave(); }
  }
  async function loadSelected() {
    const id = $('project-list').value;
    if (!id || projectSwitching || busy || !(await mayReplace())) return;
    const before = snapshot();
    projectSwitching = true; clearTimeout(projectTimer); projectControls();
    try {
      const result = await request('projects.php?' + new URLSearchParams({id}));
      if (result.ok !== true || !result.project || !result.etag) throw new Error('Proyecto inválido.');
      if (snapshot() !== before) throw new Error('El editor cambió durante la apertura; vuelve a intentarlo.');
      applyProject(result.project,result.etag);
    } catch(e) { projectStatus('No se abrió: ' + e.message); }
    finally { projectSwitching = false; projectControls(); scheduleSave(); }
  }
  $('project-new').addEventListener('click', async () => { if (!projectSwitching && !busy && await mayReplace()) applyProject(null,''); });
  $('project-save').addEventListener('click', () => saveProject());
  $('project-copy').addEventListener('click', () => saveProject(true));
  $('project-open').addEventListener('click', openPicker);
  $('project-load').addEventListener('click', loadSelected);
  $('project-cancel').addEventListener('click', () => { $('project-picker').hidden = true; });
  $('project-name').addEventListener('input', changed);
  $('project-auto').addEventListener('change', () => { clearTimeout(projectTimer); if ($('project-auto').checked) scheduleSave(); });
  window.flushVideoStudioProject = async () => {
    if (projectSaving) await projectSaving;
    if (!dirty()) return true;
    return $('project-auto').checked && !autoBlocked ? (await saveProject()) && !dirty() : false;
  };
  window.addEventListener('beforeunload', event => { if (dirty() || projectSaving) { event.preventDefault(); event.returnValue = ''; } });
  savedSnapshot = snapshot();

  $('music-find').addEventListener('click',()=>{musicPage=1;musicQuery=$('music-search').value.trim();loadMusic();});
  $('music-search').addEventListener('keydown',e=>{if(e.key==='Enter')$('music-find').click();});
  $('music-prev').addEventListener('click',()=>{if(musicPage>1){musicPage--;loadMusic();}});
  $('music-next').addEventListener('click',()=>{if(musicMore&&musicPage<1000){musicPage++;loadMusic();}});
  $('music-clear').addEventListener('click',()=>{if(!busy){music=null;invalidateNode();draw();changed();}});
  $('music-volume').addEventListener('input',()=>{if(music&&!busy){music.volume=Number($('music-volume').value);$('music-percent').textContent=music.volume+'%';changed();}});
  $('quality').addEventListener('change',changed);
  document.addEventListener('video-studio:texts-changed',()=>{invalidateNode();draw();changed();});
  document.addEventListener('video-studio:visuals-changed',()=>{invalidateNode();draw();changed();});
  $('find').addEventListener('click', () => { query = $('search').value.trim(); page = 1; loadCatalog(); });
  $('search').addEventListener('keydown', e => { if(e.key === 'Enter') $('find').click(); });
  $('previous').addEventListener('click', () => { if(page>1){page--;loadCatalog();} });
  $('next').addEventListener('click', () => { if(more && page<1000){page++;loadCatalog();} });
  $('play').addEventListener('click', () => { if(clips.length){sequence={clips:[...clips],index:0};preview(sequence.clips[0],true);} });
  $('transition').addEventListener('change', () => {draw();changed();}); $('seconds').addEventListener('input', () => {draw();changed();});
  async function beginExport(draft){
    draftRender=draft;
    $('title-export').textContent=draft?'Generar vista previa (archivo de hasta 640 px)':'Generar MP4';
    $('render').textContent=draft?'Iniciar vista previa':'Iniciar unión y generar MP4';
    if (clips.length < 2) { status('Selecciona al menos dos videos para unirlos.'); window.videoStudioWorkspace.open('videos'); return; }
    if (total() > 1073741824) { status('El proyecto excede 1 GB.'); return; }
    window.videoStudioWorkspace.open('export');
    await checkNode();
    if (!$('render').disabled) status('FastDrive disponible. Pulsa Iniciar unión y generar MP4.');
    else if (!$('consent-wrap').hidden) status('Autoriza el encendido de FastDrive y pulsa Iniciar unión.');
    else status('Revisa el estado de FastDrive y los límites del proyecto.');
  }
  $('start-export').addEventListener('click',()=>beginExport(false));
  $('start-preview').addEventListener('click',()=>beginExport(true));
  $('consent').addEventListener('change', updateAvailability); $('check').addEventListener('click', checkNode); $('render').addEventListener('click', render);
  invalidateNode(); draw(); loadCatalog(); recoverExport();
  }
}
new ArcadeCloudVideoStudio();
