class ArcadeCloudOsNodeMonitor {
  constructor(win, doc) {
    this.window = win; this.document = doc; this.config = win.ARCADECLOUD_OS_NODE || {};
    this.endpoint = String(this.config.endpoint || 'node-status.php'); this.busy = false;
    this.node = {}; this.pollTimer = null; this.countdownTimer = null; this.zeroConfirmed = false; this.mysqlSnapshot = null; this.lastPeerRefresh = 0;
    this.resourceHistory = { cpu: [], memory: [], network: [], disk: [] };
    this.previousNetworkSample = null;
  }

  init() {
    this.document.addEventListener('click', (event) => {
      const target = event.target instanceof Element ? event.target : null; if (!target) return;
      if (target.closest('[data-window-open="nodeWindow"]')) this.window.setTimeout(() => this.startPolling(), 30);
      const healthButton = target.closest('#osNodeHealthButton');
      if (healthButton) { event.preventDefault(); this.toggleTaskbarPopover(); }
      if (target.closest('[data-node-health-close]')) { event.preventDefault(); this.hideTaskbarPopover(); }
      if (target.closest('#nodeWindow [data-window-close]')) this.stopPolling();
      const broom = target.closest('[data-node-memory-clear]'); if (broom) { event.preventDefault(); this.openMaintenanceModal(false); }
      const disk = target.closest('[data-node-disk-clean]'); if (disk) { event.preventDefault(); this.openMaintenanceModal(true); }
      const memorySubmit = target.closest('[data-node-memory-submit]'); if (memorySubmit) { event.preventDefault(); this.queueMaintenance('memory-clear'); }
      const diskSubmit = target.closest('[data-node-disk-submit]'); if (diskSubmit) { event.preventDefault(); this.queueMaintenance('disk-clean'); }
      const refresh = target.closest('[data-node-refresh]'); if (refresh) { event.preventDefault(); this.refresh(); }
      const serviceAction = target.closest('[data-node-service-action]'); if (serviceAction) { event.preventDefault(); this.controlService(serviceAction); }
      const backup = target.closest('[data-node-db-backup]'); if (backup) { event.preventDefault(); this.openDatabaseBackupConfirm(); }
      const backupContinue = target.closest('[data-node-db-backup-continue]'); if (backupContinue) { event.preventDefault(); this.openDatabaseBackupPassword(); }
    });
    this.document.addEventListener('submit', (event) => { const form = event.target instanceof Element ? event.target.closest('[data-node-db-backup-form]') : null; if (form) { event.preventDefault(); this.createDatabaseBackup(form); } });
    this.document.addEventListener('arcadeos:window-opened', (event) => { if (event.detail?.app === 'node') this.startPolling(); });
    this.document.addEventListener('arcadeos:window-closed', (event) => { if (event.detail?.app === 'node') this.stopPolling(); });
    const nodeWindow = this.document.getElementById('nodeWindow');
    if (nodeWindow && typeof this.window.MutationObserver === 'function') {
      this.visibilityObserver = new this.window.MutationObserver(() => {
        if (this.isOpen()) this.startPolling(); else this.stopPolling();
      });
      this.visibilityObserver.observe(nodeWindow, { attributes: true, attributeFilter: ['class', 'data-minimized'] });
    }
    if (this.isOpen()) this.startPolling();
    return this;
  }

  isOpen() { const el = this.document.getElementById('nodeWindow'); return Boolean(el?.classList.contains('is-open') && el.dataset.minimized !== '1'); }
  startPolling() { if (!this.isOpen() || this.pollTimer !== null) return; this.refresh(); this.pollTimer = this.window.setInterval(() => { if (this.isOpen()) this.refresh(); else this.stopPolling(); }, 60000); }
  stopPolling() { if (this.pollTimer) this.window.clearInterval(this.pollTimer); this.pollTimer = null; if (this.countdownTimer) this.window.clearInterval(this.countdownTimer); this.countdownTimer = null; }

  async refresh() {
    if (!this.isOpen() || this.busy) return; this.busy = true; const windowEl = this.document.getElementById('nodeWindow'); windowEl?.classList.add('is-node-loading');
    try {
      const url = new URL(this.endpoint, this.window.location.href); url.searchParams.set('_', String(Date.now()));
      const response = await this.window.fetch(url.toString(), { credentials: 'same-origin', cache: 'no-store', headers: { 'X-Requested-With': 'XMLHttpRequest' } });
      const data = await response.json(); if (!response.ok || data?.ok !== true) throw new Error(data?.error || 'No se pudo actualizar Mi nodo.');
      if (data?.scope !== 'local') throw new Error('Mi nodo rechazó una respuesta fuera del servidor local.');
      if (!this.isOpen()) return;
      this.node = data.local || data.node || {}; this.zeroConfirmed = false;
      this.renderLegacy(this.node);
      this.renderOperatingNode(this.node);
      this.renderSelected();
      this.renderTaskbarStatus(this.node);
      this.updateResourceHistory(this.node);
      if (this.config.superadmin === true) this.refreshFederationIndicator();
    } catch (error) {
      this.renderTaskbarUnavailable(error?.message || 'No se pudo actualizar Mi nodo.');
      this.notify(error?.message || 'No se pudo actualizar Mi nodo.', 'warning');
    }
    finally { this.busy = false; windowEl?.classList.remove('is-node-loading'); }
  }

  renderLegacy(node) {
    const resources = node.resources || {};
    const memory = resources.memory || {}, disk = resources.disk || {}, swap = resources.swap || {};
    const load = resources.load_average ?? node.load_average;
    const used = disk.used ?? node.disk_used;
    const usedPercent = disk.used_percent ?? node.disk_used_percent;
    const values = {
      instance_type: node.identity?.instance_type || node.instance_type || '—',
      vcpu: resources.vcpu ?? node.vcpu ?? '—',
      memory_total: memory.total ?? node.memory_total ?? '—',
      memory_available: memory.available ?? node.memory_available ?? '—',
      disk_total: disk.total ?? node.disk_total ?? '—',
      disk_used: used == null ? '—' : String(used) + (usedPercent == null ? '' : ' · ' + usedPercent + '%'),
      disk_free: disk.available ?? node.disk_free ?? '—',
      swap: swap.total ?? node.swap_total ?? '—',
      load: Array.isArray(load) && load.length ? load.join(' · ') : '—',
      role: node.identity?.role || node.role || 'web',
      instance_id: node.instance_id || '—'
    };
    Object.entries(values).forEach(([key, value]) => this.document.querySelectorAll('[data-node-field="' + key + '"]').forEach((el) => { el.textContent = String(value); }));
    this.renderCapability('ffmpeg', node.ffmpeg_available, 'Disponible', 'No disponible'); this.renderCapability('ffprobe', node.ffprobe_available, 'Disponible', 'No disponible'); this.renderCapability('docker', node.docker_installed, 'Instalado', 'No instalado'); this.renderCapability('gpu', node.gpu_present, 'Detectada', 'No detectada');
    const updated = this.document.querySelector('[data-node-updated]'); if (updated) updated.textContent = 'Actualizado ' + new Date(node.generated_at || Date.now()).toLocaleTimeString('es-MX');
  }

  toggleTaskbarPopover() {
    const popover = this.document.getElementById('osNodeHealthPopover');
    const button = this.document.getElementById('osNodeHealthButton');
    if (!popover || !button) return;
    const opening = popover.hidden;
    popover.hidden = !opening;
    button.setAttribute('aria-expanded', opening ? 'true' : 'false');
  }

  hideTaskbarPopover() {
    const popover = this.document.getElementById('osNodeHealthPopover');
    const button = this.document.getElementById('osNodeHealthButton');
    if (popover) popover.hidden = true;
    if (button) button.setAttribute('aria-expanded', 'false');
  }

