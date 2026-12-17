class BackgroundTaskCenter {
  constructor(win, doc) {
    this.window = win;
    this.document = doc;
    this.endpoint = 'background_tasks.php';
    this.pollMs = 5000;
    this.tasks = [];
    this.serverTasks = [];
    this.serverSummary = null;
    this.summary = {
      active: 0,
      queued: 0,
      running: 0,
      stopping: 0,
      failed: 0,
      completed_recent: 0,
      cancelled_recent: 0
    };
    this.sourceErrors = {};
    this.open = false;
    this.timer = null;
    this.refreshPromise = null;
    this.filter = 'all';
    this.busy = new Set();
    this.selected = new Set();
    this.bulkBusy = false;
    this.pendingSegments = new Set();
    this.uploadChecks = new Map();
  }

  init() {
    this.window.ARCADECLOUD_UNIFIED_TASK_CENTER = true;
    this.removeLegacyTaskCenter();
    this.ensureUi();
    this.refresh();
    this.timer = this.window.setInterval(() => this.refresh(), this.pollMs);

    [
      'drive:move-task-completed',
      'drive:move-task-failed',
      'drive:transcribe-completed',
      'drive:transcribe-failed',
      'drive:polly-task-completed',
      'drive:polly-task-failed',
      'drive:storage-changed',
      'background-tasks:refresh'
    ].forEach((name) => {
      this.document.addEventListener(name, () => this.window.setTimeout(() => this.refresh(), 350));
    });

    this.document.addEventListener('drive:media-segment-queued', event => {
      if (event.detail?.jobId) this.pendingSegments.add('media:' + event.detail.jobId);
    });

    this.document.addEventListener('drive:client-upload-task', () => {
      const previous = new Map(this.tasks.map((task) => [String(task.id), String(task.status)]));
      this.mergeClientTasks();
      this.render();
      this.notifyTransitions(previous);
    });

    return this;
  }

  removeLegacyTaskCenter() {
    [
      'transcribeTaskCenterButton',
      'transcribeTaskCenterPanel',
      'transcribeTaskCenterStyle'
    ].forEach((id) => {
      const node = this.document.getElementById(id);
      if (node) node.remove();
    });
  }

  ensureUi() {
    if (!this.document.body) {
      this.document.addEventListener('DOMContentLoaded', () => this.ensureUi(), { once: true });
      return;
    }

    if (!this.document.getElementById('backgroundTaskCenterStyle')) {
      const style = this.document.createElement('style');
      style.id = 'backgroundTaskCenterStyle';
      style.textContent = `
        #backgroundTaskButton { display:none !important; }
        #backgroundTaskButton.bg-task-legacy-floating {
          position:fixed; right:1rem; bottom:1rem; z-index:2075;
          display:inline-flex !important; align-items:center; gap:.35rem;
          min-height:46px; padding:.68rem .9rem;
          border-radius:14px !important;
          background:var(--panel-solid, #fff) !important;
          color:var(--text-strong, #111) !important;
          border:1px solid rgba(var(--accent-rgb, 14,165,233), .46) !important;
          box-shadow:0 12px 30px rgba(0,0,0,.22), 0 0 16px rgba(var(--accent-rgb, 14,165,233), .12) !important;
          font-weight:700;
        }
        #backgroundTaskButton.bg-task-legacy-floating:hover {
          color:var(--accent, #0ea5e9) !important;
          border-color:rgba(var(--accent-rgb, 14,165,233), .72) !important;
        }
        #backgroundTaskButton .bg-task-count {
          display:inline-flex; align-items:center; justify-content:center;
          min-width:1.7rem; height:1.7rem; padding:0 .4rem;
          border-radius:999px;
          background:var(--accent, #0ea5e9) !important;
          color:var(--bg, #fff) !important;
          font-size:.82rem; font-weight:800;
        }
        #backgroundTaskPanel {
          position:fixed; right:1rem; bottom:4.9rem; z-index:2074;
          width:min(500px, calc(100vw - 2rem));
          max-height:min(760px, calc(100vh - 100px));
          max-height:min(760px, calc(100dvh - 100px));
          overflow:hidden; display:none;
          border-radius:16px;
          background:var(--panel-solid, #fff) !important;
          color:var(--text, #222) !important;
          border:1px solid rgba(var(--accent-rgb, 14,165,233), .28) !important;
          box-shadow:0 18px 55px rgba(0,0,0,.34), 0 0 22px rgba(var(--accent-rgb, 14,165,233), .10) !important;
        }
        #backgroundTaskPanel.bg-task-open { display:flex; flex-direction:column; }
        #backgroundTaskPanel * { box-sizing:border-box; }
        .bg-task-head {
          display:flex; align-items:flex-start; justify-content:space-between; gap:.75rem;
          padding:.9rem 1rem;
          background:var(--os-titlebar-background, linear-gradient(180deg, var(--panel-bg, transparent), var(--panel-bg2, transparent))) !important;
          border-bottom:1px solid var(--os-titlebar-edge, var(--border, rgba(0,0,0,.12)));
          text-shadow:var(--os-titlebar-shadow, none);
        }
        .bg-task-head strong {
          display:block; color:var(--os-titlebar-text, var(--text-strong, #111)) !important;
          font-size:1.05rem; line-height:1.25;
        }
        .bg-task-head small {
          display:block; color:var(--os-titlebar-text, var(--text-soft, #666)) !important;
          margin-top:.18rem; line-height:1.35;
        }
        .bg-task-close {
          flex:0 0 auto; min-width:40px; min-height:40px;
          border-radius:10px !important;
          background:var(--panel-bg2, transparent) !important;
          color:var(--text, #222) !important;
          border:1px solid var(--border, rgba(0,0,0,.15)) !important;
        }
        .arcade-os .bg-task-close {
          min-width:44px; min-height:44px;
          background:var(--os-window-close-color) !important; color:#fff !important;
          border-color:rgba(255,255,255,.65) !important;
          font-size:1.4rem; line-height:1; cursor:pointer;
        }
        .arcade-os .bg-task-close:is(:hover, :focus-visible) {
          background:var(--os-window-close-hover-color) !important;
        }
        .bg-task-toolbar {
          display:flex; gap:.45rem; align-items:center; padding:.62rem .75rem;
          border-bottom:1px solid var(--border-soft, rgba(0,0,0,.08));
          background:var(--panel-bg2, transparent) !important;
        }
        .bg-task-filter {
          width:100%; min-height:40px; padding:.35rem .55rem;
          border-radius:9px;
          background:var(--bg3, #fff) !important;
          color:var(--text, #222) !important;
          border:1px solid var(--border, rgba(0,0,0,.15)) !important;
        }
        .bg-task-refresh {
          flex:0 0 auto; min-width:42px; min-height:40px;
          border-radius:9px !important;
          background:var(--bg3, #fff) !important;
          color:var(--text, #222) !important;
          border:1px solid var(--border, rgba(0,0,0,.15)) !important;
        }
        .bg-task-bulk {
          display:flex; flex-wrap:wrap; gap:.45rem; align-items:center; padding:.55rem .75rem;
          border-bottom:1px solid var(--border-soft, rgba(0,0,0,.08));
          background:var(--panel-bg, transparent) !important;
        }
        .bg-task-select-all {
          display:inline-flex; align-items:center; gap:.4rem; margin:0;
          color:var(--text-soft, #666) !important; font-size:.76rem; font-weight:700;
        }
        .bg-task-select-all input, .bg-task-item-select input { width:16px; height:16px; }
        .bg-task-bulk-action {
          min-height:34px; padding:.3rem .58rem; border-radius:8px !important;
          border:1px solid var(--border, rgba(0,0,0,.15)) !important;
          background:var(--bg3, #fff) !important; color:var(--text, #222) !important;
          font-size:.75rem; font-weight:700;
        }
        .bg-task-bulk-action.danger { border-color:rgba(220,38,38,.42) !important; color:#b91c1c !important; }
        .bg-task-bulk-action:disabled { opacity:.48; cursor:not-allowed; }
        .bg-task-summary {
          display:flex; flex-wrap:wrap; gap:.4rem; padding:.62rem .75rem;
          border-bottom:1px solid var(--border-soft, rgba(0,0,0,.08));
          flex:0 0 auto;
        }
        .bg-task-active {
          flex:0 0 auto; padding:.62rem .75rem;
          border-bottom:1px solid var(--border-soft, rgba(0,0,0,.08));
          background:rgba(var(--accent-rgb, 14,165,233), .045) !important;
        }
        .bg-task-active[hidden] { display:none !important; }
        .bg-task-active-title {
          display:flex; align-items:center; justify-content:space-between; gap:.6rem;
          margin-bottom:.48rem; color:var(--text-strong, #111) !important;
          font-size:.78rem; font-weight:800;
        }
        .bg-task-active-title span:last-child {
          color:var(--text-soft, #666) !important; font-weight:600; font-size:.72rem;
        }
        .bg-task-active-card {
          border:1px solid rgba(var(--accent-rgb, 14,165,233), .32);
          border-radius:10px; padding:.7rem; margin-bottom:.48rem;
          background:var(--panel-bg2, transparent) !important;
        }
        .bg-task-active-card:last-child { margin-bottom:0; }
        .bg-task-active-head {
          display:flex; align-items:flex-start; justify-content:space-between; gap:.65rem;
        }
        .bg-task-active-name { min-width:0; }
        .bg-task-active-name strong {
          display:block; color:var(--text-strong, #111) !important;
          overflow-wrap:anywhere; line-height:1.25; font-size:.84rem;
        }
        .bg-task-active-name small {
          display:block; color:var(--text-soft, #666) !important;
          margin-top:.15rem; font-size:.72rem;
        }
        .bg-task-active-detail {
          margin-top:.44rem; color:var(--text, #222) !important;
          font-size:.76rem; line-height:1.35; overflow-wrap:anywhere;
        }
        .bg-task-active-meta {
          display:flex; flex-wrap:wrap; gap:.3rem .7rem;
          margin-top:.42rem; color:var(--text-soft, #666) !important; font-size:.71rem;
        }
        .bg-task-summary span {
          display:inline-flex; align-items:center;
          border-radius:999px; padding:.28rem .55rem;
          background:var(--panel-bg2, rgba(0,0,0,.04)) !important;
          color:var(--text-soft, #555) !important;
          border:1px solid var(--border-soft, rgba(0,0,0,.08));
          font-size:.75rem;
        }
        .bg-task-scroll {
          flex:1 1 auto; min-height:0; overflow:auto;
          overscroll-behavior:contain; touch-action:pan-y; scrollbar-gutter:stable;
        }
        .bg-task-head, .bg-task-toolbar, .bg-task-bulk, .bg-task-warning { flex-shrink:0; }
        .bg-task-list {
          min-height:0; padding:.7rem;
          display:block !important; visibility:visible !important; opacity:1 !important;
          position:relative; z-index:1;
          overscroll-behavior:contain; scrollbar-gutter:stable;
        }
        .bg-task-list-count {
          position:sticky; top:-.7rem; z-index:2;
          margin:-.7rem -.7rem .65rem; padding:.5rem .72rem;
          border-bottom:1px solid var(--border-soft, rgba(0,0,0,.08));
          background:var(--panel-solid, #fff) !important;
          color:var(--text-soft, #666) !important;
          font-size:.72rem; font-weight:800;
        }
        .bg-task-empty { padding:1.2rem; text-align:center; color:var(--text-soft, #666) !important; }
        .bg-task-item {
          display:block !important; visibility:visible !important; opacity:1 !important;
          position:relative; z-index:1;
          background:linear-gradient(180deg, var(--panel-bg, transparent), var(--panel-bg2, transparent)) !important;
          color:var(--text, #222) !important;
          border:1px solid var(--border, rgba(0,0,0,.12));
          border-radius:12px; padding:.82rem; margin-bottom:.68rem;
          box-shadow:0 6px 18px rgba(0,0,0,.08);
        }
        .bg-task-item:last-child { margin-bottom:0; }
        .bg-task-row { display:flex; justify-content:space-between; align-items:flex-start; gap:.7rem; }
        .bg-task-title-wrap { display:flex; align-items:flex-start; gap:.55rem; min-width:0; }
        .bg-task-item-select { flex:0 0 auto; display:flex; align-items:center; padding-top:.15rem; }
        .bg-task-kind {
          color:var(--accent, #0ea5e9) !important;
          font-size:.72rem; font-weight:800; text-transform:uppercase; letter-spacing:.035em;
        }
        .bg-task-title {
          color:var(--text-strong, #111) !important;
          font-weight:700; overflow-wrap:anywhere; line-height:1.28; margin-top:.12rem;
        }
        .bg-task-service { color:var(--text-soft, #666) !important; font-size:.75rem; margin-top:.18rem; }
        .bg-task-badge {
          flex:0 0 auto; border-radius:999px; padding:.24rem .55rem;
          font-size:.7rem; font-weight:800; border:1px solid currentColor;
        }
        .bg-task-queued, .bg-task-pending { background:rgba(100,116,139,.15); color:#64748b !important; }
        .bg-task-running { background:rgba(14,165,233,.13); color:#0284c7 !important; }
        .bg-task-stopping { background:rgba(245,158,11,.14); color:#b45309 !important; }
        .bg-task-completed { background:rgba(34,197,94,.14); color:#15803d !important; }
        .bg-task-failed { background:rgba(239,68,68,.13); color:#b91c1c !important; }
        .bg-task-cancelled { background:rgba(107,114,128,.14); color:#6b7280 !important; }
        .bg-task-detail {
          color:var(--text, #222) !important; font-size:.82rem; margin-top:.58rem;
          line-height:1.42; overflow-wrap:anywhere;
        }
        .bg-task-meta {
          display:flex; flex-wrap:wrap; gap:.35rem .8rem;
          color:var(--text-soft, #666) !important; font-size:.75rem; margin-top:.5rem;
        }
        .bg-task-progress {
          overflow:hidden; height:.44rem; margin-top:.68rem;
          background:color-mix(in srgb, var(--text, #222) 14%, transparent) !important;
          border-radius:999px;
        }
        .bg-task-progress > span { display:block; height:100%; border-radius:999px; }
        .bg-task-progress.indeterminate > span {
          width:42%; background:var(--accent, #0ea5e9) !important;
          animation:bgTaskMove 1.35s ease-in-out infinite alternate;
        }
        .bg-task-progress.completed > span { width:100%; background:#22c55e !important; }
        .bg-task-progress.failed > span { width:100%; background:#ef4444 !important; }
        .bg-task-progress.cancelled > span { width:100%; background:#6b7280 !important; }
        .bg-task-progress.queued > span { width:16%; background:#64748b !important; }
        .bg-task-progress.stopping > span { width:58%; background:#f59e0b !important; animation:bgTaskMove 1.25s ease-in-out infinite alternate; }
        .bg-task-progress.determinate > span { background:var(--accent, #0ea5e9) !important; }
        .bg-task-actions { display:flex; flex-wrap:wrap; gap:.45rem; margin-top:.72rem; }
        .bg-task-action {
          min-height:36px; padding:.38rem .62rem !important;
          border-radius:8px !important; font-size:.78rem !important; font-weight:700 !important;
          border:1px solid var(--border, rgba(0,0,0,.15)) !important;
          background:var(--bg3, #fff) !important; color:var(--text, #222) !important;
        }
        .bg-task-action.primary {
          border-color:rgba(var(--accent-rgb, 14,165,233), .48) !important;
          color:var(--accent, #0ea5e9) !important;
        }
        .bg-task-action.danger { border-color:rgba(220,38,38,.45) !important; color:#b91c1c !important; }
        .bg-task-action.muted { color:var(--text-soft, #666) !important; }
        .bg-task-action:disabled { opacity:.55; cursor:wait; }
        .bg-task-warning {
          padding:.58rem .8rem; color:#b45309 !important; font-size:.76rem;
          border-top:1px solid var(--border-soft, rgba(0,0,0,.08));
          background:rgba(245,158,11,.08) !important;
        }
        @keyframes bgTaskMove { from { transform:translateX(-55%); } to { transform:translateX(145%); } }
        @media (max-width:575.98px) {
          #backgroundTaskButton { right:.65rem; bottom:.65rem; }
          #backgroundTaskPanel {
            right:.55rem; left:.55rem; bottom:4.55rem; width:auto;
            max-height:calc(100vh - 100px); max-height:calc(100dvh - 100px); border-radius:14px;
          }
          .bg-task-head { padding:.8rem .82rem; }
          .bg-task-list { padding:.58rem; }
          .bg-task-item { padding:.72rem; }
          .bg-task-action { flex:1 1 auto; }
        }
        @media (max-height:500px) {
          #backgroundTaskPanel.bg-task-open { overflow-y:auto; overscroll-behavior:contain; }
          .bg-task-scroll { flex-shrink:0; overflow:visible; }
          .arcade-os #backgroundTaskPanel .bg-task-head { position:sticky; top:0; z-index:3; }
        }
      `;
      this.document.head.appendChild(style);
    }

    let button = this.document.getElementById('osTaskCenterButton');
    if (!button && !this.document.getElementById('backgroundTaskButton')) {
      button = this.document.createElement('button');
      button.type = 'button';
      button.id = 'backgroundTaskButton';
      button.className = 'bg-task-legacy-floating';
      button.innerHTML = 'Tareas <span class="bg-task-count">0</span>';
      this.document.body.appendChild(button);
    }
    button = button || this.document.getElementById('backgroundTaskButton');
    if (button && !button.querySelector('.os-task-center-progress')) {
      const liveProgress = this.document.createElement('span');
      liveProgress.className = 'os-task-center-progress';
      liveProgress.setAttribute('aria-hidden', 'true');
      liveProgress.innerHTML = '<i></i>';
      button.appendChild(liveProgress);
    }
    if (button && button.dataset.taskCenterBound !== '1') {
      button.dataset.taskCenterBound = '1';
      button.setAttribute('aria-controls', 'backgroundTaskPanel');
      button.setAttribute('aria-expanded', 'false');
      button.addEventListener('click', () => {
        this.open = !this.open;
        this.render();
        if (this.open) {
          this.refresh();
          this.window.setTimeout(() => this.refresh(), 250);
        }
      });
    }

    if (!this.document.getElementById('backgroundTaskPanel')) {
      const panel = this.document.createElement('aside');
      panel.id = 'backgroundTaskPanel';
      panel.setAttribute('aria-label', 'Tareas en segundo plano');
      panel.innerHTML = `
        <div class="bg-task-head">
          <div>
            <strong>Tareas en segundo plano</strong>
            <small>Las tareas del servidor continúan aunque navegues; las subidas del navegador requieren mantener abierta la pestaña.</small>
          </div>
          <button class="bg-task-close" type="button" data-bg-task-close aria-label="Cerrar tareas en segundo plano" title="Cerrar">×</button>
        </div>
        <div class="bg-task-toolbar">
          <select class="bg-task-filter" aria-label="Filtrar tareas">
            <option value="all">Todas las tareas</option>
            <option value="active">Activas</option>
            <option value="queued">En cola / pendientes</option>
            <option value="running">Procesando</option>
            <option value="completed">Terminadas</option>
            <option value="failed">Fallidas</option>
            <option value="cancelled">Canceladas</option>
            <option value="server-json">Registros JSON del servidor</option>
            <option value="stale">Subidas sin actividad</option>
          </select>
          <button class="bg-task-refresh" type="button" data-bg-task-refresh title="Actualizar">↻</button>
        </div>
        <div class="bg-task-bulk">
          <label class="bg-task-select-all">
            <input type="checkbox" data-bg-task-select-visible>
            <span>Seleccionar visibles</span>
          </label>
          <button type="button" class="bg-task-bulk-action" data-bg-task-remove-selected disabled>
            Eliminar seleccionadas
          </button>
          <button type="button" class="bg-task-bulk-action danger" data-bg-task-clean-terminal>
            Limpiar tareas finalizadas
          </button>
          <button type="button" class="bg-task-bulk-action danger" data-bg-task-clean-blocked disabled>Eliminar tareas bloqueadas</button>
        </div>
        <div class="bg-task-summary"></div>
        <div class="bg-task-scroll" tabindex="0" role="region" aria-label="Lista de tareas">
          <div class="bg-task-active" data-bg-task-active hidden></div>
          <div class="bg-task-list"></div>
        </div>
        <div class="bg-task-warning" style="display:none"></div>
      `;

      panel.querySelector('[data-bg-task-close]').addEventListener('click', () => {
        this.open = false;
        this.render();
        button?.focus({ preventScroll: true });
      });
      panel.querySelector('[data-bg-task-refresh]').addEventListener('click', () => this.refresh());
      panel.querySelector('.bg-task-filter').addEventListener('change', (event) => {
        this.filter = String(event.target.value || 'all');
        this.render();
      });
      panel.addEventListener('click', (event) => {
        if (event.target.closest('[data-bg-task-clean-blocked]')) {
          this.cleanupBlockedTasks();
          return;
        }
        const clean = event.target.closest('[data-bg-task-clean-terminal]');
        if (clean) {
          this.cleanupTerminalTasks();
          return;
        }

        const removeSelected = event.target.closest('[data-bg-task-remove-selected]');
        if (removeSelected) {
          this.removeSelectedTasks();
          return;
        }

        const copy = event.target.closest('[data-bg-copy-diagnostic]');
        if (copy) {
          const diagnostic = copy.closest('.bg-task-item')?.querySelector('.bg-task-detail')?.textContent || '';
          if (this.window.navigator.clipboard?.writeText) {
            this.window.navigator.clipboard.writeText(diagnostic).then(()=>this.notify('Diagnóstico copiado.', 'success', 2500)).catch(()=>this.window.prompt('Copia el diagnóstico:',diagnostic));
          } else this.window.prompt('Copia el diagnóstico:',diagnostic);
          return;
        }
        const button = event.target.closest('[data-bg-task-action]');
        if (!button) return;
        if (button.dataset.bgTaskAction === 'download_segment') {
          const jobId = /^media:([a-f0-9]{32})$/.exec(button.dataset.taskId || '')?.[1];
          if (jobId) this.window.location.assign('media_processing.php?download_segment=' + jobId);
          return;
        }
        this.performAction(button);
      });

      panel.addEventListener('change', (event) => {
        const selectVisible = event.target.closest('[data-bg-task-select-visible]');
        if (selectVisible) {
          this.selectVisibleTerminalTasks(Boolean(selectVisible.checked));
          return;
        }

        const checkbox = event.target.closest('[data-bg-task-select]');
        if (!checkbox) return;
        const id = String(checkbox.dataset.bgTaskSelect || '');
        if (!id) return;
        if (checkbox.checked) this.selected.add(id);
        else this.selected.delete(id);
        this.renderBulkControls();
      });

      this.document.body.appendChild(panel);
    }
  }

  refresh() {
    // Polling and storage/task events can arrive while the previous response is
    // still pending. Share it so an older response cannot overwrite newer state.
    if (this.refreshPromise) return this.refreshPromise;
    this.refreshPromise = this.refreshSnapshot().finally(() => {
      this.refreshPromise = null;
    });
    return this.refreshPromise;
  }

  async refreshSnapshot() {
    try {
      const url = new URL(this.endpoint, this.window.location.href);
      url.searchParams.set('_', String(Date.now()));
      const response = await this.window.fetch(url.toString(), {
        method: 'GET',
        credentials: 'same-origin',
        cache: 'no-store',
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
      });
      const text = await response.text();
      let json = null;
      try { json = JSON.parse(text); } catch (_) {}
      if (!response.ok || !json || json.ok !== true) {
        throw new Error((json && json.error) || text || `HTTP ${response.status}`);
      }

      const previous = new Map(this.tasks.map((task) => [String(task.id), String(task.status)]));
      this.serverTasks = Array.isArray(json.tasks) ? json.tasks : [];
      this.serverSummary = json.summary || null;
      this.sourceErrors = json.source_errors || {};
      this.mergeClientTasks();
      this.render();
      this.notifyTransitions(previous);
    } catch (error) {
      console.warn('[background-tasks] no se pudo actualizar:', error);
      this.sourceErrors = { endpoint: error && error.message ? String(error.message) : 'Estado no disponible' };
      this.render();
    }
  }

  mergeClientTasks() {
    let client = [];
    try {
      client = this.window.ArcadeCloudUploadManager &&
        typeof this.window.ArcadeCloudUploadManager.taskSnapshots === 'function'
        ? this.window.ArcadeCloudUploadManager.taskSnapshots()
        : [];
      if (this.sourceErrors && this.sourceErrors.client_upload) {
        delete this.sourceErrors.client_upload;
      }
    } catch (error) {
      this.sourceErrors = {
        ...(this.sourceErrors || {}),
        client_upload: error && error.message ? String(error.message) : 'No se pudo leer el estado local de subidas.'
      };
      client = [];
    }

    // El servidor es la fuente persistente. Cuando la misma subida también
    // existe en esta pestaña, el snapshot local aporta métricas más frescas
    // pero conserva control_id para que limpiar la tarea borre ambos estados.
    const merged = new Map();
    this.serverTasks.forEach((task) => {
      const id = String(task && task.id || '');
      if (id) merged.set(id, task);
    });
    client.forEach((task) => {
      const id = String(task && task.id || '');
      if (!id) return;
      const server = merged.get(id) || {};
      if (['completed', 'cancelled'].includes(server.status)) return;
      const localActive = ['queued', 'pending', 'running'].includes(this.normalizeStatus(task.status));
      const serverActions = (server.actions || []).filter(action =>
        !localActive || !['remove_blocked', 'verify_upload'].includes(action.id));
      const actions = new Map(serverActions.map(action => [action.id, action]));
      (task.actions || []).forEach(action => {
        if (action.id !== 'dismiss' || !server.control_id) actions.set(action.id, action);
      });
      merged.set(id, {
        ...server,
        ...task,
        control_id: server.control_id || task.control_id || '',
        record: server.record || { type: 'browser' },
        stale: Boolean(server.stale && !localActive && !this.isTerminalTask(task)),
        actions: [...actions.values()]
      });
    });

    this.tasks = Array.from(merged.values());
    this.uploadChecks.forEach((_, id) => { if (!this.tasks.some(task => task.control_id === id)) this.uploadChecks.delete(id); });
    this.pruneSelection();

    const base = this.serverSummary || {
      active: 0,
      queued: 0,
      running: 0,
      stopping: 0,
      failed: 0,
      completed_recent: 0,
      cancelled_recent: 0
    };

    this.summary = { ...base };

    // Replace the persisted contribution with the freshest local snapshot.
    // Keep aggregate counts for server records outside the returned page.
    const contribute = (task, delta) => {
      const status = this.normalizeStatus(task.status);
      const counters = [];
      if (['queued', 'pending', 'running', 'stopping'].includes(status)) counters.push('active');
      const counter = {queued:'queued', pending:'queued', running:'running', stopping:'stopping',
        recovery_required:'failed', failed:'failed', completed:'completed_recent', cancelled:'cancelled_recent'}[status];
      if (counter) counters.push(counter);
      counters.forEach((name) => {
        this.summary[name] = Math.max(0, Number(this.summary[name] || 0) + delta);
      });
    };
    const persisted = new Map(this.serverTasks.map((task) => [String(task.id || ''), task]));
    const snapshots = new Map(client.filter((task) => task && task.id).map((task) => [String(task.id), task]));
    snapshots.forEach((_, id) => {
      if (persisted.has(id)) contribute(persisted.get(id), -1);
      contribute(merged.get(id), 1);
    });
  }

  confirmInOs(message) {
    return new Promise((resolve) => {
      const overlay = this.document.createElement('div');
      overlay.setAttribute('role', 'presentation');
      overlay.style.cssText = 'position:fixed;inset:0;z-index:2147483000;display:flex;align-items:center;justify-content:center;padding:16px;background:rgba(0,0,0,.68)';
      const dialog = this.document.createElement('div');
      dialog.setAttribute('role', 'alertdialog');
      dialog.setAttribute('aria-modal', 'true');
      dialog.setAttribute('aria-label', 'Confirmar acción en Tareas');
      dialog.style.cssText = 'width:min(100%,440px);border:1px solid rgba(65,200,146,.5);border-radius:16px;background:#10283a;color:#f1f5f9;padding:24px;box-shadow:0 16px 50px rgba(0,0,0,.4)';
      const title = this.document.createElement('h3');
      title.textContent = 'Confirmar acción';
      title.style.cssText = 'font-size:1.2rem;margin:0 0 12px';
      const description = this.document.createElement('p');
      description.textContent = message;
      description.style.cssText = 'line-height:1.5;margin:0 0 22px';
      const actions = this.document.createElement('div');
      actions.style.cssText = 'display:flex;justify-content:flex-end;gap:12px;flex-wrap:wrap';
      const cancel = this.document.createElement('button');
      cancel.type = 'button'; cancel.textContent = 'Cancelar';
      const accept = this.document.createElement('button');
      accept.type = 'button'; accept.textContent = 'Confirmar';
      for (const button of [cancel, accept]) {
        button.style.cssText = 'border:1px solid rgba(148,163,184,.5);border-radius:9px;padding:10px 18px;font-weight:600;color:#fff;background:#27465b';
      }
      accept.style.background = '#166534';
      let completed = false;
      const finish = (value) => {
        if (completed) return;
        completed = true;
        this.document.removeEventListener('keydown', onKey);
        overlay.remove();
        resolve(value);
      };
      const onKey = (event) => {
        if (event.key === 'Escape') { event.preventDefault(); finish(false); }
        if (event.key === 'Tab') {
          const target = this.document.activeElement === cancel ? accept : cancel;
          event.preventDefault(); target.focus();
        }
      };
      cancel.addEventListener('click', () => finish(false));
      accept.addEventListener('click', () => finish(true));
      overlay.addEventListener('click', (event) => { if (event.target === overlay) finish(false); });
      this.document.addEventListener('keydown', onKey);
      actions.append(cancel, accept);
      dialog.append(title, description, actions);
      overlay.append(dialog);
      this.document.body.append(overlay);
      cancel.focus();
    });
  }

  async performAction(button) {
    const taskId = String(button.dataset.taskId || '');
    const action = String(button.dataset.bgTaskAction || '');
    const label = String(button.dataset.actionLabel || button.textContent || 'acción');
    const key = `${taskId}:${action}`;
    if (!taskId || !action || this.busy.has(key)) return;

    const needsConfirm = button.dataset.confirm === '1';
    if (needsConfirm) {
      const question = action === 'remove_blocked'
        ? '¿Eliminar el JSON del intento bloqueado? Los archivos de Drive y Amazon S3 se conservarán.'
        : action === 'cancel_upload' || (action === 'cancel' && taskId.startsWith('upload-task:'))
        ? '¿Cancelar la subida ahora? Se interrumpirá la transferencia y no se reintentará automáticamente.'
        : action === 'cancel'
        ? '¿Detener esta tarea? El servidor la detendrá en un punto seguro para no dejar una operación a medias.'
        : '¿Quitar esta tarea de la lista? Cuando exista historial de costos se conservará.';
      if (!await this.confirmInOs(question)) return;
    }

    this.busy.add(key);
    button.disabled = true;
    const original = button.textContent;
    button.textContent = 'Procesando…';

    try {
      const task = this.tasks.find((item) => String(item.control_id || item.id || '') === taskId || String(item.id || '') === taskId);
      if (task && String(task.kind || '') === 'upload' && action === 'cancel_upload') {
        const manager = this.window.ArcadeCloudUploadManager;
        if (!manager || typeof manager.cancelUploadTask !== 'function'
            || !manager.cancelUploadTask(String(task.id || ''))) {
          throw new Error('La subida ya no puede cancelarse desde esta pestaña.');
        }
        this.notify('Se canceló la transferencia. Puedes eliminar la tarea de la lista.', 'success');
        await this.refresh();
      } else if (task && String(task.kind || '') === 'upload' && action === 'retry_upload') {
        const manager = this.window.ArcadeCloudUploadManager;
        if (!manager || typeof manager.retryUploadTask !== 'function') {
          throw new Error('El recuperador de subidas no está disponible en esta página.');
        }
        const started = await manager.retryUploadTask(task);
        if (started) {
          // Remove the obsolete failed attempt after a new job is queued.
          // Never remove it when file selection was cancelled or failed.
          this.dismissClientUpload(task);
          const controlId = String(task.control_id || '');
          if (controlId.startsWith('upload-task:')) {
            await this.requestTaskAction(controlId, 'delete');
          }
          this.notify('Subida puesta en cola. Se retiró el intento fallido.', 'success');
          await this.refresh();
        }
      } else if (task?.kind === 'upload' && ['dismiss', 'delete', 'remove_blocked'].includes(action)) {
        const removal = this.removalAction(task);
        if (!removal) throw new Error('La subida aún no se puede eliminar.');
        if (removal.action !== 'dismiss') await this.requestTaskAction(removal.controlId, removal.action);
        this.dismissClientUpload(task);
        this.notify('Registro eliminado.', 'success');
        await this.refresh();
      } else {
        const json = await this.requestTaskAction(taskId, action);
        if (action === 'verify_upload') this.uploadChecks.set(taskId, json.message);
        this.notify(json.message || `${label} solicitada.`, action === 'verify_upload' ? 'info' : 'success', 6000);
        await this.refresh();
      }
    } catch (error) {
      this.notify(error && error.message ? error.message : 'No se pudo ejecutar la acción.', 'danger', 8500);
    } finally {
      this.busy.delete(key);
      if (button.isConnected) {
        button.disabled = false;
        button.textContent = original;
      }
    }
  }

  async requestTaskAction(taskId, action) {
    const body = new URLSearchParams();
    body.set('task_id', String(taskId || ''));
    body.set('task_action', String(action || ''));

    const response = await this.window.fetch(this.endpoint, {
      method: 'POST',
      credentials: 'same-origin',
      cache: 'no-store',
      headers: {
        'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
        'X-Requested-With': 'XMLHttpRequest',
        'X-Drive-CSRF': String(this.window.DRIVE_UPLOAD_CSRF || '')
      },
      body: body.toString()
    });

    const text = await response.text();
    let json = null;
    try { json = JSON.parse(text); } catch (_) {}
    if (!response.ok || !json || json.ok !== true) {
      throw new Error((json && json.error) || text || `HTTP ${response.status}`);
    }
    return json;
  }

  isTerminalTask(task) {
    return ['completed', 'failed', 'cancelled'].includes(this.normalizeStatus(task && task.status));
  }

  removalAction(task) {
    if (!task) return null;
    if (this.isBlockedUpload(task)) return { controlId: task.control_id, action: 'remove_blocked' };
    if (!this.isTerminalTask(task)) return null;

    const actions = Array.isArray(task.actions) ? task.actions : [];
    if (task.kind === 'upload') {
      const controlId = String(task.control_id || '');
      if (!controlId.startsWith('upload-task:')) return { controlId: String(task.id || ''), action: 'dismiss' };
      if (!actions.some(action => action.id === 'delete')) return null;
      return { controlId, action: 'delete' };
    }

    const action = actions.find((item) => ['delete', 'dismiss'].includes(String(item && item.id || '')));
    if (!action) return null;

    return {
      controlId: String(task.control_id || task.id || ''),
      action: String(action.id || '')
    };
  }

  pruneSelection() {
    const removable = new Set(
      this.tasks
        .filter((task) => this.removalAction(task))
        .map((task) => String(task.id || ''))
    );
    Array.from(this.selected).forEach((id) => {
      if (!removable.has(id)) this.selected.delete(id);
    });
  }

  selectedTasks() {
    return this.tasks.filter((task) => this.selected.has(String(task.id || '')) && this.removalAction(task));
  }

  visibleRemovableTasks() {
    return this.tasks.filter((task) => this.matchesFilter(task) && this.removalAction(task));
  }

  selectVisibleTerminalTasks(selected) {
    this.visibleRemovableTasks().forEach((task) => {
      const id = String(task.id || '');
      if (!id) return;
      if (selected) this.selected.add(id);
      else this.selected.delete(id);
    });
    this.render();
  }

  renderBulkControls() {
    const panel = this.document.getElementById('backgroundTaskPanel');
    if (!panel) return;

    const selectedTasks = this.selectedTasks();
    const removeButton = panel.querySelector('[data-bg-task-remove-selected]');
    if (removeButton) {
      removeButton.disabled = this.bulkBusy || selectedTasks.length === 0;
      removeButton.textContent = selectedTasks.length
        ? `Eliminar seleccionadas (${selectedTasks.length})`
        : 'Eliminar seleccionadas';
    }

    const cleanButton = panel.querySelector('[data-bg-task-clean-terminal]');
    if (cleanButton) {
      cleanButton.disabled = this.bulkBusy || !this.tasks.some((task) => this.isTerminalTask(task) && this.removalAction(task));
      cleanButton.textContent = this.bulkBusy ? 'Limpiando…' : 'Limpiar tareas finalizadas';
    }

    const blockedButton = panel.querySelector('[data-bg-task-clean-blocked]');
    if (blockedButton) blockedButton.disabled = this.bulkBusy || !this.tasks.some(task => this.isBlockedUpload(task));
    const visible = this.visibleRemovableTasks();
    const selectVisible = panel.querySelector('[data-bg-task-select-visible]');
    if (selectVisible) {
      const selectedVisible = visible.filter((task) => this.selected.has(String(task.id || ''))).length;
      selectVisible.checked = visible.length > 0 && selectedVisible === visible.length;
      selectVisible.indeterminate = selectedVisible > 0 && selectedVisible < visible.length;
      selectVisible.disabled = visible.length === 0 || this.bulkBusy;
    }
  }

  async removeSelectedTasks() {
    const tasks = this.selectedTasks();
    if (!tasks.length || this.bulkBusy) return;
    if (!await this.confirmInOs(`¿Eliminar ${tasks.length} registro(s) de tareas? Los archivos almacenados se conservarán.`)) return;
    await this.bulkRemoveTasks(tasks);
  }

  isBlockedUpload(task) {
    return String(task?.control_id || '').startsWith('upload-task:')
      && (task.actions || []).some(action => action.id === 'remove_blocked');
  }

  async cleanupBlockedTasks() {
    if (this.bulkBusy) return;
    const tasks = this.tasks.filter(task => this.isBlockedUpload(task));
    if (!tasks.length) return;
    if (!await this.confirmInOs(`¿Eliminar ${tasks.length} registro(s) de subida bloqueada del servidor? Se conservarán los archivos almacenados.`)) return;
    if (this.bulkBusy) return;
    await this.bulkRemoveTasks(tasks);
  }

  async cleanupTerminalTasks() {
    if (this.bulkBusy) return;
    const tasks = this.tasks.filter((task) => this.isTerminalTask(task) && this.removalAction(task));
    if (!tasks.length) {
      this.notify('No hay tareas terminadas o fallidas para limpiar.', 'info', 4500);
      return;
    }
    if (!await this.confirmInOs(`¿Limpiar ${tasks.length} tarea(s) terminada(s), fallida(s) o cancelada(s)?`)) return;
    await this.bulkRemoveTasks(tasks);
  }

  async bulkRemoveTasks(tasks) {
    this.bulkBusy = true;
    this.renderBulkControls();

    let removed = 0;
    let failed = 0;
    const pending = Array.from(tasks);

    for (let offset = 0; offset < pending.length; offset += 5) {
      const batch = pending.slice(offset, offset + 5);
      const results = await Promise.allSettled(batch.map(async (task) => {
        const removal = this.removalAction(task);
        if (!removal) throw new Error('La tarea ya no se puede eliminar.');

        if (String(task.kind || '') === 'upload') {
          // El registro del servidor debe eliminarse también: si solo se
          // descarta el snapshot local, reaparece en la siguiente consulta.
          if (removal.action !== 'dismiss') {
            await this.requestTaskAction(removal.controlId, removal.action);
            this.dismissClientUpload(task);
          } else if (!this.dismissClientUpload(task)) {
            throw new Error('No se pudo quitar la subida del centro.');
          }
          return;
        }

        await this.requestTaskAction(removal.controlId, removal.action);
      }));

      results.forEach((result) => {
        if (result.status === 'fulfilled') removed += 1;
        else failed += 1;
      });
    }

    tasks.forEach((task) => this.selected.delete(String(task.id || '')));
    this.bulkBusy = false;

    try {
      await this.refresh();
    } catch (_) {
      this.mergeClientTasks();
      this.render();
    }

    if (failed > 0) {
      this.notify(`Se eliminaron ${removed} tarea(s); ${failed} no pudieron eliminarse.`, 'warning', 8500);
    } else {
      this.notify(`Se limpiaron ${removed} tarea(s).`, 'success', 6000);
    }
  }

  dismissClientUpload(task) {
    const manager = this.window.ArcadeCloudUploadManager;
    if (!manager || typeof manager.dismissTask !== 'function') return false;
    return manager.dismissTask(String(task && task.id || ''));
  }

  notifyTransitions(previous) {
    this.tasks.forEach((task) => {
      const id = String(task.id || '');
      const before = previous.get(id);
      const now = String(task.status || '');
      if ((!before && !this.pendingSegments.has(id)) || before === now) return;
      if (['completed', 'failed', 'cancelled'].includes(now)) this.pendingSegments.delete(id);
      if (now === 'completed') {
        this.notify(`Tarea terminada: ${task.title || task.category || 'Tarea'}.`, 'success', 6500);
        this.refreshDriveIfRelevant(task);
      } else if (now === 'recovery_required') {
        this.notify('Trabajo ZIP requiere recuperación; no reintentar automáticamente.', 'danger', 8500);
      } else if (now === 'failed') {
        this.notify(`Tarea con error: ${task.title || task.category || 'Tarea'}.`, 'danger', 8500);
      } else if (now === 'cancelled') {
        this.notify(`Tarea detenida: ${task.title || task.category || 'Tarea'}.`, 'info', 6000);
      }
    });
  }

  async refreshDriveIfRelevant(task) {
    const kind = String(task && task.kind || '');
    if (!['media', 'transcribe'].includes(kind)) return;

    const meta = task.metadata || {};
    const route = String(meta.output_route || '');
    this.document.dispatchEvent(new CustomEvent('drive:storage-changed', {
      detail: { source: 'background-task', task, route, showNewest: meta.show_newest === true }
    }));

    if (this.window.ArcadeCloudDesktop) return;

    if (this.document.visibilityState !== 'visible') return;
    if (typeof this.window.rutaActual === 'undefined' && typeof this.window.DRIVE_INITIAL_ROUTE === 'undefined') {
      return;
    }

    const expectedRoute = this.normalizeRoute(meta.output_route || '');
    const rawCurrentRoute = typeof this.window.rutaActual !== 'undefined'
      ? this.window.rutaActual
      : (this.window.DRIVE_INITIAL_ROUTE || '');
    const currentRoute = this.normalizeRoute(rawCurrentRoute);
    if (expectedRoute !== currentRoute) return;

    // No recargar la página completa al terminar trabajos multimedia.
    // El Drive ya dispone de un refresco AJAX del bloque de archivos que
    // conserva ruta, página, filtros y el estado del Centro de Tareas.
    if (typeof this.window.actualizarBloqueArchivos !== 'function') {
      if (this.window.console) {
        this.window.console.warn(
          '[background-tasks] actualizarBloqueArchivos no está disponible; se conserva la página sin recargar.'
        );
      }
      return;
    }

    const refreshBlock = async () => {
      try {
        let context = {};
        if (typeof this.window.getBloqueArchivosContext === 'function') {
          const current = this.window.getBloqueArchivosContext();
          if (current && typeof current === 'object') {
            context = Object.assign({}, current);
          }
        }

        if (!context.ruta && rawCurrentRoute) context.ruta = String(rawCurrentRoute);
        if (!context.pagina) context.pagina = 1;

        await this.window.actualizarBloqueArchivos(context);
      } catch (error) {
        if (this.window.console) {
          this.window.console.warn(
            '[background-tasks] no se pudo refrescar el bloque de archivos:',
            error
          );
        }
      }
    };

    const openModal = this.document.querySelector('.modal.show');
    if (openModal && this.window.jQuery) {
      this.window.jQuery(openModal).one('hidden.bs.modal', () => {
        this.window.setTimeout(() => { void refreshBlock(); }, 150);
      });
      return;
    }

    await refreshBlock();
  }

  normalizeRoute(value) {
    return String(value || '')
      .replace(/\\/g, '/')
      .replace(/^\/+/, '')
      .replace(/\/{2,}/g, '/')
      .replace(/\/$/, '');
  }

  render() {
    this.ensureUi();
    const button = this.document.getElementById('osTaskCenterButton') || this.document.getElementById('backgroundTaskButton');
    const panel = this.document.getElementById('backgroundTaskPanel');
    if (!button || !panel) return;

    const active = Number(this.summary && this.summary.active || 0);
    const count = button.querySelector('.bg-task-count, .os-task-center-count');
    if (count) count.textContent = String(active);
    button.setAttribute('aria-expanded', this.open ? 'true' : 'false');
    panel.classList.toggle('bg-task-open', this.open);

    const filter = panel.querySelector('.bg-task-filter');
    if (filter && filter.value !== this.filter) filter.value = this.filter;

    const summary = panel.querySelector('.bg-task-summary');
    if (summary) {
      summary.innerHTML = [
        `Activas: ${active}`,
        `En cola: ${Number(this.summary.queued || 0)}`,
        `Procesando: ${Number(this.summary.running || 0)}`,
        `Deteniendo: ${Number(this.summary.stopping || 0)}`,
        `Terminadas: ${Number(this.summary.completed_recent || 0)}`,
        `Fallidas: ${Number(this.summary.failed || 0)}`,
        `Canceladas: ${Number(this.summary.cancelled_recent || 0)}`
      ].map((text) => `<span>${this.escapeHtml(text)}</span>`).join('');
    }

    const activeTasks = this.tasks.filter((task) =>
      ['queued', 'pending', 'running', 'stopping'].includes(this.normalizeStatus(task.status))
    );
    this.renderTaskbarProgress(button, activeTasks);

    const activeHost = panel.querySelector('[data-bg-task-active]');
    const pinActiveForFilter = ['all', 'active', 'running', 'queued'].includes(this.filter);
    const pinnedActive = activeTasks.filter((task) => this.filter === 'all' || this.matchesFilter(task)).slice(0, 8);
    if (activeHost) {
      const showPinnedActive = pinActiveForFilter && pinnedActive.length > 0;
      activeHost.hidden = !showPinnedActive;
      activeHost.innerHTML = showPinnedActive ? this.activeTasksHtml(pinnedActive) : '';
    }

    const visibleTasks = (Array.isArray(this.tasks) ? this.tasks : []).filter((task) => {
      if (!task || typeof task !== 'object') return false;
      if (!this.matchesFilter(task)) return false;
      if (pinActiveForFilter && pinnedActive.includes(task)) return false;
      return true;
    });
    const list = panel.querySelector('.bg-task-list');
    if (list) {
      const pinnedVisible = activeHost && !activeHost.hidden;
      list.innerHTML = pinnedVisible && !visibleTasks.length ? '' : this.taskListHtml(visibleTasks);
    }

    const warning = panel.querySelector('.bg-task-warning');
    const errors = this.sourceErrors && typeof this.sourceErrors === 'object'
      ? Object.entries(this.sourceErrors)
      : [];
    if (warning) {
      if (errors.length) {
        warning.style.display = 'block';
        warning.textContent = 'Alguna fuente de tareas no pudo consultarse; las demás siguen disponibles.';
      } else {
        warning.style.display = 'none';
        warning.textContent = '';
      }
    }

    this.renderBulkControls();
  }

  renderTaskbarProgress(button, activeTasks) {
    if (!button) return;
    const host = button.querySelector('.os-task-center-progress');
    const bar = host?.querySelector('i');
    const running = activeTasks.find((task) => this.normalizeStatus(task.status) === 'running') || activeTasks[0] || null;

    button.classList.toggle('is-live-running', Boolean(running));
    if (!running) {
      button.classList.remove('has-live-progress');
      if (bar) bar.style.width = '0%';
      button.title = 'Tareas en segundo plano';
      return;
    }

    const numeric = running.progress == null ? NaN : Number(running.progress);
    const hasNumeric = Number.isFinite(numeric);
    const pct = hasNumeric ? Math.max(0, Math.min(100, Math.round(numeric))) : 0;
    button.classList.toggle('has-live-progress', hasNumeric);
    if (bar) bar.style.width = hasNumeric ? pct + '%' : '0%';

    const title = String(running.title || running.category || 'Tarea');
    const status = hasNumeric ? pct + '%' : this.statusLabel(this.normalizeStatus(running.status));
    button.title = 'Tareas · ' + title + ' · ' + status;
  }

  matchesFilter(task) {
    const status = this.normalizeStatus(task.status);
    if (this.filter === 'all') return true;
    if (this.filter === 'server-json') return task.record?.type === 'server_json';
    if (this.filter === 'stale') return task.kind === 'upload' && Boolean(task.stale);
    if (this.filter === 'active') return ['queued', 'pending', 'running', 'stopping'].includes(status);
    if (this.filter === 'queued') return ['queued', 'pending'].includes(status);
    if (this.filter === 'running') return ['running', 'stopping'].includes(status);
    if (this.filter === 'completed') return status === 'completed';
    if (this.filter === 'failed') return ['failed','recovery_required'].includes(status);
    if (this.filter === 'cancelled') return status === 'cancelled';
    return true;
  }

  activeTasksHtml(tasks) {
    const count = tasks.length;
    return `
      <div class="bg-task-active-title">
        <span>${tasks.some(task => task.stale) ? 'Tareas activas registradas' : 'En ejecución ahora'}</span>
        <span>${count} tarea${count === 1 ? '' : 's'} activa${count === 1 ? '' : 's'}</span>
      </div>
      ${tasks.map((task) => this.activeTaskHtml(task)).join('')}
    `;
  }

  activeTaskHtml(task) {
    const status = this.normalizeStatus(task.status);
    const meta = task.metadata && typeof task.metadata === 'object' ? task.metadata : {};
    const pieces = [];
    const total = Number(meta.items || 0);
    const processed = Number(meta.processed_items || 0);

    if (task.kind === 'move' && total > 0) {
      pieces.push(`${processed} de ${total} elementos`);
    } else if (task.kind === 'folder-textract' && total > 0) {
      pieces.push(`${processed} de ${total} hojas`);
    } else if (task.kind === 'upload' && Number(meta.bytes_total || 0) > 0) {
      const bytesTotal = Number(meta.bytes_total || 0);
      const bytesUploaded = Math.max(0, Number(meta.bytes_uploaded || 0));
      pieces.push(bytesUploaded > 0
        ? 'Subido: ' + this.formatBytes(bytesUploaded) + ' de ' + this.formatBytes(bytesTotal)
        : 'Tamaño: ' + this.formatBytes(bytesTotal));
      if (Number(meta.speed_bps || 0) > 0) pieces.push('Velocidad: ' + this.formatBytes(Number(meta.speed_bps)) + '/s');
      if (Number(meta.eta_seconds || 0) > 0) pieces.push('Restante: ' + this.duration(Number(meta.eta_seconds) * 1000));
      if (Number(meta.part_number || 0) > 0 && Number(meta.parts_total || 0) > 0) {
        pieces.push('Parte: ' + Number(meta.part_number) + ' / ' + Number(meta.parts_total));
      }
    }

    if (meta.current_file) pieces.push(String(meta.current_file));
    if (meta.destination) pieces.push('Destino: ' + String(meta.destination));

    const startedMs = Date.parse(task.created_at || '');
    if (Number.isFinite(startedMs) && startedMs <= Date.now()) {
      pieces.push('Tiempo: ' + this.duration(Date.now() - startedMs));
    }

    const progress = this.progressInfo(task, status, meta);
    const numericProgress = Number(task.progress);
    const progressLabel = task.progress != null && Number.isFinite(numericProgress)
      ? Math.max(0, Math.min(100, Math.round(numericProgress))) + '%'
      : this.statusLabel(status);

    return `
      <article class="bg-task-active-card">
        <div class="bg-task-active-head">
          <div class="bg-task-active-name">
            <strong>${this.escapeHtml(task.title || task.category || 'Tarea')}</strong>
            <small>${this.escapeHtml(task.service || '')}${task.provider ? ' · ' + this.escapeHtml(task.provider) : ''}</small>
          </div>
          <span class="bg-task-badge bg-task-${status}">${this.escapeHtml(progressLabel)}</span>
        </div>
        <div class="bg-task-active-detail">${this.escapeHtml(task.detail || 'Procesando…')}</div>
        <div class="bg-task-active-meta">${pieces.map((item) => `<span>${this.escapeHtml(item)}</span>`).join('')}</div>
        <div class="bg-task-progress ${progress.cssClass}"><span style="${progress.widthStyle}"></span></div>
        ${this.recordHtml(task)}
        ${this.taskActionsHtml(task)}
      </article>
    `;
  }

  uploadCancelAction(task) {
    if (task.kind !== 'upload') return null;
    const persisted = task.actions?.find((action) => action.id === 'cancel');
    if (persisted) return persisted;
    const manager = this.window.ArcadeCloudUploadManager;
    const local = manager?.tasks?.get?.(String(task.id || ''));
    if (!local ||
        !['queued', 'pending', 'running'].includes(String(local.status || '')) ||
        Number(local.progress || 0) >= 96) return null;
    return { id: 'cancel_upload', label: 'Cancelar subida', tone: 'danger', confirm: true };
  }

  taskListHtml(tasks) {
    const rows = Array.isArray(tasks) ? tasks.filter((task) => task && typeof task === 'object') : [];
    if (!rows.length) {
      return '<div class="bg-task-empty">No hay tareas para este filtro.</div>';
    }

    const cards = rows.map((task, index) => this.safeTaskHtml(task, index));
    return `
      <div class="bg-task-list-count">Mostrando ${cards.length} tarea${cards.length === 1 ? '' : 's'}</div>
      ${cards.join('')}
    `;
  }

  safeTaskHtml(task, index = 0) {
    try {
      return this.taskHtml(task);
    } catch (error) {
      if (this.window.console) {
        this.window.console.warn('[background-tasks] no se pudo renderizar una tarea:', error, task);
      }

      const status = this.normalizeStatus(task && task.status);
      const id = String(task && task.id || `tarea-${index + 1}`);
      const title = String(task && (task.title || task.category || task.kind) || 'Tarea');
      const detail = String(task && task.detail || 'El estado existe, pero alguno de sus datos no pudo mostrarse.');

      return `
        <article class="bg-task-item bg-task-item-fallback">
          <div class="bg-task-row">
            <div>
              <div class="bg-task-kind">TAREA</div>
              <div class="bg-task-title">${this.escapeHtml(title)}</div>
              <div class="bg-task-service">${this.escapeHtml(id)}</div>
            </div>
            <span class="bg-task-badge bg-task-${status}">${this.escapeHtml(this.statusLabel(status))}</span>
          </div>
          <div class="bg-task-detail">${this.escapeHtml(detail)}</div>
        </article>
      `;
    }
  }

  taskHtml(task) {
    const status = this.normalizeStatus(task.status);
    const label = this.statusLabel(status);
    const meta = task.metadata && typeof task.metadata === 'object' ? task.metadata : {};
    const details = [];

    const created = this.formatDate(task.created_at);
    const updated = this.formatDate(task.updated_at);
    if (created) details.push(`Inicio: ${created}`);
    if (updated && updated !== created) details.push(`Actualizado: ${updated}`);

    const startedMs = Date.parse(task.created_at || '');
    const endedMs = ['completed', 'failed', 'cancelled'].includes(status)
      ? Date.parse(task.completed_at || task.updated_at || '')
      : Date.now();
    if (Number.isFinite(startedMs) && Number.isFinite(endedMs) && endedMs >= startedMs) {
      details.push(`Tiempo: ${this.duration(endedMs - startedMs)}`);
    }

    if (task.kind === 'sync') {
      if (Number(meta.batch || 0) > 0) details.push(`Lote: ${Number(meta.batch)}`);
      if (Number(meta.files || 0) > 0) details.push(`Archivos: ${Number(meta.files)}`);
      if (Number(meta.folders || 0) > 0) details.push(`Carpetas: ${Number(meta.folders)}`);
    }
    if (task.kind === 'zip') {
      if (task.progress == null) return { cssClass: 'indeterminate', widthStyle: '' };
      const pct = Math.max(0, Math.min(99, Number(task.progress) || 0));
      return { cssClass: 'determinate', widthStyle: `width:${pct}%` };
    }

    if (task.kind === 'move') {
      if (Number(meta.items || 0) > 0) details.push(`Elementos: ${Number(meta.items)}`);
      if (Number(meta.processed_items || 0) > 0) details.push(`Procesados: ${Number(meta.processed_items)}`);
      if (meta.destination) details.push(`Destino: ${String(meta.destination)}`);
    }
    if (task.kind === 'folder-textract') {
      const total = Number(meta.items || 0);
      const processed = Number(meta.processed_items || 0);
      if (total > 0) details.push(`Hojas: ${processed} / ${total}`);
      if (meta.current_file && status === 'running') details.push(`Archivo: ${String(meta.current_file)}`);
      if (meta.output_name && status === 'completed') details.push(`Resultado: ${String(meta.output_name)}`);
    }
    if (task.kind === 'upload') {
      if (meta.destination) details.push(`Destino: ${String(meta.destination)}`);
      if (Number(meta.bytes_total || 0) > 0) {
        const bytesTotal = Number(meta.bytes_total || 0);
        const bytesUploaded = Math.max(0, Number(meta.bytes_uploaded || 0));
        details.push(bytesUploaded > 0
          ? `Transferido: ${this.formatBytes(bytesUploaded)} / ${this.formatBytes(bytesTotal)}`
          : `Tamaño: ${this.formatBytes(bytesTotal)}`);
      }
      if (Number(meta.speed_bps || 0) > 0) details.push(`Velocidad: ${this.formatBytes(Number(meta.speed_bps))}/s`);
      if (Number(meta.eta_seconds || 0) > 0) details.push(`Restante: ${this.duration(Number(meta.eta_seconds) * 1000)}`);
      if (Number(meta.part_number || 0) > 0 && Number(meta.parts_total || 0) > 0) {
        details.push(`Parte: ${Number(meta.part_number)} / ${Number(meta.parts_total)}`);
      }
      if (meta.source) details.push(`Origen: ${String(meta.source)}`);
    }
    if (task.kind === 'polly') {
      if (meta.engine) details.push(`Motor: ${String(meta.engine)}`);
      if (Number(meta.characters || 0) > 0) details.push(`Caracteres: ${Number(meta.characters)}`);
    }
    if (task.kind === 'transcribe' && Number(meta.billable_seconds || 0) > 0) {
      details.push(`Facturable: ${Number(meta.billable_seconds)} s`);
    }

    if (task.estimated_cost !== null && task.estimated_cost !== undefined) {
      details.push(`Costo: ${this.money(task.estimated_cost, task.currency || 'USD')}`);
    } else if (['queued', 'running', 'pending', 'stopping'].includes(status) && ['polly', 'transcribe'].includes(String(task.kind))) {
      details.push('Costo: pendiente');
    }

    const progress = this.progressInfo(task, status, meta);
    const selectable = Boolean(this.removalAction(task));
    const taskId = String(task.id || '');
    const checked = selectable && this.selected.has(taskId) ? ' checked' : '';
    const selectorHtml = selectable
      ? `<label class="bg-task-item-select" title="Seleccionar para limpiar"><input type="checkbox" data-bg-task-select="${this.escapeHtml(taskId)}"${checked}></label>`
      : '';

    return `
      <article class="bg-task-item">
        <div class="bg-task-row">
          <div class="bg-task-title-wrap">
            ${selectorHtml}
            <div>
              <div class="bg-task-kind">${this.escapeHtml(task.category || task.kind || 'Tarea')}</div>
              <div class="bg-task-title">${this.escapeHtml(task.title || 'Tarea')}</div>
              <div class="bg-task-service">${this.escapeHtml(task.service || '')}${task.provider ? ' · ' + this.escapeHtml(task.provider) : ''}</div>
            </div>
          </div>
          <span class="bg-task-badge bg-task-${status}">${this.escapeHtml(label)}</span>
        </div>
        <div class="bg-task-detail">${this.escapeHtml(task.detail || '')}</div>
        ${status === 'failed' && task.kind === 'media' ? '<button type="button" class="bg-task-action muted" data-bg-copy-diagnostic>Copiar diagnóstico</button>' : ''}
        <div class="bg-task-meta">${details.map((item) => `<span>${this.escapeHtml(item)}</span>`).join('')}</div>
        <div class="bg-task-progress ${progress.cssClass}"><span style="${progress.widthStyle}"></span></div>
        ${this.recordHtml(task)}
        ${this.taskActionsHtml(task)}
      </article>
    `;
  }

  recordHtml(task) {
    const record = task.record || {};
    const pieces = [];
    if (record.type === 'server_json') {
      const kind = ['transfer_status', 'upload_status'].includes(record.role) ? 'JSON de seguimiento de subida' : 'JSON del servidor';
      pieces.push(kind + ' · ' + record.file);
      if (record.directory) pieces.push('Directorio: ' + record.directory);
      if (record.role === 'transfer_status') pieces.push('La transferencia depende del navegador.');
    } else if (record.type === 'database') {
      pieces.push('Registro en base de datos del servidor');
    } else if (record.type === 'browser') {
      pieces.push('Estado del navegador · sin JSON confirmado');
    }
    if (task.stale && task.updated_at) pieces.push('Última señal: ' + this.formatDate(task.updated_at));
    const result = this.uploadChecks.get(task.control_id);
    if (result) pieces.push(result);
    return pieces.length
      ? `<div class="bg-task-meta">${pieces.map(item => `<span style="overflow-wrap:anywhere">${this.escapeHtml(item)}</span>`).join('')}</div>`
      : '';
  }

  taskActionsHtml(task) {
    const actions = Array.isArray(task.actions) ? [...task.actions] : [];
    const cancel = this.uploadCancelAction(task);
    if (cancel && !actions.some(action => action.id === cancel.id)) actions.push(cancel);
    return actions.length
      ? `<div class="bg-task-actions">${actions.map(action => this.actionHtml(task, action)).join('')}</div>`
      : '';
  }

  actionHtml(task, action) {
    const controlId = String(task.control_id || task.id || '');
    const id = String(action && action.id || '');
    const label = String(action && action.label || id || 'Acción');
    const tone = ['primary', 'danger', 'muted'].includes(String(action && action.tone))
      ? String(action.tone)
      : 'muted';
    const confirm = action && action.confirm ? '1' : '0';
    const key = `${controlId}:${id}`;
    const disabled = this.busy.has(key) ? ' disabled' : '';

    return `<button type="button" class="bg-task-action ${tone}" data-bg-task-action="${this.escapeHtml(id)}" data-task-id="${this.escapeHtml(controlId)}" data-action-label="${this.escapeHtml(label)}" data-confirm="${confirm}"${disabled}>${this.escapeHtml(label)}</button>`;
  }

  progressInfo(task, status, meta) {
    if (status === 'completed') return { cssClass: 'completed', widthStyle: 'width:100%' };
    if (status === 'recovery_required') return { cssClass: 'failed', widthStyle: 'width:0%' };
    if (status === 'failed') return { cssClass: 'failed', widthStyle: 'width:100%' };
    if (status === 'cancelled') return { cssClass: 'cancelled', widthStyle: 'width:100%' };
    if (status === 'stopping') return { cssClass: 'stopping', widthStyle: '' };
    if (status === 'queued' || status === 'pending') return { cssClass: 'queued', widthStyle: '' };

    if (task.kind === 'move') {
      const total = Number(meta.items || 0);
      const processed = Number(meta.processed_items || 0);
      if (total > 0 && processed >= 0) {
        const pct = Math.max(1, Math.min(99, Math.round((processed / total) * 100)));
        return { cssClass: 'determinate', widthStyle: `width:${pct}%` };
      }
    }

    if (task.kind === 'folder-textract') {
      const total = Number(meta.items || 0);
      const processed = Number(meta.processed_items || 0);
      if (total > 0) {
        const pct = Math.max(1, Math.min(99, Math.round((processed / total) * 100)));
        return { cssClass: 'determinate', widthStyle: `width:${pct}%` };
      }
    }

    if (task.kind === 'upload' && task.progress != null && Number.isFinite(Number(task.progress))) {
      const pct = Math.max(1, Math.min(99, Math.round(Number(task.progress))));
      return { cssClass: 'determinate', widthStyle: `width:${pct}%` };
    }

    const numericProgress = Number(task.progress);
    if (task.progress != null && Number.isFinite(numericProgress)) {
      const pct = Math.max(1, Math.min(99, Math.round(numericProgress)));
      return { cssClass: 'determinate', widthStyle: `width:${pct}%` };
    }

    return { cssClass: 'indeterminate', widthStyle: '' };
  }

  normalizeStatus(value) {
    const status = String(value || '').toLowerCase();
    return ['queued', 'running', 'completed', 'failed', 'pending', 'stopping', 'cancelled','recovery_required'].includes(status)
      ? status
      : 'pending';
  }

  statusLabel(status) {
    return {
      queued: 'EN COLA',
      running: 'PROCESANDO',
      completed: 'TERMINADA',
      failed: 'FALLÓ',
      recovery_required: 'REQUIERE RECUPERACIÓN',
      pending: 'PENDIENTE',
      stopping: 'DETENIENDO',
      cancelled: 'CANCELADA'
    }[status] || 'PENDIENTE';
  }

  duration(ms) {
    const totalSeconds = Math.max(0, Math.floor(Number(ms || 0) / 1000));
    const days = Math.floor(totalSeconds / 86400);
    const hours = Math.floor((totalSeconds % 86400) / 3600);
    const minutes = Math.floor((totalSeconds % 3600) / 60);
    const seconds = totalSeconds % 60;

    if (days > 0) return `${days}d ${hours}h`;
    if (hours > 0) return `${hours}h ${minutes}m`;
    if (minutes > 0) return `${minutes}m ${seconds}s`;
    return `${seconds}s`;
  }

  formatDate(value) {
    if (!value) return '';
    const raw = String(value);
    const normalized = raw.includes('T') ? raw : raw.replace(' ', 'T') + 'Z';
    const date = new Date(normalized);
    if (Number.isNaN(date.getTime())) return raw;
    try {
      return new Intl.DateTimeFormat(undefined, {
        day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit'
      }).format(date);
    } catch (_) {
      return date.toLocaleString();
    }
  }

  formatBytes(bytes) {
    const value = Number(bytes || 0);
    if (!Number.isFinite(value) || value <= 0) return '0 B';
    const units = ['B', 'KB', 'MB', 'GB', 'TB'];
    const index = Math.min(units.length - 1, Math.floor(Math.log(value) / Math.log(1024)));
    return (value / Math.pow(1024, index)).toFixed(index === 0 ? 0 : 1) + ' ' + units[index];
  }

  money(value, currency) {
    const amount = Number(value);
    if (!Number.isFinite(amount)) return '';
    try {
      return new Intl.NumberFormat(undefined, {
        style: 'currency', currency: String(currency || 'USD'), maximumFractionDigits: 4
      }).format(amount);
    } catch (_) {
      return `${String(currency || 'USD')} ${amount.toFixed(4)}`;
    }
  }

  notify(message, type = 'info', timeout = 5500) {
    if (this.window.DriveMoveTasks && typeof this.window.DriveMoveTasks.notify === 'function') {
      this.window.DriveMoveTasks.notify(message, type, timeout);
      return;
    }
    if (this.window.ArcadeCloudOsShell && typeof this.window.ArcadeCloudOsShell.notify === 'function') {
      this.window.ArcadeCloudOsShell.notify(message, type, timeout);
      return;
    }
    if (this.window.console) this.window.console.log(`[Tareas/${type}] ${message}`);
  }

  escapeHtml(value) {
    return String(value == null ? '' : value)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#039;');
  }

  static boot(win = window, doc = document) {
    if (win.BackgroundTaskCenter instanceof BackgroundTaskCenter) return win.BackgroundTaskCenter;
    const instance = new BackgroundTaskCenter(win, doc).init();
    win.BackgroundTaskCenter = instance;
    return instance;
  }
}

BackgroundTaskCenter.boot();
