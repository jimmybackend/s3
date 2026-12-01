(() => {
  'use strict';
  class SharedTextReader {
  constructor() {
  const content = document.getElementById('reader-content');
  if (!content) return;
  const paragraphs = [...content.querySelectorAll('.reader-text')];
  const originals = paragraphs.map(p => p.textContent);
  const reader = content.closest('.reader');
  const panels = [...content.querySelectorAll('[data-reader-panel]')];
  const pages = [...content.querySelectorAll('.book-page')];
  let spread = 0;
  let aiFormatter = null;
  const pagesPanel = panels.find(panel => panel.dataset.readerPanel === 'pages');
  let dialog = null;
  let turnBusy = false;
  const pageCount = () => window.matchMedia('(max-width: 700px)').matches ? 1 : 2;
  if (pagesPanel) {
    dialog = document.createElement('dialog');
    dialog.id = 'book-dialog';
    dialog.className = 'book-dialog';
    dialog.setAttribute('aria-label', 'Libro digital');
    const bar = document.createElement('div');
    bar.className = 'book-dialog-bar';
    const title = document.createElement('span');
    title.textContent = document.querySelector('.share-heading h1')?.textContent || 'Libro digital';
    title.title = title.textContent;
    const close = document.createElement('button');
    close.type = 'button'; close.textContent = 'Cerrar ×'; close.id = 'book-close';
    close.onclick = () => dialog.close();
    bar.append(title, close);
    content.append(dialog); dialog.append(bar, pagesPanel);
    const navigation = pagesPanel.querySelector('.book-navigation');
    pagesPanel.append(navigation);
    const label = document.createElement('label');
    label.textContent = 'Buscar ';
    const input = document.createElement('input');
    input.id = 'book-search'; input.type = 'search'; input.placeholder = 'Palabra en el libro';
    input.addEventListener('input', () => { search.value = input.value; search.dispatchEvent(new Event('input')); });
    label.append(input); navigation.append(label);
    let bookSize = 11;
    const fontLabel = document.createElement('output');
    fontLabel.id = 'book-font-size'; fontLabel.textContent = '11 pt';
    fontLabel.setAttribute('aria-live', 'polite');
    for (const [id, caption, delta] of [['book-smaller', 'A−', -1], ['book-larger', 'A+', 1]]) {
      const button = document.createElement('button');
      button.id = id; button.type = 'button'; button.textContent = caption;
      button.setAttribute('aria-label', delta > 0 ? 'Aumentar letra del libro' : 'Reducir letra del libro');
      button.onclick = () => {
        bookSize = Math.max(8, Math.min(24, bookSize + delta));
        dialog.style.setProperty('--book-font-size', `${bookSize}pt`);
        fontLabel.textContent = `${bookSize} pt`;
      };
      navigation.append(button);
    }
    navigation.append(fontLabel);
  }
  const showSpread = (index) => {
    spread = Math.max(0, Math.min(Math.floor((pages.length - 1) / pageCount()) * pageCount(), Math.floor(index / pageCount()) * pageCount()));
    pages.forEach((p, i) => { p.hidden = i < spread || i >= spread + pageCount(); });
    if (!pages.length) return;
    document.getElementById('book-position').textContent = `Páginas ${spread + 1}–${Math.min(spread + pageCount(), pages.length)} de ${pages.length}`;
    document.getElementById('book-prev').disabled = spread === 0;
    document.getElementById('book-next').disabled = spread + pageCount() >= pages.length;
    document.getElementById('book-jump').value = spread + 1;
    if (dialog?.open) aiFormatter?.visible();
  };
  let mode = reader.dataset.initialMode;
  const video = content.querySelector('[data-transcript-video]');
  const followVideo = content.querySelector('[data-transcript-follow]');
  const videoStatus = content.querySelector('[data-video-status]');
  const videoLink = content.querySelector('[data-transcript-video-link]');
  videoLink?.addEventListener('submit', event => {
    event.preventDefault();
    try {
      const link = new URL(videoLink.querySelector('input').value);
      const token = link.searchParams.get('t') || link.searchParams.get('token');
      if (link.origin !== window.location.origin || !token) throw new Error();
      const page = new URL(window.location.href);
      page.searchParams.set('video_token', token);
      page.hash = '';
      window.location.assign(page);
    } catch (_) {
      videoStatus.textContent = 'Pega un enlace compartido de video de este servidor.';
    }
  });

  const lines = content.querySelector('[data-transcript-lines]');
  const timed = lines ? [...lines.querySelectorAll('[data-start]')].map(row => ({
    row,
    start: Number(row.dataset.start),
    end: row.hasAttribute('data-end') ? Number(row.dataset.end) : null,
  })).sort((a, b) => a.start - b.start) : [];
  let currentLine = null;
  const followTime = (forceScroll = false) => {
    if (!video || mode !== 'transcript') return;
    const seconds = video.currentTime;
    // Find the last segment that starts at or before the playhead.
    let low = 0, high = timed.length;
    while (low < high) {
      const middle = (low + high) >>> 1;
      if (timed[middle].start <= seconds) low = middle + 1;
      else high = middle;
    }
    const segment = timed[low - 1];
    const activeRow = segment && (segment.end === null || seconds < segment.end) ? segment.row : null;
    if (activeRow === currentLine && !forceScroll) return;
    currentLine?.removeAttribute('aria-current');
    currentLine = activeRow;
    if (!currentLine) return;
    currentLine.setAttribute('aria-current', 'true');
    if (followVideo?.checked) {
      const offset = currentLine.getBoundingClientRect().top - lines.getBoundingClientRect().top;
      lines.scrollTop += offset - lines.clientHeight / 3;
    }
  };
  if (video) {
    const stream = new URL(window.location.href);
    stream.hash = '';
    stream.searchParams.set('video_stream', '1');
    let retryAt = 0;
    let position = 0;
    let resume = false;
    video.addEventListener('timeupdate', () => {
      position = video.currentTime;
      followTime();
    });
    video.addEventListener('seeked', () => followTime());
    video.addEventListener('play', () => { resume = true; });
    video.addEventListener('pause', () => { if (!video.error) resume = false; });
    video.addEventListener('error', () => {
      if (!retryAt || Date.now() - retryAt > 10000) {
        const previousPosition = position;
        const continuePlaying = resume;
        retryAt = Date.now();
        stream.searchParams.set('reload', String(retryAt));
        const restore = () => {
          video.removeEventListener('error', cancelRestore);
          if (previousPosition < video.duration) video.currentTime = previousPosition;
          if (continuePlaying) video.play().catch(() => {});
        };
        const cancelRestore = () => video.removeEventListener('loadedmetadata', restore);
        video.addEventListener('loadedmetadata', restore, {once: true});
        video.addEventListener('error', cancelRestore, {once: true});
        video.src = stream.href;
      } else {
        videoStatus.textContent = 'No se pudo reproducir el video. Comprueba que el enlace siga vigente.';
      }
    });
    video.src = stream.href;
    lines.addEventListener('click', event => {
      const link = event.target.closest('[data-start] .segment-meta a');
      if (!link) return;
      event.preventDefault();
      video.currentTime = Number(link.closest('[data-start]').dataset.start);
      followTime(true);
    });
    followVideo?.addEventListener('change', () => followTime(true));
  }
  window.addEventListener('pagehide', () => video?.pause());
  const activeParagraphs = () => paragraphs.filter(p => !panels.length || p.closest('[data-reader-panel]')?.dataset.readerPanel === mode);
  const search = document.getElementById('reader-search');
  const matchesLabel = document.getElementById('reader-matches');
  let marks = [], active = -1, size = 17, timer;
  const move = (delta) => {
    if (!marks.length) return;
    if (active >= 0) marks[active].classList.remove('active');
    active = (active + delta + marks.length) % marks.length;
    marks[active].classList.add('active');
    const page = marks[active].closest('.book-page');
    if (page) { showSpread(Number(page.dataset.pageIndex)); if (dialog && !dialog.open) dialog.showModal(); }
    marks[active].scrollIntoView({block: 'center'});
    matchesLabel.textContent = `${active + 1} de ${marks.length}`;
  }
  const find = () => {
    marks = []; active = -1;
    const query = search.value.toLocaleLowerCase('es');
    paragraphs.forEach((p, i) => {
      p.textContent = '';
      const source = originals[i];
      const appendText = (target, value) => {
        if (!query || !activeParagraphs().includes(p)) { target.append(document.createTextNode(value)); return; }
        const lower = value.toLocaleLowerCase('es');
        let cursor = 0, at;
        while ((at = lower.indexOf(query, cursor)) !== -1) {
          target.append(document.createTextNode(value.slice(cursor, at)));
          const mark = document.createElement('mark');
          mark.textContent = value.slice(at, at + query.length);
          target.append(mark); marks.push(mark); cursor = at + query.length;
        }
        target.append(document.createTextNode(value.slice(cursor)));
      };
      if (aiFormatter && p.classList.contains('book-text')) aiFormatter.render(p, source, appendText);
      else appendText(p, source);
    });
    matchesLabel.textContent = query ? `${marks.length} coincidencias` : '';
    if (marks.length) move(1);
  }
  const setMode = (value) => {
    mode = value;
    panels.forEach(panel => { panel.hidden = panel.dataset.readerPanel !== value; });
    reader.querySelectorAll('[data-json-mode]').forEach(button => button.setAttribute('aria-pressed', String(button.dataset.jsonMode === value)));
    const continuousButton = document.getElementById('reader-mode');
    if (continuousButton) continuousButton.hidden = value !== 'transcript';
    if (value !== 'transcript') video?.pause();
    else followTime(true);
    if (dialog) {
      if (value === 'pages' && !dialog.open) dialog.showModal();
      else if (value !== 'pages' && dialog.open) dialog.close();
    }
    if (value === 'pages') aiFormatter?.visible();
    clearTimeout(timer); find();
  };
  reader.querySelectorAll('[data-json-mode]').forEach(button => button.addEventListener('click', () => setMode(button.dataset.jsonMode)));
  if (pages.length) {
    if (typeof BookAiFormatter !== 'undefined') aiFormatter = new BookAiFormatter(dialog, pages, find);
    showSpread(0);
    const turn = async (direction) => {
      const target = spread + direction * pageCount();
      if (turnBusy || target < 0 || target >= pages.length) return;
      turnBusy = true;
      const visible = pages.filter(p => !p.hidden);
      const leaf = direction > 0 ? visible[visible.length - 1] : visible[0];
      const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
      if (!reduced && leaf && leaf.animate) {
        const overlay = leaf.cloneNode(true);
        overlay.classList.add('book-turn-leaf');
        overlay.removeAttribute('data-page-index'); overlay.setAttribute('aria-hidden', 'true');
        overlay.style.left = `${leaf.offsetLeft}px`; overlay.style.top = `${leaf.offsetTop}px`;
        overlay.style.width = `${leaf.offsetWidth}px`; overlay.style.height = `${leaf.offsetHeight}px`;
        overlay.style.transformOrigin = direction > 0 ? 'left center' : 'right center';
        pagesPanel.querySelector('.book-spread').append(overlay);
        showSpread(target);
        try {
          await overlay.animate([
            {transform: 'rotateY(0deg)', filter: 'brightness(1)'},
            {transform: `rotateY(${direction > 0 ? -85 : 85}deg)`, filter: 'brightness(.72)', offset: .55},
            {transform: `rotateY(${direction > 0 ? -170 : 170}deg)`, filter: 'brightness(.95)'}
          ], {duration: 620, easing: 'cubic-bezier(.4,0,.2,1)'}).finished;
        } finally { overlay.remove(); turnBusy = false; }
      } else { showSpread(target); turnBusy = false; }
      pages.filter(p => !p.hidden).forEach(p => { p.scrollTop = 0; });
    };
    document.getElementById('book-prev').onclick = () => turn(-1);
    document.getElementById('book-next').onclick = () => turn(1);
    dialog.addEventListener('close', () => { document.body.classList.remove('book-open'); if (mode === 'pages') setMode('raw'); });
    const observer = new MutationObserver(() => document.body.classList.toggle('book-open', dialog.open));
    observer.observe(dialog, {attributes:true, attributeFilter:['open']});
    dialog.addEventListener('keydown', e => {
      if (['INPUT', 'TEXTAREA'].includes(e.target.tagName)) return;
      if (e.key === 'ArrowRight' || e.key === 'ArrowLeft') { e.preventDefault(); turn(e.key === 'ArrowRight' ? 1 : -1); }
    });
    window.addEventListener('resize', () => showSpread(spread));
    document.getElementById('book-jump').onchange = e => { const value = Number(e.target.value); if (Number.isFinite(value)) showSpread(value - 1); };
  }
  if (panels.length) setMode(mode);
  search.addEventListener('input' , () => { clearTimeout(timer); timer = setTimeout(find, 180); });
  search.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); clearTimeout(timer); if (active < 0) find(); else move(e.shiftKey ? -1 : 1); } });
  document.getElementById('reader-prev').onclick = () => move(-1);
  document.getElementById('reader-next').onclick = () => move(1);
  for (const [id, delta] of [['reader-smaller', -1], ['reader-larger', 1]]) document.getElementById(id).onclick = () => { size = Math.max(14, Math.min(26, size + delta)); content.style.setProperty('--reader-size', `${size}px`); };
  document.getElementById('reader-mode')?.addEventListener('click', e => {
    const continuous = content.classList.toggle('continuous');
    e.currentTarget.textContent = continuous ? 'Ver segmentos' : 'Texto continuo';
    e.currentTarget.setAttribute('aria-pressed', String(continuous));
  });
  document.getElementById('reader-copy').onclick = async () => {
    const text = activeParagraphs().map(p => {
      const i = paragraphs.indexOf(p);
      const meta = p.closest('.reader-segment')?.querySelector('.segment-meta');
      const pageTitle = p.closest('.book-page')?.querySelector('header')?.innerText;
      return (pageTitle ? pageTitle + '\n' : '') + (meta ? [...meta.children].map(c => c.textContent).join(' · ') + '\n' : '') + originals[i];
    }).join('\n\n');
    try { await navigator.clipboard.writeText(text); document.getElementById('reader-status').textContent = 'Texto copiado.'; }
    catch { document.getElementById('reader-status').textContent = 'No se pudo copiar automáticamente. Selecciona el texto para copiarlo.'; }
  };
  document.getElementById('reader-print').onclick = () => window.print();
  }
  }
  new SharedTextReader();
})();