  healthClass(node) {
    const state = String(node?.health?.state || '').toLowerCase();
    const label = String(node?.health?.label || '').toLowerCase();
    if (/critical|danger|error|failed|crítico/.test(state + ' ' + label)) return 'is-danger';
    if (/warning|attention|atención|degraded|degradado/.test(state + ' ' + label)) return 'is-warning';
    if (node?.available === false) return 'is-danger';
    return 'is-ok';
  }

  renderTaskbarStatus(node) {
    const identity = node?.identity || {};
    const name = String(identity.node_name || identity.display_name || 'local');
    const health = String(node?.health?.label || 'Disponible');
    const server = String(node?.hostname || identity.hostname || identity.public_url || identity.operating_label || 'Nodo local');
    const className = this.healthClass(node);
    this.document.querySelectorAll('[data-node-health-light],[data-node-health-popover-light]').forEach(light => {
      light.classList.remove('is-ok','is-warning','is-danger','is-neutral');
      light.classList.add(className);
    });
    const title = this.document.querySelector('[data-node-health-name]');
    const label = this.document.querySelector('[data-node-health-label]');
    const serverNode = this.document.querySelector('[data-node-health-server]');
    const button = this.document.getElementById('osNodeHealthButton');
    if (title) title.textContent = 'NODO LOCAL · ' + name;
    if (label) label.textContent = health;
    if (serverNode) serverNode.textContent = server;
    if (button) button.title = 'Mi nodo · ' + health + ' · última lectura ' + new Date(node.generated_at || Date.now()).toLocaleTimeString('es-MX');
  }

  updateResourceHistory(node) {
    const resources = node?.resources || {};
    const cpu = Math.max(0, Math.min(100, Number(resources.load_per_vcpu || 0) * 100));
    const memory = Math.max(0, Math.min(100, Number(resources.memory?.used_percent || 0)));
    const disk = Math.max(0, Math.min(100, Number(resources.disk?.used_percent || 0)));
    const network = resources.network || {};
    const now = Date.now();
    let networkRate = 0;
    if (network.available && this.previousNetworkSample) {
      const seconds = Math.max(.1, (now - this.previousNetworkSample.time) / 1000);
      const rxDelta = Math.max(0, Number(network.rx_bytes || 0) - this.previousNetworkSample.rx);
      const txDelta = Math.max(0, Number(network.tx_bytes || 0) - this.previousNetworkSample.tx);
      networkRate = (rxDelta + txDelta) / seconds;
    }
    if (network.available) {
      this.previousNetworkSample = {
        time: now,
        rx: Number(network.rx_bytes || 0),
        tx: Number(network.tx_bytes || 0)
      };
    }
    this.pushHistory('cpu', cpu);
    this.pushHistory('memory', memory);
    this.pushHistory('disk', disk);
    this.pushHistory('network', networkRate);
    this.drawResourceHistory();
    const widget = this.document.getElementById('osResourceHistoryButton');
    if (widget) {
      const net = this.formatRate(networkRate);
      widget.title = `Recursos · CPU ${cpu.toFixed(0)}% · RAM ${memory.toFixed(1)}% · Red ${net} · Disco ${disk.toFixed(1)}%`;
    }
  }

  pushHistory(key, value) {
    const history = this.resourceHistory[key] || (this.resourceHistory[key] = []);
    history.push(Math.max(0, Number(value) || 0));
    if (history.length > 42) history.splice(0, history.length - 42);
  }

  drawResourceHistory() {
    this.document.querySelectorAll('canvas[data-node-spark]').forEach(canvas => {
      const key = String(canvas.dataset.nodeSpark || '');
      const history = this.resourceHistory[key] || [];
      const context = canvas.getContext?.('2d');
      if (!context) return;
      const width = Number(canvas.width) || 42;
      const height = Number(canvas.height) || 8;
      context.clearRect(0, 0, width, height);
      if (!history.length) return;
      const css = this.window.getComputedStyle?.(this.document.documentElement);
      context.strokeStyle = css?.getPropertyValue('--os-accent')?.trim() || '#26c6ff';
      context.lineWidth = 1.25;
      context.beginPath();
      const max = key === 'network' ? Math.max(1, ...history) : 100;
      history.forEach((value, index) => {
        const x = history.length === 1 ? width - 1 : index * (width - 1) / (history.length - 1);
        const ratio = Math.max(0, Math.min(1, value / max));
        const y = height - 1 - ratio * (height - 2);
        if (index === 0) context.moveTo(x, y); else context.lineTo(x, y);
      });
      context.stroke();
    });
  }

  formatRate(bytesPerSecond) {
    let value = Math.max(0, Number(bytesPerSecond) || 0);
    const units = ['B/s', 'KB/s', 'MB/s', 'GB/s'];
    let index = 0;
    while (value >= 1024 && index < units.length - 1) { value /= 1024; index += 1; }
    return value.toFixed(index === 0 ? 0 : 1) + ' ' + units[index];
  }

  renderTaskbarUnavailable(message) {
    this.document.querySelectorAll('[data-node-health-light],[data-node-health-popover-light]').forEach(light => {
      light.classList.remove('is-ok','is-warning','is-danger','is-neutral');
      light.classList.add('is-danger');
    });
    const label = this.document.querySelector('[data-node-health-label]');
    if (label) label.textContent = message || 'No disponible';
  }

  async refreshFederationIndicator() {
    const button = this.document.getElementById('osReplicaHealthButton');
    if (!button || this.config.superadmin !== true) return;
    const now = Date.now();
    if (now - this.lastPeerRefresh < 20000) return;
    this.lastPeerRefresh = now;
    try {
      const response = await this.window.fetch('federationcloud/nodes.php', {
        credentials: 'same-origin', cache: 'no-store', headers: { 'X-Requested-With': 'XMLHttpRequest' }
      });
      const data = await response.json();
      if (!response.ok || data?.ok !== true || !Array.isArray(data.nodes)) throw new Error('Directorio no disponible');
      const localId = String(this.node?.identity?.node_id || data.local_node?.node_id || '');
      const peers = data.nodes.filter(node => String(node?.node_id || '') !== '' && String(node.node_id) !== localId);
      button.hidden = peers.length === 0;
      const count = button.querySelector('[data-replica-online-count]');
      if (count) count.textContent = String(peers.length);
      button.title = peers.length === 1
        ? '1 réplica / nodo federado autorizado en línea'
        : peers.length + ' réplicas / nodos federados autorizados en línea';
    } catch (_) {
      button.hidden = true;
    }
  }

  renderOperatingNode(node) {
    const identity = node?.identity || {};
    const configured = String(identity.node_name || '').trim();
    const normalized = configured.toLowerCase();
    const friendly = normalized === 'drive'
      ? 'Drive'
      : (normalized === 'fastdrive' ? 'FastDrive' : configured);
    const label = friendly
      ? 'Nodo ' + friendly
      : String(identity.operating_label || 'Nodo local');

    this.document.querySelectorAll('[data-node-local-label]').forEach((el) => {
      el.textContent = label;
      el.title = 'Servidor local FederationCloud: ' + label;
    });
  }

  renderSelected() {
    const root = this.document.querySelector('[data-node-dashboard]'); if (!root) return;
    root.replaceChildren();
    const node = this.node;
    if (!node || !Object.keys(node).length) { root.append(this.el('p', 'os-node-placeholder', 'Datos locales no disponibles.')); return; }
    this.renderLocal(root, node);
  }

