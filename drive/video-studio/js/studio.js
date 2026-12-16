(() => {
  'use strict';
  const $ = id => document.getElementById(id);
  const clips = [];
  const video = $('preview');
  let page = 1, more = false, query = '', catalogRequest = 0, previewRequest = 0, sequence = null, node = null, busy = false, checking = false, revision = 0;
  const bytes = n => (Number(n) / 1048576).toFixed(2) + ' MB';
  const total = () => clips.reduce((sum, clip) => sum + clip.bytes, 0);
  const status = message => { $('status').textContent = message; };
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
    $('render').disabled = busy || checking || clips.length < 2 || total() > 1073741824 ||
      !Number.isFinite(seconds) || seconds < 0.1 || seconds > 2 || !node || node.configured !== true ||
      (!['running','pending'].includes(node.state) && !authorized);
    $('check').disabled = checking || busy;
  }
  function invalidateNode() {
    revision++; node = null; $('consent').checked = false; $('consent-wrap').hidden = true;
    $('node').textContent = 'Consulta FastDrive antes de exportar.'; updateAvailability();
  }
  function draw() {
    const host = $('timeline'); host.replaceChildren();
    clips.forEach((clip, i) => {
      const card = document.createElement('article'); card.className = 'scene';
      const img = document.createElement('img'); img.loading = 'lazy'; img.alt = ''; img.src = '../thumb.php?key=' + encodeURIComponent(clip.key) + '&w=160&h=120&fit=cover';
      const title = document.createElement('div'); title.textContent = (i + 1) + '. ' + clip.name;
      const meta = document.createElement('small'); meta.textContent = bytes(clip.bytes) + (clip.duration ? ' · ' + clip.duration.toFixed(1) + ' s' : '');
      const controls = document.createElement('div'); controls.className = 'tools';
      const left = button('←', () => move(i, -1)), right = button('→', () => move(i, 1));
      left.disabled = i === 0 || busy; right.disabled = i === clips.length - 1 || busy;
      const remove = button('Quitar', () => { if (busy) return; stopPreview(); clips.splice(i, 1); invalidateNode(); draw(); }); remove.disabled = busy;
      controls.append(left, right, button('Ver', () => { sequence = null; preview(clip, true); }), remove);
      card.append(img, title, meta, controls); host.append(card);
    });
    const known = clips.length > 0 && clips.every(c => Number.isFinite(c.duration));
    const overlap = $('transition').value === 'none' ? 0 : Math.max(0, clips.length - 1) * Number($('seconds').value);
    const duration = known ? ' · ' + Math.max(0, clips.reduce((s,c) => s + c.duration,0) - overlap).toFixed(1) + ' s estimados' : '';
    $('summary').textContent = clips.length + '/40 escenas · ' + bytes(total()) + duration;
    updateAvailability();
  }
  function move(i, delta) {
    if (busy || i + delta < 0 || i + delta >= clips.length) return;
    stopPreview(); [clips[i], clips[i+delta]] = [clips[i+delta], clips[i]]; invalidateNode(); draw();
  }
  function add(item) {
    if (busy) return;
    if (clips.length >= 40 || !Number.isFinite(item.bytes) || item.bytes <= 0 || total() + item.bytes > 1073741824) { status('Límite de 40 escenas y 1 GB con tamaño conocido.'); return; }
    clips.push({key:item.key,name:item.name,bytes:item.bytes}); invalidateNode(); draw(); status('Escena agregada.');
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
    sequence = null; previewRequest++; video.pause(); video.removeAttribute('src'); video.load(); $('preview-label').textContent = 'Selecciona una escena';
  }
  async function preview(clip, autoplay) {
    const token = ++previewRequest;
    video.pause(); video.removeAttribute('src'); video.load();
    $('preview-label').textContent = 'Cargando ' + clip.name;
    try {
      const data = await request('../token_video.php', { method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded;charset=UTF-8','X-Requested-With':'XMLHttpRequest'}, body:new URLSearchParams({archivo:clip.key}) });
      if (token !== previewRequest) return;
      if (data.estado !== 'ok' || !data.url) throw new Error(data.mensaje || 'No se pudo abrir el video.');
      video.onloadedmetadata = () => {
        if (token !== previewRequest) return;
        if (Number.isFinite(video.duration)) { clip.duration = video.duration; draw(); }
      };
      video.onerror = () => { if (token === previewRequest) { sequence = null; status('No se pudo reproducir la escena.'); } };
      video.src = String(data.url); $('preview-label').textContent = clip.name;
      if (autoplay) await video.play();
    } catch (e) { if (token === previewRequest) { sequence = null; status(e.message); } }
  }
  video.addEventListener('ended', () => {
    if (!sequence) return;
    sequence.index++;
    if (sequence.index < sequence.clips.length) preview(sequence.clips[sequence.index], true);
    else { sequence = null; $('preview-label').textContent = 'Secuencia terminada'; }
  });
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
  async function render() {
    updateAvailability(); if ($('render').disabled) return;
    busy = true; draw(); status('Enviando proyecto…');
    try {
      const data = await request('../media_processing.php', {method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded;charset=UTF-8','X-Drive-CSRF':document.body.dataset.csrf},body:new URLSearchParams({
        operation:'join_video', clips:JSON.stringify(clips.map(c=>c.key)),transition:$('transition').value,transition_seconds:$('seconds').value,authorize_node_start:$('consent').checked?'1':'0'
      })});
      if (data.ok !== true || !data.job?.job_id) throw new Error('No se confirmó la creación de la tarea.');
      status('Tarea creada: ' + data.job.job_id + '. Consulta el Centro de Tareas de ArcadeCloud.');
      try { if (parent !== window) parent.document.dispatchEvent(new parent.CustomEvent('background-tasks:refresh')); } catch (_) {}
    } catch(e) { status(e.message); }
    finally { busy = false; invalidateNode(); draw(); }
  }
  $('find').addEventListener('click', () => { query = $('search').value.trim(); page = 1; loadCatalog(); });
  $('search').addEventListener('keydown', e => { if(e.key === 'Enter') $('find').click(); });
  $('previous').addEventListener('click', () => { if(page>1){page--;loadCatalog();} });
  $('next').addEventListener('click', () => { if(more && page<1000){page++;loadCatalog();} });
  $('play').addEventListener('click', () => { if(clips.length){sequence={clips:[...clips],index:0};preview(sequence.clips[0],true);} });
  $('transition').addEventListener('change', draw); $('seconds').addEventListener('input', draw);
  $('consent').addEventListener('change', updateAvailability); $('check').addEventListener('click', checkNode); $('render').addEventListener('click', render);
  invalidateNode(); draw(); loadCatalog();
})();
