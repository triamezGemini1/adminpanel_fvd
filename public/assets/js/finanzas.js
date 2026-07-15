/**
 * Finanzas v2 — estado de cuenta, resultado de evento y registro de gastos.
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
  const API_FIN = 'api/finanzas';

  /** @type {string|null} */
  let csrfToken = null;
  /** @type {object|null} */
  let currentUser = null;
  /** @type {object} */
  let categorias = {};

  const el = {
    gate: document.getElementById('gate-login'),
    gateMsg: document.getElementById('gate-msg'),
    panel: document.getElementById('fin-panel'),
    userChip: document.getElementById('user-chip'),
    btnLogout: document.getElementById('btn-logout'),
    finMsg: document.getElementById('fin-msg'),
    filterForm: document.getElementById('filter-form'),
    asociacionId: document.getElementById('asociacion-id'),
    torneoId: document.getElementById('torneo-id'),
    btnGasto: document.getElementById('btn-gasto'),
    kpiCargo: document.getElementById('kpi-cargo'),
    kpiAbonado: document.getElementById('kpi-abonado'),
    kpiSaldo: document.getElementById('kpi-saldo'),
    kpiResultado: document.getElementById('kpi-resultado'),
    cuentaTitle: document.getElementById('cuenta-title'),
    eventoTitle: document.getElementById('evento-title'),
    cuentaBody: document.getElementById('cuenta-tbody'),
    ingresosBody: document.getElementById('ingresos-tbody'),
    egresosBody: document.getElementById('egresos-tbody'),
    dialog: document.getElementById('gasto-dialog'),
    form: document.getElementById('gasto-form'),
    gTorneo: document.getElementById('g-torneo'),
    gFecha: document.getElementById('g-fecha'),
    gCategoria: document.getElementById('g-categoria'),
    gConcepto: document.getElementById('g-concepto'),
    gMonto: document.getElementById('g-monto'),
    gProveedor: document.getElementById('g-proveedor'),
    gNotas: document.getElementById('g-notas'),
    gCancel: document.getElementById('gasto-cancel'),
    gMsg: document.getElementById('gasto-msg'),
  };

  function dash(value) {
    if (value === null || value === undefined || String(value).trim() === '') return '-';
    return String(value);
  }

  function money(n) {
    const v = Number(n);
    if (!Number.isFinite(v)) return '0.00';
    return v.toFixed(2);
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
    const isGeneral = currentUser?.active_role === 'admin_general';
    if (el.asociacionId) {
      el.asociacionId.disabled = !isGeneral;
      if (!isGeneral) {
        el.asociacionId.value = String(currentUser.club_id || currentUser.entidad || '');
      }
    }
  }

  function fillSelect(select, items, placeholder) {
    if (!select) return;
    select.innerHTML = '';
    if (placeholder) {
      const opt = document.createElement('option');
      opt.value = '';
      opt.textContent = placeholder;
      select.appendChild(opt);
    }
    (items || []).forEach((item) => {
      const opt = document.createElement('option');
      opt.value = String(item.id);
      opt.textContent = `#${item.id} · ${dash(item.nombre)}`;
      select.appendChild(opt);
    });
  }

  function renderCuenta(estado) {
    el.cuentaBody.innerHTML = '';
    if (!estado) {
      const tr = document.createElement('tr');
      const td = document.createElement('td');
      td.colSpan = 5;
      td.className = 'empty-dash';
      td.style.textAlign = 'center';
      td.textContent = 'Sin datos de cuenta.';
      tr.appendChild(td);
      el.cuentaBody.appendChild(tr);
      return;
    }

    el.cuentaTitle.textContent = `Estado de cuenta · ${dash(estado.asociacion_nombre)}`;
    const tot = estado.totales || {};
    el.kpiCargo.textContent = money(tot.cargo_total);
    el.kpiAbonado.textContent = money(tot.abonado);
    el.kpiSaldo.textContent = money(tot.saldo);
    el.kpiSaldo.classList.toggle('neg', Number(tot.saldo) > 0);
    el.kpiSaldo.classList.toggle('pos', Number(tot.saldo) <= 0);

    (estado.renglones || []).forEach((row) => {
      const tr = document.createElement('tr');
      const cells = [
        dash(row.label),
        dash(row.cantidad),
        money(row.tarifa),
        money(row.monto),
        dash(row.descripcion),
      ];
      cells.forEach((txt, idx) => {
        const td = document.createElement('td');
        if (idx === 2 || idx === 3) td.className = 'num';
        td.textContent = txt;
        if (txt === '-') td.classList.add('empty-dash');
        tr.appendChild(td);
      });
      el.cuentaBody.appendChild(tr);
    });
  }

  function renderResultado(res) {
    el.ingresosBody.innerHTML = '';
    el.egresosBody.innerHTML = '';
    if (!res) {
      el.eventoTitle.textContent = 'Resultado del evento';
      el.kpiResultado.textContent = '0.00';
      return;
    }

    el.eventoTitle.textContent = `Resultado · ${dash(res.torneo_nombre)}`;
    el.kpiResultado.textContent = money(res.resultado);
    el.kpiResultado.classList.toggle('pos', Number(res.resultado) >= 0);
    el.kpiResultado.classList.toggle('neg', Number(res.resultado) < 0);

    (res.ingresos?.lineas || []).forEach((row) => {
      const tr = document.createElement('tr');
      [dash(row.label), dash(row.cantidad), money(row.monto), dash(row.descripcion)].forEach((txt, idx) => {
        const td = document.createElement('td');
        if (idx === 2) td.className = 'num';
        td.textContent = txt;
        if (txt === '-') td.classList.add('empty-dash');
        tr.appendChild(td);
      });
      el.ingresosBody.appendChild(tr);
    });

    const egresos = res.egresos?.items || [];
    if (egresos.length === 0) {
      const tr = document.createElement('tr');
      const td = document.createElement('td');
      td.colSpan = 4;
      td.className = 'empty-dash';
      td.textContent = 'Sin egresos registrados.';
      tr.appendChild(td);
      el.egresosBody.appendChild(tr);
    } else {
      egresos.forEach((row) => {
        const tr = document.createElement('tr');
        [dash(row.concepto), dash(row.categoria_label || row.categoria), money(row.monto), dash(row.proveedor)].forEach((txt, idx) => {
          const td = document.createElement('td');
          if (idx === 2) td.className = 'num';
          td.textContent = txt;
          if (txt === '-') td.classList.add('empty-dash');
          tr.appendChild(td);
        });
        el.egresosBody.appendChild(tr);
      });
    }
  }

  async function loadGastosMeta() {
    const { response, payload } = await api(API_FIN, 'registro_gastos.php');
    if (!response.ok || !payload?.ok) {
      throw new Error(payload?.message || 'No se pudo cargar catálogo de gastos.');
    }
    categorias = payload.data.categorias || {};
    fillSelect(el.torneoId, payload.data.torneos || [], 'Seleccione torneo');
    fillSelect(el.gTorneo, payload.data.torneos || [], 'Seleccione torneo');

    el.gCategoria.innerHTML = '';
    Object.keys(categorias).forEach((key) => {
      const opt = document.createElement('option');
      opt.value = key;
      opt.textContent = categorias[key];
      el.gCategoria.appendChild(opt);
    });
  }

  async function loadResumen() {
    const params = new URLSearchParams();
    const asoc = el.asociacionId?.value;
    if (asoc) params.set('asociacion_id', asoc);
    const qs = params.toString() ? `?${params.toString()}` : '';
    const { response, payload } = await api(API_FIN, `resumen_asociacion.php${qs}`);
    if (response.status === 401) {
      showGate('Sesión expirada.');
      return;
    }
    if (response.status === 403) {
      showGate(payload?.message || 'Sin permiso financiero.');
      return;
    }
    if (!response.ok || !payload?.ok) {
      throw new Error(payload?.message || `Error HTTP ${response.status}`);
    }
    renderCuenta(payload.data.estado_cuenta);
  }

  async function loadResultado() {
    const torneoId = el.torneoId?.value;
    if (!torneoId) {
      renderResultado(null);
      return;
    }
    const { response, payload } = await api(API_FIN, `resultado_evento.php?torneo_id=${encodeURIComponent(torneoId)}`);
    if (response.status === 403) {
      setMsg(el.finMsg, payload?.message || 'Evento fuera de su alcance.', 'error');
      renderResultado(null);
      return;
    }
    if (!response.ok || !payload?.ok) {
      throw new Error(payload?.message || 'No se pudo calcular el resultado.');
    }
    renderResultado(payload.data.resultado_evento);
  }

  async function refreshAll() {
    await loadResumen();
    await loadResultado();
    setMsg(el.finMsg, '', null);
  }

  el.filterForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    try {
      await refreshAll();
    } catch (err) {
      setMsg(el.finMsg, err.message || 'Error al actualizar.', 'error');
    }
  });

  el.torneoId.addEventListener('change', async () => {
    try {
      await loadResultado();
    } catch (err) {
      setMsg(el.finMsg, err.message || 'Error al cargar resultado.', 'error');
    }
  });

  el.btnGasto.addEventListener('click', () => {
    el.gFecha.value = new Date().toISOString().slice(0, 10);
    if (el.torneoId.value) el.gTorneo.value = el.torneoId.value;
    el.gConcepto.value = '';
    el.gMonto.value = '';
    el.gProveedor.value = '';
    el.gNotas.value = '';
    setMsg(el.gMsg, '', null);
    el.dialog.showModal();
  });

  el.gCancel.addEventListener('click', () => el.dialog.close());
  el.dialog.addEventListener('click', (event) => {
    if (event.target === el.dialog) el.dialog.close();
  });

  el.form.addEventListener('submit', async (event) => {
    event.preventDefault();
    setMsg(el.gMsg, '', null);
    const body = {
      torneo_id: Number(el.gTorneo.value),
      fecha: el.gFecha.value,
      categoria: el.gCategoria.value,
      concepto: el.gConcepto.value.trim(),
      monto: Number(el.gMonto.value),
      proveedor: el.gProveedor.value.trim(),
      notas: el.gNotas.value.trim(),
      csrf_token: csrfToken,
    };
    try {
      const { response, payload } = await api(API_FIN, 'registro_gastos.php', {
        method: 'POST',
        body: JSON.stringify(body),
      });
      if (!response.ok || !payload?.ok) {
        throw new Error(payload?.message || `Error HTTP ${response.status}`);
      }
      el.dialog.close();
      el.torneoId.value = String(body.torneo_id);
      setMsg(el.finMsg, 'Gasto registrado.', 'ok');
      await loadResultado();
    } catch (err) {
      setMsg(el.gMsg, err.message || 'No se pudo guardar.', 'error');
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
    const role = currentUser.active_role;
    if (role !== 'admin_general' && role !== 'admin_asociacion') {
      showGate('Este módulo requiere Admin General o Admin Asociación.');
      return;
    }
    showPanel();
    await loadGastosMeta();
    await refreshAll();
  }

  init().catch((err) => showGate(err.message || 'No se pudo inicializar.'));
})();