  renderLocal(root, node) {
    if (this.config.superadmin !== true) {
      root.append(
        this.healthCard(node),
        this.identityCard(node),
        this.resourceCard(node.resources || {}),
        this.card('FederationCloud local', [[
          'Estado',
          node.federation?.enabled ? 'Activo' : 'No activo'
        ], [
          'Nodo',
          node.federation?.node_name || node.identity?.display_name || '—'
        ]])
      );
      return;
    }
    root.append(
      this.healthCard(node),
      this.identityCard(node),
      this.resourceCard(node.resources || {}),
      this.storageBreakdownCard(node.storage_breakdown || {}),
      this.diskAdmissionCard(node.disk_admission || {}),
      this.servicesCard(node.services || []),
      this.processesCard(node.processes || []),
      this.phpNginxCard(node.php || {}, node.nginx || {}),
      this.phpCacheCard(node.php?.caches || {}),
      this.databaseCard(node.database || {}),
      this.usersCard(node.users || {}),
      this.concurrencyCard(node),
      this.operationalPressureCard(node.operational_pressure || {}),
      this.pressureHistoryCard(node.pressure_history || {}),
      this.domainInventoryCard(node.domain_inventory || {}),
      this.operationCountsCard(node.operation_counts || {}),
      this.federationCard(node.federation || {}),
      this.activityCard(node.activity || {}),
      this.programsCard(node.programs || []),
      this.imageCapabilitiesCard(node.image_capabilities || {}),
      this.networkCard(node.network || {}, node)
    );
    if (node.autoshutdown?.available) root.append(this.autoShutdownCard(node.autoshutdown));
    root.append(this.databaseBackupCard());
  }

  storageBreakdownCard(data) {
    const format = (value) => value == null ? 'No disponible' : Number(value) === 0 ? '0 B' : this.bytes(value);
    const rows = (Array.isArray(data.categories) ? data.categories : []).map((item) => [
      item.label, item.state === 'partial' ? '≥ ' + format(item.measured_bytes) + ' (parcial)' : format(item.bytes)
    ]);
    rows.push(['No clasificado / diferencias', format(data.unclassified_bytes)], ['Espacio libre', format(data.free_bytes)], ['Capacidad total', format(data.total_bytes)]);
    const card = this.card('Distribución del almacenamiento local', rows);
    card.classList.add('os-node-card-wide');
    card.append(this.el('p', '', String(data.message || 'Medición no disponible.')));
    if (data.sample_at) card.append(this.el('p', '', 'Muestra: ' + new Date(data.sample_at).toLocaleString('es-MX') + ' · caché ' + String(data.ttl_seconds) + ' s'));
    return card;
  }

  diskAdmissionCard(data) {
    const format = (n) => n == null || !Number.isFinite(Number(n)) ? 'No disponible' : Number(n) === 0 ? '0 B' : this.bytes(n);
    const rows = data.available === true ? [
      ['Espacio físico libre', format(data.free_bytes)],
      ['Reserva de seguridad', format(data.reserve_bytes)],
      ['Presupuesto comprometido', format(data.committed_bytes)],
      ['Reservas activas', String(data.active ?? 'No disponible')],
      ['Disponible para nuevas operaciones', format(data.admissible_bytes)]
    ] : [['Estado', 'No disponible · coordinación no configurada o medición inaccesible']];
    const card = this.card('Reservas de almacenamiento local', rows);
    card.classList.add('os-node-card-wide');
    card.append(this.el('p', '', 'Volumen de Drive y reservas visibles para este usuario del sistema. El presupuesto completo puede incluir bytes ya escritos; la disponibilidad es conservadora.'));
    return card;
  }

  updateText(selector, value) { const el = this.document.querySelector(selector); if (el && el.textContent !== String(value)) el.textContent = String(value); }
  updateResourceFields(resources) {
    const memory = resources.memory || {}, disk = resources.disk || {};
    this.document.querySelectorAll('[data-node-field="memory_available"]').forEach((el) => { if (memory.available) el.textContent = String(memory.available); });
    this.document.querySelectorAll('[data-node-field="disk_used"]').forEach((el) => { if (disk.used) el.textContent = String(disk.used) + ' · ' + String(disk.used_percent ?? 0) + '%'; });
    this.document.querySelectorAll('[data-node-field="disk_free"]').forEach((el) => { if (disk.available) el.textContent = String(disk.available); });
    const values = { memory_total: memory.total, memory_used: memory.used, memory_available: memory.available, disk_total: disk.total, disk_used: disk.used, disk_available: disk.available };
    Object.entries(values).forEach(([key, value]) => { if (value) this.updateText('[data-resource-field="' + key + '"]', value); });
    [['memory', memory], ['disk', disk]].forEach(([key, value]) => { const bar = this.document.querySelector('[data-resource-progress="' + key + '"]'); if (bar) bar.style.width = Math.min(100, Number(value.used_percent || 0)) + '%'; });
  }
  updateIdleStatus(idle) {
    if (!this.document.querySelector('[data-idle-remaining]')) return;
    this.updateText('[data-idle-enabled]', idle.enabled ? 'Sí' : 'No');
    this.updateText('[data-idle-timeout]', this.duration(idle.idle_timeout_seconds));
    this.updateText('[data-idle-last-activity]', idle.last_activity_at ? new Date(idle.last_activity_at).toLocaleTimeString('es-MX') : 'No disponible');
    this.updateText('[data-idle-seconds]', this.duration(idle.idle_seconds));
    this.updateText('[data-idle-state]', idle.shutdown_blockers?.length ? 'Pausado' : (idle.state || 'Cuenta regresiva'));
    this.updateText('[data-idle-blockers]', idle.shutdown_blockers?.length ? idle.shutdown_blockers.join(', ') : 'Sin tareas que bloqueen apagado');
    this.idleRemaining = Number(idle.remaining_seconds); this.updateIdleCountdown();
    if (this.countdownTimer) this.window.clearInterval(this.countdownTimer);
    if (idle.enabled && Number.isFinite(this.idleRemaining) && this.idleRemaining > 0 && !idle.shutdown_blockers?.length) this.countdownTimer = this.window.setInterval(() => { this.idleRemaining = Math.max(0, this.idleRemaining - 1); this.updateIdleCountdown(); if (this.idleRemaining === 0) { this.window.clearInterval(this.countdownTimer); this.countdownTimer = null; this.zeroConfirmed = true; } }, 1000);
  }
  updateIdleCountdown() { this.updateText('[data-idle-remaining]', this.duration(this.idleRemaining)); }

  healthCard(node) {
    const health = node.health || {}; const card = this.el('section', 'os-node-card os-node-card-wide os-node-state-' + (health.state || 'neutral'));
    const identity = node.identity || {};
    card.append(this.el('h3', '', 'NODO LOCAL · ' + String(identity.display_name || identity.node_name || node.hostname || 'ArcadeCloud')));
    const line = this.el('div', 'os-node-health'); line.append(this.el('span', 'os-node-dot'), this.el('span', '', health.label || 'No disponible')); card.append(line);
    card.append(this.el('div', 'os-node-list-row', '', [this.el('span', '', 'Servidor'), this.el('span', '', node.hostname || identity.hostname || identity.display_name || '—')]));
    if (Array.isArray(health.reasons) && health.reasons.length) { const ul = this.el('ul', 'os-node-reasons'); health.reasons.forEach((reason) => ul.append(this.el('li', '', String(reason)))); card.append(ul); } return card;
  }

  identityCard(node) {
    const identity = node.identity || {};
    const card = this.card('Identidad local', [
      ['Servidor que estás operando', identity.operating_label || 'Nodo local'],
      ['Nombre', identity.display_name || identity.node_name || node.hostname || '—'],
      ['Node ID', identity.node_id ? String(identity.node_id).slice(0, 20) : '—'],
      ['Rol', identity.role || node.role || '—'],
      ['Instance ID', identity.instance_id || node.instance_id || '—'],
      ['Tipo EC2', identity.instance_type || node.instance_type || '—'],
      ['URL pública', identity.public_url || '—']
    ]);
    card.classList.add('os-node-card-wide');
    return card;
  }

