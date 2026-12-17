'use strict';

const byId = id => document.getElementById(id);
const items = byId('items');
const status = byId('status');
const selected = new Set();
const dates = new Intl.DateTimeFormat('es-MX', {
  dateStyle: 'medium', timeStyle: 'short', timeZone: 'America/Mexico_City'
});
const dayKey = new Intl.DateTimeFormat('en-CA', {
  year: 'numeric', month: '2-digit', day: '2-digit', timeZone: 'America/Mexico_City'
});
const labels = {
  deleting: 'Eliminación en progreso', available: 'Disponible para solicitar restauración',
  restoring: 'Restauración en progreso', partial: 'Resultado parcial',
  review: 'Requiere revisión', restored: 'Restaurado', expired: 'Expirado'
};
let page = 1;
let refreshId = 0;
let restoreId = '';
let restoreItem = '';
let destinationPath = '';
let destinationParent = null;
let destinationLabel = 'Mis datos';
let timer;

function date(value) {
  return new Date(value.replace(' ', 'T') + 'Z');
}

function group(value) {
  if (!value) return 'Operaciones pendientes';
  const days = (Date.parse(dayKey.format(new Date())) - Date.parse(dayKey.format(date(value)))) / 86400000;
  if (days <= 0) return 'Hoy';
  if (days === 1) return 'Ayer';
  if (days <= 7) return 'Últimos 7 días';
  if (days <= 15) return 'De 8 a 15 días';
  if (days <= 30) return 'De 16 a 30 días';
  return 'Más de 30 días';
}

function bytes(value) {
  let size = Number(value || 0);
  let power = 0;
  while (size >= 1024 && power < 4) {
    size /= 1024;
    power++;
  }
  return `${size.toLocaleString('es-MX', { maximumFractionDigits: 1 })} ${['B', 'KiB', 'MiB', 'GiB', 'TiB'][power]}`;
}

function element(tag, value, className) {
  const node = document.createElement(tag);
  if (value) node.textContent = value;
  if (className) node.className = className;
  return node;
}

async function request(params, post = false) {
  const payload = new URLSearchParams(params);
  const response = await fetch(post ? 'recycle-bin-api.php' : `recycle-bin-api.php?${payload}`, post ? {
    method: 'POST', headers: { 'X-Drive-CSRF': document.body.dataset.csrf }, body: payload
  } : { cache: 'no-store' });
  const result = await response.json();
  if (!response.ok || !result.ok) throw Object.assign(new Error(result.error || 'Operación no disponible.'), { status: response.status });
  return result.data;
}

function selectionChanged() {
  const boxes = [...items.querySelectorAll('input[type=checkbox]')].filter(box => !box.disabled);
  byId('restore-selected').disabled = selected.size === 0;
  byId('select-page').checked = boxes.length > 0 && boxes.every(box => box.checked);
  byId('select-page').indeterminate = boxes.some(box => box.checked) && !byId('select-page').checked;
}

