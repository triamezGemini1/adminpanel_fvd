/**
 * Campeonatos v2 — listado, inscritos, bitácora e inscripción vía dialog único.
 */
(function () {
  'use strict';

  try {
    const params = new URLSearchParams(window.location.search);
    if (params.get('embed') === '1' || window.self !== window.top) {
      document.body.classList.add('is-embed');
    }
  } catch (_e) {
    /* ignore */
  }

  const API_AUTH = 'api/auth';
  const API_CAMP = 'api/campeonatos';

  /** @type {string|null} */
  let csrfToken = null;
  /** @type {object|null} */
  let currentUser = null;
  /** @type {number|null} */
  let selectedTorneoId = null;
  /** @type {object|null} */
  let selectedTorneo = null;

  const el = {
    gate: document.getElementById('gate-login'),
    gateMsg: document.getElementById('gate-msg'),
    panel: document.getElementById('camp-panel'),
    userChip: document.getElementById('user-chip'),
    btnLogout: document.getElementById('btn-logout'),
    campMsg: document.getElementById('camp-msg'),
    filterForm: document.getElementById('filter-form'),
    filtroEstatus: document.getElementById('filtro-estatus'),
    torneosBody: document.getElementById('torneos-tbody'),
    inscritosBody: document.getElementById('inscritos-tbody'),
    inscritosTitle: document.getElementById('inscritos-title'),
    btnInscribir: document.getElementById('btn-inscribir'),
    bitacora: document.getElementById('bitacora-list'),
    stAbiertos: document.getElementById('st-abiertos'),
    stCerrados: document.getElementById('st-cerrados'),
    stFinalizados: document.getElementById('st-finalizados'),
    dialog: document.getElementById('insc-dialog'),
    form: document.getElementById('insc-form'),
    dialogTorneoId: document.getElementById('dialog-torneo-id'),
    dialogAtletaId: document.getElementById('dialog-atleta-id'),
    dialogSummary: document.getElementById('insc-dialog-summary'),
    dialogMsg: document.getElementById('insc-dialog-msg'),
    eligBox: document.getElementById('elig-box'),
    cancel: document.getElementById('insc-cancel'),
  };

  function dash(value) {
    if (value === null || value === undefined || String(value).trim() === '') return '-';
    return String(value);
  }

  function setMsg(node, text, type) {
    if (!node) return;
    node.textContent = text || '';
    node.classList.remove('error', 'ok');
    if (type) node.classList.add(type);
  }

  async function api(base, path, options = {}) {
    const headers = Object.assign({ Accept: 'application/json' }, options.headers || {});
    if (options.body && !headers['Content-Type']) {
      headers['Content-Type'] = 'application/json';
    }
    if (csrfToken && (options.method || 'GET').toUpperCase() !== 'GET') {
      headers['X-CSRF-Token'] = csrfToken;
    }
    const response = await fetch(`${base}/${path}`, {
      credentials: 'same-origin',
      ...options,
      headers,
    });
    let payload = null;
    try {
      payload = await response.json();
    } catch (_e) {
      throw new Error('Respuesta no JSON del servidor.');
    }
    if (payload?.data?.csrf_token) csrfToken = payload.data.csrf_token;
    return { response, payload };
  }

  async function ensureCsrf() {
    const { response, payload } = await api(API_AUTH, 'csrf.php');
    if (!response.ok || !payload?.ok) {
      throw new Error(payload?.message || 'No se pudo obtener CSRF.');
    }
    csrfToken = payload.data.csrf_token;
  }

  function showGate(message) {
    if (el.panel) el.panel.hidden = true;
    if (el.gate) el.gate.hidden = false;
    setMsg(el.gateMsg, message || '', message ? 'error' : null);
  }

  function showPanel() {
    if (el.gate) el.gate.hidden = true;
    if (el.panel) el.panel.hidden = false;
    if (el.userChip && currentUser) {
      const name = dash(currentUser.nombre);
      el.userChip.innerHTML = '';
      const strong = document.createElement('strong');
      strong.className = name === '-' ? 'empty-dash' : 'name-cap';
      strong.textContent = name;
      el.userChip.appendChild(strong);
      el.userChip.appendChild(document.createTextNode(` · ${dash(currentUser.active_role)}`));
    }
  }

  function cell(text, className) {
    const td = document.createElement('td');
    if (className) td.className = className;
    const v = dash(text);
    td.textContent = v;
    if (v === '-') td.classList.add('empty-dash');
    return td;
  }

  function canInscribe() {
    const role = currentUser?.active_role;
    return role === 'admin_general' || role === 'admin_asociacion';
  }

  function renderTorneos(items) {
    el.torneosBody.innerHTML = '';
    if (!items || items.length === 0) {
      const tr = document.createElement('tr');
      const td = document.createElement('td');
      td.colSpan = 8;
      td.className = 'empty-dash';
      td.style.textAlign = 'center';
      td.style.padding = '1rem';
      td.textContent = 'No hay campeonatos para el filtro.';
      tr.appendChild(td);
      el.torneosBody.appendChild(tr);
      return;
    }

    items.forEach((item) => {
      const tr = document.createElement('tr');
      tr.dataset.id = String(item.id);
      if (selectedTorneoId === item.id) tr.classList.add('is-selected');

      tr.appendChild(cell(item.id));
      tr.appendChild(cell(item.nombre, 'col-nombre'));
      tr.appendChild(cell(item.fechator));
      tr.appendChild(cell(item.categoria_evento));

      let cuposTxt = '-';
      if ((item.cupos || 0) > 0) {
        cuposTxt = `${item.cupos_restantes ?? item.cupos}/${item.cupos}`;
      }
      tr.appendChild(cell(cuposTxt));
      tr.appendChild(cell(item.inscritos_count));

      const estTd = document.createElement('td');
      const badge = document.createElement('span');
      badge.className = `badge badge-${item.estatus_operativo || 'otros'}`;
      badge.textContent = dash(item.estatus_operativo);
      estTd.appendChild(badge);
      tr.appendChild(estTd);

      const actTd = document.createElement('td');
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'ghost';
      btn.dataset.action = 'select';
      btn.dataset.id = String(item.id);
      btn.textContent = 'Ver';
      actTd.appendChild(btn);

      if (canInscribe() && item.estatus_operativo === 'abiertos') {
        const btnIn = document.createElement('button');
        btnIn.type = 'button';
        btnIn.className = 'btn-ok';
        btnIn.style.marginLeft = '0.25rem';
        btnIn.dataset.action = 'inscribir';
        btnIn.dataset.id = String(item.id);
        btnIn.dataset.nombre = item.nombre || '';
        btnIn.textContent = 'Inscribir';
        actTd.appendChild(btnIn);
      }
      tr.appendChild(actTd);
      el.torneosBody.appendChild(tr);
    });
  }

  function renderInscritos(items, torneo) {
    el.inscritosBody.innerHTML = '';
    el.inscritosTitle.textContent = torneo
      ? `Inscritos · ${dash(torneo.nombre)}`
      : 'Inscritos';

    const abierto = torneo && torneo.estatus_operativo === 'abiertos' && canInscribe();
    el.btnInscribir.disabled = !abierto;

    if (!items || items.length === 0) {
      const tr = document.createElement('tr');
      const td = document.createElement('td');
      td.colSpan = 5;
      td.className = 'empty-dash';
      td.style.textAlign = 'center';
      td.style.padding = '1rem';
      td.textContent = torneo ? 'Sin inscritos aún.' : 'Seleccione un campeonato';
      tr.appendChild(td);
      el.inscritosBody.appendChild(tr);
      return;
    }

    items.forEach((row) => {
      const tr = document.createElement('tr');
      tr.appendChild(cell(row.numero));
      tr.appendChild(cell(row.nombre, 'col-nombre'));
      tr.appendChild(cell(row.cedula));
      tr.appendChild(cell(row.categoria));
      tr.appendChild(cell(row.estatus_label));
      el.inscritosBody.appendChild(tr);
    });
  }

  function renderBitacora(items) {
    el.bitacora.innerHTML = '';
    if (!items || items.length === 0) {
      const li = document.createElement('li');
      li.className = 'empty-dash';
      li.textContent = 'Sin movimientos aún.';
      el.bitacora.appendChild(li);
      return;
    }
    items.forEach((row) => {
      const li = document.createElement('li');
      const title = document.createElement('div');
      const name = dash(row.atleta_nombre);
      title.innerHTML = '';
      const strong = document.createElement('strong');
      strong.className = name === '-' ? 'empty-dash' : 'name-cap';
      strong.textContent = name;
      title.appendChild(strong);
      title.appendChild(document.createTextNode(` → ${dash(row.torneo_nombre)}`));

      const meta = document.createElement('div');
      meta.className = 'meta';
      meta.textContent = `${dash(row.created_at)} · cat. ${dash(row.categoria)} · #${row.id}`;

      li.appendChild(title);
      li.appendChild(meta);
      el.bitacora.appendChild(li);
    });
  }

  async function loadList(keepSelection) {
    const estatus = el.filtroEstatus?.value || 'todos';
    const params = new URLSearchParams({ estatus });
    if (keepSelection && selectedTorneoId) {
      params.set('torneo_id', String(selectedTorneoId));
    }
    const { response, payload } = await api(API_CAMP, `listar.php?${params.toString()}`);
    if (response.status === 401) {
      showGate('Sesión expirada.');
      return;
    }
    if (!response.ok || !payload?.ok) {
      throw new Error(payload?.message || `Error HTTP ${response.status}`);
    }

    showPanel();
    const data = payload.data;
    el.stAbiertos.textContent = String(data.totales?.abiertos ?? 0);
    el.stCerrados.textContent = String(data.totales?.cerrados ?? 0);
    el.stFinalizados.textContent = String(data.totales?.finalizados ?? 0);

    renderTorneos(data.items || []);
    renderBitacora(data.bitacora || []);

    if (keepSelection && selectedTorneoId && data.torneo) {
      selectedTorneo = data.torneo;
      renderInscritos(data.inscritos || [], data.torneo);
    } else if (!keepSelection) {
      selectedTorneoId = null;
      selectedTorneo = null;
      renderInscritos([], null);
    }
  }

  async function selectTorneo(id) {
    selectedTorneoId = Number(id);
    const estatus = el.filtroEstatus?.value || 'todos';
    const params = new URLSearchParams({
      estatus,
      torneo_id: String(selectedTorneoId),
    });
    const { response, payload } = await api(API_CAMP, `listar.php?${params.toString()}`);
    if (!response.ok || !payload?.ok) {
      throw new Error(payload?.message || 'No se pudo cargar el detalle.');
    }
    selectedTorneo = payload.data.torneo;
    renderTorneos(payload.data.items || []);
    renderInscritos(payload.data.inscritos || [], selectedTorneo);
    renderBitacora(payload.data.bitacora || []);
  }

  function openInscribir(torneoId, nombre) {
    if (!canInscribe()) return;
    el.dialogTorneoId.value = String(torneoId);
    el.dialogAtletaId.value = '';
    el.dialogSummary.textContent = `Campeonato #${torneoId} · ${dash(nombre)}`;
    el.eligBox.hidden = true;
    el.eligBox.textContent = '';
    setMsg(el.dialogMsg, '', null);
    el.dialog.showModal();
    el.dialogAtletaId.focus();
  }

  async function submitInscripcion(torneoId, atletaId) {
    const { response, payload } = await api(API_CAMP, 'inscribir_atleta.php', {
      method: 'POST',
      body: JSON.stringify({
        torneo_id: Number(torneoId),
        atleta_id: Number(atletaId),
        csrf_token: csrfToken,
      }),
    });

    if (response.status === 422) {
      const motivos = payload?.data?.elegibilidad?.motivos || [];
      const msg = payload?.message || 'No elegible.';
      el.eligBox.hidden = false;
      el.eligBox.textContent = motivos.length ? motivos.join(' ') : msg;
      throw new Error(msg);
    }
    if (response.status === 400 || response.status === 403) {
      throw new Error(payload?.message || `Error HTTP ${response.status}`);
    }
    if (!response.ok || !payload?.ok) {
      throw new Error(payload?.message || `Error HTTP ${response.status}`);
    }
    return payload.data.inscripcion;
  }

  // Delegación botones tabla torneos
  el.torneosBody.addEventListener('click', async (event) => {
    const btn = event.target.closest('button[data-action]');
    if (!btn) return;
    const id = btn.dataset.id;
    if (!id) return;
    try {
      if (btn.dataset.action === 'select') {
        await selectTorneo(id);
      } else if (btn.dataset.action === 'inscribir') {
        selectedTorneoId = Number(id);
        openInscribir(id, btn.dataset.nombre || '');
      }
    } catch (err) {
      setMsg(el.campMsg, err.message || 'Error', 'error');
    }
  });

  el.btnInscribir.addEventListener('click', () => {
    if (!selectedTorneoId || !selectedTorneo) return;
    openInscribir(selectedTorneoId, selectedTorneo.nombre || '');
  });

  el.form.addEventListener('submit', async (event) => {
    event.preventDefault();
    const torneoId = el.dialogTorneoId.value;
    const atletaId = el.dialogAtletaId.value;
    el.eligBox.hidden = true;
    setMsg(el.dialogMsg, '', null);
    try {
      const result = await submitInscripcion(torneoId, atletaId);
      el.dialog.close();
      setMsg(
        el.campMsg,
        `Inscrito #${result.numero} · ${dash(result.nombre_atleta)} · cat. ${dash(result.categoria)}`,
        'ok'
      );
      selectedTorneoId = Number(torneoId);
      await loadList(true);
    } catch (err) {
      setMsg(el.dialogMsg, err.message || 'No se pudo inscribir.', 'error');
    }
  });

  el.cancel.addEventListener('click', () => el.dialog.close());
  el.dialog.addEventListener('click', (event) => {
    if (event.target === el.dialog) el.dialog.close();
  });

  el.filterForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    try {
      await loadList(false);
    } catch (err) {
      setMsg(el.campMsg, err.message || 'Error al filtrar.', 'error');
    }
  });

  el.btnLogout.addEventListener('click', async () => {
    try {
      await api(API_AUTH, 'logout.php', {
        method: 'POST',
        body: JSON.stringify({ csrf_token: csrfToken }),
      });
    } catch (_e) {
      /* ignore */
    }
    window.location.href = 'index.html';
  });

  async function init() {
    await ensureCsrf();
    const { response, payload } = await api(API_AUTH, 'me.php');
    if (!response.ok || !payload?.ok || !payload.data?.user) {
      showGate('Debe iniciar sesión para continuar.');
      return;
    }
    currentUser = payload.data.user;
    showPanel();
    await loadList(false);
  }

  init().catch((err) => showGate(err.message || 'No se pudo inicializar.'));
})();