  resourceCard(r) {
    const card = this.el('section', 'os-node-card os-node-card-wide'); card.append(this.el('h3', '', 'Recursos'));
    const load = Array.isArray(r.load_average) ? r.load_average.join(' · ') : '—';
    card.append(this.metrics([['vCPU', r.vcpu ?? '—'], ['Carga 1m · 5m · 15m', load], ['Carga relativa / CPU', r.load_per_vcpu ?? '—'], ['Uptime', this.duration(r.uptime_seconds)]]));
    [['RAM', 'memory', r.memory], ['Swap', 'swap', r.swap], ['Disco', 'disk', r.disk]].forEach(([name, key, value]) => { if (!value) return; const availablePercent = Number(value.total_bytes) > 0 ? (Number(value.available_bytes) * 100 / Number(value.total_bytes)) : null; const memoryState = name === 'RAM' && availablePercent != null ? (availablePercent <= 8 ? 'Crítico' : availablePercent <= 15 ? 'Atención' : 'Normal') : null; const heading = this.el('div', 'os-node-resource-heading'); heading.append(this.el('strong', '', String(name) + ' · ' + String(value.used_percent ?? 0) + '%')); if (this.config.superadmin === true && (key === 'memory' || key === 'disk')) { const broom = this.el('button', 'os-node-broom'); broom.type = 'button'; broom.dataset[key === 'memory' ? 'nodeMemoryClear' : 'nodeDiskClean'] = ''; broom.title = key === 'memory' ? 'Liberar cachés de memoria de forma segura' : 'Liberar temporales y logs archivados de forma segura'; broom.setAttribute('aria-label', key === 'memory' ? 'Liberar memoria' : 'Liberar espacio de disco'); broom.append(this.el('i', 'fas fa-broom')); heading.append(broom); } card.append(heading); const progress = this.el('div', 'os-node-progress'); const bar = this.el('span'); bar.dataset.resourceProgress = key; bar.style.width = Math.min(100, Number(value.used_percent || 0)) + '%'; progress.append(bar); const facts = [['Total', value.total], ['Usada', value.used], ['Disponible', value.available + (availablePercent == null ? '' : ' · ' + availablePercent.toFixed(1) + '%')]]; if (memoryState) facts.push(['Estado MemAvailable', memoryState]); const metrics = this.metrics(facts); metrics.querySelectorAll('dd').forEach((dd, index) => { if (index < 3) dd.dataset.resourceField = key + '_' + ['total', 'used', 'available'][index]; }); card.append(progress, metrics); }); return card;
  }