function entry(row) {
  const available = ['available', 'partial'].includes(row.state) && row.logical_bytes !== null;
  const busy = ['deleting', 'restoring'].includes(row.state);
  const wrapper = element('article', '', 'entry');
  const checkbox = element('input');
  checkbox.type = 'checkbox';
  checkbox.disabled = !available;
  checkbox.checked = selected.has(row.id);
  checkbox.setAttribute('aria-label', `Seleccionar ${row.name}`);
  checkbox.addEventListener('change', () => {
    if (checkbox.checked) selected.add(row.id); else selected.delete(row.id);
    selectionChanged();
  });
  const text = element('div');
  const icon = row.kind === 'folder' ? '📁' : row.kind === 'selection' ? '📑' : '📄';
  text.append(element('strong', `${icon} ${row.name}`), element('small', row.location, 'meta'));
  const deleted = row.deleted_at ? dates.format(date(row.deleted_at)) : 'Fecha pendiente';
  text.append(element('small', `${deleted} · ${bytes(row.logical_bytes)} · ${labels[row.state]}`, 'meta'));
  if (busy) {
    const done = row.state === 'deleting' ? row.processed_deletion : row.processed_restore;
    text.append(element('small', `${done} de ${row.manifest_items} procesados`, 'meta'));
  }
  if (row.estimated_expiry && available) {
    const remaining = Math.max(0, Math.ceil((date(row.estimated_expiry) - Date.now()) / 86400000));
    text.append(element('small', remaining ? `${remaining} días estimados` : 'Plazo estimado cumplido. Se verificará en S3.',
      remaining <= 3 ? 'warning' : 'meta'));
  }
  const button = element('button', available ? 'Restaurar' : busy ? 'Reanudar' : 'Ver estado');
  button.type = 'button';
  button.addEventListener('click', () => available ? restore(row.id) : busy ? resume(row.id) : showStatus(row.id));
  const actions = element('div', '', 'entry-actions');
  actions.append(button);
  if (row.kind === 'selection' || row.state === 'partial') {
    const details = element('button', row.kind === 'selection' ? 'Ver archivos' : 'Ver estado');
    details.type = 'button';
    details.addEventListener('click', () => row.kind === 'selection' ? showSelection(row.id, 1) : showStatus(row.id));
    actions.append(details);
  }
  wrapper.append(checkbox, text, actions);
  return wrapper;
}

async function update() {
  const id = ++refreshId;
  clearTimeout(timer);
  try {
    const data = await request({ page, q: byId('query').value, kind: byId('kind').value,
      period: byId('period').value, sort: byId('sort').value });
    if (id !== refreshId) return;
    byId('totals').textContent = `${data.totals.elements} elementos · ${bytes(data.totals.logical_bytes)} de tamaño lógico`;
    byId('page').textContent = `Página ${data.page}`;
    byId('previous').disabled = data.page <= 1;
    byId('next').disabled = !data.more;
    const rows = new Map();
    const visible = new Set(data.items.map(row => row.id));
    for (const key of selected) if (!visible.has(key)) selected.delete(key);
    items.replaceChildren();
    for (const row of data.items) {
      const title = group(row.deleted_at);
      if (!rows.has(title)) {
        const section = element('section');
        section.append(element('h2', title));
        rows.set(title, section);
        items.append(section);
      }
      rows.get(title).append(entry(row));
    }
    if (!data.items.length) items.append(element('p', 'Sin elementos para estos filtros.'));
    selectionChanged();
    if (data.items.some(row => ['deleting', 'restoring'].includes(row.state))) {
      timer = setTimeout(update, 5000);
    }
  } catch (error) {
    status.textContent = error.message;
  }
}

async function showSelection(id, requestedPage) {
  try {
    const data = await request({ id, selection: '1', page: requestedPage });
    const dialog = byId('selection-dialog');
    const container = byId('selection-items');
    container.replaceChildren();
    for (const item of data.items) {
      const label = element('p', `${item.name} · ${item.parent_path} · ${bytes(item.size_bytes)} · ${labels[item.state] || item.state}`);
      if (item.state === 'available') {
        const button = element('button', 'Restaurar');
        button.type = 'button';
        button.addEventListener('click', () => {
          dialog.close();
          restore(id, { item: item.id });
        });
        label.append(button);
      }
      container.append(label);
    }
    byId('selection-prev').disabled = data.page <= 1;
    byId('selection-next').disabled = !data.more;
    byId('selection-prev').onclick = () => showSelection(id, data.page - 1);
    byId('selection-next').onclick = () => showSelection(id, data.page + 1);
    if (!dialog.open) dialog.showModal();
  } catch (error) {
    status.textContent = error.message;
  }
}

async function showStatus(id) {
  try {
    const data = await request({ id });
    const counts = Object.entries(data.counts).map(([state, count]) => `${labels[state] || state}: ${count}`);
    const issues = data.issues.map(item => `${item.name} (${labels[item.state]})`);
    status.textContent = [labels[data.state], ...counts, ...issues].join(' · ');
  } catch (error) {
    status.textContent = error.message;
  }
}

