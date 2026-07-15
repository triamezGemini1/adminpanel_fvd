/**
 * Panel de solicitudes v2 — fetch + delegación + un solo <dialog>.
 */
(function () {
  'use strict';

  // Modo embebido en el panel (iframe / ?embed=1): ocultar chrome duplicado
  try {
    const params = new URLSearchParams(window.location.search);
    if (params.get('embed') === '1' || window.self !== window.top) {
      document.body.classList.add('is-embed');
    }
  } catch (_e) {
    /* ignore */
  }

  const API_AUTH = 'api/auth';
  const API_SOL = 'api/solicitudes';

  /** @type {string|null} */
  let csrfToken = null;

  /** @type {object|null} */
  let currentUser = null;

  const el = {
    gate: document.getElementById('gate-login'),
    gateMsg: document.getElementById('gate-msg'),
    panel: document.getElementById('sol-panel'),
    userChip: document.getElementById('user-chip'),
    btnLogout: document.getElementById('btn-logout'),
    solMsg: document.getElementById('sol-msg'),
    tbody: document.getElementById('sol-tbody'),
    filterForm: document.getElementById('filter-form'),
    filtroTipo: document.getElementById('filtro-tipo'),
    filtroEstatus: document.getElementById('filtro-estatus'),
    btnRefresh: document.getElementById('btn-refresh'),
    cntTotal: document.getElementById('cnt-total'),
    cntAfil: document.getElementById('cnt-afil'),
    cntTras: document.getElementById('cnt-tras'),
    cntCarn: document.getElementById('cnt-carn'),
    dialog: document.getElementById('sol-dialog'),
    dialogForm: document.getElementById('sol-dialog-form'),
    dialogTitle: document.getElementById('sol-dialog-title'),
    dialogSummary: document.getElementById('sol-dialog-summary'),
    dialogId: document.getElementById('dialog-id'),
    dialogAccion: document.getElementById('dialog-accion'),
    dialogMotivo: document.getElementById('dialog-motivo'),
    motivoWrap: document.getElementById('motivo-wrap'),
    dialogConfirm: document.getElementById('dialog-confirm'),
    dialogCancel: document.getElementById('dialog-cancel'),
    dialogMsg: document.getElementById('dialog-msg'),
  };

  function dash(value) {
    if (value === null || value === undefined || String(value).trim() === '') {
      return '-';
    }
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
    if (payload?.data?.csrf_token) {
      csrfToken = payload.data.csrf_token;
    }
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
      el.userChip.appendChild(
        document.createTextNode(` · ${dash(currentUser.active_role)}`)
      );
    }
  }

  function renderCounters(c) {
    if (!c) return;
    el.cntTotal.textContent = String(c.pendientes_total ?? 0);
    el.cntAfil.textContent = String(c.afiliaciones ?? 0);
    el.cntTras.textContent = String(c.traspasos ?? 0);
    el.cntCarn.textContent = String(c.carnets ?? 0);
  }

  function cell(text, className) {
    const td = document.createElement('td');
    if (className) td.className = className;
    const value = dash(text);
    td.textContent = value;
    if (value === '-') td.classList.add('empty-dash');
    return td;
  }

  function renderRows(items) {
    if (!el.tbody) return;
    el.tbody.innerHTML = '';

    if (!items || items.length === 0) {
      const tr = document.createElement('tr');
      const td = document.createElement('td');
      td.colSpan = 8;
      td.className = 'sol-empty';
      td.textContent = 'No hay solicitudes para los filtros seleccionados.';
      tr.appendChild(td);
      el.tbody.appendChild(tr);
      return;
    }

    items.forEach((item) => {
      const tr = document.createElement('tr');
      tr.dataset.id = String(item.id);

      tr.appendChild(cell(item.id));
      const tipoTd = document.createElement('td');
      const badgeTipo = document.createElement('span');
      badgeTipo.className = `badge badge-${item.tipo || 'otro'}`;
      badgeTipo.textContent = dash(item.tipo_label || item.tipo);
      tipoTd.appendChild(badgeTipo);
      tr.appendChild(tipoTd);

      tr.appendChild(cell(item.nombre, 'col-nombre'));
      tr.appendChild(cell(item.cedula));
      tr.appendChild(cell(item.categoria));
      tr.appendChild(cell(item.observaciones));

      const estTd = document.createElement('td');
      const badgeEst = document.createElement('span');
      badgeEst.className = `badge badge-${item.estatus_label || 'pendiente'}`;
      badgeEst.textContent = dash(item.estatus_label);
      estTd.appendChild(badgeEst);
      tr.appendChild(estTd);

      const actTd = document.createElement('td');
      const wrap = document.createElement('div');
      wrap.className = 'row-actions';
      if ((item.estatus_label || '') === 'pendiente') {
        const btnOk = document.createElement('button');
        btnOk.type = 'button';
        btnOk.className = 'btn-ok';
        btnOk.dataset.action = 'aprobar';
        btnOk.dataset.id = String(item.id);
        btnOk.dataset.nombre = item.nombre || '';
        btnOk.dataset.tipo = item.tipo_label || item.tipo || '';
        btnOk.textContent = 'Aprobar';

        const btnNo = document.createElement('button');
        btnNo.type = 'button';
        btnNo.className = 'btn-danger';
        btnNo.dataset.action = 'rechazar';
        btnNo.dataset.id = String(item.id);
        btnNo.dataset.nombre = item.nombre || '';
        btnNo.dataset.tipo = item.tipo_label || item.tipo || '';
        btnNo.textContent = 'Rechazar';

        wrap.appendChild(btnOk);
        wrap.appendChild(btnNo);
      } else {
        wrap.textContent = '-';
        wrap.classList.add('empty-dash');
      }
      actTd.appendChild(wrap);
      tr.appendChild(actTd);

      el.tbody.appendChild(tr);
    });
  }

  async function loadList() {
    const tipo = el.filtroTipo?.value || 'todas';
    const estatus = el.filtroEstatus?.value || 'pendiente';
    const qs = new URLSearchParams({ tipo, estatus });
    const { response, payload } = await api(API_SOL, `listar.php?${qs.toString()}`);

    if (response.status === 401) {
      showGate('Sesión expirada. Vuelva a iniciar sesión.');
      return;
    }
    if (response.status === 403) {
      showGate(payload?.message || 'Sin permiso para ver solicitudes.');
      return;
    }
    if (!response.ok || !payload?.ok) {
      throw new Error(payload?.message || `Error HTTP ${response.status}`);
    }

    showPanel();
    renderCounters(payload.data.contadores);
    renderRows(payload.data.items || []);
    setMsg(el.solMsg, '', null);
  }

  function openDialog(accion, id, nombre, tipo) {
    if (!el.dialog) return;
    el.dialogId.value = String(id);
    el.dialogAccion.value = accion;
    el.dialogMotivo.value = '';
    setMsg(el.dialogMsg, '', null);

    const esRechazo = accion === 'rechazar';
    el.dialogTitle.textContent = esRechazo ? 'Rechazar solicitud' : 'Aprobar solicitud';
    el.dialogSummary.textContent = `#${id} · ${dash(tipo)} · ${dash(nombre)}`;
    el.motivoWrap.hidden = !esRechazo;
    el.dialogMotivo.required = esRechazo;
    el.dialogConfirm.className = esRechazo ? 'btn-danger' : 'btn-ok';
    el.dialogConfirm.textContent = esRechazo ? 'Confirmar rechazo' : 'Confirmar aprobación';

    el.dialog.showModal();
  }

  async function procesar(id, accion, motivo) {
    const body = { id: Number(id), accion, csrf_token: csrfToken };
    if (accion === 'rechazar') body.motivo = motivo;

    const { response, payload } = await api(API_SOL, 'procesar.php', {
      method: 'POST',
      body: JSON.stringify(body),
    });

    if (!response.ok || !payload?.ok) {
      throw new Error(payload?.message || `Error HTTP ${response.status}`);
    }
    return payload.data.solicitud;
  }

  // Delegación de clics en la tabla
  if (el.tbody) {
    el.tbody.addEventListener('click', (event) => {
      const btn = event.target.closest('button[data-action]');
      if (!btn) return;
      const accion = btn.dataset.action;
      const id = btn.dataset.id;
      if (!accion || !id) return;
      openDialog(accion, id, btn.dataset.nombre || '', btn.dataset.tipo || '');
    });
  }

  if (el.dialogForm) {
    el.dialogForm.addEventListener('submit', async (event) => {
      event.preventDefault();
      const id = el.dialogId.value;
      const accion = el.dialogAccion.value;
      const motivo = el.dialogMotivo.value.trim();
      if (accion === 'rechazar' && motivo === '') {
        setMsg(el.dialogMsg, 'Indique el motivo del rechazo.', 'error');
        return;
      }
      el.dialogConfirm.disabled = true;
      try {
        await procesar(id, accion, motivo);
        el.dialog.close();
        setMsg(el.solMsg, accion === 'aprobar' ? 'Solicitud aprobada.' : 'Solicitud rechazada.', 'ok');
        await loadList();
      } catch (err) {
        setMsg(el.dialogMsg, err.message || 'No se pudo procesar.', 'error');
      } finally {
        el.dialogConfirm.disabled = false;
      }
    });
  }

  if (el.dialogCancel) {
    el.dialogCancel.addEventListener('click', () => el.dialog.close());
  }

  if (el.dialog) {
    el.dialog.addEventListener('click', (event) => {
      if (event.target === el.dialog) el.dialog.close();
    });
  }

  if (el.filterForm) {
    el.filterForm.addEventListener('submit', async (event) => {
      event.preventDefault();
      try {
        await loadList();
      } catch (err) {
        setMsg(el.solMsg, err.message || 'Error al filtrar.', 'error');
      }
    });
  }

  if (el.btnRefresh) {
    el.btnRefresh.addEventListener('click', async () => {
      try {
        await loadList();
      } catch (err) {
        setMsg(el.solMsg, err.message || 'Error al actualizar.', 'error');
      }
    });
  }

  if (el.btnLogout) {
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
  }

  function applyUrlFilters() {
    try {
      const params = new URLSearchParams(window.location.search);
      const tipo = String(params.get('tipo') || '').trim();
      const estatus = String(params.get('estatus') || '').trim();
      if (el.filtroTipo && tipo !== '') {
        const allowed = ['todas', 'afiliacion', 'traspaso', 'carnet'];
        if (allowed.includes(tipo)) el.filtroTipo.value = tipo;
      }
      if (el.filtroEstatus && estatus !== '') {
        const allowed = ['pendiente', 'aprobada', 'rechazada', 'todas'];
        if (allowed.includes(estatus)) el.filtroEstatus.value = estatus;
      }
    } catch (_err) {
      /* ignore */
    }
  }

  async function init() {
    await ensureCsrf();
    const { response, payload } = await api(API_AUTH, 'me.php');
    if (!response.ok || !payload?.ok || !payload.data?.user) {
      showGate('Debe iniciar sesión para continuar.');
      return;
    }
    currentUser = payload.data.user;
    const role = currentUser.active_role;
    if (role !== 'admin_general' && role !== 'admin_asociacion') {
      showGate('Este panel requiere perfil Admin General o Admin Asociación.');
      return;
    }
    applyUrlFilters();
    showPanel();
    await loadList();
  }

  init().catch((err) => {
    showGate(err.message || 'No se pudo inicializar el panel.');
  });
})();