  servicesCard(services) {
    const card = this.el('section', 'os-node-card os-node-card-wide'); card.append(this.el('h3', '', 'Servicios ArcadeCloud'));
    if (!services.length) { card.append(this.el('p', 'os-node-placeholder', 'No hay unidades permitidas instaladas o systemd no está disponible.')); return card; }
    const labels = { critical: 'CRÍTICOS', federation: 'FEDERATION', processing: 'IA / PROCESAMIENTO', office: 'OFFICE', maintenance: 'MANTENIMIENTO' };
    Object.entries(labels).forEach(([category, label]) => { const rows = services.filter((service) => service.category === category); if (!rows.length) return; const group = this.el('div', 'os-node-service-group'); group.append(this.el('h4', '', label)); rows.forEach((service) => group.append(this.serviceItem(service))); card.append(group); });
    return card;
  }
  serviceItem(s) {
    const item = this.el('article', 'os-node-service-item'); const head = this.el('div', 'os-node-service-head'); head.append(this.el('strong', '', s.name || s.unit));
    let state = s.active === 'active' ? 'Activo' : s.active === 'failed' ? 'Última ejecución falló' : s.intent === 'disabled_by_admin' ? 'Desactivado voluntariamente' : s.healthy_idle ? 'Esperando timer' : (s.active || 'No disponible');
    head.append(this.el('span', 'os-node-badge os-node-badge-' + (s.active === 'failed' ? 'warning' : s.active === 'active' ? 'ok' : 'neutral'), state)); item.append(head);
    const facts = []; facts.push(['Tipo', ({ continuous: 'Servicio continuo', timer: 'Timer', oneshot: 'One-shot', 'static-helper': 'Static helper' })[s.type] || s.type]);
    if (s.timer) { facts.push(['Timer', s.timer.active === 'active' ? 'Activo' : (s.timer.enabled || s.timer.active)]); facts.push(['Última ejecución', s.timer.last_trigger || '—']); facts.push(['Próxima ejecución', s.timer.next_trigger || '—']); facts.push(['Tiempo restante', s.timer.remaining_seconds == null ? '—' : this.duration(s.timer.remaining_seconds)]); }
    else facts.push(['Inicio', s.enabled || '—']);
    if (s.type === 'continuous') {
      const mem = s.memory_current_bytes;
      facts.push(['Memoria del servicio (cgroup)', mem == null ? 'No disponible' : mem === 0 ? '0 B' : this.bytes(mem)]);
      facts.push(['Tareas del servicio', s.tasks_current == null ? 'No disponible' : String(s.tasks_current)]);
    }
    if (s.result) facts.push(['Resultado', s.result === 'success' ? 'OK' : s.result]); item.append(this.metrics(facts));
    const actions = this.el('div', 'os-node-service-actions'); if (this.config.superadmin === true) (s.allowed_actions || []).forEach((action) => { const button = this.el('button', '', this.actionLabel(action)); button.type = 'button'; button.dataset.nodeServiceAction = action; button.dataset.nodeComponent = s.id; button.dataset.nodeServiceName = s.name || s.id; button.disabled = (action === 'start' && s.active === 'active') || (action === 'stop' && s.active !== 'active') || (action === 'enable' && ['enabled', 'static'].includes(s.enabled)) || (action === 'disable' && ['disabled', 'masked'].includes(s.enabled)); if (button.disabled) button.title = 'Acción no disponible en el estado actual'; actions.append(button); }); if (actions.childElementCount) item.append(actions);
    if (s.active === 'failed' || (s.diagnostic?.journal || []).length) { const details = this.el('details', 'os-node-details'); const entries = [['Unit', s.unit], ['Estado', (s.active || '') + ' / ' + (s.substate || '')], ['Exit code', s.exit_code], ['Última ejecución', s.last_run || '—']]; details.append(this.el('summary', '', 'Detalles'), this.metrics(entries)); (s.diagnostic?.journal || []).forEach((line) => details.append(this.el('div', 'os-node-logline', line))); item.append(details); }
    return item;
  }
  processesCard(processes) { const total = Number(this.node?.resources?.memory?.total_bytes || 0); const entries = processes.slice(0, 6).map((p) => [p.name, this.bytes(p.memory_bytes) + ' · ' + (total ? (Number(p.memory_bytes) * 100 / total).toFixed(1) + '% RAM · ' : '') + p.processes + ' proc.']); return this.card('Mayor consumo actual', entries.length ? entries : [['Procesos ArcadeCloud', 'No disponibles']]); }
  phpNginxCard(php, nginx) { const fpm = php.service || {}; const ng = nginx.service || {}; const config = nginx.config_status === 'ok' ? 'Correcta' : nginx.config_status === 'permission_denied' ? 'No verificable (permisos)' : nginx.config_status === 'command_unavailable' ? 'Comando no disponible' : 'Error de configuración'; const average = Number(php.workers) > 0 ? this.bytes(Number(php.memory_bytes) / Number(php.workers)) : '—'; const card = this.card('PHP / Nginx', [['PHP', php.version || '—'], ['Estado PHP-FPM', fpm.active || 'No instalado'], ['Procesos FPM', php.workers ?? '—'], ['Activos / idle', php.pool_metrics_available ? String(php.active_processes) + ' / ' + String(php.idle_processes) : 'No disponible sin status privado'], ['RAM PHP-FPM · procesos visibles', this.bytes(php.memory_bytes)], ['Promedio por proceso', average], ['Estado del servicio Nginx', ng.active || 'No instalado'], ['Validación de configuración', config], ['Versión Nginx', nginx.version || '—'], ['RAM Nginx', this.bytes(nginx.memory_bytes)]]); const details = this.el('details', 'os-node-details'); details.append(this.el('summary', '', 'Detalles'), this.metrics([['FPM unit', fpm.unit || '—'], ['FPM PID', fpm.pid || '—'], ['Uptime FPM desde', fpm.since || '—'], ['memory_limit', php.settings?.memory_limit || '—'], ['Pool FPM', php.pool_message || '—'], ['Nginx PID', ng.pid || '—'], ['Nginx desde', ng.since || '—'], ['Causa nginx -t', nginx.config_message || config]])); card.append(details); return card; }
  databaseCard(db) {
    const previous = this.mysqlSnapshot;
    // Deltas are meaningful only within the same MySQL uptime/session.
    const sameUptime = previous && Number(db.uptime_seconds) >= Number(previous.uptime_seconds);
    const delta = (key) => sameUptime && Number.isFinite(Number(db[key])) && Number(db[key]) >= Number(previous[key])
      ? ' (+' + (Number(db[key]) - Number(previous[key])) + ' desde última lectura)' : '';
    const max = Math.max(1, Number(db.max_connections || 1));
    const connected = Math.max(0, Number(db.threads_connected || 0));
    const peak = Math.max(0, Number(db.max_used_connections || 0));
    const remaining = Math.max(0, max - connected);
    const mysqlMemory = (this.node.processes || []).filter(p => /^(MySQL|MariaDB)$/.test(String(p.name || '')))
      .reduce((sum, p) => sum + Math.max(0, Number(p.memory_bytes || 0)), 0);
    const available = db.advanced_available === true;
    const load = available ? (connected / max * 100) : 0;
    const state = !db.available ? 'Sin conexión'
      : !available ? 'Diagnóstico limitado'
      : load >= 95 ? 'Crítico · conexiones'
      : load >= 80 ? 'Atención · conexiones'
      : 'Normal';
    const rows = [
      ['Tipo', db.type === 'local' ? 'Local' : 'Remota'],
      ['Host', db.host || '—'],
      ['Estado', (db.available ? 'Disponible' : 'No disponible') + ' · ' + state],
      ['Respuesta', db.latency_ms == null ? '—' : db.latency_ms + ' ms'],
      ['Conexiones actuales', available ? connected + ' / ' + max + ' (' + db.connections_used_percent + '%)' : 'No disponible'],
      ['Conexiones libres ahora', available ? remaining : '—'],
      ['Pico desde arranque', available ? peak + ' / ' + max + ' (' + db.peak_connections_percent + '%)' : '—'],
      ['Consultas activas ahora', available ? db.threads_running : '—'],
      ['Memoria procesos MariaDB/MySQL', mysqlMemory > 0 ? this.bytes(mysqlMemory) + ' · RSS aproximada' : 'No disponible'],
      ['InnoDB buffer pool configurado', available ? this.bytes(db.innodb_buffer_pool_bytes) : '—'],
      ['Key buffer configurado (límite)', available ? this.bytes(db.key_buffer_bytes) : '—'],
      ['Connections · acumulado', db.connections == null ? '—' : db.connections + delta('connections')],
      ['Conexiones rechazadas · acumulado', db.aborted_connects == null ? '—' : db.aborted_connects + delta('aborted_connects')],
      ['Consultas lentas · acumulado', db.slow_queries == null ? '—' : db.slow_queries + delta('slow_queries')],
      ['Tablas temporales en disco · acumulado', db.tmp_disk_tables == null ? '—' : db.tmp_disk_tables + delta('tmp_disk_tables')],
      ['Tamaño DB', this.bytes(db.database_size_bytes)],
      ['Uptime MySQL', available ? this.duration(db.uptime_seconds) : '—']
    ];
    const card = this.card('MySQL / Base de datos · lectura cada 60 s', rows);
    if (available && peak >= max * .9) {
      const note = this.el('p', 'os-node-placeholder',
        'Se alcanzó un pico cercano al límite desde el arranque. No significa que las conexiones sigan saturadas ahora.');
      card.append(note);
    }
    if (available) this.mysqlSnapshot = {
      connections: db.connections, aborted_connects: db.aborted_connects,
      slow_queries: db.slow_queries, tmp_disk_tables: db.tmp_disk_tables,
      uptime_seconds: db.uptime_seconds
    };
    return card;
  }
  concurrencyCard(node) {
    const u = node.users || {}, db = node.database || {}, c = node.concurrency || {};
    const f = c.fpm || {}, n = c.nginx || {}, credits = c.cpu_credits || {};
    const val = v => v == null ? 'No disponible' : String(v);
    const pair = (used, max) => used == null || max == null ? 'No disponible' : used + ' / ' + max;
    const card = this.card('Capacidad y concurrencia del nodo', [
      ['Usuarios registrados (Drive)', val(u.registered)],
      ['Usuarios en línea (observados últimos 2 min)', val(u.online_users)],
      ['Usuarios activos últimos 5 min (Drive)', val(u.active_5m)],
      ['Sesiones recientes (Drive)', val(u.sessions)],
      ['Procesos PHP actuales (host, incluye maestros)', val(node.php?.workers)],
      ['Máximo PHP-FPM (configuración pool Drive)', val(c.fpm_configured_children)],
      ['Procesos PHP ocupados / libres (pool Drive)', pair(f.active_processes, f.idle_processes)],
      ['Peticiones FPM en espera', val(f.listen_queue)],
      ['Pico de cola FPM', val(f.max_listen_queue)],
      ['Veces que FPM alcanzó su límite', val(f.max_children_reached)],
      ['Conexiones Nginx activas (todos los vhosts)', val(n.active)],
      ['Nginx leyendo / escribiendo / esperando', n.active == null ? 'No disponible' : [n.reading,n.writing,n.waiting].join(' / ')],
      ['Peticiones Nginx acumuladas', val(n.requests)],
      ['TCP web establecidas (host, puertos 80/443)', val(c.web_tcp_established)],
      ['Conexiones MariaDB', pair(db.threads_connected, db.max_connections)],
      ['Pico histórico MariaDB', pair(db.max_used_connections, db.max_connections)],
      ['Créditos CPU disponibles', credits.available ? val(credits.balance) : (credits.reason || 'No disponible')],
      ['Créditos CPU cobrados (último período observado)', val(credits.charged)],
      ['Fecha de muestra CloudWatch', val(credits.sample_at)],
      ['Capacidad de usuarios validada', c.validated_users == null ? 'Pendiente de prueba de carga' : val(c.validated_users)]
    ]);
    card.classList.add('os-node-card-wide');
    card.append(this.el('p', 'os-node-placeholder', 'Nginx, TCP y MariaDB reflejan recursos compartidos del nodo; la presencia corresponde al Drive local e incluye sondeos automáticos. No equivale a usuarios humanos activos de todos los dominios. FPM corresponde al pool Drive; otros pools requieren instrumentación adicional.'));
    if (!c.fpm || !c.nginx) card.append(this.el('p', 'os-node-placeholder', 'Para métricas completas de FPM y Nginx habilita el diagnóstico local privado en el EC2.'));
    return card;
  }

  usersCard(users) { return this.card('Usuarios / Sesiones', [['Usuarios registrados', users.registered ?? 'No disponible'], ['Sesiones abiertas', users.online_available ? users.sessions : 'No disponible'], ['Definición', users.message || '—']]); }
  federationCard(f) {
    return this.card('FederationCloud local', [
      ['Estado', f.enabled ? 'Activo' : 'Desactivado / no disponible'],
      ['Nodo local', f.node_name || '—'],
      ['Node ID local', f.node_id ? String(f.node_id).slice(0, 20) : '—'],
      ['Rol local', f.role || '—'],
      ['Seed configurado', f.seed_configured ? 'Sí' : 'No']
    ]);
  }