async function restore(id, fields = {}, allowDialog = true) {
  try {
    const data = await request({ action: 'restore', id, ...fields }, true);
    selected.delete(id);
    status.textContent = labels[data.state];
    if (byId('restore-dialog').open) byId('restore-dialog').close();
    await update();
  } catch (error) {
    if (allowDialog && error.status === 409 && /conservar ambos|carpeta original|ruta original/.test(error.message)) {
      restoreId = id;
      restoreItem = fields.item || '';
      if (!byId('restore-dialog').open) {
        byId('restore-name').value = '';
        byId('destination-picker').hidden = true;
      }
      byId('restore-message').textContent = error.message;
      if (!byId('restore-dialog').open) byId('restore-dialog').showModal();
    } else {
      status.textContent = error.message;
      if (byId('restore-dialog').open) byId('restore-message').textContent = error.message;
    }
  }
}

async function resume(id) {
  try {
    const data = await request({ action: 'resume', id }, true);
    status.textContent = labels[data.state];
    await update();
  } catch (error) {
    status.textContent = error.message;
  }
}

byId('refresh').addEventListener('click', update);
byId('previous').addEventListener('click', () => { page--; update(); });
byId('next').addEventListener('click', () => { page++; update(); });
for (const field of ['kind', 'period', 'sort']) {
  byId(field).addEventListener('change', () => { page = 1; update(); });
}
let searchDebounce;
byId('query').addEventListener('input', () => {
  clearTimeout(searchDebounce);
  searchDebounce = setTimeout(() => { page = 1; update(); }, 250);
});
byId('select-page').addEventListener('change', event => {
  const checked = event.target.checked;
  for (const checkbox of items.querySelectorAll('input[type=checkbox]:enabled')) {
    checkbox.checked = checked;
    checkbox.dispatchEvent(new Event('change'));
  }
});
byId('restore-selected').addEventListener('click', async () => {
  const ids = [...selected];
  byId('restore-selected').disabled = true;
  try {
    const results = await request({ action: 'restore_many', ids: JSON.stringify(ids) }, true);
    let queued = 0;
    const errors = [];
    for (const [id, result] of Object.entries(results)) {
      if (result.error) {
        errors.push(result.error);
      } else {
        queued++;
        selected.delete(id);
      }
    }
    status.textContent = [`${queued} operaciones aceptadas`, ...new Set(errors)].join(' · ');
    await update();
  } catch (error) {
    status.textContent = error.message;
  }
  selectionChanged();
});
async function showDestinations(path = '', label = 'Mis datos') {
  try {
    const options = await request({ destinations: '1', parent: path });
    destinationPath = options.parent;
    destinationParent = options.up;
    destinationLabel = label;
    byId('destination-picker').hidden = false;
    byId('destination-label').textContent = destinationLabel;
    byId('destination-up').disabled = options.up === null;
    const children = byId('destination-options');
    children.replaceChildren();
    for (const folder of options.folders) {
      const button = element('button', folder.name);
      button.type = 'button';
      button.addEventListener('click', () => showDestinations(folder.path, folder.name));
      children.append(button);
    }
  } catch (error) {
    byId('restore-message').textContent = error.message;
  }
}

byId('choose-destination').addEventListener('click', () => showDestinations());
byId('destination-up').addEventListener('click', () => showDestinations(destinationParent || '', 'Carpeta superior'));
byId('destination-use').addEventListener('click', () => restore(restoreId, {
  destination: destinationPath, name: byId('restore-name').value.trim(), item: restoreItem
}));
byId('rebuild-parent').addEventListener('click', () => restore(restoreId, { rebuild: 1, item: restoreItem }));
byId('rename-restore').addEventListener('click', () => {
  const name = byId('restore-name').value.trim();
  if (name) restore(restoreId, { name, item: restoreItem });
});
byId('keep-both').addEventListener('click', () => restore(restoreId, { keep_both: 1, item: restoreItem }));
byId('selection-close').addEventListener('click', () => byId('selection-dialog').close());
byId('cancel-restore').addEventListener('click', () => byId('restore-dialog').close());
if (window.top !== window) document.querySelector('.return-link').hidden = true;
update();