  operationalPressureCard(p) {
    const labels = { normal: 'Normal', warning: 'Atención', critical: 'Crítico', unknown: 'No disponible' };
    const names = {memory:'RAM utilizada',disk:'Disco utilizado',fpm:'Ocupación respecto al máximo configurado FPM',mysql:'Conexiones MariaDB',admission:'Presupuesto de disco coordinado'};
    const rows = [['Estado observado', labels[p.state] || 'No disponible'], ['Cobertura', p.partial === false ? 'Indicadores disponibles' : 'Parcial / no disponible']];
    Object.entries(names).forEach(([key, name]) => {
      const metric = p.metrics?.[key] || {};
      rows.push([name, (metric.percent == null ? '' : metric.percent + '% · ') + (labels[metric.state] || 'No disponible')]);
    });
    rows.push(['Cola FPM', p.fpm_queue ?? 'No disponible'], ['Reservas activas', p.active_reservations ?? 'No disponible'],
      ['Bytes admisibles (estimación conservadora)', p.admissible_bytes ?? 'No disponible'],
      ['Categorías con actividad detectada', p.active_categories ?? 'No disponible'],
      ['Capacidad de usuarios validada', 'Pendiente de pruebas de carga']);
    const card = this.card('Presión operativa del nodo', rows);
    card.classList.add('os-node-card-wide');
    card.append(this.el('p', 'os-node-placeholder', 'Resumen orientativo: no autoriza operaciones ni confirma capacidad de FastDrive. No suma sesiones, conexiones, categorías y reservas como si fueran trabajos.'));
    if (p.heavy_work_advice === 'check_fastdrive') {
      const link = this.el('a', '', 'Consultar FastDrive para trabajos pesados');
      link.href = 'https://fastdrive.esforzados.com/';
      card.append(link);
    }
    return card;
  }

  phpCacheCard(c) {
    const fmt = v => v == null ? 'No disponible' : Number(v) === 0 ? '0 B' : this.bytes(v);
    const rows = [];
    for (const [key,label] of [['apcu','APCu'],['opcache','OPcache']]) {
      const m = c[key];
      rows.push([label + ' · total', fmt(m?.total_bytes)], [label + ' · usado', fmt(m?.used_bytes)], [label + ' · libre', fmt(m?.free_bytes)]);
      if (key === 'opcache') rows.push(['OPcache · desperdiciado', fmt(m?.wasted_bytes)]);
    }
    const card = this.card('Cachés PHP del runtime actual', rows);
    card.append(this.el('p','os-node-placeholder','Memoria compartida de este runtime; no equivale a RAM residente ni debe sumarse por trabajador. No incluye otros maestros PHP-FPM.'));
    return card;
  }

  domainInventoryCard(d) {
    const rows = [['Alcance','Configuración local, no rutas activas verificadas']];
    for (const [key,name] of Object.entries({drive:'Drive · incluye rutas FastDrive y Office según configuración local',chat:'Chat · WWW compartido',campus:'Campus Vida Plena',mcma:'MCMA / OpenMemory · opcional'})) {
      const p = d[key];
      rows.push([name,p ? p.mode + ' · máximo configurado ' + p.max_children + ' procesos' : 'Pool no verificado']);
    }
    const card = this.card('Infraestructura multidominio',rows);
    card.classList.add('os-node-card-wide');
    card.append(this.el('p','os-node-placeholder','El máximo configurado no es capacidad validada ni confirma que el pool esté cargado. Nginx y MariaDB pueden ser compartidos. WWW y Campus pueden compartir un maestro: la memoria del servicio no se atribuye individualmente a cada dominio. No sumar límites sin medir RAM y verificar rutas y pools reales.'));
    return card;
  }

  pressureHistoryCard(h) {
    const val = v => v == null ? 'No disponible' : typeof v === 'number' ? String(Math.round(v * 100) / 100) : String(v);
    const date = v => v == null ? 'No disponible' : new Date(v * 1000).toLocaleString('es-MX');
    const rows = [['Estado', h.available ? (h.write_ok === false ? 'Lectura disponible; nueva muestra no guardada' : 'Disponible') : 'No disponible'],
      ['Modo', 'Muestras web y recolector opcional · mínimo 5 minutos'], ['Muestras del recolector retenidas', val(h.timer_samples)],
      ['Muestras retenidas (hasta 7 días)', val(h.sample_count)], ['Primera muestra', date(h.first_at)], ['Última muestra', date(h.last_at)]];
    const names = {memory:'RAM (%)',disk:'Disco (%)',fpm:'FPM (%)',mysql:'MariaDB (%)',fpm_queue:'Cola FPM',active_reservations:'Reservas activas',admissible_bytes:'Bytes admisibles'};
    Object.entries(names).forEach(([k,n]) => {
      const s = h.summary?.[k];
      rows.push([n + ' · mín / media / máx', s?.observed ? [s.min,s.mean,s.max].map(val).join(' / ') + ' · n=' + s.observed : 'No disponible']);
    });
    const card = this.card('Historial de presión operativa', rows);
    card.classList.add('os-node-card-wide');
    const samples = Array.isArray(h.samples) ? h.samples.slice(-12).reverse() : [];
    samples.forEach(s => card.append(this.row(date(s.at), 'RAM ' + val(s.memory) + ' · disco ' + val(s.disk) + ' · FPM ' + val(s.fpm) + ' · DB ' + val(s.mysql) + ' · reservas ' + val(s.active_reservations))));
    card.append(this.el('p','os-node-placeholder','Últimas 12 muestras observadas; los resúmenes usan todas las muestras retenidas. El recolector requiere instalación explícita; los huecos no equivalen a cero ni a inactividad. MariaDB puede ser compartida. No es prueba de carga.'));
    return card;
  }

  operationCountsCard(c) {
    const val = v => v == null ? 'No disponible' : String(v);
    const lease = v => v?.active == null ? 'No disponible' : (v.partial ? 'Al menos ' : '') + v.active;
    const upload = v => c.uploads?.available ? (c.uploads.partial ? 'Al menos ' : '') + val(v) : 'No disponible';
    const card = this.card('Operaciones y registros por subsistema', [
      ['ZIP · espacios con lease activo (local)', lease(c.zip)],
      ['Federation · espacios con lease activo (local)', lease(c.federation)],
      ['Subidas · registros pendientes (local)', upload(c.uploads?.queued)],
      ['Subidas · registros en ejecución recientes (local)', upload(c.uploads?.running_recent)],
      ['Subidas · registros sin actividad confirmada (local)', upload(c.uploads?.running_unconfirmed)],
      ['Multimedia · cola compartida', val(c.media?.queued)],
      ['Multimedia · registros running (todos los nodos)', val(c.media?.running)],
      ['Multimedia · cancelación solicitada (todos los nodos)', val(c.media?.cancel_requested)],
      ['Office · preparando / sincronizando (instancia local)', c.office ? c.office.preparing + ' / ' + c.office.syncing : 'No disponible'],
      ['Office · documentos listos / conflicto (instancia local)', c.office ? c.office.ready + ' / ' + c.office.conflict : 'No disponible'],
      ['IA de libros · control ocupado (local)', c.book_ai == null ? 'No disponible' : c.book_ai ? 'Sí' : 'No'],
      ['IA externa · tareas simultáneas verificadas', val(c.external_ai)],
      ['Muestra UTC', val(c.sample_at)]
    ]);
    card.classList.add('os-node-card-wide');
    card.append(this.el('p', 'os-node-placeholder', 'No sumar estas cifras. Los leases son espacios de trabajo ocupados del UID/namespace visible; los registros pueden estar abandonados y las subidas directas no ocupan necesariamente PHP. Multimedia es una cola compartida; Office listo no implica actividad humana. El lock IA incluye lecturas de caché.'));
    return card;
  }

  activityCard(a) { const entries = [['Categorías con actividad detectada (no número de trabajos)', a.active ?? 'No disponible']]; Object.entries(a.sources || {}).forEach(([key, value]) => entries.push([key, value === true ? 'Actividad detectada' : value === false ? 'Sin actividad detectada' : 'No disponible'])); return this.card('Actividad', entries); }
  imageCapabilitiesCard(data) {
    const labels = { registered: 'Registrado', not_listed: 'No listado', unavailable: 'No disponible', unknown: 'No verificable' };
    const label = (state) => labels[state] || labels.unknown;
    const rows = [['PHP Imagick', label(data.imagick)], ['PHP GD', label(data.gd)]];
    for (const item of (Array.isArray(data.formats) ? data.formats : [])) {
      rows.push([String(item.format), 'Imagick: ' + label(item.imagick) + ' · GD: ' + label(item.gd)]);
    }
    const card = this.card('Capacidades de procesamiento de imágenes', rows);
    card.append(this.el('p', '', 'Inventario del runtime PHP local. Registro de formato no garantiza lectura, escritura ni conversión. No se inspeccionan contenedores ni otros nodos.'));
    if (data.sample_at) card.append(this.el('p', '', 'Muestra: ' + new Date(data.sample_at).toLocaleString('es-MX') + ' · caché ' + String(data.ttl_seconds) + ' s'));
    return card;
  }
  programsCard(programs) {
    const card = this.el('section', 'os-node-card');
    card.append(this.el('h3', '', 'Programas / Capacidades'));
    programs.forEach((p) => {
      const states = { host: 'Instalado en el host', container: 'Disponible en contenedor local', container_stopped: 'Contenedor local detenido', service_stopped: 'Servicio local detenido; programa sin verificar', unavailable: 'No disponible en este nodo', unknown: 'Contenedor local no verificable (helper/permisos)' };
      let label = states[p.state] || (p.installed ? 'Instalado en el host' : 'No disponible en este nodo');
      if (p.state === 'host' && p.version) label += ' · ' + p.version;
      if (p.state === 'host' && p.container_installed) label += p.container_available ? ' · También en contenedor local' : ' · Contenedor local detenido';
      card.append(this.row(p.name, label, p.available ?? p.installed));
    });
    return card;
  }
  networkCard(n, node) { return this.card('Red / EC2', [['Hostname', n.hostname || node.hostname || '—'], ['IP privada', n.private_ip || '—'], ['IP pública', n.public_ip || 'No disponible'], ['S3', n.s3 === 'not_probed' ? 'No probado (evita sondeos costosos)' : n.s3], ['MySQL', n.mysql || 'No disponible'], ['Instance ID', node.instance_id || '—'], ['Tipo', node.instance_type || '—'], ['Zona', node.availability_zone || '—']]); }

  autoShutdownCard(idle) {
    const card = this.card('Autoapagado', [['Activo', idle.enabled ? 'Sí' : 'No'], ['Timeout', this.duration(idle.idle_timeout_seconds)], ['Última actividad', idle.last_activity_at ? new Date(idle.last_activity_at).toLocaleTimeString('es-MX') : 'No disponible'], ['Inactividad', this.duration(idle.idle_seconds)], ['Apagado en', this.duration(idle.remaining_seconds)], ['Estado', idle.shutdown_blockers?.length ? 'Pausado' : (idle.state || 'Cuenta regresiva')], ['Bloqueos', idle.shutdown_blockers?.length ? idle.shutdown_blockers.join(', ') : 'Sin tareas que bloqueen apagado']]);
    const fields = ['enabled', 'timeout', 'lastActivity', 'seconds', 'remaining', 'state', 'blockers'];
    card.querySelectorAll('dd').forEach((dd, index) => { const name = fields[index]; dd.dataset['idle' + name[0].toUpperCase() + name.slice(1)] = ''; });
    this.window.setTimeout(() => this.updateIdleStatus(idle), 0);
    return card;
  }

  databaseBackupCard() {
    const card = this.el('section', 'os-node-card os-node-card-wide');
    card.append(this.el('h3', '', 'Respaldo de base de datos'));
    card.append(this.el('p', 'os-node-placeholder', 'Exporta la base de datos activa y guarda una copia privada en la carpeta Backup de tu Drive.'));
    const actions = this.el('div', 'os-node-service-actions');
    const button = this.el('button', '', 'Crear respaldo ahora');
    button.type = 'button';
    button.dataset.nodeDbBackup = '';
    button.title = 'Crear un respaldo SQL privado en S3';
    actions.append(button);
    card.append(actions);
    return card;
  }

  showBootstrapModal(id, action) {
    const modal = this.document.getElementById(id);
    if (!modal) return;
    const jq = this.window.jQuery || this.window.$;
    if (jq && typeof jq(modal).modal === 'function') jq(modal).modal(action);
  }

  openDatabaseBackupConfirm() {
    if (this.config.superadmin !== true || this.busy) return;
    this.showBootstrapModal('nodeDatabaseBackupConfirmModal', 'show');
  }

  openDatabaseBackupPassword() {
    this.showBootstrapModal('nodeDatabaseBackupConfirmModal', 'hide');
    const modal = this.document.getElementById('nodeDatabaseBackupPasswordModal');
    const input = modal?.querySelector('[data-node-db-backup-password]');
    const status = modal?.querySelector('[data-node-db-backup-status]');
    if (input) input.value = '';
    if (status) {
      status.textContent = 'El navegador puede ofrecer aquí la contraseña guardada.';
      status.className = 'small text-muted';
    }
    this.window.setTimeout(() => {
      this.showBootstrapModal('nodeDatabaseBackupPasswordModal', 'show');
      this.window.setTimeout(() => input?.focus(), 180);
    }, 180);
  }

  async createDatabaseBackup(form) {
    if (this.config.superadmin !== true || this.busy) return;
    const input = form?.querySelector('[data-node-db-backup-password]');
    const status = form?.querySelector('[data-node-db-backup-status]');
    const button = form?.querySelector('[data-node-db-backup-submit]');
    const password = String(input?.value || '');
    if (!password) {
      if (status) {
        status.textContent = 'Escribe tu contraseña actual de superadministrador.';
        status.className = 'small text-danger';
      }
      input?.focus();
      return;
    }

    this.busy = true;
    if (button) {
      button.disabled = true;
      button.dataset.originalText = button.textContent || '';
      button.textContent = 'Creando respaldo…';
    }
    if (status) {
      status.textContent = 'Exportando y verificando la base de datos…';
      status.className = 'small text-info';
    }
    try {
      const response = await this.window.fetch(String(this.config.backupEndpoint || 'database-backup.php'), {
        method: 'POST',
        credentials: 'same-origin',
        cache: 'no-store',
        headers: {
          'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8',
          'X-Server-Admin-CSRF': String(this.config.csrf || ''),
          'X-Requested-With': 'XMLHttpRequest'
        },
        body: new URLSearchParams({ access_password: password }).toString()
      });
      const data = await response.json();
      if (!response.ok || data?.ok !== true) throw new Error(data?.error || 'No se pudo crear el respaldo.');
      const backup = data.backup || {};
      const location = String(backup.route || 'Backup/') + String(backup.filename || '');
      const inventory = backup.inventory || {};
      const detail = backup.verified_complete === true
        ? ' · verificado: ' + String(inventory.tables ?? 0) + ' tablas, ' + String(inventory.rows ?? 0) + ' filas, ' + String(inventory.views ?? 0) + ' vistas, ' + String((inventory.procedures ?? 0) + (inventory.functions ?? 0)) + ' rutinas, ' + String(inventory.triggers ?? 0) + ' triggers, ' + String(inventory.events ?? 0) + ' eventos'
        : '';
      if (input) input.value = '';
      this.showBootstrapModal('nodeDatabaseBackupPasswordModal', 'hide');
      this.notify('Respaldo creado: ' + location + detail, 'success');
    } catch (error) {
      if (status) {
        status.textContent = error?.message || 'No se pudo crear el respaldo de la base de datos.';
        status.className = 'small text-danger';
      }
    } finally {
      this.busy = false;
      if (button) {
        button.disabled = false;
        button.textContent = button.dataset.originalText || 'Crear respaldo';
        delete button.dataset.originalText;
      }
    }
  }

  card(title, entries) { const card = this.el('section', 'os-node-card'); card.append(this.el('h3', '', title), this.metrics(entries)); return card; }
  metrics(entries) { const dl = this.el('dl'); entries.forEach(([key, value]) => dl.append(this.el('dt', '', String(key)), this.el('dd', '', value == null || value === '' ? '—' : String(value)))); return dl; }
  row(key, value, ready) { const row = this.el('div', 'os-node-list-row' + (ready ? ' os-node-status-active' : '')); row.append(this.el('span', '', String(key)), this.el('span', '', String(value))); return row; }
  el(tag, className = '', text = '', children = []) { const el = this.document.createElement(tag); if (className) el.className = className; if (text) el.textContent = text; children.forEach((child) => el.append(child)); return el; }
  duration(seconds) { const n = Number(seconds); if (!Number.isFinite(n) || n < 0) return '—'; const d = Math.floor(n / 86400), h = Math.floor((n % 86400) / 3600), m = Math.floor((n % 3600) / 60), s = Math.floor(n % 60); return (d ? d + 'd ' : '') + (h ? h + 'h ' : '') + String(m).padStart(2, '0') + ':' + String(s).padStart(2, '0'); }
  bytes(value) { const n = Number(value); if (!Number.isFinite(n) || n < 1) return '—'; const units = ['B', 'KB', 'MB', 'GB']; let size = n, unit = 0; while (size >= 1024 && unit < units.length - 1) { size /= 1024; unit++; } return size.toFixed(unit > 1 ? 1 : 0) + ' ' + units[unit]; }
  actionLabel(action) { return ({ 'run-now': 'Ejecutar ahora', start: 'Iniciar', stop: 'Detener', restart: 'Reiniciar', enable: 'Activar', disable: 'Desactivar' })[action] || action; }
  async controlService(button) { const operation = String(button.dataset.nodeServiceAction || ''), component = String(button.dataset.nodeComponent || ''), name = String(button.dataset.nodeServiceName || component); if (['stop', 'disable'].includes(operation) && !this.window.confirm(this.actionLabel(operation) + ' ' + name + '\n\nEsto impedirá su ejecución hasta que vuelva a activarlo.')) return; const password = this.window.prompt('Confirma tu contraseña actual de superusuario (se reutiliza la reautenticación segura).') ?? ''; if (!password) return; button.disabled = true; const before = button.textContent; button.textContent = 'Procesando…'; try { const response = await this.window.fetch(this.endpoint, { method: 'POST', credentials: 'same-origin', cache: 'no-store', headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8', 'X-Server-Admin-CSRF': String(this.config.csrf || ''), 'X-Requested-With': 'XMLHttpRequest' }, body: new URLSearchParams({ action: 'component-action', component, operation, access_password: password }).toString() }); const data = await response.json(); if (!response.ok || data?.ok !== true) throw new Error(data?.error || 'No fue posible completar la acción.'); this.notify(data.message || 'Correcto', 'success'); this.window.setTimeout(() => { if (this.isOpen()) this.refresh(); }, operation === 'run-now' ? 1800 : 350); } catch (error) { this.notify(error?.message || 'No fue posible completar la acción.', 'warning'); } finally { button.disabled = false; button.textContent = before; } }
  updateMemoryFields(node) { const value = node.memory_available || node.resources?.memory?.available; if (value) this.document.querySelectorAll('[data-node-field="memory_available"]').forEach((el) => { el.textContent = String(value); }); }
  updateDiskFields(node) { const disk = node.resources?.disk || {}; const used = node.disk_used || disk.used, percent = node.disk_used_percent ?? disk.used_percent, free = node.disk_free || disk.available; if (used) this.document.querySelectorAll('[data-node-field="disk_used"]').forEach((el) => { el.textContent = String(used) + ' · ' + String(percent ?? 0) + '%'; }); if (free) this.document.querySelectorAll('[data-node-field="disk_free"]').forEach((el) => { el.textContent = String(free); }); }

  renderCapability(name, ready, yes, no) { const el = this.document.querySelector('[data-node-capability="' + name + '"]'); if (!el) return; el.textContent = ready ? yes : no; el.classList.toggle('is-ready', Boolean(ready)); el.classList.toggle('is-missing', !ready); }

  openMaintenanceModal(isDisk) { const modal = this.document.getElementById(isDisk ? 'nodeDiskCleanModal' : 'nodeMemoryClearModal'); if (!modal) return; const input = modal.querySelector(isDisk ? '[data-node-disk-password]' : '[data-node-memory-password]'); const status = modal.querySelector(isDisk ? '[data-node-disk-status]' : '[data-node-memory-status]'); if (input) input.value = ''; if (status) { status.textContent = isDisk ? 'La limpieza se ejecutará sólo cuando no haya tareas activas.' : 'Si hay procesos activos, la limpieza quedará en cola hasta que terminen.'; status.className = 'small text-muted'; } const jq = this.window.jQuery || this.window.$; if (jq && typeof jq(modal).modal === 'function') jq(modal).modal('show'); }
  async queueMaintenance(action) { if (this.busy) return; const isDisk = action === 'disk-clean'; const modal = this.document.getElementById(isDisk ? 'nodeDiskCleanModal' : 'nodeMemoryClearModal'); const input = modal?.querySelector(isDisk ? '[data-node-disk-password]' : '[data-node-memory-password]'); const status = modal?.querySelector(isDisk ? '[data-node-disk-status]' : '[data-node-memory-status]'); const button = modal?.querySelector(isDisk ? '[data-node-disk-submit]' : '[data-node-memory-submit]'); const password = String(input?.value || ''); if (!password) { if (status) { status.textContent = 'Escribe la contraseña privada.'; status.className = 'small text-danger'; } return; } this.busy = true; if (button) button.disabled = true; try { const response = await this.window.fetch(this.endpoint, { method: 'POST', credentials: 'same-origin', cache: 'no-store', headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8', 'X-Server-Admin-CSRF': String(this.config.csrf || ''), 'X-Requested-With': 'XMLHttpRequest' }, body: new URLSearchParams({ action, access_password: password }).toString() }); const data = await response.json(); if (!response.ok || data?.ok !== true) throw new Error(data?.error || 'No se pudo programar el mantenimiento.'); if (status) { status.textContent = String(data.message || 'Mantenimiento programado.'); status.className = 'small text-success'; } if (isDisk) this.updateDiskFields(data.node || {}); else this.updateMemoryFields(data.node || {}); this.document.dispatchEvent(new CustomEvent('background-tasks:refresh', { detail: { skipNode: true } })); this.notify(String(data.message || 'Mantenimiento programado.'), 'success'); } catch (error) { if (status) { status.textContent = error?.message || 'No se pudo programar el mantenimiento.'; status.className = 'small text-danger'; } } finally { this.busy = false; if (button) button.disabled = false; } }
  notify(message, type) { if (this.window.ArcadeCloudOsShell?.notify) this.window.ArcadeCloudOsShell.notify(message, type || 'info'); else console.log('[Mi nodo]', message); }
  static boot(win = window, doc = document) { if (win.ArcadeCloudOsNodeMonitor instanceof ArcadeCloudOsNodeMonitor) return win.ArcadeCloudOsNodeMonitor; const instance = new ArcadeCloudOsNodeMonitor(win, doc).init(); win.ArcadeCloudOsNodeMonitor = instance; return instance; }
}
ArcadeCloudOsNodeMonitor.boot();
