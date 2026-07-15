/**
 * Fase 5–6 — Orquestador SPA multi-rol.
 * Roles: admin_general | admin_asociacion | usuario_comun
 * Maps(route) · zero recargas PHP · dialog único.
 */
(function (global) {
  'use strict';

  const PANEL_API_BY_ROLE = {
    admin_general: 'api/admin_general/dashboard_data.php',
    admin_asociacion: 'api/admin_asociacion/dashboard_data.php',
    usuario_comun: 'api/usuario_comun/dashboard_data.php',
  };

  const AUTH_ME = 'api/auth/me.php';
  const AUTH_CSRF = 'api/auth/csrf.php';
  const PAGE_SIZE_DEFAULT = 15;
  const AUTH_LOGOUT = 'api/auth/logout.php';
  const AUTH_SWITCH = 'api/auth/switch_role.php';

  const ROLE_META = {
    admin_general: {
      title: 'Panel de control',
      pill: 'ADMIN GENERAL',
      sub: 'Federación Venezolana de Dominó — supervisión nacional',
      brand: 'Panel',
    },
    admin_asociacion: {
      title: 'Panel de control',
      pill: 'ADMIN ASOCIACIÓN',
      sub: 'Federación Venezolana de Dominó — gestión regional',
      brand: 'Panel',
    },
    usuario_comun: {
      title: 'Mi panel',
      pill: 'ATLETA',
      sub: 'Perfil, categoría FVD e historial de participaciones',
      brand: 'Usuario',
    },
  };

  /** KPIs del home admin: misma grilla pastel para gral y asoc */
  const KPI_DEFS_ADMIN = [
    { key: 'activos', label: 'Atletas activos', cls: 'ag-kpi--activos' },
    { key: 'hombres_activos', label: 'Hombres activos', cls: 'ag-kpi--hombres-a' },
    { key: 'mujeres_activas', label: 'Mujeres activas', cls: 'ag-kpi--mujeres-a' },
    { key: 'total_atletas', label: 'Total atletas', cls: 'ag-kpi--total' },
    { key: 'asociaciones', label: 'Asociaciones', cls: 'ag-kpi--asoc' },
    { key: 'inactivos', label: 'Inactivos', cls: 'ag-kpi--inactivos' },
    { key: 'hombres_inactivos', label: 'Hombres inactivos', cls: 'ag-kpi--hombres-i' },
    { key: 'mujeres_inactivas', label: 'Mujeres inactivas', cls: 'ag-kpi--mujeres-i' },
    { key: 'torneos_activos', label: 'Torneos activos', cls: 'ag-kpi--torneos' },
    { key: 'proximos_eventos', label: 'Próx. eventos', cls: 'ag-kpi--prox' },
  ];

  const KPI_DEFS_BY_ROLE = {
    admin_general: KPI_DEFS_ADMIN,
    admin_asociacion: KPI_DEFS_ADMIN,
    usuario_comun: [
      { key: 'participaciones', label: 'Participaciones', cls: 'ag-kpi--total' },
      { key: 'numfvd', label: 'Nº FVD', cls: 'ag-kpi--asoc' },
      { key: 'activo', label: 'Activo', cls: 'ag-kpi--activos' },
    ],
  };

  /** @type {string|null} */
  let activeRole = null;
  /** @type {object|null} */
  let panelData = null;
  /** @type {object|null} */
  let currentRoute = null;
  /** @type {string|null} */
  let csrfToken = null;
  /** @type {object|null} */
  let currentUser = null;
  /** @type {AbortController|null} */
  let activeAbort = null;
  /** @type {{ ymd: string, list: object[], calendarData: object|null }|null} */
  let diaEventosCtx = null;

  const el = {
    root: document.getElementById('ag-dash'),
    home: document.getElementById('ag-home'),
    workspace: document.getElementById('ag-workspace'),
    kpiGrid: document.getElementById('kpi-grid'),
    opsGrid: document.getElementById('ops-grid'),
    date: document.getElementById('ag-date'),
    flagsPill: document.getElementById('ag-flags-pill'),
    msg: document.getElementById('ag-msg'),
    btnHome: document.getElementById('btn-ag-home'),
    wsTitle: document.getElementById('ag-workspace-title'),
    wsStatus: document.getElementById('ag-workspace-status'),
    view: document.getElementById('ag-workspace-view'),
    userChip: document.getElementById('user-chip'),
    btnLogout: document.getElementById('btn-logout'),
    btnSwitch: document.getElementById('btn-switch-role'),
    noticeDialog: document.getElementById('ag-notice-dialog'),
    noticeTitle: document.getElementById('ag-notice-title'),
    noticeBody: document.getElementById('ag-notice-body'),
    noticeClose: document.getElementById('ag-notice-close'),
    roleDialog: document.getElementById('role-dialog'),
    roleForm: document.getElementById('role-form'),
    roleSelect: document.getElementById('role-select'),
    btnCancelRole: document.getElementById('btn-cancel-role'),
  };

  function fmtNum(n) {
    return Number(n || 0).toLocaleString('es-VE');
  }

  function esc(s) {
    return String(s ?? '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }

  function setMsg(text, type) {
    if (!el.msg) return;
    el.msg.textContent = text || '';
    el.msg.classList.remove('error', 'ok');
    if (type) el.msg.classList.add(type);
  }

  function setWsStatus(text) {
    if (el.wsStatus) el.wsStatus.textContent = text || '';
  }

  function notify(title, body) {
    if (el.noticeDialog && typeof el.noticeDialog.showModal === 'function') {
      if (el.noticeTitle) el.noticeTitle.textContent = title || 'Aviso';
      if (el.noticeBody) el.noticeBody.textContent = body || '';
      el.noticeDialog.showModal();
      return;
    }
    window.alert(`${title || 'Aviso'}\n\n${body || ''}`);
  }

  function apiUrl(api, params) {
    const raw = String(api || '');
    const rel = raw.split('?')[0];
    const qs = new URLSearchParams(raw.includes('?') ? raw.split('?')[1] : '');
    Object.entries(params || {}).forEach(([k, v]) => {
      if (v === null || v === undefined || v === '') return;
      qs.set(k, String(v));
    });
    const s = qs.toString();
    return s ? `${rel}?${s}` : rel;
  }

  async function fetchJson(path, options = {}) {
    const headers = Object.assign({ Accept: 'application/json' }, options.headers || {});
    if (options.body && !headers['Content-Type']) {
      headers['Content-Type'] = 'application/json';
    }
    if (csrfToken && (options.method || 'GET').toUpperCase() !== 'GET') {
      headers['X-CSRF-Token'] = csrfToken;
    }

    const response = await fetch(path, {
      credentials: 'same-origin',
      ...options,
      headers,
    });

    let payload = null;
    try {
      payload = await response.json();
    } catch (_err) {
      throw new Error('Respuesta no JSON del servidor.');
    }

    if (payload?.data?.csrf_token) {
      csrfToken = payload.data.csrf_token;
    }

    if (response.status === 401) {
      throw Object.assign(new Error(payload?.message || 'No autenticado.'), { code: 401 });
    }
    if (!response.ok || !payload?.ok) {
      throw Object.assign(new Error(payload?.message || `Error HTTP ${response.status}`), {
        code: response.status,
      });
    }

    return payload.data;
  }

  function showHome() {
    currentRoute = null;
    if (activeAbort) {
      activeAbort.abort();
      activeAbort = null;
    }
    if (el.home) el.home.hidden = false;
    if (el.workspace) el.workspace.hidden = true;
    if (el.view) el.view.innerHTML = '';
  }

  function openWorkspace(title) {
    if (el.home) el.home.hidden = true;
    if (el.workspace) el.workspace.hidden = false;
    if (el.wsTitle) el.wsTitle.textContent = title || 'Módulo';
  }

  function setViewHtml(html) {
    if (el.view) el.view.innerHTML = html;
  }

  /* —— Renderizadores —— */

  function tipoSolicitudLabel(tipo) {
    const t = String(tipo || '').toLowerCase();
    if (t === 'afiliacion') return 'Afiliaciones';
    if (t === 'carnet') return 'Carnets';
    if (t === 'traspaso') return 'Traspasos';
    return 'Solicitudes';
  }

  function volverListadoAfiliaciones() {
    const item = findItem('solicitudes', 'afiliaciones');
    const asocId = Number(
      lockedAsociacionId() || item?.params?.asociacion_id || currentRoute?.params?.asociacion_id || 0
    );
    Maps({
      id: 'afiliaciones',
      label: 'Afiliación',
      action: 'solicitudes',
      page: item?.page || 'afiliar_atleta',
      api: 'api/solicitudes/listar.php',
      src: item?.src || 'pages/asociacion/afiliar.php',
      params: Object.assign({}, item?.params || {}, {
        tipo: 'afiliacion',
        estatus: currentRoute?.params?.list_estatus || item?.params?.estatus || 'todas',
        page: 1,
        per_page: PAGE_SIZE_DEFAULT,
        asociacion_id: asocId > 0 ? asocId : undefined,
        q: '',
      }),
      status: 'active',
      enabled: true,
      renderer: 'solicitudes',
    }).catch(() => {});
  }

  function renderIframeEmbed(route) {
    const srcBase = String(route.src || route.params?.src || '').trim();
    if (!srcBase) {
      setViewHtml(`
        <div class="ag-view-state ag-view-state--error">
          <p class="ag-view-state__title">Formulario no configurado</p>
          <p class="ag-view-state__desc">Falta la ruta del formulario embebido.</p>
        </div>`);
      setWsStatus('Error');
      return;
    }

    const q = new URLSearchParams();
    const params = route.params && typeof route.params === 'object' ? route.params : {};
    Object.keys(params).forEach((k) => {
      if (k === 'src' || k === 'back_listado' || k === 'list_estatus' || k === 'label') return;
      const v = params[k];
      if (v == null || v === '') return;
      q.set(k, String(v));
    });
    q.set('embed', '1');
    const sep = srcBase.includes('?') ? '&' : '?';
    const src = srcBase + (q.toString() ? sep + q.toString() : '');

    const showBackList =
      route.action === 'afiliacion_form' ||
      route.id === 'afiliacion_form' ||
      String(params.back_listado || '') === '1';
    const isOpsEmbed =
      route.action === 'inscripciones' ||
      route.action === 'gestion_inscritos' ||
      route.id === 'inscripciones' ||
      route.id === 'gestion_inscritos' ||
      String(srcBase).includes('inscribir.php');

    openWorkspace(route.label || 'Formulario');
    setViewHtml(`
      <div class="ag-view ag-view--iframe-embed${showBackList ? ' ag-view--iframe-afil' : ''}${isOpsEmbed ? ' ag-view--iframe-ops' : ''}">
        ${
          showBackList
            ? `<div class="ag-embed-actions">
                 <button type="button" id="ag-back-afil-list" class="ag-asoc-btn ag-asoc-btn--edit">← Listado de afiliaciones</button>
               </div>`
            : ''
        }
        <iframe
          class="ag-embed-frame"
          title="${esc(route.label || 'Formulario')}"
          src="${esc(src)}"
          loading="eager"
        ></iframe>
      </div>`);
    setWsStatus('');
    document.getElementById('ag-back-afil-list')?.addEventListener('click', () => {
      volverListadoAfiliaciones();
    });
  }

  function renderSolicitudFormulario(data, route) {
    const tipo = String(data.tipo || route?.params?.tipo || 'afiliacion').toLowerCase();
    const titulo = data.titulo || tipoSolicitudLabel(tipo);
    const desc = data.descripcion || '';
    const asoc = data.asociacion || {};
    const asocId = Number(data.asociacion_id || asoc.id || lockedAsociacionId() || 0);
    const torneoId = Number(data.torneo_id || 0);
    const destinos = Array.isArray(data.destinos) ? data.destinos : [];
    const destinoOpts = destinos
      .map((d) => `<option value="${esc(d.id)}">${esc(d.nombre)}</option>`)
      .join('');

    openWorkspace(titulo);
    setViewHtml(`
      <div class="ag-view ag-view--solicitud-form">
        <div class="ag-asoc-shell ag-asoc-shell--form">
          <article class="ag-asoc-card">
            <header class="ag-asoc-card__head">
              <h4 class="ag-asoc-card__title">${esc(titulo)}</h4>
              <p class="ag-asoc-card__sub ag-cap">${esc(asoc.nombre || 'Mi asociación')}</p>
            </header>
            <p class="ag-view-state__desc" style="margin:0 0 0.85rem">${esc(desc)}</p>
            <form class="ag-corp-form" data-ag-filter="solicitud_crear" id="ag-sol-form-create">
              <input type="hidden" name="tipo" value="${esc(tipo)}">
              <input type="hidden" name="asociacion_id" value="${esc(asocId)}">
              <input type="hidden" name="torneo_id" value="${esc(torneoId)}">
              <div class="ag-corp-grid">
                <div class="field"><label for="ag-solf-cedula">Cédula del atleta</label>
                  <input id="ag-solf-cedula" name="cedula" required maxlength="20" autocomplete="off" placeholder="V-12345678">
                </div>
                <div class="field"><label for="ag-solf-uid">ID usuario (opcional)</label>
                  <input id="ag-solf-uid" name="id_usuario" type="number" min="0" placeholder="Si ya está registrado">
                </div>
                ${
                  tipo === 'traspaso'
                    ? `<div class="field ag-corp-grid__full"><label for="ag-solf-dest">Asociación destino</label>
                         <select id="ag-solf-dest" name="club_destino_id" required>
                           <option value="">Seleccione destino…</option>
                           ${destinoOpts || '<option value="" disabled>No hay asociaciones activas</option>'}
                         </select>
                       </div>`
                    : ''
                }
                <div class="field ag-corp-grid__full"><label for="ag-solf-nota">Observaciones</label>
                  <textarea id="ag-solf-nota" name="nota" rows="2" maxlength="255" placeholder="Detalle opcional"></textarea>
                </div>
              </div>
              <div class="form-actions">
                <button type="submit">Enviar solicitud</button>
                <button type="button" id="ag-solf-pendientes" class="ghost">Ver pendientes</button>
                <span class="workspace-status" id="ag-solf-status"></span>
              </div>
            </form>
          </article>
        </div>
      </div>`);
    setWsStatus('');

    document.getElementById('ag-solf-pendientes')?.addEventListener('click', () => {
      Maps({
        label: tipoSolicitudLabel(tipo),
        action: 'solicitudes',
        api: 'api/solicitudes/listar.php',
        renderer: 'solicitudes',
        status: 'active',
        enabled: true,
        params: {
          tipo,
          estatus: 'pendiente',
          page: 1,
          per_page: PAGE_SIZE_DEFAULT,
          asociacion_id: asocId,
        },
      }).catch(() => {});
    });
  }

  async function submitSolicitudFormulario(form) {
    const st = document.getElementById('ag-solf-status');
    if (st) st.textContent = 'Enviando…';
    const fd = new FormData(form);
    const body = {};
    fd.forEach((v, k) => {
      body[k] = String(v).trim();
    });
    body.id_usuario = Number(body.id_usuario || 0);
    body.asociacion_id = Number(body.asociacion_id || 0);
    body.torneo_id = Number(body.torneo_id || 0);
    body.club_destino_id = Number(body.club_destino_id || 0);
    body.csrf_token = csrfToken || '';

    const data = await fetchJson('api/asociacion/solicitud_formulario.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
      body: JSON.stringify(body),
    });

    if (data?.csrf_token) csrfToken = data.csrf_token;
    const ref = data?.solicitud?.id || '';
    if (st) st.textContent = ref ? `Registrada · ref. #${ref}` : 'Registrada';
    notify(
      'Solicitud enviada',
      ref
        ? `Registrada (ref. #${ref}). El admin general fue notificado para revisar.`
        : 'Registrada. El admin general fue notificado para revisar.'
    );
    form.reset();
    if (body.tipo) {
      const tipoInput = form.querySelector('[name="tipo"]');
      if (tipoInput) tipoInput.value = body.tipo;
      const asocInput = form.querySelector('[name="asociacion_id"]');
      if (asocInput) asocInput.value = String(body.asociacion_id || '');
      const torInput = form.querySelector('[name="torneo_id"]');
      if (torInput) torInput.value = String(body.torneo_id || '');
    }
  }

  function renderSolicitudes(data, route) {
    const items = Array.isArray(data.items) ? data.items : [];
    const sidebar = Array.isArray(data.asociaciones_sidebar) ? data.asociaciones_sidebar : [];
    const stats = data.stats || data.contadores || {};
    const asoc = data.asociacion || null;
    const q = data.q || data.filtros?.q || '';
    const page = Number(data.page || 1);
    const total = Number(data.total || 0);
    const perPage = Number(data.per_page || PAGE_SIZE_DEFAULT);
    const asociacionId = Number(data.asociacion_id || lockedAsociacionId() || 0);
    const pages = Math.max(1, Math.ceil(total / perPage));
    const tipo = route?.params?.tipo || data.filtros?.tipo || 'todas';
    const estatus = route?.params?.estatus || data.filtros?.estatus || 'pendiente';
    const tipoLabel = tipoSolicitudLabel(tipo);
    const asocNombre = asoc?.nombre || stats.asociacion_nombre || panelData?.asociacion_nombre || '';
    const asocLogo = String(asoc?.logo_url || stats.logo_url || '').trim();
    const asocLocked = isAdminAsociacionLocked();
    const tipoNorm = String(tipo).toLowerCase();
    const esReporteAfiliacion = asocLocked && tipoNorm === 'afiliacion';
    const esReporteCarnet = asocLocked && tipoNorm === 'carnet';
    const esReporteTraspaso = asocLocked && tipoNorm === 'traspaso';
    const esReporteAsoc = esReporteAfiliacion || esReporteCarnet || esReporteTraspaso;
    const hasAsoc = asocLocked
      ? asociacionId > 0
      : asociacionId > 0 &&
        (asocNombre !== '' || items.length > 0 || sidebar.some((a) => Number(a.id) === asociacionId));

    const sideHtml = sidebar
      .map((a) => {
        const active = Number(a.id) === asociacionId;
        const count = a.movimientos ?? a.count ?? a.n ?? 0;
        return `<button type="button" class="ag-atleta-side__item${active ? ' is-active' : ''}" data-asoc-id="${esc(a.id)}" title="${esc(a.nombre)}">
          <span class="ag-atleta-side__name ag-cap">${cell(a.nombre)}</span>
          <span class="ag-atleta-side__count">${fmtNum(count)}</span>
        </button>`;
      })
      .join('');

    const rows = items
      .map((it) => {
        const est = String(it.estatus_label || '').toLowerCase();
        let estCls = 'ag-status-pill--off';
        if (est.includes('aprob')) estCls = 'ag-status-pill--on';
        else if (est.includes('pend')) estCls = 'ag-sol-pill--pend';
        const pendiente = Number(it.estatus) === 0;
        const aprobada = Number(it.estatus) === 1;
        const canProcess = pendiente && !asocLocked;
        const uid = Number(it.id_usuario || 0);
        const ced = String(it.cedula || '').trim();
        let opciones = '—';
        if (esReporteAfiliacion) {
          const btns = [];
          btns.push(
            `<button type="button" class="ag-asoc-btn" data-sol-action="ver" data-id="${esc(it.id)}" data-user-id="${esc(uid)}" data-cedula="${esc(ced)}">Ver</button>`
          );
          // Aprobada por FVD: se puede consultar/editar ficha, no eliminar ni revertir estatus.
          btns.push(
            `<button type="button" class="ag-asoc-btn ag-asoc-btn--edit" data-sol-action="editar" data-id="${esc(it.id)}" data-user-id="${esc(uid)}" data-cedula="${esc(ced)}">Editar</button>`
          );
          if (pendiente) {
            btns.push(
              `<button type="button" class="ag-asoc-btn ag-asoc-btn--off" data-sol-action="eliminar" data-id="${esc(it.id)}">Eliminar</button>`
            );
          } else if (aprobada) {
            btns.push(
              `<span class="ag-sol-locked" title="Aprobada por la FVD: no eliminable">Bloqueada</span>`
            );
          }
          opciones = btns.join(' ');
        } else if (esReporteCarnet || esReporteTraspaso) {
          const btns = [];
          if (pendiente) {
            btns.push(
              `<button type="button" class="ag-asoc-btn ag-asoc-btn--off" data-sol-action="eliminar" data-id="${esc(it.id)}">Eliminar</button>`
            );
          } else if (aprobada) {
            btns.push(
              `<span class="ag-sol-locked" title="${esReporteTraspaso ? 'Traspaso' : 'Carnet'} aprobado por la FVD: no eliminable">Bloqueada</span>`
            );
          } else {
            btns.push('<span class="ag-sol-locked">—</span>');
          }
          opciones = btns.join(' ');
        } else if (canProcess) {
          opciones = `<button type="button" class="ag-asoc-btn ag-asoc-btn--on" data-sol-action="aprobar" data-id="${esc(it.id)}">Aprobar</button>
                   <button type="button" class="ag-asoc-btn ag-asoc-btn--off" data-sol-action="rechazar" data-id="${esc(it.id)}">Rechazar</button>`;
        }
        return `<tr data-sol-id="${esc(it.id)}">
          <td class="ag-asoc-table__id">${esc(it.id)}</td>
          <td class="ag-cap">${esc(it.tipo_label || it.tipo || tipo)}</td>
          <td class="ag-asoc-table__name ag-cap">${cell(it.nombre || it.atleta || '—')}</td>
          <td>${cell(it.cedula || '—')}</td>
          <td class="ag-asoc-table__num">${it.numfvd || '—'}</td>
          <td class="ag-cap">${cell(it.observaciones || '—')}</td>
          <td><span class="ag-status-pill ${estCls}">${esc(it.estatus_label || '—')}</span></td>
          <td>${esc(it.created_at || it.fecha || '—')}</td>
          <td class="ag-asoc-table__actions">${opciones}</td>
        </tr>`;
      })
      .join('');

    const panelBuscarCarnet = esReporteCarnet
      ? `<section class="ag-sol-buscar-panel" aria-label="Buscar atletas para carnet">
           <header class="ag-sol-buscar-panel__head">
             <h4 class="ag-sol-buscar-panel__title">Solicitar carnet</h4>
             <p class="ag-sol-buscar-panel__hint">Busque atletas de su asociación interesados en solicitar carnet.</p>
           </header>
           <form class="ag-sol-buscar-form" id="ag-carnet-buscar-form" data-ag-filter="carnet_buscar_atleta">
             <div class="field">
               <label for="ag-carnet-buscar-q">Buscar atleta</label>
               <input id="ag-carnet-buscar-q" name="q" type="search" placeholder="Cédula, nombre o Nº FVD…" autocomplete="off" minlength="2">
             </div>
             <button type="submit" class="ag-asoc-btn ag-asoc-btn--edit">Buscar</button>
           </form>
           <div id="ag-carnet-buscar-resultado" class="ag-sol-buscar-resultado" aria-live="polite"></div>
         </section>`
      : '';

    const panelBuscarTraspaso = esReporteTraspaso
      ? `<section class="ag-sol-buscar-panel" aria-label="Solicitar traspaso">
           <header class="ag-sol-buscar-panel__head">
             <h4 class="ag-sol-buscar-panel__title">Solicitar traspaso</h4>
             <p class="ag-sol-buscar-panel__hint">Busque el atleta y elija la asociación destino. Se notificará al admin general.</p>
           </header>
           <form class="ag-sol-buscar-form" id="ag-traspaso-buscar-form" data-ag-filter="traspaso_buscar_atleta">
             <div class="field">
               <label for="ag-traspaso-buscar-q">Buscar atleta</label>
               <input id="ag-traspaso-buscar-q" name="q" type="search" placeholder="Cédula, nombre o Nº FVD…" autocomplete="off" minlength="2">
             </div>
             <div class="field">
               <label for="ag-traspaso-destino">Asociación destino</label>
               <select id="ag-traspaso-destino" name="club_destino_id" required>
                 <option value="">Cargando destinos…</option>
               </select>
             </div>
             <button type="submit" class="ag-asoc-btn ag-asoc-btn--edit">Buscar</button>
           </form>
           <div id="ag-traspaso-buscar-resultado" class="ag-sol-buscar-resultado" aria-live="polite"></div>
         </section>`
      : '';

    const toolbarEstatus =
      esReporteAfiliacion || esReporteCarnet || esReporteTraspaso
        ? `<div class="ag-sol-toolbar">
             ${
               esReporteAfiliacion
                 ? `<button type="button" class="ag-asoc-btn ag-asoc-btn--edit" id="ag-sol-nueva-afiliacion">+ Nueva afiliación</button>`
                 : ''
             }
             <select id="ag-sol-estatus-filter" class="ag-sol-estatus-select" aria-label="Filtrar por estado">
               <option value="todas"${estatus === 'todas' || estatus === 'all' ? ' selected' : ''}>Todas</option>
               <option value="pendiente"${estatus === 'pendiente' || estatus === '0' ? ' selected' : ''}>Pendientes</option>
               <option value="aprobada"${estatus === 'aprobada' || estatus === '1' ? ' selected' : ''}>Aprobadas</option>
               <option value="rechazada"${estatus === 'rechazada' || estatus === '2' ? ' selected' : ''}>Rechazadas</option>
             </select>
           </div>`
        : '';

    const emptyMsg = esReporteTraspaso
      ? 'Sin solicitudes de traspaso. Use el buscador superior para registrar una.'
      : esReporteCarnet
        ? 'Sin solicitudes de carnet. Use el buscador superior para registrar una.'
        : esReporteAfiliacion
          ? 'Sin solicitudes de afiliación. Use «Nueva afiliación» para registrar una.'
          : 'Sin movimientos para esta asociación.';

    const reportBody = hasAsoc
      ? `${panelBuscarCarnet}${panelBuscarTraspaso}${toolbarEstatus}
         <div class="ag-atleta-badges ag-sol-badges" role="group" aria-label="Estadísticas de movimientos">
           <div class="ag-atleta-badge ag-sol-badge--pendientes"><span class="ag-atleta-badge__n">${fmtNum(stats.pendientes_total)}</span><span class="ag-atleta-badge__l">Pendientes</span></div>
           <div class="ag-atleta-badge ag-sol-badge--afiliacion"><span class="ag-atleta-badge__n">${fmtNum(stats.afiliaciones)}</span><span class="ag-atleta-badge__l">Afiliaciones</span></div>
           <div class="ag-atleta-badge ag-sol-badge--carnet"><span class="ag-atleta-badge__n">${fmtNum(stats.carnets)}</span><span class="ag-atleta-badge__l">Carnets</span></div>
           <div class="ag-atleta-badge ag-sol-badge--traspaso"><span class="ag-atleta-badge__n">${fmtNum(stats.traspasos)}</span><span class="ag-atleta-badge__l">Traspasos</span></div>
         </div>
         <div class="ag-asoc-meta">
           <span class="ag-asoc-meta__total">${fmtNum(total)} ${esc(tipoLabel.toLowerCase())}</span>
           <span class="ag-asoc-meta__page">Página ${fmtNum(page)} de ${fmtNum(pages)}</span>
         </div>
         <div class="ag-table-wrap ag-asoc-table-wrap ag-atleta-table-wrap">
           <table class="ag-table ag-asoc-table">
             <thead>
               <tr>
                 <th>ID</th><th>Tipo</th><th>Atleta</th><th>Cédula</th><th>Nº FVD</th>
                 <th>Observaciones</th><th>Estado</th><th>Fecha</th><th>Opciones</th>
               </tr>
             </thead>
             <tbody>${rows || `<tr><td colspan="9" class="ag-table__empty">${esc(emptyMsg)}</td></tr>`}</tbody>
           </table>
         </div>
         ${pagerCompactHtml(page, pages, total, perPage, tipoLabel.toLowerCase())}`
      : `<div class="ag-atleta-placeholder">
           <p>Seleccione una asociación con ${esc(tipoLabel.toLowerCase())} pendientes.</p>
         </div>`;

    setViewHtml(`
      <div class="ag-view ag-view--atletas ag-view--solicitudes${esReporteAsoc ? ' ag-view--sol-asoc' : ''}">
        ${
          esReporteAsoc
            ? ''
            : `<aside class="ag-atleta-side" aria-label="Asociaciones con movimientos">
          <h4 class="ag-atleta-side__title">${esc(tipoLabel)}</h4>
          <div class="ag-atleta-side__list">${sideHtml || '<p class="ag-atleta-side__empty">Sin asociaciones con movimientos.</p>'}</div>
        </aside>`
        }
        <div class="ag-atleta-main">
          <div class="ag-asoc-shell ag-atleta-shell">
            <div class="ag-atleta-head">
              <div class="ag-atleta-brand">
                ${
                  hasAsoc
                    ? `${
                        asocLogo
                          ? `<img class="ag-atleta-brand__logo" src="${esc(asocLogo)}" alt="" loading="lazy">`
                          : `<span class="ag-atleta-brand__logo ag-atleta-brand__logo--empty" aria-hidden="true">${esc((asocNombre || 'S').charAt(0).toUpperCase())}</span>`
                      }
                       <h4 class="ag-atleta-head__title ag-cap">${esc(asocNombre || tipoLabel)}</h4>`
                    : `<h4 class="ag-atleta-head__title">${esc(tipoLabel)}</h4>`
                }
              </div>
              ${
                hasAsoc
                  ? `<form class="ag-view__filters ag-asoc-filters ag-atleta-filters" data-ag-filter="solicitudes_buscar" id="ag-sol-filter">
                       <div class="field">
                         <label for="ag-sol-q">Buscar atleta</label>
                         <input id="ag-sol-q" name="q" type="search" value="${esc(q)}" placeholder="Buscar (3+ caracteres)…" autocomplete="off">
                       </div>
                       <input type="hidden" name="page" value="1">
                       <input type="hidden" name="per_page" value="${PAGE_SIZE_DEFAULT}">
                       <input type="hidden" name="tipo" value="${esc(tipo)}">
                       <input type="hidden" name="estatus" id="ag-sol-estatus-hidden" value="${esc(estatus)}">
                       <input type="hidden" name="asociacion_id" id="ag-sol-asoc" value="${esc(asociacionId)}">
                       <button type="submit">Filtrar</button>
                     </form>`
                  : `<input type="hidden" id="ag-sol-asoc" value="0">
                     <input type="hidden" id="ag-sol-tipo" value="${esc(tipo)}">
                     <input type="hidden" id="ag-sol-estatus" value="${esc(estatus)}">`
              }
            </div>
            ${reportBody}
          </div>
        </div>
      </div>`);

    if (hasAsoc) bindSolicitudesLiveSearch();
    bindSolicitudesSidebar();
    bindSolicitudesActions();
    bindSolicitudesAfiliacionExtras();
  }

  function fetchSolicitudesPage(extra) {
    if (!currentRoute) return;
    const tipo = currentRoute.params?.tipo || 'todas';
    const estatus = currentRoute.params?.estatus || 'pendiente';
    Maps(
      Object.assign({}, currentRoute, {
        api: 'api/solicitudes/listar.php',
        renderer: 'solicitudes',
        status: 'active',
        enabled: true,
      }),
      Object.assign(
        {
          page: 1,
          per_page: PAGE_SIZE_DEFAULT,
          tipo,
          estatus,
          q: document.getElementById('ag-sol-q')?.value?.trim() || '',
          asociacion_id:
            Number(document.getElementById('ag-sol-asoc')?.value || currentRoute.params?.asociacion_id || 0) || 0,
        },
        extra || {}
      )
    ).catch(() => {});
  }

  function bindSolicitudesLiveSearch() {
    bindLiveSearch('ag-sol-q', (q) => {
      fetchSolicitudesPage({ q, page: 1 });
    });
  }

  function bindSolicitudesSidebar() {
    if (isAdminAsociacionLocked()) return;
    el.view?.querySelectorAll('.ag-view--solicitudes .ag-atleta-side__item[data-asoc-id]').forEach((btn) => {
      btn.addEventListener('click', () => {
        const id = Number(btn.getAttribute('data-asoc-id') || 0);
        if (id <= 0) return;
        fetchSolicitudesPage({ asociacion_id: id, page: 1, q: '' });
      });
    });
  }

  function bindSolicitudesActions() {
    el.view?.querySelectorAll('[data-sol-action]').forEach((btn) => {
      btn.addEventListener('click', () => {
        const id = Number(btn.getAttribute('data-id') || 0);
        const accion = btn.getAttribute('data-sol-action') || '';
        if (id <= 0) return;

        if (accion === 'ver' || accion === 'editar') {
          const uid = Number(btn.getAttribute('data-user-id') || 0);
          const cedula = String(btn.getAttribute('data-cedula') || '').trim();
          openAfiliacionFormulario({
            modo: 'editar',
            user_id: uid > 0 ? uid : undefined,
            cedula: cedula || undefined,
            vista: accion === 'ver' ? '1' : undefined,
            label: accion === 'ver' ? 'Ver afiliación' : 'Editar afiliación',
          });
          return;
        }

        if (accion === 'eliminar') {
          if (
            !window.confirm(
              '¿Eliminar esta solicitud pendiente? Solo pendientes: las aprobadas por la FVD no se pueden eliminar.'
            )
          ) {
            return;
          }
          procesarSolicitud(id, 'eliminar').catch((err) => {
            setWsStatus(err.message || 'Error al eliminar solicitud');
          });
          return;
        }

        if (accion !== 'aprobar' && accion !== 'rechazar') return;
        procesarSolicitud(id, accion).catch((err) => {
          setWsStatus(err.message || 'Error al procesar solicitud');
        });
      });
    });
  }

  function bindSolicitudesAfiliacionExtras() {
    document.getElementById('ag-sol-nueva-afiliacion')?.addEventListener('click', () => {
      openAfiliacionFormulario({ label: 'Nueva afiliación' });
    });
    document.getElementById('ag-sol-estatus-filter')?.addEventListener('change', (ev) => {
      const val = String(ev.target?.value || 'todas');
      const hidden = document.getElementById('ag-sol-estatus-hidden');
      if (hidden) hidden.value = val;
      fetchSolicitudesPage({ estatus: val, page: 1 });
    });
    bindCarnetBuscarAtletas();
    bindTraspasoBuscarAtletas();
  }

  function bindCarnetBuscarAtletas() {
    const form = document.getElementById('ag-carnet-buscar-form');
    if (!form || form.dataset.bound === '1') return;
    form.dataset.bound = '1';
    form.addEventListener('submit', (ev) => {
      ev.preventDefault();
      const q = String(document.getElementById('ag-carnet-buscar-q')?.value || '').trim();
      buscarAtletasParaCarnet(q).catch((err) => {
        const box = document.getElementById('ag-carnet-buscar-resultado');
        if (box) {
          box.innerHTML = `<p class="ag-sol-buscar-empty">${esc(err.message || 'No se pudo buscar.')}</p>`;
        }
      });
    });
  }

  function bindTraspasoBuscarAtletas() {
    const form = document.getElementById('ag-traspaso-buscar-form');
    if (!form) return;
    cargarDestinosTraspaso().catch(() => {});
    if (form.dataset.bound === '1') return;
    form.dataset.bound = '1';
    form.addEventListener('submit', (ev) => {
      ev.preventDefault();
      const q = String(document.getElementById('ag-traspaso-buscar-q')?.value || '').trim();
      buscarAtletasParaTraspaso(q).catch((err) => {
        const box = document.getElementById('ag-traspaso-buscar-resultado');
        if (box) {
          box.innerHTML = `<p class="ag-sol-buscar-empty">${esc(err.message || 'No se pudo buscar.')}</p>`;
        }
      });
    });
  }

  async function cargarDestinosTraspaso() {
    const sel = document.getElementById('ag-traspaso-destino');
    if (!sel || sel.dataset.loaded === '1') return;
    const asocId = Number(currentRoute?.params?.asociacion_id || lockedAsociacionId() || 0);
    try {
      const data = await fetchJson(
        apiUrl('api/asociacion/solicitud_formulario.php', {
          tipo: 'traspaso',
          asociacion_id: asocId > 0 ? asocId : undefined,
        })
      );
      const destinos = Array.isArray(data.destinos) ? data.destinos : [];
      sel.innerHTML =
        `<option value="">Seleccione destino…</option>` +
        destinos
          .map((d) => `<option value="${esc(d.id)}">${esc(d.nombre || 'Asociación #' + d.id)}</option>`)
          .join('');
      if (!destinos.length) {
        sel.innerHTML = '<option value="">No hay asociaciones destino disponibles</option>';
      }
      sel.dataset.loaded = '1';
      if (data?.csrf_token) csrfToken = data.csrf_token;
    } catch (err) {
      sel.innerHTML = `<option value="">${esc(err.message || 'Error al cargar destinos')}</option>`;
    }
  }

  async function buscarAtletasParaCarnet(q) {
    const box = document.getElementById('ag-carnet-buscar-resultado');
    if (!box) return;
    if (String(q || '').trim().length < 2) {
      box.innerHTML = '<p class="ag-sol-buscar-empty">Escriba al menos 2 caracteres para buscar.</p>';
      return;
    }
    box.innerHTML = '<p class="ag-sol-buscar-empty">Buscando…</p>';
    const asocId = Number(currentRoute?.params?.asociacion_id || lockedAsociacionId() || 0);
    const data = await fetchJson(
      apiUrl('api/usuarios/listar_atletas.php', {
        q: String(q).trim(),
        page: 1,
        per_page: 12,
        asociacion_id: asocId > 0 ? asocId : undefined,
      })
    );
    const atletas = Array.isArray(data.atletas) ? data.atletas : [];
    if (!atletas.length) {
      box.innerHTML = '<p class="ag-sol-buscar-empty">No se encontraron atletas con ese criterio.</p>';
      return;
    }
    box.innerHTML = `<div class="ag-table-wrap ag-asoc-table-wrap">
      <table class="ag-table ag-asoc-table">
        <thead>
          <tr><th>Nombre</th><th>Cédula</th><th>Nº FVD</th><th>Acción</th></tr>
        </thead>
        <tbody>
          ${atletas
            .map((a) => {
              const uid = Number(a.id || a.user_id || 0);
              const ced = String(a.cedula || '').trim();
              const nom = a.nombre || a.name || '—';
              const num = a.numfvd || a.num_fvd || '—';
              return `<tr>
                <td class="ag-cap">${cell(nom)}</td>
                <td>${esc(ced || '—')}</td>
                <td class="ag-asoc-table__num">${esc(num)}</td>
                <td class="ag-asoc-table__actions">
                  <button type="button" class="ag-asoc-btn ag-asoc-btn--edit"
                    data-carnet-solicitar="1"
                    data-user-id="${esc(uid)}"
                    data-cedula="${esc(ced)}"
                    data-nombre="${esc(nom)}">Solicitar carnet</button>
                </td>
              </tr>`;
            })
            .join('')}
        </tbody>
      </table>
    </div>`;

    box.querySelectorAll('[data-carnet-solicitar]').forEach((btn) => {
      btn.addEventListener('click', () => {
        const uid = Number(btn.getAttribute('data-user-id') || 0);
        const cedula = String(btn.getAttribute('data-cedula') || '').trim();
        const nombre = String(btn.getAttribute('data-nombre') || '').trim();
        if (!window.confirm(`¿Registrar solicitud de carnet para ${nombre || cedula || 'este atleta'}?`)) {
          return;
        }
        registrarSolicitudCarnet(uid, cedula)
          .then(() => {
            notify('Solicitud de carnet', 'Registrada. El admin general fue notificado.');
            fetchSolicitudesPage({ page: 1, tipo: 'carnet' });
          })
          .catch((err) => {
            notify('Error', err.message || 'No se pudo registrar la solicitud.');
          });
      });
    });
  }

  async function buscarAtletasParaTraspaso(q) {
    const box = document.getElementById('ag-traspaso-buscar-resultado');
    if (!box) return;
    if (String(q || '').trim().length < 2) {
      box.innerHTML = '<p class="ag-sol-buscar-empty">Escriba al menos 2 caracteres para buscar.</p>';
      return;
    }
    const destSel = document.getElementById('ag-traspaso-destino');
    const destId = Number(destSel?.value || 0);
    if (destId <= 0) {
      box.innerHTML = '<p class="ag-sol-buscar-empty">Seleccione primero la asociación destino.</p>';
      return;
    }
    const destNombre = destSel?.selectedOptions?.[0]?.textContent?.trim() || '';
    box.innerHTML = '<p class="ag-sol-buscar-empty">Buscando…</p>';
    const asocId = Number(currentRoute?.params?.asociacion_id || lockedAsociacionId() || 0);
    const data = await fetchJson(
      apiUrl('api/usuarios/listar_atletas.php', {
        q: String(q).trim(),
        page: 1,
        per_page: 12,
        asociacion_id: asocId > 0 ? asocId : undefined,
      })
    );
    const atletas = Array.isArray(data.atletas) ? data.atletas : [];
    if (!atletas.length) {
      box.innerHTML = '<p class="ag-sol-buscar-empty">No se encontraron atletas con ese criterio.</p>';
      return;
    }
    box.innerHTML = `<div class="ag-table-wrap ag-asoc-table-wrap">
      <table class="ag-table ag-asoc-table">
        <thead>
          <tr><th>Nombre</th><th>Cédula</th><th>Nº FVD</th><th>Acción</th></tr>
        </thead>
        <tbody>
          ${atletas
            .map((a) => {
              const uid = Number(a.id || a.user_id || 0);
              const ced = String(a.cedula || '').trim();
              const nom = a.nombre || a.name || '—';
              const num = a.numfvd || a.num_fvd || '—';
              return `<tr>
                <td class="ag-cap">${cell(nom)}</td>
                <td>${esc(ced || '—')}</td>
                <td class="ag-asoc-table__num">${esc(num)}</td>
                <td class="ag-asoc-table__actions">
                  <button type="button" class="ag-asoc-btn ag-asoc-btn--edit"
                    data-traspaso-solicitar="1"
                    data-user-id="${esc(uid)}"
                    data-cedula="${esc(ced)}"
                    data-nombre="${esc(nom)}"
                    data-destino-id="${esc(destId)}"
                    data-destino-nombre="${esc(destNombre)}">Solicitar traspaso</button>
                </td>
              </tr>`;
            })
            .join('')}
        </tbody>
      </table>
    </div>`;

    box.querySelectorAll('[data-traspaso-solicitar]').forEach((btn) => {
      btn.addEventListener('click', () => {
        const uid = Number(btn.getAttribute('data-user-id') || 0);
        const cedula = String(btn.getAttribute('data-cedula') || '').trim();
        const nombre = String(btn.getAttribute('data-nombre') || '').trim();
        const clubDestino = Number(btn.getAttribute('data-destino-id') || 0);
        const destLabel = String(btn.getAttribute('data-destino-nombre') || '').trim();
        if (clubDestino <= 0) {
          notify('Traspaso', 'Seleccione la asociación destino.');
          return;
        }
        if (
          !window.confirm(
            `¿Solicitar traspaso de ${nombre || cedula || 'este atleta'} hacia ${destLabel || 'la asociación seleccionada'}?`
          )
        ) {
          return;
        }
        registrarSolicitudTraspaso(uid, cedula, clubDestino)
          .then(() => {
            notify('Solicitud de traspaso', 'Registrada. El admin general fue notificado para revisar.');
            fetchSolicitudesPage({ page: 1, tipo: 'traspaso', estatus: 'todas' });
          })
          .catch((err) => {
            notify('Error', err.message || 'No se pudo registrar el traspaso.');
          });
      });
    });
  }

  async function registrarSolicitudCarnet(userId, cedula) {
    await ensureCsrf();
    const asocId = Number(currentRoute?.params?.asociacion_id || lockedAsociacionId() || 0);
    const data = await fetchJson('api/asociacion/solicitud_formulario.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
      body: JSON.stringify({
        tipo: 'carnet',
        id_usuario: Number(userId || 0),
        cedula: String(cedula || '').trim(),
        asociacion_id: asocId,
        csrf_token: csrfToken || '',
      }),
    });
    if (data?.csrf_token) csrfToken = data.csrf_token;
    return data;
  }

  async function registrarSolicitudTraspaso(userId, cedula, clubDestinoId) {
    await ensureCsrf();
    const asocId = Number(currentRoute?.params?.asociacion_id || lockedAsociacionId() || 0);
    const data = await fetchJson('api/asociacion/solicitud_formulario.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
      body: JSON.stringify({
        tipo: 'traspaso',
        id_usuario: Number(userId || 0),
        cedula: String(cedula || '').trim(),
        club_destino_id: Number(clubDestinoId || 0),
        asociacion_id: asocId,
        csrf_token: csrfToken || '',
      }),
    });
    if (data?.csrf_token) csrfToken = data.csrf_token;
    return data;
  }

  function openAfiliacionFormulario(extra) {
    const src =
      currentRoute?.src ||
      findItem('solicitudes', 'afiliaciones')?.src ||
      'pages/asociacion/afiliar.php';
    const asocId = Number(currentRoute?.params?.asociacion_id || lockedAsociacionId() || 0);
    const listEstatus = String(currentRoute?.params?.estatus || 'todas');
    const params = Object.assign(
      {
        asociacion_id: asocId > 0 ? asocId : undefined,
        back_listado: '1',
        list_estatus: listEstatus,
      },
      extra || {}
    );
    delete params.label;
    Maps({
      id: 'afiliacion_form',
      label: extra?.label || 'Afiliación',
      action: 'afiliacion_form',
      page: 'afiliar_atleta',
      api: null,
      src,
      params,
      status: 'active',
      enabled: true,
      renderer: 'iframe_embed',
    }).catch(() => {});
  }

  async function procesarSolicitud(id, accion) {
    let motivo = '';
    if (accion === 'rechazar') {
      motivo = window.prompt('Motivo del rechazo:') || '';
      if (!motivo.trim()) {
        throw new Error('El motivo es obligatorio para rechazar.');
      }
    } else if (accion === 'eliminar') {
      // confirmación ya hecha en el handler
    } else if (!window.confirm('¿Aprobar esta solicitud?')) {
      return;
    }

    if (!csrfToken) {
      const c = await fetchJson(AUTH_CSRF);
      csrfToken = c.csrf_token;
    }

    const response = await fetch('api/solicitudes/procesar.php', {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        'X-CSRF-Token': csrfToken,
      },
      body: JSON.stringify({ id, accion, motivo, csrf_token: csrfToken }),
    });

    let payload = null;
    try {
      payload = await response.json();
    } catch (_err) {
      throw new Error('Respuesta no JSON del servidor.');
    }

    if (payload?.data?.csrf_token) {
      csrfToken = payload.data.csrf_token;
    }
    if (response.status === 401) {
      throw Object.assign(new Error(payload?.message || 'No autenticado.'), { code: 401 });
    }
    if (!response.ok || !payload?.ok) {
      throw Object.assign(new Error(payload?.message || `Error HTTP ${response.status}`), {
        code: response.status,
      });
    }

    const msg =
      accion === 'aprobar'
        ? 'Solicitud aprobada'
        : accion === 'eliminar'
          ? 'Solicitud eliminada'
          : 'Solicitud rechazada';
    setWsStatus(payload?.message || msg);
    fetchSolicitudesPage({ page: currentRoute?.params?.page || 1 });
  }

  function renderInscripciones(data) {
    const torneo = data.torneo || null;
    const torneoId = Number(data.torneo_id || torneo?.id || 0);
    const asoc = data.asociacion || null;
    const asocNombre = asoc?.nombre || panelData?.asociacion_nombre || '';
    const asocLogo = String(asoc?.logo_url || '').trim();
    const puedeInscribir = torneoId > 0 && Number(torneo?.permite_inscripcion_linea ?? 1) === 1
      && Number(torneo?.finalizado || 0) !== 1;

    const torneoCard = torneoId > 0
      ? `<div class="ag-insc-torneo" role="status">
           <div class="ag-insc-torneo__main">
             <h4 class="ag-insc-torneo__title ag-cap">${esc(torneo.nombre || `Torneo #${torneoId}`)}</h4>
             <p class="ag-insc-torneo__meta">
               ${torneo.fechator ? esc(torneo.fechator) : '—'}
               ${torneo.hora_torneo ? ` · ${esc(torneo.hora_torneo)}` : ''}
               ${torneo.lugar || torneo.sede ? ` · ${esc(torneo.lugar || torneo.sede)}` : ''}
             </p>
           </div>
           <div class="ag-insc-torneo__badge">
             <span class="ag-status-pill ${puedeInscribir ? 'ag-status-pill--on' : 'ag-status-pill--off'}">
               ${puedeInscribir ? 'Inscripciones abiertas' : 'Inscripciones cerradas'}
             </span>
           </div>
         </div>`
      : `<div class="ag-atleta-placeholder"><p>No hay torneo activo. Espere a que la FVD habilite el evento.</p></div>`;

    const panelBuscar = puedeInscribir
      ? `<section class="ag-sol-buscar-panel" aria-label="Inscribir atletas al torneo activo">
           <header class="ag-sol-buscar-panel__head">
             <h4 class="ag-sol-buscar-panel__title">Inscribir jugador</h4>
             <p class="ag-sol-buscar-panel__hint">Busque atletas de su asociación e inscríbalos en el torneo activo.</p>
           </header>
           <form class="ag-sol-buscar-form" id="ag-insc-buscar-form">
             <div class="field">
               <label for="ag-insc-buscar-q">Buscar atleta</label>
               <input id="ag-insc-buscar-q" name="q" type="search" placeholder="Cédula, nombre o Nº FVD…" autocomplete="off" minlength="2">
             </div>
             <button type="submit" class="ag-asoc-btn ag-asoc-btn--edit">Buscar</button>
           </form>
           <div id="ag-insc-buscar-resultado" class="ag-sol-buscar-resultado" aria-live="polite"></div>
         </section>`
      : torneoId > 0
        ? `<p class="ag-sol-buscar-empty">Este torneo no admite nuevas inscripciones en este momento.</p>`
        : '';

    setViewHtml(`
      <div class="ag-view ag-view--atletas ag-view--inscripciones">
        <div class="ag-atleta-main" style="flex:1;min-width:0">
          <div class="ag-asoc-shell ag-atleta-shell">
            <div class="ag-atleta-head">
              <div class="ag-atleta-brand">
                ${
                  asocLogo
                    ? `<img class="ag-atleta-brand__logo" src="${esc(asocLogo)}" alt="" loading="lazy">`
                    : `<span class="ag-atleta-brand__logo ag-atleta-brand__logo--empty" aria-hidden="true">${esc((asocNombre || 'I').charAt(0).toUpperCase())}</span>`
                }
                <h4 class="ag-atleta-head__title ag-cap">${esc(asocNombre || 'Inscripciones')}</h4>
              </div>
            </div>
            ${torneoCard}
            ${panelBuscar}
          </div>
        </div>
      </div>`);

    if (puedeInscribir) {
      bindInscripcionBuscarAtletas(torneoId);
    }
  }

  function renderGestionInscritos(data) {
    const torneo = data.torneo || null;
    const torneoId = Number(data.torneo_id || torneo?.id || 0);
    const asoc = data.asociacion || null;
    const asocNombre = asoc?.nombre || panelData?.asociacion_nombre || '';
    const asocLogo = String(asoc?.logo_url || '').trim();
    const inscritos = Array.isArray(data.inscritos) ? data.inscritos : [];
    const total = Number(data.total_inscritos ?? inscritos.length);

    const rows = inscritos
      .map((it) => {
        const est = String(it.estatus_label || '').toLowerCase();
        let estCls = 'ag-status-pill--off';
        if (est.includes('inscrito') || est === 'confirmado') estCls = 'ag-status-pill--on';
        else if (est.includes('pre')) estCls = 'ag-sol-pill--pend';
        return `<tr>
          <td class="ag-asoc-table__num">${esc(it.numero || '—')}</td>
          <td class="ag-asoc-table__name ag-cap">${cell(it.nombre || '—')}</td>
          <td>${cell(it.cedula || '—')}</td>
          <td class="ag-asoc-table__num">${it.numfvd || '—'}</td>
          <td class="ag-cap">${cell(it.categoria || '—')}</td>
          <td><span class="ag-status-pill ${estCls}">${esc(it.estatus_label || '—')}</span></td>
          <td>${esc(it.fecha_inscripcion || '—')}</td>
        </tr>`;
      })
      .join('');

    const torneoHeader = torneoId > 0
      ? `<p class="ag-insc-torneo__meta" style="margin:0 0 0.75rem">
           Torneo activo: <strong class="ag-cap">${esc(torneo?.nombre || `#${torneoId}`)}</strong>
           ${torneo?.fechator ? ` · ${esc(torneo.fechator)}` : ''}
         </p>`
      : `<div class="ag-atleta-placeholder"><p>No hay torneo activo para consultar inscritos.</p></div>`;

    setViewHtml(`
      <div class="ag-view ag-view--atletas ag-view--inscritos">
        <div class="ag-atleta-main" style="flex:1;min-width:0">
          <div class="ag-asoc-shell ag-atleta-shell">
            <div class="ag-atleta-head">
              <div class="ag-atleta-brand">
                ${
                  asocLogo
                    ? `<img class="ag-atleta-brand__logo" src="${esc(asocLogo)}" alt="" loading="lazy">`
                    : `<span class="ag-atleta-brand__logo ag-atleta-brand__logo--empty" aria-hidden="true">${esc((asocNombre || 'G').charAt(0).toUpperCase())}</span>`
                }
                <h4 class="ag-atleta-head__title ag-cap">${esc(asocNombre || 'Gestión de inscritos')}</h4>
              </div>
              ${
                torneoId > 0
                  ? `<button type="button" class="ag-asoc-btn ag-asoc-btn--edit" id="ag-inscritos-goto-insc">+ Nueva inscripción</button>`
                  : ''
              }
            </div>
            ${torneoHeader}
            ${
              torneoId > 0
                ? `<div class="ag-asoc-meta">
                     <span class="ag-asoc-meta__total">${fmtNum(total)} inscritos de mi asociación</span>
                   </div>
                   <div class="ag-table-wrap ag-asoc-table-wrap ag-atleta-table-wrap">
                     <table class="ag-table ag-asoc-table">
                       <thead>
                         <tr>
                           <th>#</th><th>Atleta</th><th>Cédula</th><th>Nº FVD</th>
                           <th>Categoría</th><th>Estado</th><th>Fecha</th>
                         </tr>
                       </thead>
                       <tbody>${rows || '<tr><td colspan="7" class="ag-table__empty">Sin inscritos aún. Use Inscripciones para registrar atletas.</td></tr>'}</tbody>
                     </table>
                   </div>`
                : ''
            }
          </div>
        </div>
      </div>`);

    document.getElementById('ag-inscritos-goto-insc')?.addEventListener('click', () => {
      Maps({
        id: 'inscripciones',
        label: 'Inscripciones',
        action: 'inscripciones',
        page: 'inscripciones_torneo',
        api: 'api/campeonatos/torneo_activo.php',
        renderer: 'inscripciones',
        status: 'active',
        enabled: true,
        params: {
          modo: 'inscribir',
          con_inscritos: '0',
          asociacion_id: Number(data.asociacion_id || lockedAsociacionId() || 0) || undefined,
        },
      }).catch(() => {});
    });
  }

  function bindInscripcionBuscarAtletas(torneoId) {
    const form = document.getElementById('ag-insc-buscar-form');
    if (!form || form.dataset.bound === '1') return;
    form.dataset.bound = '1';
    form.addEventListener('submit', (ev) => {
      ev.preventDefault();
      const q = String(document.getElementById('ag-insc-buscar-q')?.value || '').trim();
      buscarAtletasParaInscripcion(q, torneoId).catch((err) => {
        const box = document.getElementById('ag-insc-buscar-resultado');
        if (box) {
          box.innerHTML = `<p class="ag-sol-buscar-empty">${esc(err.message || 'No se pudo buscar.')}</p>`;
        }
      });
    });
  }

  async function buscarAtletasParaInscripcion(q, torneoId) {
    const box = document.getElementById('ag-insc-buscar-resultado');
    if (!box) return;
    if (String(q || '').trim().length < 2) {
      box.innerHTML = '<p class="ag-sol-buscar-empty">Escriba al menos 2 caracteres para buscar.</p>';
      return;
    }
    box.innerHTML = '<p class="ag-sol-buscar-empty">Buscando…</p>';
    const asocId = Number(currentRoute?.params?.asociacion_id || lockedAsociacionId() || 0);
    const data = await fetchJson(
      apiUrl('api/usuarios/listar_atletas.php', {
        q: String(q).trim(),
        page: 1,
        per_page: 12,
        asociacion_id: asocId > 0 ? asocId : undefined,
      })
    );
    const atletas = Array.isArray(data.atletas) ? data.atletas : [];
    if (!atletas.length) {
      box.innerHTML = '<p class="ag-sol-buscar-empty">No se encontraron atletas con ese criterio.</p>';
      return;
    }
    box.innerHTML = `<div class="ag-table-wrap ag-asoc-table-wrap">
      <table class="ag-table ag-asoc-table">
        <thead>
          <tr><th>Nombre</th><th>Cédula</th><th>Nº FVD</th><th>Estado</th><th>Acción</th></tr>
        </thead>
        <tbody>
          ${atletas
            .map((a) => {
              const uid = Number(a.id || a.user_id || 0);
              const ced = String(a.cedula || '').trim();
              const nom = a.nombre || a.name || '—';
              const num = a.numfvd || a.num_fvd || '—';
              const activo = a.activo === true || Number(a.status) === 0;
              return `<tr>
                <td class="ag-cap">${cell(nom)}</td>
                <td>${esc(ced || '—')}</td>
                <td class="ag-asoc-table__num">${esc(num)}</td>
                <td><span class="ag-status-pill ${activo ? 'ag-status-pill--on' : 'ag-status-pill--off'}">${activo ? 'Activo' : 'Inactivo'}</span></td>
                <td class="ag-asoc-table__actions">
                  <button type="button" class="ag-asoc-btn ag-asoc-btn--on"
                    data-insc-solicitar="1"
                    data-user-id="${esc(uid)}"
                    data-nombre="${esc(nom)}"
                    ${activo ? '' : 'disabled'}>Inscribir</button>
                </td>
              </tr>`;
            })
            .join('')}
        </tbody>
      </table>
    </div>`;

    box.querySelectorAll('[data-insc-solicitar]').forEach((btn) => {
      btn.addEventListener('click', () => {
        const uid = Number(btn.getAttribute('data-user-id') || 0);
        const nombre = String(btn.getAttribute('data-nombre') || '').trim();
        if (uid <= 0 || torneoId <= 0) return;
        if (!window.confirm(`¿Inscribir a ${nombre || 'este atleta'} en el torneo activo?`)) {
          return;
        }
        btn.disabled = true;
        registrarInscripcionTorneo(uid, torneoId)
          .then(() => {
            notify('Inscripción', `${nombre || 'Atleta'} inscrito correctamente.`);
            btn.textContent = 'Inscrito';
          })
          .catch((err) => {
            btn.disabled = false;
            notify('Error', err.message || 'No se pudo inscribir.');
          });
      });
    });
  }

  async function registrarInscripcionTorneo(atletaId, torneoId) {
    await ensureCsrf();
    const data = await fetchJson('api/campeonatos/inscribir_atleta.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
      body: JSON.stringify({
        torneo_id: Number(torneoId || 0),
        atleta_id: Number(atletaId || 0),
        csrf_token: csrfToken || '',
      }),
    });
    if (data?.csrf_token) csrfToken = data.csrf_token;
    return data;
  }

  function renderCampeonatos(data, route) {
    if (data.torneo && (route?.params?.torneo_id || data.torneo.id)) {
      renderTorneoDetalle(data, route);
      return;
    }

    const items = Array.isArray(data.items) ? data.items : [];
    const t = data.totales || {};
    const q = data.q || '';
    const page = Number(data.page || 1);
    const total = Number(data.total || items.length || 0);
    const perPage = Number(data.per_page || PAGE_SIZE_DEFAULT);
    const estatus = String(data.filtro || data.estatus || 'todos');
    const clase = String(data.clase || 'todas');
    const pages = Math.max(1, Math.ceil(total / perPage) || 1);

    const rows = items
      .map((it) => {
        const id = it.id || it.torneo_id;
        const active = Number(it.estatus) === 1;
        const isCamp = Number(it.clase) === 2 || it.es_campeonato === true;
        return `<tr data-torneo-id="${esc(id)}">
          <td class="ag-asoc-table__id">${esc(id)}</td>
          <td class="ag-asoc-table__name ag-cap">${cell(it.nombre || it.titulo)}</td>
          <td>${esc(it.fechator || it.fecha || '—')}</td>
          <td>${esc(it.hora_torneo || '—')}</td>
          <td class="ag-cap">${esc(it.clase_label || (isCamp ? 'Campeonato' : 'Torneo'))}</td>
          <td class="ag-cap">${esc(it.modalidad_label || modalidadLabel(it.modalidad))}</td>
          <td class="ag-cap">${cell(it.lugar || it.sede || '—')}</td>
          <td><span class="ag-status-pill ${active ? 'ag-status-pill--on' : 'ag-status-pill--off'}">${esc(it.estatus_label || (active ? 'Activo' : 'Inactivo'))}</span></td>
          <td class="ag-asoc-table__actions">
            <button type="button" class="ag-asoc-btn" data-camp-action="ver" data-id="${esc(id)}">Ver</button>
            <button type="button" class="ag-asoc-btn ag-asoc-btn--edit" data-camp-action="editar" data-id="${esc(id)}">Editar</button>
            ${
              isCamp
                ? `<button type="button" class="ag-asoc-btn ag-asoc-btn--on" data-camp-action="asociar" data-id="${esc(id)}">Asociar</button>`
                : ''
            }
            <button type="button" class="ag-asoc-btn" data-camp-action="inscritos" data-id="${esc(id)}">Inscritos</button>
          </td>
        </tr>`;
      })
      .join('');

    setViewHtml(`
      <div class="ag-view ag-view--asociaciones ag-view--campeonatos">
        <div class="ag-asoc-shell">
          <div class="ag-atleta-badges ag-sol-badges" role="group" aria-label="Resumen de eventos">
            <div class="ag-atleta-badge ag-sol-badge--afiliacion"><span class="ag-atleta-badge__n">${fmtNum(t.abiertos)}</span><span class="ag-atleta-badge__l">Abiertos</span></div>
            <div class="ag-atleta-badge ag-sol-badge--carnet"><span class="ag-atleta-badge__n">${fmtNum(t.cerrados)}</span><span class="ag-atleta-badge__l">Cerrados</span></div>
            <div class="ag-atleta-badge ag-sol-badge--traspaso"><span class="ag-atleta-badge__n">${fmtNum(t.finalizados)}</span><span class="ag-atleta-badge__l">Finalizados</span></div>
            <div class="ag-atleta-badge ag-sol-badge--pendientes"><span class="ag-atleta-badge__n">${fmtNum(t.todos ?? total)}</span><span class="ag-atleta-badge__l">Total</span></div>
          </div>
          <form class="ag-view__filters ag-asoc-filters" data-ag-filter="campeonatos_buscar" id="ag-camp-filter">
            <div class="field" style="flex:1 1 220px;min-width:180px">
              <label for="ag-camp-q">Buscar torneo</label>
              <input id="ag-camp-q" name="q" type="search" value="${esc(q)}" placeholder="Desde 3 caracteres…" autocomplete="off">
            </div>
            <div class="field">
              <label for="ag-camp-clase">Clase</label>
              <select id="ag-camp-clase" name="clase">
                <option value="todas"${clase === 'todas' ? ' selected' : ''}>Todas</option>
                <option value="1"${clase === '1' ? ' selected' : ''}>Torneo</option>
                <option value="2"${clase === '2' ? ' selected' : ''}>Campeonato</option>
              </select>
            </div>
            <div class="field">
              <label for="ag-camp-estatus">Estado</label>
              <select id="ag-camp-estatus" name="estatus">
                <option value="todos"${estatus === 'todos' ? ' selected' : ''}>Todos</option>
                <option value="1"${estatus === '1' ? ' selected' : ''}>Activo</option>
                <option value="0"${estatus === '0' ? ' selected' : ''}>Inactivo</option>
              </select>
            </div>
            <input type="hidden" name="page" value="1">
            <input type="hidden" name="per_page" value="${PAGE_SIZE_DEFAULT}">
            <button type="submit">Filtrar</button>
            <button type="button" id="ag-camp-new" class="ag-asoc-btn ag-asoc-btn--on">+ Nuevo</button>
          </form>
          <div class="ag-asoc-meta">
            <span class="ag-asoc-meta__total">${fmtNum(total)} eventos</span>
            <span class="ag-asoc-meta__page">Página ${fmtNum(page)} de ${fmtNum(pages)}</span>
          </div>
          <div class="ag-table-wrap ag-asoc-table-wrap">
            <table class="ag-table ag-asoc-table">
              <thead>
                <tr>
                  <th>ID</th><th>Nombre</th><th>Fecha</th><th>Hora</th><th>Clase</th>
                  <th>Modalidad</th><th>Lugar</th><th>Estado</th><th>Opciones</th>
                </tr>
              </thead>
              <tbody>${rows || '<tr><td colspan="9" class="ag-table__empty">Sin torneos para mostrar.</td></tr>'}</tbody>
            </table>
          </div>
          ${pagerCompactHtml(page, pages, total, perPage, 'eventos')}
        </div>
      </div>`);

    bindCampeonatosActions();
    bindCampeonatosLiveSearch();
    document.getElementById('ag-camp-new')?.addEventListener('click', () => {
      renderTorneoForm({}, false);
    });
  }

  function fetchCampeonatosPage(extra) {
    if (!currentRoute) return;
    Maps(
      Object.assign({}, currentRoute, {
        api: 'api/campeonatos/listar.php',
        renderer: 'campeonatos',
        status: 'active',
        enabled: true,
      }),
      Object.assign(
        {
          page: 1,
          per_page: PAGE_SIZE_DEFAULT,
          q: document.getElementById('ag-camp-q')?.value?.trim() || '',
          estatus: document.getElementById('ag-camp-estatus')?.value || 'todos',
          clase: document.getElementById('ag-camp-clase')?.value || 'todas',
        },
        extra || {}
      )
    ).catch(() => {});
  }

  function bindCampeonatosLiveSearch() {
    bindLiveSearch('ag-camp-q', (q) => {
      fetchCampeonatosPage({ q, page: 1 });
    });
    ['ag-camp-estatus', 'ag-camp-clase'].forEach((id) => {
      const sel = document.getElementById(id);
      if (!sel || sel.dataset.liveBound === '1') return;
      sel.dataset.liveBound = '1';
      sel.addEventListener('change', () => fetchCampeonatosPage({ page: 1 }));
    });
  }

  function bindCampeonatosActions() {
    el.view?.querySelectorAll('[data-camp-action]').forEach((btn) => {
      btn.addEventListener('click', () => {
        const id = Number(btn.getAttribute('data-id') || 0);
        const action = btn.getAttribute('data-camp-action') || '';
        if (id <= 0) return;
        if (action === 'ver') {
          openTorneoForm(id, 'view');
          return;
        }
        if (action === 'editar') {
          openTorneoForm(id, 'edit');
          return;
        }
        if (action === 'asociar') {
          openTorneoAsociar(id);
          return;
        }
        if (action === 'inscritos') {
          openTorneoPage(id, `Evento #${id}`, { con_inscritos: 1 });
        }
      });
    });
  }

  async function openTorneoForm(id, mode) {
    setWsStatus('Cargando torneo…');
    try {
      const data = await fetchJson(apiUrl('api/campeonatos/detalle.php', { id }));
      renderTorneoForm(data.torneo || {}, mode === 'view');
      setWsStatus('');
    } catch (err) {
      setWsStatus('');
      notify('Error', err.message || 'No se pudo cargar el torneo.');
    }
  }

  function renderTorneoForm(t, readonly) {
    const isNew = !(Number(t.id) > 0);
    const titulo = isNew ? 'Nuevo torneo / campeonato' : readonly ? 'Ver torneo' : 'Editar torneo';
    const disabled = readonly ? ' disabled' : '';
    const clase = Number(t.clase || 1);
    const modalidad = Number(t.modalidad || 1);

    openWorkspace(titulo);
    setViewHtml(`
      <div class="ag-view ag-view--asociaciones ag-view--campeonatos">
        <div class="ag-asoc-shell ag-asoc-shell--form">
          <article class="ag-asoc-card">
            <header class="ag-asoc-card__head">
              <h4 class="ag-asoc-card__title">${esc(titulo)}</h4>
              <p class="ag-asoc-card__sub ag-cap">${esc(t.nombre || 'Complete los datos del evento')}</p>
            </header>
            <form class="ag-corp-form ag-corp-form--org" data-ag-filter="campeonato_save" id="ag-camp-form">
              <input type="hidden" name="id" value="${esc(t.id || 0)}">
              <input type="hidden" name="club_responsable" value="${esc(t.club_responsable || 1)}">
              <div class="ag-corp-grid">
                <div class="field ag-corp-grid__full"><label for="ag-camp-nombre">Nombre *</label><input id="ag-camp-nombre" name="nombre" value="${esc(t.nombre || '')}" required maxlength="200"${disabled}></div>
                <div class="field"><label for="ag-camp-lugar">Lugar</label><input id="ag-camp-lugar" name="lugar" value="${esc(t.lugar || '')}" maxlength="200"${disabled}></div>
                <div class="field"><label for="ag-camp-fecha">Fecha *</label><input id="ag-camp-fecha" name="fechator" type="date" value="${esc(t.fechator || '')}" required${disabled}></div>
                <div class="field"><label for="ag-camp-hora">Hora *</label><input id="ag-camp-hora" name="hora_torneo" type="time" value="${esc(t.hora_torneo || '')}" required${disabled}></div>
                <div class="field"><label for="ag-camp-tiempo">Tiempo (min)</label><input id="ag-camp-tiempo" name="tiempo" type="number" min="0" value="${esc(t.tiempo ?? 35)}"${disabled}></div>
                <div class="field"><label for="ag-camp-puntos">Puntos</label><input id="ag-camp-puntos" name="puntos" type="number" min="0" value="${esc(t.puntos ?? 200)}"${disabled}></div>
                <div class="field"><label for="ag-camp-rondas">Rondas *</label><input id="ag-camp-rondas" name="rondas" type="number" min="1" value="${esc(t.rondas ?? 9)}" required${disabled}></div>
                <div class="field"><label for="ag-camp-clase">Clase *</label>
                  <select id="ag-camp-clase-f" name="clase" required${disabled}>
                    <option value="1"${clase === 1 ? ' selected' : ''}>Torneo</option>
                    <option value="2"${clase === 2 ? ' selected' : ''}>Campeonato</option>
                  </select>
                </div>
                <div class="field"><label for="ag-camp-mod">Modalidad *</label>
                  <select id="ag-camp-mod" name="modalidad" required${disabled}>
                    <option value="1"${modalidad === 1 ? ' selected' : ''}>Individual</option>
                    <option value="2"${modalidad === 2 ? ' selected' : ''}>Parejas</option>
                    <option value="3"${modalidad === 3 ? ' selected' : ''}>Equipos</option>
                    <option value="4"${modalidad === 4 ? ' selected' : ''}>Parejas fijas</option>
                  </select>
                </div>
                <div class="field"><label for="ag-camp-tipo">Tipo torneo</label>
                  <select id="ag-camp-tipo" name="tipo_torneo"${disabled}>
                    <option value="0"${Number(t.tipo_torneo || 0) === 0 ? ' selected' : ''}>No definido</option>
                    <option value="1"${Number(t.tipo_torneo) === 1 ? ' selected' : ''}>Interclubes</option>
                    <option value="2"${Number(t.tipo_torneo) === 2 ? ' selected' : ''}>Suizo puro</option>
                    <option value="3"${Number(t.tipo_torneo) === 3 ? ' selected' : ''}>Suizo sin repetir</option>
                  </select>
                </div>
                <div class="field"><label for="ag-camp-rank">Ranking</label>
                  <select id="ag-camp-rank" name="ranking"${disabled}>
                    <option value="0"${Number(t.ranking) === 0 ? ' selected' : ''}>No</option>
                    <option value="1"${Number(t.ranking) === 1 ? ' selected' : ''}>Sí</option>
                  </select>
                </div>
                <div class="field"><label for="ag-camp-pareclub">Jugadores por club</label><input id="ag-camp-pareclub" name="pareclub" type="number" min="0" value="${esc(t.pareclub ?? 0)}"${disabled}></div>
                ${
                  isNew
                    ? `<div class="field ag-corp-grid__full" id="ag-camp-tipo-wrap" ${clase === 2 ? '' : 'hidden'}>
                         <label for="ag-camp-camp-tipo">Tipo de campeonato</label>
                         <select id="ag-camp-camp-tipo" name="campeonato_tipo"${disabled}>
                           <option value="">Seleccionar…</option>
                           <option value="genero">Por género (2 torneos)</option>
                           <option value="categoria_sub">Por categoría SUB (3 torneos)</option>
                         </select>
                       </div>`
                    : ''
                }
                <div class="field"><label for="ag-camp-costo">Costo</label><input id="ag-camp-costo" name="costo" type="number" step="0.01" min="0" value="${esc(Number(t.costo || 0).toFixed(2))}"${disabled}></div>
                <div class="field"><label for="ag-camp-est">Estado *</label>
                  <select id="ag-camp-est" name="estatus" required${disabled}>
                    <option value="1"${Number(t.estatus ?? 1) === 1 ? ' selected' : ''}>Activo</option>
                    <option value="0"${Number(t.estatus) === 0 ? ' selected' : ''}>Inactivo</option>
                  </select>
                </div>
                <div class="field"><label for="ag-camp-evento">Evento *</label>
                  <select id="ag-camp-evento" name="es_evento_masivo" required${disabled}>
                    <option value="0"${Number(t.es_evento_masivo || 0) === 0 ? ' selected' : ''}>Ninguno</option>
                    <option value="1"${Number(t.es_evento_masivo) === 1 ? ' selected' : ''}>Nacional</option>
                    <option value="2"${Number(t.es_evento_masivo) === 2 ? ' selected' : ''}>Regional</option>
                    <option value="3"${Number(t.es_evento_masivo) === 3 ? ' selected' : ''}>Local</option>
                    <option value="4"${Number(t.es_evento_masivo) === 4 ? ' selected' : ''}>Privado</option>
                  </select>
                </div>
                <div class="field"><label for="ag-camp-insc">Inscripción en línea</label>
                  <select id="ag-camp-insc" name="permite_inscripcion_linea"${disabled}>
                    <option value="1"${Number(t.permite_inscripcion_linea ?? 1) === 1 ? ' selected' : ''}>Sí</option>
                    <option value="0"${Number(t.permite_inscripcion_linea) === 0 ? ' selected' : ''}>No</option>
                  </select>
                </div>
                <div class="field"><label for="ag-camp-land">Publicar landing</label>
                  <select id="ag-camp-land" name="publicar_landing"${disabled}>
                    <option value="0"${Number(t.publicar_landing || 0) === 0 ? ' selected' : ''}>No</option>
                    <option value="1"${Number(t.publicar_landing) === 1 ? ' selected' : ''}>Sí</option>
                  </select>
                </div>
              </div>
              <div class="form-actions">
                <button type="button" id="ag-camp-back" class="ghost">← Listado</button>
                ${
                  readonly
                    ? `${Number(t.clase) === 2 ? `<button type="button" id="ag-camp-to-asoc">Asociar torneos</button>` : ''}
                       <button type="button" id="ag-camp-to-edit">Editar</button>
                       <button type="button" id="ag-camp-to-insc">Inscritos</button>`
                    : `<button type="submit">Guardar</button>
                       <span class="workspace-status" id="ag-camp-status"></span>`
                }
              </div>
            </form>
          </article>
        </div>
      </div>`);

    document.getElementById('ag-camp-back')?.addEventListener('click', () => reloadCampeonatosList());
    document.getElementById('ag-camp-to-edit')?.addEventListener('click', () => renderTorneoForm(t, false));
    document.getElementById('ag-camp-to-asoc')?.addEventListener('click', () => openTorneoAsociar(t.id));
    document.getElementById('ag-camp-to-insc')?.addEventListener('click', () => {
      openTorneoPage(t.id, t.nombre || `Evento #${t.id}`, { con_inscritos: 1 });
    });
    document.getElementById('ag-camp-clase-f')?.addEventListener('change', () => {
      const wrap = document.getElementById('ag-camp-tipo-wrap');
      if (!wrap) return;
      wrap.hidden = document.getElementById('ag-camp-clase-f').value !== '2';
    });
  }

  function reloadCampeonatosList(extra) {
    const params = Object.assign(
      {
        page: 1,
        per_page: PAGE_SIZE_DEFAULT,
        estatus: 'todos',
        clase: 'todas',
        q: '',
      },
      currentRoute?.params || {},
      extra || {}
    );
    delete params.torneo_id;
    delete params.con_inscritos;
    Maps({
      id: 'campeonatos',
      label: 'Campeonatos y torneos',
      action: 'campeonatos',
      page: 'campeonatos',
      api: 'api/campeonatos/listar.php',
      renderer: 'campeonatos',
      status: 'active',
      enabled: true,
      params,
    }).catch(() => {});
  }

  async function saveCampeonato(form) {
    if (!csrfToken) {
      const c = await fetchJson(AUTH_CSRF);
      csrfToken = c.csrf_token;
    }
    const st = document.getElementById('ag-camp-status');
    if (st) st.textContent = 'Guardando…';
    const fd = new FormData(form);
    const body = {};
    fd.forEach((v, k) => {
      body[k] = String(v).trim();
    });
    body.csrf_token = csrfToken;
    body.id = Number(body.id || 0);
    if (body.id <= 0) delete body.id;

    const response = await fetch('api/campeonatos/detalle.php', {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        'X-CSRF-Token': csrfToken,
      },
      body: JSON.stringify(body),
    });
    let payload = null;
    try {
      payload = await response.json();
    } catch (_err) {
      throw new Error('Respuesta no JSON del servidor.');
    }
    if (payload?.data?.csrf_token) csrfToken = payload.data.csrf_token;
    if (!response.ok || !payload?.ok) {
      throw Object.assign(new Error(payload?.message || `Error HTTP ${response.status}`), {
        code: response.status,
      });
    }
    setWsStatus('Guardado');
    if (st) st.textContent = 'Guardado';
    reloadCampeonatosList({ page: currentRoute?.params?.page || 1 });
  }

  async function openTorneoAsociar(parentId) {
    setWsStatus('Cargando vinculación…');
    try {
      const data = await fetchJson(apiUrl('api/campeonatos/vincular.php', { parent_id: parentId }));
      renderTorneoAsociar(data);
      setWsStatus('');
    } catch (err) {
      setWsStatus('');
      notify('Error', err.message || 'No se pudo cargar la vinculación.');
    }
  }

  function renderTorneoAsociar(data) {
    const parent = data.parent || {};
    const vinculados = Array.isArray(data.vinculados) ? data.vinculados : [];
    const disponibles = Array.isArray(data.disponibles) ? data.disponibles : [];
    const parentId = Number(parent.id || 0);

    const vincRows = vinculados
      .map(
        (it) => `<tr>
          <td class="ag-asoc-table__id">${esc(it.id)}</td>
          <td class="ag-asoc-table__name ag-cap">${cell(it.nombre)}</td>
          <td>${esc(it.fechator || '—')}</td>
          <td class="ag-asoc-table__actions">
            <button type="button" class="ag-asoc-btn ag-asoc-btn--off" data-desvincular="${esc(it.id)}">Quitar</button>
          </td>
        </tr>`
      )
      .join('');

    const dispRows = disponibles
      .map(
        (it) => `<tr>
          <td><input type="checkbox" name="torneos_ids" value="${esc(it.id)}"></td>
          <td class="ag-asoc-table__id">${esc(it.id)}</td>
          <td class="ag-asoc-table__name ag-cap">${cell(it.nombre)}</td>
          <td>${esc(it.fechator || '—')}</td>
          <td class="ag-cap">${esc(it.clase_label || '')}</td>
        </tr>`
      )
      .join('');

    openWorkspace('Asociar torneos');
    setViewHtml(`
      <div class="ag-view ag-view--asociaciones ag-view--campeonatos">
        <div class="ag-asoc-shell ag-asoc-shell--form">
          <article class="ag-asoc-card">
            <header class="ag-asoc-card__head">
              <h4 class="ag-asoc-card__title">Asociar torneos al campeonato</h4>
              <p class="ag-asoc-card__sub ag-cap">#${esc(parentId)} · ${esc(parent.nombre || '')}</p>
            </header>
            <div class="ag-corp-grid" style="margin-bottom:0.75rem">
              <div class="field ag-corp-grid__full">
                <h5 style="margin:0 0 0.4rem;font-size:1rem;color:#173b7e">Ya asociados</h5>
                <div class="ag-table-wrap ag-asoc-table-wrap">
                  <table class="ag-table ag-asoc-table">
                    <thead><tr><th>ID</th><th>Nombre</th><th>Fecha</th><th>Opciones</th></tr></thead>
                    <tbody>${vincRows || '<tr><td colspan="4" class="ag-table__empty">Sin torneos asociados.</td></tr>'}</tbody>
                  </table>
                </div>
              </div>
              <div class="field ag-corp-grid__full">
                <h5 style="margin:0 0 0.4rem;font-size:1rem;color:#173b7e">Disponibles (sin padre)</h5>
                <form id="ag-camp-vinc-form">
                  <div class="ag-table-wrap ag-asoc-table-wrap">
                    <table class="ag-table ag-asoc-table">
                      <thead><tr><th></th><th>ID</th><th>Nombre</th><th>Fecha</th><th>Clase</th></tr></thead>
                      <tbody>${dispRows || '<tr><td colspan="5" class="ag-table__empty">No hay torneos disponibles.</td></tr>'}</tbody>
                    </table>
                  </div>
                  <div class="form-actions" style="margin-top:0.75rem">
                    <button type="button" id="ag-camp-vinc-back" class="ghost">← Listado</button>
                    <button type="submit" class="ag-asoc-btn ag-asoc-btn--on">Vincular seleccionados</button>
                    <span class="workspace-status" id="ag-camp-vinc-status"></span>
                  </div>
                </form>
              </div>
            </div>
          </article>
        </div>
      </div>`);

    document.getElementById('ag-camp-vinc-back')?.addEventListener('click', () => reloadCampeonatosList());
    document.getElementById('ag-camp-vinc-form')?.addEventListener('submit', (e) => {
      e.preventDefault();
      const ids = Array.from(el.view.querySelectorAll('input[name="torneos_ids"]:checked')).map((n) =>
        Number(n.value)
      );
      if (!ids.length) {
        notify('Asociar', 'Seleccione al menos un torneo.');
        return;
      }
      postVincular({ accion: 'vincular', parent_id: parentId, torneos_ids: ids })
        .then((d) => renderTorneoAsociar(d))
        .catch((err) => notify('Error', err.message || 'No se pudo vincular.'));
    });
    el.view?.querySelectorAll('[data-desvincular]').forEach((btn) => {
      btn.addEventListener('click', () => {
        const tid = Number(btn.getAttribute('data-desvincular') || 0);
        if (tid <= 0 || !global.confirm('¿Quitar este torneo del campeonato?')) return;
        postVincular({ accion: 'desvincular', parent_id: parentId, torneo_id: tid })
          .then((d) => renderTorneoAsociar(d))
          .catch((err) => notify('Error', err.message || 'No se pudo desvincular.'));
      });
    });
  }

  async function postVincular(body) {
    if (!csrfToken) {
      const c = await fetchJson(AUTH_CSRF);
      csrfToken = c.csrf_token;
    }
    const st = document.getElementById('ag-camp-vinc-status');
    if (st) st.textContent = 'Procesando…';
    const payload = await fetchJson('api/campeonatos/vincular.php', {
      method: 'POST',
      body: JSON.stringify(Object.assign({}, body, { csrf_token: csrfToken })),
    });
    if (st) st.textContent = '';
    return payload;
  }

  function eventKindLabel(ev) {
    const raw = String(ev?.tipo_torneo || ev?.campeonato_grupo || ev?.categoria_evento || '').toLowerCase();
    if (raw.includes('camp') || Number(ev?.clase) === 2) return 'Campeonato';
    return 'Torneo';
  }

  function openTorneoPage(torneoId, label, extraParams) {
    const id = Number(torneoId || 0);
    if (id <= 0) return;
    Maps({
      id: 'torneo_detalle',
      label: label || `Evento #${id}`,
      action: 'torneo_detalle',
      page: 'campeonatos',
      api: 'api/campeonatos/listar.php',
      renderer: 'torneo_detalle',
      status: 'active',
      enabled: true,
      params: Object.assign({ torneo_id: id }, extraParams || {}),
    }).catch(() => {});
  }

  function eventPastelTone(index) {
    const tones = ['mint', 'sky', 'peach', 'lavender', 'teal', 'rose'];
    return tones[Number(index || 0) % tones.length];
  }

  function modalidadLabel(mod) {
    const map = {
      1: 'Individual',
      2: 'Parejas',
      3: 'Equipos',
      4: 'Parejas fijas',
    };
    const key = Number(mod);
    if (Number.isFinite(key) && map[key]) return map[key];
    const raw = String(mod ?? '').trim();
    return raw !== '' ? raw : '—';
  }

  function groupInscritosByAsociacion(inscritos) {
    const map = new Map();
    (Array.isArray(inscritos) ? inscritos : []).forEach((a) => {
      const id = Number(a.asociacion_id || a.id_club || 0);
      let nombre = String(a.asociacion_nombre || a.club_nombre || '').trim();
      if (!nombre) nombre = 'Sin asociación';
      const key = id > 0 ? `id:${id}` : `name:${nombre.toLowerCase()}`;
      if (!map.has(key)) {
        map.set(key, { id, nombre, items: [] });
      }
      map.get(key).items.push(a);
    });
    return Array.from(map.values()).sort((a, b) => {
      if (a.nombre === 'Sin asociación') return 1;
      if (b.nombre === 'Sin asociación') return -1;
      return a.nombre.localeCompare(b.nombre, 'es', { sensitivity: 'base' });
    });
  }

  function inscritoRowHtml(a) {
    return `<tr>
      <td>${esc(a.numero || '—')}</td>
      <td class="ag-cap">${cell(a.nombre)}</td>
      <td>${cell(a.cedula)}</td>
      <td>${a.numfvd || '—'}</td>
      <td class="ag-cap">${cell(a.categoria)}</td>
      <td class="ag-cap">${cell(a.estatus_label)}</td>
    </tr>`;
  }

  function inscritosAccordionHtml(inscritos) {
    const list = Array.isArray(inscritos) ? inscritos : [];
    if (!list.length) {
      return `<div class="ag-table-wrap"><p class="ag-table__empty" style="margin:0.65rem">Sin participantes.</p></div>`;
    }
    const groups = groupInscritosByAsociacion(list);
    return `<div class="ag-asoc-accordion" role="list">
      ${groups
        .map((g, i) => {
          const rows = g.items.map(inscritoRowHtml).join('');
          return `<section class="ag-asoc-acc" data-asoc-idx="${i}" role="listitem">
            <button type="button" class="ag-asoc-acc__head" aria-expanded="false" data-asoc-toggle>
              <span class="ag-asoc-acc__chev" aria-hidden="true">▸</span>
              <span class="ag-asoc-acc__name ag-cap">${esc(g.nombre)}</span>
              <span class="ag-asoc-acc__count">${g.items.length}</span>
            </button>
            <div class="ag-asoc-acc__body" hidden>
              <div class="ag-table-wrap">
                <table class="ag-table">
                  <thead><tr><th>#</th><th>Nombre</th><th>Cédula</th><th>Nº FVD</th><th>Categoría</th><th>Estatus</th></tr></thead>
                  <tbody>${rows}</tbody>
                </table>
              </div>
            </div>
          </section>`;
        })
        .join('')}
    </div>`;
  }

  function bindInscritosAccordion(root) {
    const scope = root || el.view;
    const accordion = scope?.querySelector('.ag-asoc-accordion');
    if (!accordion) return;

    accordion.querySelectorAll('[data-asoc-toggle]').forEach((btn) => {
      btn.addEventListener('click', () => {
        const section = btn.closest('.ag-asoc-acc');
        const body = section?.querySelector('.ag-asoc-acc__body');
        const wasOpen = btn.getAttribute('aria-expanded') === 'true';

        accordion.querySelectorAll('.ag-asoc-acc').forEach((s) => {
          s.classList.remove('is-open');
          s.querySelector('[data-asoc-toggle]')?.setAttribute('aria-expanded', 'false');
          const b = s.querySelector('.ag-asoc-acc__body');
          if (b) b.hidden = true;
        });

        if (!wasOpen && section && body) {
          section.classList.add('is-open');
          btn.setAttribute('aria-expanded', 'true');
          body.hidden = false;
        }
      });
    });
  }

  function eventCardHtml(ev, toneIndex, options) {
    const kind = eventKindLabel(ev);
    const tone = eventPastelTone(toneIndex);
    const estatus = ev.estatus_operativo || (Number(ev.estatus) === 1 ? 'activo' : ev.estatus) || '—';
    const showBtn = !options || options.showParticipantesBtn !== false;
    const actions = showBtn
      ? `<div class="ag-event-card__actions">
           <button type="button" class="ag-event-card__btn" data-action="participantes" data-torneo-id="${esc(ev.id)}">Ver participantes</button>
         </div>`
      : '';
    return `<article class="ag-event-card ag-event-card--${tone}" data-torneo-id="${esc(ev.id)}">
      <header class="ag-event-card__head">
        <span class="ag-event-card__badge">${esc(kind)}</span>
        <span class="ag-event-card__id">#${esc(ev.id)}</span>
      </header>
      <h3 class="ag-event-card__title ag-cap">${cell(ev.nombre)}</h3>
      <dl class="ag-event-card__meta">
        <div><dt>Fecha</dt><dd>${esc(ev.fechator || '—')}${ev.hora_torneo ? ' · ' + esc(ev.hora_torneo) : ''}</dd></div>
        <div><dt>Lugar</dt><dd class="ag-cap">${cell(ev.lugar || '—')}</dd></div>
        <div><dt>Organización</dt><dd class="ag-cap">${cell(ev.organizacion_nombre || '—')}</dd></div>
        <div><dt>Estatus</dt><dd class="ag-cap">${esc(estatus)}</dd></div>
        <div><dt>Inscritos</dt><dd>${fmtNum(ev.total_inscritos ?? ev.inscritos_count ?? 0)}</dd></div>
        <div><dt>Modalidad</dt><dd>${esc(modalidadLabel(ev.modalidad))}</dd></div>
      </dl>
      ${actions}
    </article>`;
  }

  function restoreDiaEventos() {
    if (!diaEventosCtx) return false;
    renderDiaEventosInfo(diaEventosCtx.ymd, diaEventosCtx.list, diaEventosCtx.calendarData);
    return true;
  }

  function normalizeEventoFromApi(t, fallback) {
    const base = fallback && typeof fallback === 'object' ? fallback : {};
    const src = t && typeof t === 'object' ? t : {};
    const kind = eventKindLabel(src.id ? src : base);
    return {
      id: Number(src.id || base.id || 0),
      nombre: src.nombre || base.nombre || '',
      fechator: src.fechator || base.fechator || '',
      hora_torneo: src.hora_torneo || base.hora_torneo || '',
      lugar: src.lugar || base.lugar || '',
      organizacion_nombre:
        src.organizacion_nombre ||
        base.organizacion_nombre ||
        src.campeonato_grupo ||
        src.categoria_evento ||
        '',
      estatus_operativo: src.estatus_operativo || base.estatus_operativo || '',
      estatus: src.estatus ?? base.estatus,
      total_inscritos: src.inscritos_count ?? src.total_inscritos ?? base.total_inscritos ?? 0,
      modalidad: src.modalidad ?? base.modalidad,
      tipo_torneo: src.tipo_torneo || src.campeonato_grupo || base.tipo_torneo || kind,
      campeonato_grupo: src.campeonato_grupo || base.campeonato_grupo,
      clase: src.clase ?? base.clase,
    };
  }

  function eventFichaLineHtml(ev) {
    const kind = eventKindLabel(ev);
    const estatus = ev.estatus_operativo || (Number(ev.estatus) === 1 ? 'activo' : ev.estatus) || '—';
    const fecha = `${ev.fechator || '—'}${ev.hora_torneo ? ' · ' + ev.hora_torneo : ''}`;
    return `<div class="ag-event-ficha" role="group" aria-label="Información del evento">
      <span class="ag-event-ficha__badge">${esc(kind)}</span>
      <span class="ag-event-ficha__id">#${esc(ev.id)}</span>
      <strong class="ag-event-ficha__name ag-cap">${cell(ev.nombre)}</strong>
      <span class="ag-event-ficha__item"><em>Fecha</em> ${esc(fecha)}</span>
      <span class="ag-event-ficha__item"><em>Lugar</em> <span class="ag-cap">${cell(ev.lugar || '—')}</span></span>
      <span class="ag-event-ficha__item"><em>Org.</em> <span class="ag-cap">${cell(ev.organizacion_nombre || '—')}</span></span>
      <span class="ag-event-ficha__item"><em>Estatus</em> <span class="ag-cap">${esc(estatus)}</span></span>
      <span class="ag-event-ficha__item"><em>Inscritos</em> ${fmtNum(ev.total_inscritos ?? 0)}</span>
      <span class="ag-event-ficha__item"><em>Modalidad</em> ${esc(modalidadLabel(ev.modalidad))}</span>
    </div>`;
  }

  function backFromParticipantes() {
    if (restoreDiaEventos()) return;
    Maps({
      label: 'Ver calendario',
      action: 'calendario',
      api: 'api/campeonatos/calendario.php',
      renderer: 'calendario',
      status: 'active',
      enabled: true,
      params: {},
    }).catch(() => {});
  }

  function renderParticipantesPage(ev, inscritos, opts) {
    const evento = normalizeEventoFromApi(ev);
    const list = Array.isArray(inscritos) ? inscritos : [];
    const scoped = opts?.scopedAsociacion === true || isAdminAsociacionLocked();
    const titulo = `Participantes · ${evento.nombre || '#' + evento.id}`;
    const backLabel = diaEventosCtx ? '← Eventos del día' : '← Calendario';
    const sectionTitle = scoped
      ? `Inscritos de mi asociación · ${fmtNum(list.length)}`
      : `Participantes por asociación · ${fmtNum(list.length)}`;

    openWorkspace(titulo);
    setViewHtml(`
      <div class="ag-view ag-view--participantes">
        <div class="form-actions" style="margin-bottom:0.65rem;justify-content:flex-start">
          <button type="button" id="ag-back-from-part" class="ghost">${backLabel}</button>
        </div>
        ${eventFichaLineHtml(evento)}
        <div class="ag-participantes-panel">
          <h4 class="ag-section-title">${sectionTitle}</h4>
          ${inscritosAccordionHtml(list)}
        </div>
      </div>`);
    setWsStatus('');

    document.getElementById('ag-back-from-part')?.addEventListener('click', backFromParticipantes);
    bindInscritosAccordion(el.view);
  }

  function renderDiaEventosInfo(ymd, list, calendarData) {
    const mesesNom = [
      'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio',
      'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre',
    ];
    const [y, m, d] = String(ymd || '').split('-');
    const mesLabel = mesesNom[Number(m) - 1] || m;
    const titulo = ymd
      ? `Eventos del ${Number(d)} de ${mesLabel} de ${y}`
      : 'Información del evento';
    const safeList = Array.isArray(list) ? list : [];

    diaEventosCtx = {
      ymd: String(ymd || ''),
      list: safeList.slice(),
      calendarData: calendarData || null,
    };

    openWorkspace(titulo);
    setWsStatus(safeList.length > 1 ? `${safeList.length} eventos` : '1 evento');

    const cards = safeList.map((ev, i) => eventCardHtml(ev, i)).join('');

    setViewHtml(`
      <div class="ag-view ag-view--eventos-info">
        <div class="form-actions" style="margin-bottom:0.85rem;justify-content:flex-start">
          <button type="button" id="ag-back-cal-grid" class="ghost">← Calendario</button>
        </div>
        <h4 class="ag-section-title ag-section-title--eventos">${esc(titulo)}</h4>
        <div class="ag-event-cards-shell">
          <div class="ag-event-cards">${cards}</div>
        </div>
      </div>`);
    setWsStatus('');

    document.getElementById('ag-back-cal-grid')?.addEventListener('click', () => {
      diaEventosCtx = null;
      if (calendarData) {
        renderCalendario(calendarData);
        return;
      }
      Maps({
        label: 'Ver calendario',
        action: 'calendario',
        api: 'api/campeonatos/calendario.php',
        renderer: 'calendario',
        status: 'active',
        enabled: true,
        params: {},
      }).catch(() => {});
    });

    el.view?.querySelectorAll('[data-action="participantes"][data-torneo-id]').forEach((btn) => {
      btn.addEventListener('click', (e) => {
        e.stopPropagation();
        const id = Number(btn.getAttribute('data-torneo-id') || 0);
        if (id <= 0) return;
        const fromList = safeList.find((ev) => Number(ev.id) === id) || null;
        setWsStatus('Cargando participantes…');
        const partParams = { torneo_id: id, con_inscritos: 1 };
        if (isAdminAsociacionLocked()) {
          const aid = lockedAsociacionId();
          if (aid > 0) partParams.asociacion_id = aid;
        }
        fetchJson(apiUrl('api/campeonatos/listar.php', partParams))
          .then((data) => {
            const ev = normalizeEventoFromApi(data.torneo || {}, fromList || {});
            if (!ev.total_inscritos && Array.isArray(data.inscritos)) {
              ev.total_inscritos = data.inscritos.length;
            }
            renderParticipantesPage(ev, data.inscritos || [], {
              scopedAsociacion: Number(data.asociacion_id || 0) > 0,
            });
          })
          .catch((err) => {
            setWsStatus('');
            notify('Error', err.message || 'No se pudieron cargar los participantes.');
          });
      });
    });
  }

  function renderTorneoDetalle(data, route) {
    const t = data.torneo || {};
    const showInscritos = data.con_inscritos === true || String(route?.params?.con_inscritos || '') === '1';
    const inscritos = showInscritos && Array.isArray(data.inscritos) ? data.inscritos : [];

    if (!t.id) {
      setViewHtml(`
        <div class="ag-view-state ag-view-state--error">
          <p class="ag-view-state__title">Evento no encontrado</p>
          <p class="ag-view-state__desc">No hay datos para este torneo o campeonato.</p>
          <div class="form-actions"><button type="button" id="ag-back-cal">Volver</button></div>
        </div>`);
      document.getElementById('ag-back-cal')?.addEventListener('click', backFromParticipantes);
      return;
    }

    const ev = normalizeEventoFromApi(t);
    if (showInscritos) {
      if (!ev.total_inscritos) ev.total_inscritos = inscritos.length;
      renderParticipantesPage(ev, inscritos, {
        scopedAsociacion: Number(data.asociacion_id || route?.params?.asociacion_id || 0) > 0,
      });
      return;
    }

    const backLabel = diaEventosCtx ? '← Eventos del día' : '← Calendario';
    setViewHtml(`
      <div class="ag-view ag-view--participantes">
        <div class="form-actions" style="margin-bottom:0.65rem;justify-content:flex-start">
          <button type="button" id="ag-back-cal" class="ghost">${backLabel}</button>
        </div>
        ${eventFichaLineHtml(ev)}
        <div class="form-actions" style="margin-top:0.75rem">
          <button type="button" id="ag-show-inscritos">Ver participantes</button>
        </div>
      </div>`);
    setWsStatus('');

    document.getElementById('ag-back-cal')?.addEventListener('click', backFromParticipantes);
    document.getElementById('ag-show-inscritos')?.addEventListener('click', () => {
      openTorneoPage(t.id, t.nombre || `Evento #${t.id}`, { con_inscritos: 1 });
    });
  }

  function fmtMoney(n) {
    const v = Number(n);
    if (!Number.isFinite(v)) return '—';
    return v.toLocaleString('es-VE', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  }

  function pagoEstatusPill(estatus) {
    const e = String(estatus || '').toLowerCase();
    if (e === 'confirmado') return 'ag-status-pill--on';
    if (e === 'rechazado') return 'ag-status-pill--off';
    return 'ag-sol-pill--pend';
  }

  function renderFinanzasResumen(data) {
    const sidebar = Array.isArray(data.asociaciones_sidebar) ? data.asociaciones_sidebar : [];
    const ec = data.estado_cuenta || null;
    const asoc = data.asociacion || null;
    const torneos = Array.isArray(data.torneos) ? data.torneos : [];
    const torneoActivo = data.torneo_activo || ec?.torneo || null;
    const torneoActivoId = Number(torneoActivo?.id || ec?.torneo_id || 0);
    const torneoActivoNombre = torneoActivo?.nombre || '';
    const asociacionId = Number(data.asociacion_id || ec?.asociacion_id || 0);
    const asocNombre = asoc?.nombre || ec?.asociacion_nombre || '';
    const asocLogo = String(asoc?.logo_url || '').trim();
    const hasAsoc = asociacionId > 0 && (asocNombre !== '' || !!ec);
    const asocLocked = isAdminAsociacionLocked();
    const now = new Date();
    const today = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
    const hour = `${String(now.getHours()).padStart(2, '0')}:${String(now.getMinutes()).padStart(2, '0')}`;

    const sideHtml = asocLocked
      ? ''
      : sidebar
          .map((a) => {
            const active = Number(a.id) === asociacionId;
            return `<button type="button" class="ag-atleta-side__item${active ? ' is-active' : ''}" data-asoc-id="${esc(a.id)}" title="${esc(a.nombre)}">
          <span class="ag-atleta-side__name ag-cap">${cell(a.nombre)}</span>
          <span class="ag-atleta-side__count">${fmtNum(a.atletas ?? a.movimientos ?? 0)}</span>
        </button>`;
          })
          .join('');

    const totales = ec?.totales || {};
    const renglones = Array.isArray(ec?.renglones) ? ec.renglones : [];
    const deuda = ec?.deuda || {};
    const pagos = ec?.pagos || {};
    const pagosDetalle = Array.isArray(ec?.pagos_detalle) ? ec.pagos_detalle : [];
    const saldoSugerido = Number(totales.saldo || 0);

    const renglonesCantTotal = renglones.reduce((acc, r) => acc + Number(r.cantidad || 0), 0);
    const renglonesMontoTotal = Number.isFinite(Number(totales.ingresos_conceptos))
      ? Number(totales.ingresos_conceptos)
      : renglones.reduce((acc, r) => acc + Number(r.monto || 0), 0);
    const renglonesRows = renglones
      .map(
        (r) => `<tr>
          <td class="ag-asoc-table__name ag-cap">${cell(r.label || r.key)}</td>
          <td class="ag-asoc-table__num">${fmtNum(r.cantidad)}</td>
          <td class="ag-asoc-table__num">${fmtMoney(r.tarifa)}</td>
          <td class="ag-asoc-table__num"><strong>${fmtMoney(r.monto)}</strong></td>
          <td class="ag-cap">${cell(r.descripcion || '—')}</td>
        </tr>`
      )
      .join('');
    const renglonesTotalRow = renglones.length
      ? `<tr class="ag-fin-total-row">
           <td class="ag-asoc-table__name"><strong>Total</strong></td>
           <td class="ag-asoc-table__num"><strong>${fmtNum(renglonesCantTotal)}</strong></td>
           <td class="ag-asoc-table__num">—</td>
           <td class="ag-asoc-table__num"><strong>${fmtMoney(renglonesMontoTotal)}</strong></td>
           <td class="ag-cap">Suma de conceptos del torneo activo</td>
         </tr>`
      : '';

    const pagosRows = pagosDetalle
      .map((p) => {
        const estCls = pagoEstatusPill(p.estatus);
        return `<tr>
          <td class="ag-asoc-table__id">${esc(p.id)}</td>
          <td>${esc(p.fecha_hora || `${p.fecha || ''} ${p.hora || ''}`.trim() || '—')}</td>
          <td class="ag-cap">${cell(p.torneo_nombre || (p.torneo_id ? `#${p.torneo_id}` : '—'))}</td>
          <td class="ag-cap">${esc(p.tipo_label || p.tipo_pago || '—')}</td>
          <td class="ag-cap">${cell(p.banco || '—')}</td>
          <td>${cell(p.referencia || '—')}</td>
          <td class="ag-asoc-table__num"><strong>${fmtMoney(p.monto)}</strong></td>
          <td class="ag-asoc-table__num">${p.monto_bs != null ? fmtMoney(p.monto_bs) : '—'}</td>
          <td><span class="ag-status-pill ${estCls}">${esc(p.estatus_label || p.estatus || '—')}</span></td>
          <td class="ag-cap">${cell(p.reporta || '—')}</td>
        </tr>`;
      })
      .join('');

    const torneoOpts = (torneos.length ? torneos : torneoActivoId ? [torneoActivo] : [])
      .filter((t) => t && Number(t.id || t.torneo_id || 0) > 0)
      .map((t) => {
        const id = t.id || t.torneo_id;
        const sel = Number(id) === torneoActivoId ? ' selected' : '';
        return `<option value="${esc(id)}"${sel}>${esc(t.nombre || t.titulo || `#${id}`)}</option>`;
      })
      .join('');

    const reportBody = hasAsoc
      ? `<div class="ag-fin-segments">
           <p class="ag-fin-torneo-activo">
             Torneo activo: <strong class="ag-cap">${esc(torneoActivoNombre || (torneoActivoId ? `#${torneoActivoId}` : '—'))}</strong>
             ${torneoActivo?.fechator ? ` · ${esc(torneoActivo.fechator)}` : ''}
             <span class="ag-fin-torneo-activo__hint">Solo se incluyen movimientos de este torneo (no finalizados / pasados).</span>
           </p>
           <section class="ag-fin-segment" aria-labelledby="ag-fin-seg-actual">
             <header class="ag-fin-segment__head">
               <h5 id="ag-fin-seg-actual" class="ag-fin-segment__title">Estado actual</h5>
               <p class="ag-fin-segment__sub">Resumen del torneo activo</p>
             </header>
             <div class="ag-atleta-badges ag-sol-badges" role="group" aria-label="Resumen">
               <div class="ag-atleta-badge ag-sol-badge--afiliacion"><span class="ag-atleta-badge__n">${fmtMoney(totales.ingresos_conceptos)}</span><span class="ag-atleta-badge__l">Ingresos</span></div>
               <div class="ag-atleta-badge ag-sol-badge--carnet"><span class="ag-atleta-badge__n">${fmtMoney(totales.cargo_total)}</span><span class="ag-atleta-badge__l">Cargo</span></div>
               <div class="ag-atleta-badge ag-sol-badge--traspaso"><span class="ag-atleta-badge__n">${fmtMoney(totales.abonado)}</span><span class="ag-atleta-badge__l">Abonado</span></div>
               <div class="ag-atleta-badge ag-sol-badge--pendientes"><span class="ag-atleta-badge__n">${fmtMoney(totales.saldo)}</span><span class="ag-atleta-badge__l">Saldo</span></div>
             </div>
             <div class="ag-asoc-meta">
               <span class="ag-asoc-meta__total">Deuda total: ${fmtMoney(deuda.monto_total)} · Abono: ${fmtMoney(deuda.abono)}</span>
               <span class="ag-asoc-meta__page">Pend. verificación: ${fmtMoney(totales.pendiente_verificacion)} · Conf.: ${fmtNum(pagos.cantidad_confirmados || 0)} · Pend.: ${fmtNum(pagos.cantidad_pendientes || 0)}</span>
             </div>
           </section>

           <section class="ag-fin-segment" aria-labelledby="ag-fin-seg-pagos">
             <header class="ag-fin-segment__head">
               <h5 id="ag-fin-seg-pagos" class="ag-fin-segment__title">Relación de pagos</h5>
               <p class="ag-fin-segment__sub">Pagos del torneo activo</p>
             </header>
             <div class="ag-table-wrap ag-asoc-table-wrap">
               <table class="ag-table ag-asoc-table">
                 <thead>
                   <tr>
                     <th>ID</th><th>Fecha</th><th>Torneo</th><th>Tipo</th><th>Banco</th>
                     <th>Referencia</th><th>Monto</th><th>Bs</th><th>Estado</th><th>Reporta</th>
                   </tr>
                 </thead>
                 <tbody>${pagosRows || '<tr><td colspan="10" class="ag-table__empty">Sin pagos reportados.</td></tr>'}</tbody>
               </table>
             </div>
           </section>

           <section class="ag-fin-segment" aria-labelledby="ag-fin-seg-cuenta">
             <header class="ag-fin-segment__head">
               <h5 id="ag-fin-seg-cuenta" class="ag-fin-segment__title">Estado de cuenta</h5>
               <p class="ag-fin-segment__sub">Detalle por concepto (afiliaciones, carnets, traspasos, anualidad)</p>
             </header>
             <div class="ag-table-wrap ag-asoc-table-wrap">
               <table class="ag-table ag-asoc-table">
                 <thead>
                   <tr>
                     <th>Concepto</th><th>Cantidad</th><th>Tarifa</th><th>Monto</th><th>Detalle</th>
                   </tr>
                 </thead>
                 <tbody>${renglonesRows || '<tr><td colspan="5" class="ag-table__empty">Sin renglones para esta asociación.</td></tr>'}</tbody>
                 ${renglonesTotalRow ? `<tfoot>${renglonesTotalRow}</tfoot>` : ''}
               </table>
             </div>
           </section>

           <section class="ag-fin-segment ag-fin-segment--pago" aria-labelledby="ag-fin-seg-accion">
             <header class="ag-fin-segment__head ag-fin-segment__head--row">
               <div>
                 <h5 id="ag-fin-seg-accion" class="ag-fin-segment__title">Realizar pago</h5>
                 <p class="ag-fin-segment__sub">Abra el formulario flotante para reportar un pago a la FVD</p>
               </div>
               <button type="button" class="ag-asoc-btn ag-asoc-btn--on" id="ag-fin-pago-toggle">Activar pago</button>
             </header>
           </section>
         </div>
         <dialog id="ag-fin-pago-dialog" class="ag-fin-pago-dialog" aria-labelledby="ag-fin-pago-dialog-title">
           <form class="ag-corp-form ag-corp-form--org ag-fin-pago-dialog__form" id="ag-fin-pago-form">
             <header class="ag-fin-pago-dialog__head">
               <div>
                 <h3 id="ag-fin-pago-dialog-title">Reportar pago</h3>
                 <p class="ag-fin-pago-dialog__sub ag-cap">${esc(asocNombre || 'Asociación')}</p>
               </div>
               <button type="button" class="ghost ag-fin-pago-dialog__close" id="ag-fin-pago-cancel" aria-label="Cerrar">✕</button>
             </header>
             <input type="hidden" name="asociacion_id" value="${esc(asociacionId)}">
             <input type="hidden" name="entidad_id" value="${esc(asociacionId)}">
             <input type="hidden" name="club_id" value="${esc(asociacionId)}">
             <p class="ag-fin-segment__hint">El monto sugerido es el saldo pendiente. El reporte queda en verificación hasta que administración FVD lo confirme.</p>
             <div class="ag-corp-grid ag-fin-pago-dialog__grid">
               <div class="field ag-corp-grid__full"><label for="ag-pago-torneo">Torneo activo *</label>
                 <select id="ag-pago-torneo" name="torneo_id" required>
                   ${torneoOpts || '<option value="">Sin torneo activo</option>'}
                 </select>
                 <input type="hidden" name="torneo_activo_id" value="${esc(torneoActivoId)}">
               </div>
               <div class="field"><label for="ag-pago-fecha">Fecha *</label><input id="ag-pago-fecha" name="fecha" type="date" value="${esc(today)}" required></div>
               <div class="field"><label for="ag-pago-hora">Hora *</label><input id="ag-pago-hora" name="hora" type="time" value="${esc(hour)}" required></div>
               <div class="field"><label for="ag-pago-tipo">Tipo de pago *</label>
                 <select id="ag-pago-tipo" name="tipo_pago" required>
                   <option value="">— Seleccione —</option>
                   <option value="transferencia">Transferencia</option>
                   <option value="pagomovil">Pago móvil</option>
                   <option value="efectivo">Efectivo</option>
                 </select>
               </div>
               <div class="field" id="ag-pago-banco-wrap" hidden><label for="ag-pago-banco">Banco *</label><input id="ag-pago-banco" name="banco" maxlength="100"></div>
               <div class="field"><label for="ag-pago-tasa">Tasa BCV (Bs)</label><input id="ag-pago-tasa" name="tasa_cambio" type="number" step="0.0001" min="0" value=""></div>
               <div class="field"><label for="ag-pago-monto">Monto *</label><input id="ag-pago-monto" name="monto" type="number" step="0.01" min="0.01" value="${saldoSugerido > 0 ? esc(saldoSugerido.toFixed(2)) : ''}" required></div>
               <div class="field"><label for="ag-pago-bs">Monto Bs</label><input id="ag-pago-bs" name="monto_bs" type="number" step="0.01" min="0" value="" readonly></div>
               <div class="field ag-corp-grid__full" id="ag-pago-ref-wrap" hidden><label for="ag-pago-ref">Referencia *</label><input id="ag-pago-ref" name="referencia" maxlength="100"></div>
               <div class="field ag-corp-grid__full"><label for="ag-pago-com">Comentarios</label><textarea id="ag-pago-com" name="comentarios" rows="2" maxlength="500"></textarea></div>
             </div>
             <div class="form-actions ag-fin-pago-dialog__actions">
               <button type="button" id="ag-fin-pago-cancel-2" class="ghost">Cancelar</button>
               <button type="submit" id="ag-fin-pago-submit">Enviar reporte de pago</button>
               <span class="workspace-status" id="ag-fin-pago-status"></span>
             </div>
           </form>
         </dialog>`
      : `<div class="ag-atleta-placeholder">
           <p>Seleccione una asociación para ver su estado de cuenta.</p>
         </div>`;

    setViewHtml(`
      <div class="ag-view ag-view--atletas ag-view--finanzas${asocLocked ? ' ag-view--fullbleed' : ''}">
        ${
          asocLocked
            ? ''
            : `<aside class="ag-atleta-side" aria-label="Asociaciones">
          <h4 class="ag-atleta-side__title">Asociaciones</h4>
          <div class="ag-atleta-side__list">${sideHtml || '<p class="ag-atleta-side__empty">Sin asociaciones activas.</p>'}</div>
        </aside>`
        }
        <div class="ag-atleta-main">
          <div class="ag-asoc-shell ag-atleta-shell">
            <div class="ag-atleta-head">
              <div class="ag-atleta-brand">
                ${
                  hasAsoc
                    ? `${
                        asocLogo
                          ? `<img class="ag-atleta-brand__logo" src="${esc(asocLogo)}" alt="" loading="lazy">`
                          : `<span class="ag-atleta-brand__logo ag-atleta-brand__logo--empty" aria-hidden="true">${esc((asocNombre || 'E').charAt(0).toUpperCase())}</span>`
                      }
                       <h4 class="ag-atleta-head__title ag-cap">${esc(asocNombre || 'Estado de cuenta')}</h4>`
                    : `<h4 class="ag-atleta-head__title">Estado de cuentas</h4>`
                }
              </div>
              <input type="hidden" id="ag-fin-asoc" value="${esc(asociacionId)}">
            </div>
            ${reportBody}
          </div>
        </div>
      </div>`);

    bindFinanzasSidebar();
    if (hasAsoc) bindFinanzasPagoForm();
  }

  function bindFinanzasPagoForm() {
    const dialog = document.getElementById('ag-fin-pago-dialog');
    const toggle = document.getElementById('ag-fin-pago-toggle');
    const cancel = document.getElementById('ag-fin-pago-cancel');
    const cancel2 = document.getElementById('ag-fin-pago-cancel-2');
    const form = document.getElementById('ag-fin-pago-form');
    const tipo = document.getElementById('ag-pago-tipo');
    const bancoWrap = document.getElementById('ag-pago-banco-wrap');
    const refWrap = document.getElementById('ag-pago-ref-wrap');
    const monto = document.getElementById('ag-pago-monto');
    const tasa = document.getElementById('ag-pago-tasa');
    const bs = document.getElementById('ag-pago-bs');

    const openDialog = () => {
      if (!dialog) return;
      if (typeof dialog.showModal === 'function') dialog.showModal();
      else dialog.setAttribute('open', '');
    };
    const closeDialog = () => {
      if (!dialog) return;
      if (typeof dialog.close === 'function') dialog.close();
      else dialog.removeAttribute('open');
    };

    const syncTipo = () => {
      const t = tipo?.value || '';
      const show = t === 'transferencia' || t === 'pagomovil';
      if (bancoWrap) bancoWrap.hidden = !show;
      if (refWrap) refWrap.hidden = !show;
    };
    const syncBs = () => {
      const m = Number(monto?.value || 0);
      const tx = Number(tasa?.value || 0);
      if (bs) bs.value = m > 0 && tx > 0 ? (m * tx).toFixed(2) : '';
    };

    toggle?.addEventListener('click', openDialog);
    cancel?.addEventListener('click', closeDialog);
    cancel2?.addEventListener('click', closeDialog);
    dialog?.addEventListener('click', (e) => {
      if (e.target === dialog) closeDialog();
    });
    tipo?.addEventListener('change', syncTipo);
    monto?.addEventListener('input', syncBs);
    tasa?.addEventListener('input', syncBs);
    syncTipo();
    syncBs();

    form?.addEventListener('submit', (e) => {
      e.preventDefault();
      savePagoAsociacion(form)
        .then(() => closeDialog())
        .catch((err) => {
          const st = document.getElementById('ag-fin-pago-status');
          if (st) st.textContent = err.message || 'Error al registrar';
          notify('Pago', err.message || 'No se pudo registrar el pago.');
        });
    });
  }

  async function savePagoAsociacion(form) {
    if (!csrfToken) {
      const c = await fetchJson(AUTH_CSRF);
      csrfToken = c.csrf_token;
    }
    const st = document.getElementById('ag-fin-pago-status');
    if (st) st.textContent = 'Enviando…';
    const fd = new FormData(form);
    const body = {};
    fd.forEach((v, k) => {
      body[k] = String(v).trim();
    });
    body.csrf_token = csrfToken;
    body.asociacion_id = Number(body.asociacion_id || 0);
    body.entidad_id = Number(body.entidad_id || body.asociacion_id || 0);
    body.club_id = Number(body.club_id || body.asociacion_id || 0);
    body.torneo_id = Number(body.torneo_id || 0);

    const payload = await fetchJson('api/finanzas/pago_asociacion.php', {
      method: 'POST',
      body: JSON.stringify(body),
    });
    if (st) st.textContent = 'Pago registrado';
    setWsStatus('Pago enviado a verificación');
    notify('Pago', 'Reporte registrado. Queda pendiente de verificación.');
    fetchFinanzasResumenPage({ asociacion_id: body.asociacion_id });
    return payload;
  }

  function fetchFinanzasResumenPage(extra) {
    if (!currentRoute) return;
    Maps(
      Object.assign({}, currentRoute, {
        api: 'api/finanzas/resumen_asociacion.php',
        renderer: 'finanzas_resumen',
        status: 'active',
        enabled: true,
        requires: [],
      }),
      Object.assign(
        {
          asociacion_id:
            Number(document.getElementById('ag-fin-asoc')?.value || currentRoute.params?.asociacion_id || 0) ||
            0,
        },
        extra || {}
      )
    ).catch(() => {});
  }

  function bindFinanzasSidebar() {
    if (isAdminAsociacionLocked()) return;
    el.view?.querySelectorAll('.ag-view--finanzas .ag-atleta-side__item[data-asoc-id]').forEach((btn) => {
      btn.addEventListener('click', () => {
        const id = Number(btn.getAttribute('data-asoc-id') || 0);
        if (id <= 0) return;
        fetchFinanzasResumenPage({ asociacion_id: id });
      });
    });
  }

  function renderFinanzasGastos(data) {
    const torneos = Array.isArray(data.torneos) ? data.torneos : [];
    const egresos = Array.isArray(data.egresos) ? data.egresos : [];
    const selected = data.torneo_id || '';
    const opts = torneos
      .map((t) => {
        const id = t.id || t.torneo_id;
        const sel = String(id) === String(selected) ? ' selected' : '';
        return `<option value="${esc(id)}"${sel}>${esc(t.nombre || t.titulo || `#${id}`)}</option>`;
      })
      .join('');
    const rows = egresos
      .map(
        (g) => `<tr>
        <td>${esc(g.fecha || '—')}</td>
        <td class="ag-cap">${esc(g.concepto || '—')}</td>
        <td class="ag-cap">${esc(g.categoria || '—')}</td>
        <td>${esc(g.monto ?? '—')}</td>
        <td class="ag-cap">${esc(g.proveedor || '—')}</td>
      </tr>`
      )
      .join('');

    setViewHtml(`
      <div class="ag-view">
        <form class="ag-view__filters" data-ag-filter="finanzas_gastos">
          <div class="field">
            <label for="ag-torneo-gastos">Torneo</label>
            <select id="ag-torneo-gastos" name="torneo_id">
              <option value="">— Seleccione —</option>${opts}
            </select>
          </div>
          <button type="submit">Consultar</button>
        </form>
        <div class="ag-table-wrap">
          <table class="ag-table">
            <thead><tr><th>Fecha</th><th>Concepto</th><th>Categoría</th><th>Monto</th><th>Proveedor</th></tr></thead>
            <tbody>${rows || '<tr><td colspan="5" class="ag-table__empty">Seleccione un torneo.</td></tr>'}</tbody>
          </table>
        </div>
      </div>`);
  }

  function renderFinanzasResultado(data) {
    const r = data.resultado || data;
    const pairs = Object.entries(r).filter(([, v]) => typeof v !== 'object');
    const cards = pairs
      .slice(0, 12)
      .map(([k, v]) => {
        const display = typeof v === 'number' ? fmtNum(v) : String(v ?? '—');
        return `<div class="ag-view__counter"><span class="n">${esc(display)}</span><span class="l ag-cap">${esc(k)}</span></div>`;
      })
      .join('');

    setViewHtml(`
      <div class="ag-view">
        <form class="ag-view__filters" data-ag-filter="finanzas_resultado">
          <div class="field">
            <label for="ag-torneo-resultado">ID de torneo</label>
            <input id="ag-torneo-resultado" name="torneo_id" type="number" min="1" value="${esc(r.torneo_id || '')}" required>
          </div>
          <button type="submit">Calcular</button>
        </form>
        <div class="ag-view__counters">${cards || '<p>Indique un torneo para calcular.</p>'}</div>
      </div>`);
  }

  function renderGestionRegional(data) {
    const g = data.gestion || data;
    const k = g.kpis || {};
    const atletas = Array.isArray(g.atletas) ? g.atletas : [];
    const tramites = Array.isArray(g.tramites_pendientes) ? g.tramites_pendientes : [];

    const rowsAtletas = atletas
      .map(
        (a) => `<tr>
        <td>${esc(a.id)}</td>
        <td class="ag-cap">${esc(a.nombre || '—')}</td>
        <td>${esc(a.cedula || '—')}</td>
        <td class="ag-cap">${esc(a.categoria || '—')}</td>
        <td>${a.activo ? 'Activo' : 'Inactivo'}</td>
        <td>${esc(a.numfvd || '—')}</td>
      </tr>`
      )
      .join('');

    const rowsTramites = tramites
      .map(
        (t) => `<tr>
        <td>${esc(t.id)}</td>
        <td class="ag-cap">${esc(t.tipo || '—')}</td>
        <td class="ag-cap">${esc(t.nombre || t.atleta || '—')}</td>
        <td>${esc(t.cedula || '—')}</td>
        <td class="ag-cap">${esc(t.estatus_label || t.estatus || '—')}</td>
      </tr>`
      )
      .join('');

    setViewHtml(`
      <div class="ag-view">
        <p class="ag-view-state__desc ag-cap">${esc(g.asociacion_nombre || 'Asociación')}</p>
        <div class="ag-view__counters">
          <div class="ag-view__counter"><span class="n">${fmtNum(k.atletas_activos)}</span><span class="l">Activos</span></div>
          <div class="ag-view__counter"><span class="n">${fmtNum(k.tramites_pendientes)}</span><span class="l">Trámites</span></div>
          <div class="ag-view__counter"><span class="n">${fmtNum(k.deuda_saldo)}</span><span class="l">Deuda</span></div>
          <div class="ag-view__counter"><span class="n">${fmtNum(atletas.length)}</span><span class="l">Listados</span></div>
        </div>
        <h4 class="ag-section-title">Atletas locales</h4>
        <div class="ag-table-wrap">
          <table class="ag-table">
            <thead><tr><th>ID</th><th>Nombre</th><th>Cédula</th><th>Categoría</th><th>Estado</th><th>Nº FVD</th></tr></thead>
            <tbody>${rowsAtletas || '<tr><td colspan="6" class="ag-table__empty">Sin atletas locales.</td></tr>'}</tbody>
          </table>
        </div>
        <h4 class="ag-section-title">Trámites pendientes</h4>
        <div class="ag-table-wrap">
          <table class="ag-table">
            <thead><tr><th>ID</th><th>Tipo</th><th>Nombre</th><th>Cédula</th><th>Estatus</th></tr></thead>
            <tbody>${rowsTramites || '<tr><td colspan="5" class="ag-table__empty">Sin trámites pendientes.</td></tr>'}</tbody>
          </table>
        </div>
      </div>`);
  }

  function renderPerfilAtleta(data) {
    const perfil = data.perfil || data.panel?.perfil || {};
    const historial = data.historial || data.panel?.historial || [];
    const onlyHist = currentRoute?.params?.vista === 'historial';

    const metaRows = [
      ['Nombre', perfil.nombre],
      ['Usuario', perfil.username],
      ['Cédula', perfil.cedula],
      ['Correo', perfil.email],
      ['Nacimiento', perfil.fechnac],
      ['Categoría FVD', perfil.categoria],
      ['Nº FVD', perfil.numfvd],
      ['Estado', perfil.activo ? 'Activo' : 'Inactivo'],
      ['Sexo', perfil.sexo],
      ['Celular', perfil.celular],
    ]
      .map(
        ([k, v]) =>
          `<tr><th>${esc(k)}</th><td class="ag-cap">${esc(v ?? '—')}</td></tr>`
      )
      .join('');

    const rowsHist = historial
      .map(
        (h) => `<tr>
        <td>${esc(h.id)}</td>
        <td class="ag-cap">${esc(h.tipo || '—')}</td>
        <td class="ag-cap">${esc(h.torneo_nombre || `#${h.torneo_id || '—'}`)}</td>
        <td>${esc(h.torneo_fecha || '—')}</td>
        <td>${esc(h.estatus)}</td>
        <td>${esc(h.created_at || '—')}</td>
      </tr>`
      )
      .join('');

    setViewHtml(`
      <div class="ag-view">
        ${
          onlyHist
            ? ''
            : `<div class="ag-table-wrap"><table class="ag-table ag-table--meta"><tbody>${metaRows}</tbody></table></div>`
        }
        <h4 class="ag-section-title">Historial de participaciones</h4>
        <div class="ag-table-wrap">
          <table class="ag-table">
            <thead><tr><th>ID</th><th>Tipo</th><th>Torneo</th><th>Fecha</th><th>Estatus</th><th>Registro</th></tr></thead>
            <tbody>${rowsHist || '<tr><td colspan="6" class="ag-table__empty">Sin participaciones registradas.</td></tr>'}</tbody>
          </table>
        </div>
      </div>`);
  }

  function cell(v) {
    if (v === null || v === undefined || String(v).trim() === '') return '—';
    return esc(v);
  }

  function renderCalendario(data) {
    const eventos = Array.isArray(data.eventos) ? data.eventos : [];
    const porFecha = data.eventos_por_fecha && typeof data.eventos_por_fecha === 'object'
      ? data.eventos_por_fecha
      : null;
    const anio = Number(data.anio || new Date().getFullYear());
    const mesesNom = [
      'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio',
      'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre',
    ];

    /** @type {Record<string, object[]>} */
    const indexByYmd = {};
    if (porFecha) {
      Object.keys(porFecha).forEach((k) => {
        indexByYmd[k] = Array.isArray(porFecha[k]) ? porFecha[k] : [];
      });
    } else {
      eventos.forEach((ev) => {
        const k = String(ev.fecha_key || ev.fechator || '').slice(0, 10);
        if (!k) return;
        if (!indexByYmd[k]) indexByYmd[k] = [];
        indexByYmd[k].push(ev);
      });
    }

    const miniMonths = mesesNom
      .map((nom, mi) => {
        const first = new Date(anio, mi, 1);
        const startDow = first.getDay();
        const daysInMonth = new Date(anio, mi + 1, 0).getDate();
        let cells = '';
        for (let i = 0; i < startDow; i++) cells += '<span class="ag-cal-mini__empty" aria-hidden="true"></span>';
        for (let d = 1; d <= daysInMonth; d++) {
          const ymd = `${anio}-${String(mi + 1).padStart(2, '0')}-${String(d).padStart(2, '0')}`;
          const n = (indexByYmd[ymd] || []).length;
          const dens = n >= 3 ? ' ag-cal-mini__day--hot' : n === 2 ? ' ag-cal-mini__day--mid' : '';
          const cls = n > 0 ? ` ag-cal-mini__day--has${dens}` : '';
          cells += `<button type="button" class="ag-cal-mini__day${cls}" data-ymd="${ymd}" title="${n} evento(s)"${n > 0 ? '' : ' tabindex="-1"'}>${d}${n > 0 ? `<i>${n}</i>` : ''}</button>`;
        }
        return `<article class="ag-cal-mini ag-cal-mini--m${mi}" data-month="${mi}">
          <h5 class="ag-cal-mini__title">${nom}</h5>
          <div class="ag-cal-mini__dow" aria-hidden="true"><span>D</span><span>L</span><span>M</span><span>X</span><span>J</span><span>V</span><span>S</span></div>
          <div class="ag-cal-mini__grid">${cells}</div>
        </article>`;
      })
      .join('');

    setViewHtml(`
      <div class="ag-view ag-view--calendario">
        <div class="ag-cal-shell">
          <div class="ag-cal-year" role="grid" aria-label="Calendario ${esc(anio)}">${miniMonths}</div>
        </div>
      </div>`);
    setWsStatus('');

    el.view?.querySelectorAll('.ag-cal-mini__day--has').forEach((btn) => {
      btn.addEventListener('click', () => {
        const ymd = btn.getAttribute('data-ymd') || '';
        const list = indexByYmd[ymd] || [];
        if (!list.length) return;
        renderDiaEventosInfo(ymd, list, data);
      });
    });
  }

  function renderOrganizacion(data) {
    const o = data.organizacion || {};
    const logoUrl = String(o.logo_url || '').trim();
    const hasLogo = logoUrl !== '';
    const readonly = data.readonly === true;
    const disabled = readonly ? ' disabled' : '';

    setViewHtml(`
      <div class="ag-view ag-view--organizacion">
        <div class="ag-org-shell">
          <article class="ag-org-card">
            <header class="ag-org-card__head">
              <h4 class="ag-org-card__title">Mi organización</h4>
              <p class="ag-org-card__sub ag-cap">${esc(o.entidad_nombre || o.siglas || 'FVD')}</p>
            </header>
            <form class="ag-corp-form ag-corp-form--org" data-ag-filter="organizacion_save" id="ag-org-form" enctype="multipart/form-data">
              <div class="ag-org-logo-field">
                <label for="ag-org-logo">Logo</label>
                <div class="ag-org-logo-preview-wrap">
                  <img id="ag-org-logo-preview" class="ag-org-logo-preview" src="${hasLogo ? esc(logoUrl) : ''}" alt="Vista previa del logo" ${hasLogo ? '' : 'hidden'}>
                  <div id="ag-org-logo-empty" class="ag-org-logo-empty" ${hasLogo ? 'hidden' : ''}>Sin logo</div>
                </div>
                ${
                  readonly
                    ? ''
                    : `<input type="file" name="logo" id="ag-org-logo" accept="image/jpeg,image/png,image/gif,image/webp">
                       <p class="ag-org-logo-hint">JPG, PNG, GIF o WEBP · máx. 2 MB</p>`
                }
              </div>
              <div class="ag-corp-grid">
                <div class="field"><label for="ag-org-nombre">Nombre</label><input id="ag-org-nombre" name="nombre" value="${esc(o.nombre || '')}" required maxlength="200"${disabled}></div>
                <div class="field"><label for="ag-org-siglas">Siglas</label><input id="ag-org-siglas" name="siglas" value="${esc(o.siglas || '')}" maxlength="20"${disabled}></div>
                <div class="field ag-corp-grid__full"><label for="ag-org-direccion">Dirección</label><input id="ag-org-direccion" name="direccion" value="${esc(o.direccion || '')}" maxlength="255"${disabled}></div>
                <div class="field"><label for="ag-org-responsable">Responsable</label><input id="ag-org-responsable" name="responsable" value="${esc(o.responsable || '')}" maxlength="120" class="ag-cap"${disabled}></div>
                <div class="field"><label for="ag-org-telefono">Teléfono</label><input id="ag-org-telefono" name="telefono" value="${esc(o.telefono || '')}" maxlength="50"${disabled}></div>
                <div class="field ag-corp-grid__full"><label for="ag-org-email">Correo</label><input id="ag-org-email" name="email" type="email" value="${esc(o.email || '')}" maxlength="120"${disabled}></div>
              </div>
              ${
                readonly
                  ? `<p class="ag-org-logo-hint">Solo lectura.</p>`
                  : `<div class="form-actions">
                       <button type="submit">Guardar cambios</button>
                       <span class="workspace-status" id="ag-org-status"></span>
                     </div>`
              }
            </form>
          </article>
        </div>
      </div>`);

    if (!readonly) bindOrgLogoPreview();
  }

  function renderMiAsociacion(data) {
    const a = data.asociacion || {};
    renderAsociacionForm(a, false, { miOrganizacion: true });
  }

  function bindOrgLogoPreview() {
    const input = document.getElementById('ag-org-logo');
    const img = document.getElementById('ag-org-logo-preview');
    const empty = document.getElementById('ag-org-logo-empty');
    if (!input || !img) return;

    let objectUrl = '';
    input.addEventListener('change', () => {
      const file = input.files && input.files[0] ? input.files[0] : null;
      if (objectUrl) {
        URL.revokeObjectURL(objectUrl);
        objectUrl = '';
      }
      if (!file) return;
      if (!String(file.type || '').startsWith('image/')) {
        notify('Logo', 'Seleccione un archivo de imagen válido.');
        input.value = '';
        return;
      }
      objectUrl = URL.createObjectURL(file);
      img.src = objectUrl;
      img.hidden = false;
      if (empty) empty.hidden = true;
    });
  }

  const LIVE_SEARCH_MIN = 3;
  /** @type {Record<string, number>} */
  const liveSearchTimers = {};
  /** @type {Record<string, { keep: boolean, caret: number }>} */
  const liveSearchCaret = {};

  function pagerCompactHtml(page, totalPages, totalRows, perPage, itemLabel) {
    const p = Math.max(1, Number(page) || 1);
    const pages = Math.max(1, Number(totalPages) || 1);
    const total = Math.max(0, Number(totalRows) || 0);
    const size = Math.max(1, Number(perPage) || PAGE_SIZE_DEFAULT);
    if (total <= 0) return '';
    const from = (p - 1) * size + 1;
    const to = Math.min(p * size, total);
    const label = itemLabel || 'registros';
    return `<div class="ag-pager" data-ag-pager>
      <small class="ag-pager__info">Mostrando ${fmtNum(from)}–${fmtNum(to)} de ${fmtNum(total)} ${esc(label)}</small>
      ${
        pages > 1
          ? `<nav class="ag-pager__nav" aria-label="Paginación">
              <button type="button" data-page="1" ${p <= 1 ? 'disabled' : ''} title="Primera">«</button>
              <button type="button" data-page="${p - 1}" ${p <= 1 ? 'disabled' : ''} title="Anterior">‹</button>
              <span class="ag-pager__pos">${fmtNum(p)} / ${fmtNum(pages)}</span>
              <button type="button" data-page="${p + 1}" ${p >= pages ? 'disabled' : ''} title="Siguiente">›</button>
              <button type="button" data-page="${pages}" ${p >= pages ? 'disabled' : ''} title="Última">»</button>
            </nav>`
          : ''
      }
    </div>`;
  }

  /**
   * Búsqueda dinámica: dispara con 0 chars (limpiar) o desde el 3.er carácter.
   * @param {string} inputId
   * @param {(q: string) => void} onSearch
   */
  function bindLiveSearch(inputId, onSearch) {
    const input = document.getElementById(inputId);
    if (!input) return;

    const saved = liveSearchCaret[inputId];
    if (saved?.keep) {
      saved.keep = false;
      input.focus();
      try {
        const pos = Math.min(saved.caret, input.value.length);
        input.setSelectionRange(pos, pos);
      } catch (_err) {
        /* ignore */
      }
    }

    if (input.dataset.liveBound === '1') return;
    input.dataset.liveBound = '1';

    input.addEventListener('input', () => {
      const q = input.value.trim();
      if (q.length > 0 && q.length < LIVE_SEARCH_MIN) return;
      if (liveSearchTimers[inputId]) global.clearTimeout(liveSearchTimers[inputId]);
      liveSearchTimers[inputId] = global.setTimeout(() => {
        liveSearchCaret[inputId] = {
          keep: true,
          caret: Number(input.selectionStart ?? input.value.length),
        };
        onSearch(q);
      }, 320);
    });
  }

  function renderAsociaciones(data) {
    const items = Array.isArray(data.asociaciones) ? data.asociaciones : [];
    const q = data.q || '';
    const page = Number(data.page || 1);
    const total = Number(data.total || items.length || 0);
    const perPage = Number(data.per_page || PAGE_SIZE_DEFAULT);
    const estatus = String(data.estatus || 'todos');
    const pages = Math.max(1, Math.ceil(total / perPage));

    const rows = items
      .map((a) => {
        const active = Number(a.estatus) === 1 || a.activo === true;
        return `<tr data-asoc-id="${esc(a.id)}">
          <td class="ag-asoc-table__id">${esc(a.id)}</td>
          <td class="ag-asoc-table__name ag-cap">${cell(a.nombre)}</td>
          <td class="ag-cap">${cell(a.entidad_nombre || '—')}</td>
          <td class="ag-cap">${cell(a.delegado || '—')}</td>
          <td>${cell(a.telefono || '—')}</td>
          <td class="ag-asoc-table__email">${cell(a.email || '—')}</td>
          <td class="ag-asoc-table__num">${fmtNum(a.atletas_activos)}</td>
          <td><span class="ag-status-pill ${active ? 'ag-status-pill--on' : 'ag-status-pill--off'}">${active ? 'Activa' : 'Inactiva'}</span></td>
          <td class="ag-asoc-table__actions">
            <button type="button" class="ag-asoc-btn" data-asoc-action="ver" data-id="${esc(a.id)}">Ver</button>
            <button type="button" class="ag-asoc-btn ag-asoc-btn--edit" data-asoc-action="editar" data-id="${esc(a.id)}">Editar</button>
            <button type="button" class="ag-asoc-btn ${active ? 'ag-asoc-btn--off' : 'ag-asoc-btn--on'}" data-asoc-action="toggle" data-id="${esc(a.id)}" data-activo="${active ? '1' : '0'}">${active ? 'Desactivar' : 'Activar'}</button>
          </td>
        </tr>`;
      })
      .join('');

    setViewHtml(`
      <div class="ag-view ag-view--asociaciones">
        <div class="ag-asoc-shell">
          <form class="ag-view__filters ag-asoc-filters" data-ag-filter="asociaciones_buscar" id="ag-asoc-filter">
            <div class="field" style="flex:1 1 220px;min-width:180px">
              <label for="ag-asoc-q">Buscar asociación</label>
              <input id="ag-asoc-q" name="q" type="search" value="${esc(q)}" placeholder="Desde 3 caracteres…" autocomplete="off">
            </div>
            <div class="field">
              <label for="ag-asoc-estatus">Estado</label>
              <select id="ag-asoc-estatus" name="estatus">
                <option value="todos"${estatus === 'todos' ? ' selected' : ''}>Todos</option>
                <option value="1"${estatus === '1' ? ' selected' : ''}>Activo</option>
                <option value="0"${estatus === '0' ? ' selected' : ''}>Inactivo</option>
              </select>
            </div>
            <input type="hidden" name="page" value="1">
            <input type="hidden" name="per_page" value="${PAGE_SIZE_DEFAULT}">
            <button type="submit">Filtrar</button>
          </form>
          <div class="ag-asoc-meta">
            <span class="ag-asoc-meta__total">${fmtNum(total)} asociaciones</span>
            <span class="ag-asoc-meta__page">Página ${fmtNum(page)} de ${fmtNum(pages)}</span>
          </div>
          <div class="ag-table-wrap ag-asoc-table-wrap">
            <table class="ag-table ag-asoc-table">
              <thead>
                <tr>
                  <th>ID</th><th>Nombre</th><th>Entidad</th><th>Delegado</th>
                  <th>Teléfono</th><th>Correo</th><th>Atletas</th><th>Estado</th><th>Opciones</th>
                </tr>
              </thead>
              <tbody>${rows || '<tr><td colspan="9" class="ag-table__empty">Sin asociaciones para mostrar.</td></tr>'}</tbody>
            </table>
          </div>
          ${pagerCompactHtml(page, pages, total, perPage, 'asociaciones')}
        </div>
      </div>`);

    bindAsociacionesActions();
    bindAsociacionesLiveSearch();
  }

  function fetchAsociacionesPage(extra) {
    if (!currentRoute) return;
    Maps(
      Object.assign({}, currentRoute, {
        api: 'api/admin_general/asociaciones_listar.php',
        renderer: 'asociaciones',
        status: 'active',
        enabled: true,
      }),
      Object.assign(
        {
          page: 1,
          per_page: PAGE_SIZE_DEFAULT,
          q: document.getElementById('ag-asoc-q')?.value?.trim() || '',
          estatus: document.getElementById('ag-asoc-estatus')?.value || 'todos',
        },
        extra || {}
      )
    ).catch(() => {});
  }

  function bindAsociacionesLiveSearch() {
    bindLiveSearch('ag-asoc-q', (q) => {
      fetchAsociacionesPage({ q, page: 1 });
    });
    const sel = document.getElementById('ag-asoc-estatus');
    if (sel && sel.dataset.liveBound !== '1') {
      sel.dataset.liveBound = '1';
      sel.addEventListener('change', () => {
        fetchAsociacionesPage({
          estatus: sel.value || 'todos',
          page: 1,
          q: document.getElementById('ag-asoc-q')?.value?.trim() || '',
        });
      });
    }
  }

  function bindAsociacionesActions() {
    el.view?.querySelectorAll('[data-asoc-action]').forEach((btn) => {
      btn.addEventListener('click', () => {
        const id = Number(btn.getAttribute('data-id') || 0);
        const action = btn.getAttribute('data-asoc-action') || '';
        if (id <= 0) return;
        if (action === 'ver') {
          openAsociacionForm(id, 'view');
          return;
        }
        if (action === 'editar') {
          openAsociacionForm(id, 'edit');
          return;
        }
        if (action === 'toggle') {
          const activo = btn.getAttribute('data-activo') === '1';
          const msg = activo
            ? '¿Desactivar esta asociación?'
            : '¿Activar esta asociación?';
          if (!global.confirm(msg)) return;
          toggleAsociacionEstatus(id).catch((err) => {
            notify('Error', err.message || 'No se pudo cambiar el estado.');
          });
        }
      });
    });
  }

  async function openAsociacionForm(id, mode) {
    setWsStatus('Cargando asociación…');
    try {
      const data = await fetchJson(apiUrl('api/admin_general/asociacion_detalle.php', { id }));
      renderAsociacionForm(data.asociacion || {}, mode === 'view');
      setWsStatus('');
    } catch (err) {
      setWsStatus('');
      notify('Error', err.message || 'No se pudo cargar la asociación.');
    }
  }

  function renderAsociacionForm(a, readonly, opts) {
    const logoUrl = String(a.logo_url || '').trim();
    const hasLogo = logoUrl !== '';
    const miOrg = opts?.miOrganizacion === true || activeRole === 'admin_asociacion';
    const titulo = miOrg ? 'Mi organización' : readonly ? 'Ver asociación' : 'Editar asociación';
    const disabled = readonly ? ' disabled' : '';
    const estatusDisabled = readonly || miOrg ? ' disabled' : '';

    openWorkspace(titulo);
    setViewHtml(`
      <div class="ag-view ag-view--asociaciones">
        <div class="ag-asoc-shell ag-asoc-shell--form">
          <article class="ag-asoc-card">
            <header class="ag-asoc-card__head">
              <h4 class="ag-asoc-card__title">${esc(titulo)}</h4>
              <p class="ag-asoc-card__sub ag-cap">${esc(a.nombre || '')}</p>
            </header>
            <form class="ag-corp-form ag-corp-form--org" data-ag-filter="asociacion_save" id="ag-asoc-form" enctype="multipart/form-data">
              <input type="hidden" name="id" value="${esc(a.id)}">
              <div class="ag-org-logo-field">
                <label for="ag-asoc-logo">Logo</label>
                <div class="ag-org-logo-preview-wrap">
                  <img id="ag-asoc-logo-preview" class="ag-org-logo-preview" src="${hasLogo ? esc(logoUrl) : ''}" alt="Logo" ${hasLogo ? '' : 'hidden'}>
                  <div id="ag-asoc-logo-empty" class="ag-org-logo-empty" ${hasLogo ? 'hidden' : ''}>Sin logo</div>
                </div>
                ${
                  readonly
                    ? ''
                    : `<input type="file" name="logo" id="ag-asoc-logo" accept="image/jpeg,image/png,image/gif,image/webp">
                       <p class="ag-org-logo-hint">JPG, PNG, GIF o WEBP · máx. 2 MB</p>`
                }
              </div>
              <div class="ag-corp-grid">
                <div class="field ag-corp-grid__full"><label for="ag-asoc-nombre">Nombre</label><input id="ag-asoc-nombre" name="nombre" value="${esc(a.nombre || '')}" required maxlength="200"${disabled}></div>
                <div class="field"><label for="ag-asoc-delegado">Delegado</label><input id="ag-asoc-delegado" name="delegado" value="${esc(a.delegado || '')}" maxlength="120" class="ag-cap"${disabled}></div>
                <div class="field"><label for="ag-asoc-tel">Teléfono</label><input id="ag-asoc-tel" name="telefono" value="${esc(a.telefono || '')}" maxlength="50"${disabled}></div>
                <div class="field"><label for="ag-asoc-mail">Correo</label><input id="ag-asoc-mail" name="email" type="email" value="${esc(a.email || '')}" maxlength="120"${disabled}></div>
                <div class="field"><label for="ag-asoc-est">Estado</label>
                  <select id="ag-asoc-est" name="estatus"${estatusDisabled}>
                    <option value="1"${Number(a.estatus) === 1 ? ' selected' : ''}>Activo</option>
                    <option value="0"${Number(a.estatus) !== 1 ? ' selected' : ''}>Inactivo</option>
                  </select>
                </div>
                <div class="field ag-corp-grid__full"><label for="ag-asoc-dir">Dirección</label><input id="ag-asoc-dir" name="direccion" value="${esc(a.direccion || '')}" maxlength="255"${disabled}></div>
                <div class="field"><label>Entidad</label><input value="${esc(a.entidad_nombre || '—')}" disabled></div>
                <div class="field"><label>Atletas activos</label><input value="${fmtNum(a.atletas_activos || 0)}" disabled></div>
              </div>
              <div class="form-actions">
                ${
                  miOrg
                    ? ''
                    : `<button type="button" id="ag-asoc-back" class="ghost">← Listado</button>`
                }
                ${
                  readonly
                    ? `<button type="button" id="ag-asoc-to-edit">Editar</button>`
                    : `<button type="submit">Guardar cambios</button>
                       <span class="workspace-status" id="ag-asoc-status"></span>`
                }
              </div>
            </form>
          </article>
        </div>
      </div>`);

    document.getElementById('ag-asoc-back')?.addEventListener('click', () => {
      reloadAsociacionesList();
    });
    document.getElementById('ag-asoc-to-edit')?.addEventListener('click', () => {
      renderAsociacionForm(a, false, opts);
    });

    if (!readonly) {
      const input = document.getElementById('ag-asoc-logo');
      const img = document.getElementById('ag-asoc-logo-preview');
      const empty = document.getElementById('ag-asoc-logo-empty');
      input?.addEventListener('change', () => {
        const file = input.files && input.files[0] ? input.files[0] : null;
        if (!file || !img) return;
        if (!String(file.type || '').startsWith('image/')) {
          notify('Logo', 'Seleccione un archivo de imagen válido.');
          input.value = '';
          return;
        }
        img.src = URL.createObjectURL(file);
        img.hidden = false;
        if (empty) empty.hidden = true;
      });
    }
  }

  function reloadAsociacionesList(extra) {
    const params = Object.assign(
      {
        page: 1,
        per_page: PAGE_SIZE_DEFAULT,
        estatus: 'todos',
        q: '',
      },
      currentRoute?.params || {},
      extra || {}
    );
    Maps({
      id: 'asociaciones',
      label: 'Asociaciones',
      action: 'asociaciones',
      page: 'clubs',
      api: 'api/admin_general/asociaciones_listar.php',
      renderer: 'asociaciones',
      status: 'active',
      enabled: true,
      params,
    }).catch(() => {});
  }

  async function toggleAsociacionEstatus(id) {
    if (!csrfToken) {
      const c = await fetchJson(AUTH_CSRF);
      csrfToken = c.csrf_token;
    }
    setWsStatus('Actualizando estado…');
    await fetchJson('api/admin_general/asociacion_detalle.php', {
      method: 'POST',
      body: JSON.stringify({ id, action: 'toggle_estatus', csrf_token: csrfToken }),
    });
    setWsStatus('Estado actualizado');
    reloadAsociacionesList({
      page: currentRoute?.params?.page || 1,
      q: currentRoute?.params?.q || '',
      estatus: currentRoute?.params?.estatus || 'todos',
      per_page: PAGE_SIZE_DEFAULT,
    });
  }

  async function saveAsociacion(form) {
    if (!csrfToken) {
      const c = await fetchJson(AUTH_CSRF);
      csrfToken = c.csrf_token;
    }
    const st = document.getElementById('ag-asoc-status');
    if (st) st.textContent = 'Guardando…';

    const fd = new FormData(form);
    fd.set('csrf_token', csrfToken);
    fd.set('action', 'save');
    const logoInput = form.querySelector('#ag-asoc-logo');
    if (!logoInput || !logoInput.files || !logoInput.files.length) {
      fd.delete('logo');
    }

    const response = await fetch('api/admin_general/asociacion_detalle.php', {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        Accept: 'application/json',
        'X-CSRF-Token': csrfToken,
      },
      body: fd,
    });

    let payload = null;
    try {
      payload = await response.json();
    } catch (_err) {
      throw new Error('Respuesta no JSON del servidor.');
    }
    if (payload?.data?.csrf_token) csrfToken = payload.data.csrf_token;
    if (!response.ok || !payload?.ok) {
      throw Object.assign(new Error(payload?.message || `Error HTTP ${response.status}`), {
        code: response.status,
      });
    }

    renderAsociacionForm(payload.data?.asociacion || {}, false);
    if (document.getElementById('ag-asoc-status')) {
      document.getElementById('ag-asoc-status').textContent = 'Guardado';
    }
    setWsStatus('Asociación actualizada');
  }

  function renderUsuarios(data) {
    const items = Array.isArray(data.atletas) ? data.atletas : [];
    const sidebar = Array.isArray(data.asociaciones_sidebar) ? data.asociaciones_sidebar : [];
    const stats = data.stats || {};
    const asoc = data.asociacion || null;
    const q = data.q || '';
    const page = Number(data.page || 1);
    const total = Number(data.total || 0);
    const perPage = Number(data.per_page || PAGE_SIZE_DEFAULT);
    const asociacionId = Number(data.asociacion_id || 0);
    const pages = Math.max(1, Math.ceil(total / perPage));
    const asocNombre = asoc?.nombre || stats.asociacion_nombre || '';
    const asocLogo = String(asoc?.logo_url || stats.logo_url || '').trim();
    const hasAsoc = asociacionId > 0 && asocNombre !== '';

    const sideHtml = sidebar
      .map((a) => {
        const active = Number(a.id) === asociacionId;
        return `<button type="button" class="ag-atleta-side__item${active ? ' is-active' : ''}" data-asoc-id="${esc(a.id)}" title="${esc(a.nombre)}">
          <span class="ag-atleta-side__name ag-cap">${cell(a.nombre)}</span>
          <span class="ag-atleta-side__count">${fmtNum(a.atletas)}</span>
        </button>`;
      })
      .join('');

    const rows = items
      .map((a) => {
        const foto = String(a.foto_url || '').trim();
        let sexoCls = 'ag-sex--x';
        if (a.sexo === 'F') sexoCls = 'ag-sex--f';
        else if (a.sexo === 'M') sexoCls = 'ag-sex--m';
        const actCls = a.activo ? 'ag-status-pill--on' : 'ag-status-pill--off';
        return `<tr>
          <td class="ag-atleta-table__foto">
            ${
              foto
                ? `<img class="ag-atleta-avatar" src="${esc(foto)}" alt="" loading="lazy">`
                : `<span class="ag-atleta-avatar ag-atleta-avatar--empty" aria-hidden="true">${esc((a.nombre || '?').charAt(0).toUpperCase())}</span>`
            }
          </td>
          <td class="ag-atleta-table__name ag-cap">${cell(a.nombre)}</td>
          <td>${cell(a.cedula)}</td>
          <td class="ag-asoc-table__num">${a.numfvd || '—'}</td>
          <td><span class="ag-sex-pill ${sexoCls}">${esc(a.sexo_label || a.sexo || '—')}</span></td>
          <td>${cell(a.celular || '—')}</td>
          <td><span class="ag-status-pill ${actCls}">${a.activo ? 'Activo' : 'Inactivo'}</span></td>
        </tr>`;
      })
      .join('');

    const emptyMsg = hasAsoc
      ? 'Sin afiliados para esta asociación.'
      : 'Seleccione una asociación en la columna izquierda.';

    const reportBody = hasAsoc
      ? `<div class="ag-atleta-badges" role="group" aria-label="Estadísticas de afiliados">
           <div class="ag-atleta-badge ag-atleta-badge--total"><span class="ag-atleta-badge__n">${fmtNum(stats.total)}</span><span class="ag-atleta-badge__l">Total</span></div>
           <div class="ag-atleta-badge ag-atleta-badge--hombres"><span class="ag-atleta-badge__n">${fmtNum(stats.hombres)}</span><span class="ag-atleta-badge__l">Hombres</span></div>
           <div class="ag-atleta-badge ag-atleta-badge--mujeres"><span class="ag-atleta-badge__n">${fmtNum(stats.mujeres)}</span><span class="ag-atleta-badge__l">Mujeres</span></div>
           <div class="ag-atleta-badge ag-atleta-badge--activos"><span class="ag-atleta-badge__n">${fmtNum(stats.activos)}</span><span class="ag-atleta-badge__l">Activos</span></div>
           <div class="ag-atleta-badge ag-atleta-badge--inactivos"><span class="ag-atleta-badge__n">${fmtNum(stats.inactivos)}</span><span class="ag-atleta-badge__l">Inactivos</span></div>
         </div>
         <div class="ag-table-wrap ag-asoc-table-wrap ag-atleta-table-wrap">
           <table class="ag-table ag-asoc-table ag-atleta-table">
             <thead>
               <tr>
                 <th>Foto</th><th>Nombre</th><th>Cédula</th><th>Nº FVD</th>
                 <th>Sexo</th><th>Teléfono</th><th>Estado</th>
               </tr>
             </thead>
             <tbody>${rows || `<tr><td colspan="7" class="ag-table__empty">${emptyMsg}</td></tr>`}</tbody>
           </table>
         </div>
         ${pagerCompactHtml(page, pages, total, perPage, 'afiliados')}`
      : `<div class="ag-atleta-placeholder">
           <p>Seleccione una asociación para ver sus afiliados.</p>
         </div>`;

    setViewHtml(`
      <div class="ag-view ag-view--atletas">
        <aside class="ag-atleta-side" aria-label="Asociaciones activas">
          <h4 class="ag-atleta-side__title">Asociaciones</h4>
          <div class="ag-atleta-side__list">${sideHtml || '<p class="ag-atleta-side__empty">Sin asociaciones activas.</p>'}</div>
        </aside>
        <div class="ag-atleta-main">
          <div class="ag-asoc-shell ag-atleta-shell">
            <div class="ag-atleta-head">
              <div class="ag-atleta-brand">
                ${
                  hasAsoc
                    ? `${
                        asocLogo
                          ? `<img class="ag-atleta-brand__logo" src="${esc(asocLogo)}" alt="" loading="lazy">`
                          : `<span class="ag-atleta-brand__logo ag-atleta-brand__logo--empty" aria-hidden="true">${esc(asocNombre.charAt(0).toUpperCase())}</span>`
                      }
                       <h4 class="ag-atleta-head__title ag-cap">${esc(asocNombre)}</h4>`
                    : `<h4 class="ag-atleta-head__title">Afiliados</h4>`
                }
              </div>
              ${
                hasAsoc
                  ? `<form class="ag-view__filters ag-asoc-filters ag-atleta-filters" data-ag-filter="usuarios_buscar" id="ag-atletas-filter">
                       <div class="field">
                         <label for="ag-atleta-q">Buscar afiliado</label>
                         <input id="ag-atleta-q" name="q" type="search" value="${esc(q)}" placeholder="Buscar afiliado (3+ caracteres)…" autocomplete="off">
                       </div>
                       <input type="hidden" name="page" value="1">
                       <input type="hidden" name="per_page" value="${PAGE_SIZE_DEFAULT}">
                       <input type="hidden" name="asociacion_id" id="ag-atleta-asoc" value="${esc(asociacionId)}">
                       <button type="submit">Filtrar</button>
                     </form>`
                  : `<input type="hidden" id="ag-atleta-asoc" value="0">`
              }
            </div>
            ${reportBody}
          </div>
        </div>
      </div>`);

    if (hasAsoc) bindUsuariosLiveSearch();
    bindAtletasSidebar();
  }

  function fetchUsuariosPage(extra) {
    if (!currentRoute) return;
    Maps(
      Object.assign({}, currentRoute, {
        api: 'api/usuarios/listar_atletas.php',
        renderer: 'usuarios',
        status: 'active',
        enabled: true,
      }),
      Object.assign(
        {
          page: 1,
          per_page: PAGE_SIZE_DEFAULT,
          q: document.getElementById('ag-atleta-q')?.value?.trim() || '',
          asociacion_id:
            Number(document.getElementById('ag-atleta-asoc')?.value || currentRoute.params?.asociacion_id || 0) ||
            0,
        },
        extra || {}
      )
    ).catch(() => {});
  }

  function bindUsuariosLiveSearch() {
    bindLiveSearch('ag-atleta-q', (q) => {
      fetchUsuariosPage({ q, page: 1 });
    });
  }

  function bindAtletasSidebar() {
    if (isAdminAsociacionLocked()) return;
    el.view?.querySelectorAll('.ag-view--atletas:not(.ag-view--solicitudes):not(.ag-view--finanzas) .ag-atleta-side__item[data-asoc-id]').forEach((btn) => {
      btn.addEventListener('click', () => {
        const id = Number(btn.getAttribute('data-asoc-id') || 0);
        if (id <= 0) return;
        fetchUsuariosPage({ asociacion_id: id, page: 1, q: '' });
      });
    });
  }

  function renderRankingNumfvd(data) {
    const items = Array.isArray(data.ranking) ? data.ranking : [];
    const sexo = data.sexo || '';
    const rows = items
      .map((r, idx) => {
        const podium = idx < 3 ? ` ag-rank--${idx + 1}` : '';
        return `<tr class="${podium}">
          <td><strong>${esc(r.posicion || r.rank || idx + 1)}</strong></td>
          <td class="ag-cap">${cell(r.nombre)}</td>
          <td>${esc(r.numfvd || '—')}</td>
          <td class="ag-cap">${cell(r.asociacion)}</td>
          <td><strong>${fmtNum(r.puntaje ?? r.total_ptosrnk)}</strong></td>
          <td>${fmtNum(r.efectividad)}</td>
          <td>${fmtNum(r.pg)}/${fmtNum(r.pp)}</td>
          <td>${fmtNum(r.torneos ?? r.tj)}</td>
        </tr>`;
      })
      .join('');

    setViewHtml(`
      <div class="ag-view">
        <form class="ag-view__filters" data-ag-filter="ranking_numfvd">
          <div class="field">
            <label for="ag-rank-sexo">Género</label>
            <select id="ag-rank-sexo" name="sexo">
              <option value=""${sexo === '' ? ' selected' : ''}>Todos</option>
              <option value="F"${sexo === 'F' ? ' selected' : ''}>Femenino</option>
              <option value="M"${sexo === 'M' ? ' selected' : ''}>Masculino</option>
            </select>
          </div>
          <input type="hidden" name="limite" value="${esc(data.limite || 200)}">
          <button type="submit">Filtrar</button>
        </form>
        <div class="ag-view__counters">
          <div class="ag-view__counter"><span class="n">${fmtNum(data.total || items.length)}</span><span class="l">Rankeados</span></div>
        </div>
        <p class="ag-view-state__desc">${esc(data.criterio || '')}</p>
        <div class="ag-table-wrap">
          <table class="ag-table ag-table--rank">
            <thead><tr><th>#</th><th>Atleta</th><th>Nº FVD</th><th>Asociación</th><th>Pts Rnk</th><th>Efect.</th><th>PG/PP</th><th>TJ</th></tr></thead>
            <tbody>${rows || '<tr><td colspan="8" class="ag-table__empty">Sin ranking disponible.</td></tr>'}</tbody>
          </table>
        </div>
      </div>`);
  }

  function renderEmularAsociacion(data) {
    if (data.gestion) {
      renderGestionRegional(data);
      return;
    }

    const sidebar = Array.isArray(data.asociaciones_sidebar) ? data.asociaciones_sidebar : [];
    const asoc = data.asociacion || null;
    const panel = data.panel || null;
    const asociacionId = Number(data.asociacion_id || 0);
    const asocNombre = asoc?.nombre || panel?.asociacion_nombre || '';
    const asocLogo = String(asoc?.logo_url || '').trim();
    const hasAsoc = asociacionId > 0 && asocNombre !== '';
    const kpis = panel?.kpis || {};
    const matriz = Array.isArray(panel?.matriz) ? panel.matriz : [];

    const sideHtml = sidebar
      .map((a) => {
        const active = Number(a.id) === asociacionId;
        return `<button type="button" class="ag-atleta-side__item${active ? ' is-active' : ''}" data-asoc-id="${esc(a.id)}" title="${esc(a.nombre)}">
          <span class="ag-atleta-side__name ag-cap">${cell(a.nombre)}</span>
          <span class="ag-atleta-side__count">${fmtNum(a.atletas)}</span>
        </button>`;
      })
      .join('');

    const reportBody = hasAsoc
      ? `<div class="ag-admin-panel">
           <div class="ag-atleta-badges" role="group" aria-label="Indicadores regionales">
           <div class="ag-atleta-badge ag-atleta-badge--activos"><span class="ag-atleta-badge__n">${fmtNum(kpis.atletas_activos)}</span><span class="ag-atleta-badge__l">Activos</span></div>
           <div class="ag-atleta-badge ag-atleta-badge--hombres"><span class="ag-atleta-badge__n">${fmtNum(kpis.hombres_activos)}</span><span class="ag-atleta-badge__l">Hombres</span></div>
           <div class="ag-atleta-badge ag-atleta-badge--mujeres"><span class="ag-atleta-badge__n">${fmtNum(kpis.mujeres_activas)}</span><span class="ag-atleta-badge__l">Mujeres</span></div>
           <div class="ag-atleta-badge ag-atleta-badge--inactivos"><span class="ag-atleta-badge__n">${fmtNum(kpis.atletas_inactivos)}</span><span class="ag-atleta-badge__l">Inactivos</span></div>
           <div class="ag-atleta-badge ag-atleta-badge--total"><span class="ag-atleta-badge__n">${fmtNum(kpis.tramites_pendientes)}</span><span class="ag-atleta-badge__l">Trámites</span></div>
         </div>
         <div class="ag-ops">
           <div class="ag-ops__head">
             <h2>Panel operativo FVD</h2>
             <p>Accesos SPA · Servicios · Supervisión · Operaciones · Finanzas</p>
           </div>
           <div class="ag-ops-grid" id="ag-emular-ops"></div>
         </div>
         </div>`
      : `<div class="ag-atleta-placeholder">
           <p>Seleccione una asociación para ver las funciones del admin asociación.</p>
         </div>`;

    setViewHtml(`
      <div class="ag-view ag-view--atletas ag-view--emular">
        <aside class="ag-atleta-side" aria-label="Asociaciones activas">
          <h4 class="ag-atleta-side__title">Asociaciones</h4>
          <div class="ag-atleta-side__list">${sideHtml || '<p class="ag-atleta-side__empty">Sin asociaciones activas.</p>'}</div>
        </aside>
        <div class="ag-atleta-main">
          <div class="ag-asoc-shell ag-atleta-shell">
            <div class="ag-atleta-head">
              <div class="ag-atleta-brand">
                ${
                  hasAsoc
                    ? `${
                        asocLogo
                          ? `<img class="ag-atleta-brand__logo" src="${esc(asocLogo)}" alt="" loading="lazy">`
                          : `<span class="ag-atleta-brand__logo ag-atleta-brand__logo--empty" aria-hidden="true">${esc(asocNombre.charAt(0).toUpperCase())}</span>`
                      }
                       <h4 class="ag-atleta-head__title ag-cap">${esc(asocNombre)}</h4>`
                    : `<h4 class="ag-atleta-head__title">Panel admin asoc</h4>`
                }
              </div>
              <input type="hidden" id="ag-emular-asoc" value="${esc(asociacionId)}">
            </div>
            ${reportBody}
          </div>
        </div>
      </div>`);

    bindEmularAsociacionSidebar();
    if (hasAsoc) {
      paintEmularOpsGrid(matriz);
      bindEmularOpsClicks();
    }
  }

  function fetchEmularAsociacionPage(extra) {
    if (!currentRoute) return;
    Maps(
      Object.assign({}, currentRoute, {
        api: 'api/admin_general/emular_asociacion.php',
        renderer: 'emular_asociacion',
        status: 'active',
        enabled: true,
      }),
      Object.assign(
        {
          asociacion_id:
            Number(document.getElementById('ag-emular-asoc')?.value || currentRoute.params?.asociacion_id || 0) ||
            0,
        },
        extra || {}
      )
    ).catch(() => {});
  }

  function bindEmularAsociacionSidebar() {
    el.view?.querySelectorAll('.ag-view--emular .ag-atleta-side__item[data-asoc-id]').forEach((btn) => {
      btn.addEventListener('click', () => {
        const id = Number(btn.getAttribute('data-asoc-id') || 0);
        if (id <= 0) return;
        fetchEmularAsociacionPage({ asociacion_id: id });
      });
    });
  }

  function paintEmularOpsGrid(matriz) {
    const grid = document.getElementById('ag-emular-ops');
    if (!grid) return;
    grid.innerHTML = '';
    (matriz || []).forEach((bloque) => {
      const card = document.createElement('div');
      card.className = 'ag-ops-card';
      const head = document.createElement('div');
      head.className = 'ag-ops-card__head';
      head.textContent = (bloque.titulo || '').toUpperCase();
      const body = document.createElement('div');
      body.className = 'ag-ops-card__body';
      (bloque.items || []).forEach((item) => body.appendChild(renderOpsButton(item)));
      card.appendChild(head);
      card.appendChild(body);
      grid.appendChild(card);
    });
  }

  function bindEmularOpsClicks() {
    const grid = document.getElementById('ag-emular-ops');
    if (!grid || grid.dataset.bound === '1') return;
    grid.dataset.bound = '1';
    grid.addEventListener('click', (event) => {
      const btn = event.target.closest('#ag-emular-ops [data-action]');
      if (!btn) return;
      event.preventDefault();
      event.stopPropagation();
      const route = {
        id: btn.dataset.itemId,
        label: btn.querySelector('.ag-ops-link__label')?.textContent || btn.dataset.action,
        action: btn.dataset.action,
        page: btn.dataset.page,
        api: btn.dataset.api || null,
        src: btn.dataset.src || null,
        params: parseJsonAttr(btn.dataset.params, {}),
        status: btn.dataset.status || 'pending',
        enabled: btn.dataset.enabled !== '0',
        renderer: btn.dataset.renderer || null,
        requires: parseJsonAttr(btn.dataset.requires, []),
      };
      Maps(route).catch(() => {});
    });
  }

  const RENDERERS = {
    solicitudes: renderSolicitudes,
    solicitud_formulario: renderSolicitudFormulario,
    iframe_embed: renderIframeEmbed,
    inscripciones: renderInscripciones,
    gestion_inscritos: renderGestionInscritos,
    campeonatos: renderCampeonatos,
    torneo_detalle: renderTorneoDetalle,
    finanzas_resumen: renderFinanzasResumen,
    finanzas_gastos: renderFinanzasGastos,
    finanzas_resultado: renderFinanzasResultado,
    gestion_regional: renderGestionRegional,
    perfil_atleta: renderPerfilAtleta,
    calendario: renderCalendario,
    organizacion: renderOrganizacion,
    mi_asociacion: renderMiAsociacion,
    asociaciones: renderAsociaciones,
    usuarios: renderUsuarios,
    ranking_numfvd: renderRankingNumfvd,
    emular_asociacion: renderEmularAsociacion,
  };

  /**
   * Router SPA central — Maps(route)
   * status disabled|pending → diálogo informativo (sin navegación).
   * status active → fetch(api+params) → HTML en #ag-workspace-view.
   */
  async function Maps(route, extraParams) {
    if (!route) return;

    const status = String(route.status || 'pending');
    const label = route.label || route.action || 'Acción';

    if (status === 'disabled' || route.enabled === false) {
      notify(
        'Acción deshabilitada',
        `«${label}» no está disponible en el panel operativo.`
      );
      return;
    }

    if (status === 'pending' || (!route.api && route.renderer !== 'iframe_embed')) {
      notify(
        'En proceso de migración',
        `«${label}» (page: ${route.page || '—'}) aún no tiene endpoint JSON v2. No se redirige a PHP heredado.`
      );
      return;
    }

    if (status !== 'active') {
      notify('Estado desconocido', `La acción «${label}» tiene status inválido: ${status}.`);
      return;
    }

    const params = Object.assign({}, route.params || {}, extraParams || {});
    if (isAdminAsociacionLocked()) {
      const aid = lockedAsociacionId();
      if (aid > 0) {
        params.asociacion_id = aid;
      }
    }
    currentRoute = Object.assign({}, route, { params });

    if (route.renderer === 'iframe_embed') {
      openWorkspace(label);
      renderIframeEmbed(Object.assign({}, route, { params }));
      return;
    }

    // Filtros previos si faltan requires
    const requires = Array.isArray(route.requires) ? route.requires : [];
    if (requires.includes('torneo_id') && !params.torneo_id && route.action === 'finanzas_resultado') {
      openWorkspace(label);
      setWsStatus('Filtro requerido');
      setViewHtml(`
        <div class="ag-view">
          <form class="ag-view__filters" data-ag-filter="finanzas_resultado">
            <div class="field">
              <label for="ag-torneo-resultado">ID de torneo</label>
              <input id="ag-torneo-resultado" name="torneo_id" type="number" min="1" required>
            </div>
            <button type="submit">Calcular</button>
          </form>
        </div>`);
      return;
    }

    openWorkspace(label);
    setWsStatus('Cargando…');
    setViewHtml('<div class="ag-view-state"><p class="ag-view-state__title">Cargando</p><p class="ag-view-state__desc">Obteniendo datos JSON…</p></div>');

    if (activeAbort) activeAbort.abort();
    activeAbort = new AbortController();

    try {
      const path = apiUrl(route.api, params);
      const response = await fetch(path, {
        method: 'GET',
        credentials: 'same-origin',
        headers: { Accept: 'application/json' },
        signal: activeAbort.signal,
      });

      let payload = null;
      try {
        payload = await response.json();
      } catch (_err) {
        throw new Error('Respuesta no JSON del endpoint.');
      }

      if (payload?.data?.csrf_token) csrfToken = payload.data.csrf_token;

      if (response.status === 401) {
        throw Object.assign(new Error(payload?.message || 'No autenticado.'), { code: 401 });
      }
      if (!response.ok || !payload?.ok) {
        throw new Error(payload?.message || `Error HTTP ${response.status}`);
      }

      const data = payload.data;
      const rendererName = route.renderer || route.action;
      const renderer = RENDERERS[rendererName];
      if (typeof renderer === 'function') {
        renderer(data, currentRoute);
      } else {
        setViewHtml(`<div class="ag-view"><pre class="ag-json">${esc(JSON.stringify(data, null, 2))}</pre></div>`);
      }
      setWsStatus('');
    } catch (err) {
      if (err.name === 'AbortError') return;
      setViewHtml(
        `<div class="ag-view-state ag-view-state--error"><p class="ag-view-state__title">Error al cargar</p><p class="ag-view-state__desc">${esc(err.message || 'Fallo de red')}</p></div>`
      );
      setWsStatus('Error');
      if (err.code === 401) {
        global.location.href = 'index.html';
      }
    }
  }

  /* —— Matriz UI —— */

  function renderKpis(kpis) {
    if (!el.kpiGrid) return;
    el.kpiGrid.innerHTML = '';
    const data = kpis || {};
    const defs = KPI_DEFS_BY_ROLE[activeRole] || KPI_DEFS_BY_ROLE.admin_general;

    defs.forEach((def) => {
      const card = document.createElement('article');
      card.className = `ag-kpi ${def.cls}`;
      const label = document.createElement('span');
      label.className = 'ag-kpi__label';
      label.textContent = def.label;
      const value = document.createElement('span');
      value.className = 'ag-kpi__value';
      const raw = data[def.key];
      if (def.key === 'categoria' && typeof raw === 'string') {
        value.textContent = raw || '—';
        value.classList.add('ag-cap');
      } else if (def.money) {
        value.textContent = fmtNum(raw);
      } else {
        value.textContent = fmtNum(raw);
      }
      card.appendChild(label);
      card.appendChild(value);
      el.kpiGrid.appendChild(card);
    });

    // KPI textual de categoría para atleta
    if (activeRole === 'usuario_comun' && data.categoria) {
      const card = document.createElement('article');
      card.className = 'ag-kpi ag-kpi--mujeres-a';
      const label = document.createElement('span');
      label.className = 'ag-kpi__label';
      label.textContent = 'Categoría';
      const value = document.createElement('span');
      value.className = 'ag-kpi__value ag-cap';
      value.textContent = data.categoria;
      card.appendChild(label);
      card.appendChild(value);
      el.kpiGrid.appendChild(card);
    }
  }

  function applyRoleChrome(role, panel) {
    const meta = ROLE_META[role] || ROLE_META.admin_general;
    const title = document.querySelector('.ag-page-title');
    const sub = document.querySelector('.ag-page-sub');
    const pill = document.querySelector('.ag-pill--outline');
    const brandSpan = document.querySelector('.brand span');
    const opsTitle = document.querySelector('#ag-home .ag-ops__head h2');
    const opsSub = document.querySelector('#ag-home .ag-ops__head p');
    const asocNombre = String(panel?.asociacion_nombre || '')
      .replace(/\s+/g, ' ')
      .trim();
    if (title) title.textContent = meta.title;
    if (sub) {
      sub.textContent = asocNombre !== '' ? `${meta.sub} · ${asocNombre}` : meta.sub;
    }
    if (pill) pill.textContent = meta.pill;
    if (brandSpan) brandSpan.textContent = 'Panel';
    if (opsTitle) opsTitle.textContent = 'Panel operativo FVD';
    if (opsSub) {
      opsSub.textContent = 'Accesos SPA · Servicios · Supervisión · Operaciones · Finanzas';
    }
    document.body.classList.remove(
      'ag-role-admin-general',
      'ag-role-admin-asociacion',
      'ag-role-usuario',
      'ag-role-admin'
    );
    if (role === 'usuario_comun') {
      document.body.classList.add('ag-role-usuario');
    } else {
      /* Misma clase visual para Admin General y Admin Asociación */
      document.body.classList.add('ag-role-admin');
    }
  }

  function normalizeAdminKpis(kpis) {
    const k = kpis || {};
    if (k.activos == null && k.atletas_activos != null) {
      k.activos = k.atletas_activos;
    }
    if (k.inactivos == null && k.atletas_inactivos != null) {
      k.inactivos = k.atletas_inactivos;
    }
    if (k.total_atletas == null) {
      k.total_atletas = Number(k.activos || 0) + Number(k.inactivos || 0);
    }
    if (k.asociaciones == null) {
      k.asociaciones = activeRole === 'admin_asociacion' ? 1 : 0;
    }
    return k;
  }

  function isAdminAsociacionLocked() {
    return activeRole === 'admin_asociacion';
  }

  function lockedAsociacionId() {
    return Number(panelData?.asociacion_id || currentUser?.club_id || currentUser?.entidad || 0) || 0;
  }

  function renderOpsButton(item) {
    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'ag-ops-link';
    if (item.highlight) btn.classList.add('is-highlight');
    if (item.status === 'disabled' || item.enabled === false) {
      btn.classList.add('is-disabled');
    }
    if (item.status === 'pending') btn.classList.add('is-pending');

    btn.dataset.action = item.action || '';
    btn.dataset.page = item.page || '';
    btn.dataset.status = item.status || '';
    btn.dataset.itemId = item.id || '';
    if (item.api) btn.dataset.api = item.api;
    if (item.src) btn.dataset.src = item.src;
    if (item.renderer) btn.dataset.renderer = item.renderer;
    btn.dataset.params = JSON.stringify(item.params || {});
    btn.dataset.requires = JSON.stringify(item.requires || []);
    btn.dataset.enabled = item.enabled === false ? '0' : '1';

    const label = document.createElement('span');
    label.className = 'ag-ops-link__label';
    label.textContent = item.label || '';
    btn.appendChild(label);

    const badgeVal = Number(item.badge || 0);
    if (badgeVal > 0) {
      const badge = document.createElement('span');
      badge.className = 'ag-ops-badge';
      badge.textContent = fmtNum(badgeVal);
      btn.appendChild(badge);
    }

    if (item.highlight && item.status === 'active') {
      const chev = document.createElement('span');
      chev.className = 'ag-ops-chevron';
      chev.setAttribute('aria-hidden', 'true');
      chev.textContent = '›';
      btn.appendChild(chev);
    }

    return btn;
  }

  function renderOpsGrid(matriz) {
    if (!el.opsGrid) return;
    el.opsGrid.innerHTML = '';
    (matriz || []).forEach((bloque) => {
      const card = document.createElement('div');
      card.className = 'ag-ops-card';
      const head = document.createElement('div');
      head.className = 'ag-ops-card__head';
      head.textContent = (bloque.titulo || '').toUpperCase();
      const body = document.createElement('div');
      body.className = 'ag-ops-card__body';
      (bloque.items || []).forEach((item) => body.appendChild(renderOpsButton(item)));
      card.appendChild(head);
      card.appendChild(body);
      el.opsGrid.appendChild(card);
    });
  }

  function paint(panel) {
    panelData = panel;
    applyRoleChrome(activeRole, panel);
    if (el.date) el.date.textContent = panel.fecha || '';
    if (el.flagsPill) {
      if (activeRole === 'admin_general' || activeRole === 'admin_asociacion') {
        const parts = [];
        if (activeRole === 'admin_asociacion' && panel.asociacion_nombre) {
          parts.push(String(panel.asociacion_nombre).replace(/\s+/g, ' ').trim().toUpperCase());
        } else {
          if (panel.modulos_extendidos) parts.push('EXTENDIDO');
          if (panel.institutional) parts.push('INSTITUCIONAL');
        }
        el.flagsPill.textContent = parts.length ? parts.join(' · ') : 'OPERATIVO';
      } else {
        el.flagsPill.textContent = panel.perfil?.categoria || panel.kpis?.categoria || 'ATLETA';
      }
    }
    renderKpis(normalizeAdminKpis(panel.kpis));
    renderOpsGrid(panel.matriz);
  }

  async function loadPanel() {
    setMsg('Cargando panel…');
    const endpoint = PANEL_API_BY_ROLE[activeRole];
    if (!endpoint) {
      throw new Error('Rol operativo no soportado en el orquestador.');
    }
    const data = await fetchJson(endpoint);
    const panel = data.panel || {
      matriz: data.matriz,
      kpis: data.kpis,
      badges: data.badges,
      fecha: data.fecha,
      perfil: data.perfil,
      historial: data.historial,
      asociacion_nombre: data.panel?.asociacion_nombre,
    };
    if (data.panel?.asociacion_id != null) {
      panel.asociacion_id = data.panel.asociacion_id;
    } else if (data.asociacion_id != null) {
      panel.asociacion_id = data.asociacion_id;
    }
    paint(panel);
    setMsg('');
    showHome();
    return data;
  }

  function findItem(action, itemId) {
    const bloques = panelData?.matriz || [];
    for (let i = 0; i < bloques.length; i += 1) {
      const items = bloques[i].items || [];
      for (let j = 0; j < items.length; j += 1) {
        if (itemId && items[j].id === itemId) return items[j];
        if (!itemId && items[j].action === action) return items[j];
      }
    }
    return null;
  }

  function parseJsonAttr(raw, fallback) {
    if (!raw) return fallback;
    try {
      return JSON.parse(raw);
    } catch (_err) {
      return fallback;
    }
  }

  function onOpsClick(event) {
    const btn = event.target.closest('#ops-grid [data-action]');
    if (!btn) return;
    event.preventDefault();
    event.stopPropagation();

    const fromMatriz = findItem(btn.dataset.action, btn.dataset.itemId);
    const route =
      fromMatriz ||
      {
        id: btn.dataset.itemId,
        label: btn.querySelector('.ag-ops-link__label')?.textContent || btn.dataset.action,
        action: btn.dataset.action,
        page: btn.dataset.page,
        api: btn.dataset.api || null,
        src: btn.dataset.src || null,
        params: parseJsonAttr(btn.dataset.params, {}),
        status: btn.dataset.status || 'pending',
        enabled: btn.dataset.enabled !== '0',
        renderer: btn.dataset.renderer || null,
        requires: parseJsonAttr(btn.dataset.requires, []),
      };

    if (isAdminAsociacionLocked()) {
      const aid = lockedAsociacionId();
      if (aid > 0) {
        route.params = Object.assign({}, route.params || {}, { asociacion_id: aid });
      }
    }

    Maps(route).catch(() => {});
  }

  function onWorkspaceSubmit(event) {
    const form = event.target.closest('form[data-ag-filter]');
    if (!form || !el.view?.contains(form)) return;
    event.preventDefault();

    const filter = form.getAttribute('data-ag-filter');
    const fd = new FormData(form);
    const extra = {};
    fd.forEach((v, k) => {
      extra[k] = String(v).trim();
    });

    if (filter === 'solicitud_crear') {
      submitSolicitudFormulario(form).catch((err) => {
        const st = document.getElementById('ag-solf-status');
        if (st) st.textContent = err.message || 'Error al enviar';
        notify('Error', err.message || 'No se pudo registrar la solicitud.');
      });
      return;
    }

    if (filter === 'organizacion_save') {
      saveOrganizacion(form).catch((err) => {
        const st = document.getElementById('ag-org-status');
        if (st) st.textContent = err.message || 'Error al guardar';
      });
      return;
    }

    if (filter === 'asociacion_save') {
      saveAsociacion(form).catch((err) => {
        const st = document.getElementById('ag-asoc-status');
        if (st) st.textContent = err.message || 'Error al guardar';
      });
      return;
    }

    if (filter === 'campeonato_save') {
      saveCampeonato(form).catch((err) => {
        const st = document.getElementById('ag-camp-status');
        if (st) st.textContent = err.message || 'Error al guardar';
      });
      return;
    }

    if (!currentRoute) return;

    const map = {
      finanzas_gastos: {
        action: 'finanzas_gastos',
        api: 'api/finanzas/registro_gastos.php',
        renderer: 'finanzas_gastos',
      },
      finanzas_resumen: {
        action: 'finanzas_resumen',
        api: 'api/finanzas/resumen_asociacion.php',
        renderer: 'finanzas_resumen',
      },
      finanzas_resultado: {
        action: 'finanzas_resultado',
        api: 'api/finanzas/resultado_evento.php',
        renderer: 'finanzas_resultado',
      },
      usuarios_buscar: {
        action: 'usuarios',
        api: 'api/usuarios/listar_atletas.php',
        renderer: 'usuarios',
      },
      solicitudes_buscar: {
        action: 'solicitudes',
        api: 'api/solicitudes/listar.php',
        renderer: 'solicitudes',
      },
      campeonatos_buscar: {
        action: 'campeonatos',
        api: 'api/campeonatos/listar.php',
        renderer: 'campeonatos',
      },
      asociaciones_buscar: {
        action: 'asociaciones',
        api: 'api/admin_general/asociaciones_listar.php',
        renderer: 'asociaciones',
      },
      emular_asociacion: {
        action: 'asociacion_panel',
        api: 'api/admin_general/emular_asociacion.php',
        renderer: 'emular_asociacion',
      },
      ranking_numfvd: {
        action: 'ranking_numfvd',
        api: 'api/finanzas/ranking_listar.php',
        renderer: 'ranking_numfvd',
      },
    };
    const patch = map[filter];
    if (!patch) return;

    Maps(
      Object.assign({}, currentRoute, patch, {
        status: 'active',
        enabled: true,
        requires: [],
      }),
      extra
    ).catch(() => {});
  }

  async function saveOrganizacion(form) {
    if (!csrfToken) {
      const c = await fetchJson(AUTH_CSRF);
      csrfToken = c.csrf_token;
    }
    const st = document.getElementById('ag-org-status');
    if (st) st.textContent = 'Guardando…';

    const fd = new FormData(form);
    fd.set('csrf_token', csrfToken);
    const logoInput = form.querySelector('#ag-org-logo');
    if (!logoInput || !logoInput.files || !logoInput.files.length) {
      fd.delete('logo');
    }

    const response = await fetch('api/admin_general/organizacion_detalle.php', {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        Accept: 'application/json',
        'X-CSRF-Token': csrfToken,
      },
      body: fd,
    });

    let payload = null;
    try {
      payload = await response.json();
    } catch (_err) {
      throw new Error('Respuesta no JSON del servidor.');
    }

    if (payload?.data?.csrf_token) {
      csrfToken = payload.data.csrf_token;
    }

    if (response.status === 401) {
      throw Object.assign(new Error(payload?.message || 'No autenticado.'), { code: 401 });
    }
    if (!response.ok || !payload?.ok) {
      throw Object.assign(new Error(payload?.message || `Error HTTP ${response.status}`), {
        code: response.status,
      });
    }

    renderOrganizacion(payload.data || {});
    if (document.getElementById('ag-org-status')) {
      document.getElementById('ag-org-status').textContent = 'Guardado';
    }
    setWsStatus('Organización actualizada');
  }

  function onWorkspaceClick(event) {
    const btn = event.target.closest('[data-ag-pager] button[data-page]');
    if (!btn || !el.view?.contains(btn) || btn.disabled || !currentRoute) return;
    event.preventDefault();
    const page = Number(btn.getAttribute('data-page') || 1);
    if (page < 1) return;

    const renderer = currentRoute.renderer || '';
    const extra = Object.assign({}, currentRoute.params || {}, { page });

    if (renderer === 'usuarios') {
      extra.q = document.getElementById('ag-atleta-q')?.value?.trim() || currentRoute.params?.q || '';
      extra.per_page = currentRoute.params?.per_page || PAGE_SIZE_DEFAULT;
      extra.asociacion_id =
        Number(document.getElementById('ag-atleta-asoc')?.value || currentRoute.params?.asociacion_id || 0) || 0;
      Maps(
        Object.assign({}, currentRoute, {
          api: 'api/usuarios/listar_atletas.php',
          renderer: 'usuarios',
          status: 'active',
          enabled: true,
        }),
        extra
      ).catch(() => {});
      return;
    }

    if (renderer === 'solicitudes') {
      extra.q = document.getElementById('ag-sol-q')?.value?.trim() || currentRoute.params?.q || '';
      extra.per_page = PAGE_SIZE_DEFAULT;
      extra.tipo = currentRoute.params?.tipo || 'todas';
      extra.estatus = currentRoute.params?.estatus || 'pendiente';
      extra.asociacion_id =
        Number(document.getElementById('ag-sol-asoc')?.value || currentRoute.params?.asociacion_id || 0) || 0;
      Maps(
        Object.assign({}, currentRoute, {
          api: 'api/solicitudes/listar.php',
          renderer: 'solicitudes',
          status: 'active',
          enabled: true,
        }),
        extra
      ).catch(() => {});
      return;
    }

    if (renderer === 'campeonatos') {
      extra.q = document.getElementById('ag-camp-q')?.value?.trim() || currentRoute.params?.q || '';
      extra.per_page = PAGE_SIZE_DEFAULT;
      extra.estatus =
        document.getElementById('ag-camp-estatus')?.value || currentRoute.params?.estatus || 'todos';
      extra.clase = document.getElementById('ag-camp-clase')?.value || currentRoute.params?.clase || 'todas';
      delete extra.torneo_id;
      delete extra.con_inscritos;
      Maps(
        Object.assign({}, currentRoute, {
          api: 'api/campeonatos/listar.php',
          renderer: 'campeonatos',
          status: 'active',
          enabled: true,
        }),
        extra
      ).catch(() => {});
      return;
    }

    if (renderer === 'asociaciones') {
      extra.q = document.getElementById('ag-asoc-q')?.value?.trim() || currentRoute.params?.q || '';
      extra.estatus =
        document.getElementById('ag-asoc-estatus')?.value || currentRoute.params?.estatus || 'todos';
      extra.per_page = PAGE_SIZE_DEFAULT;
      Maps(
        Object.assign({}, currentRoute, {
          api: 'api/admin_general/asociaciones_listar.php',
          renderer: 'asociaciones',
          status: 'active',
          enabled: true,
        }),
        extra
      ).catch(() => {});
    }
  }

  function renderUserChip(user) {
    currentUser = user;
    activeRole = user?.active_role || activeRole;
    if (!el.userChip) return;
    el.userChip.textContent = '';
    const strong = document.createElement('strong');
    strong.className = 'name-cap';
    strong.textContent = user.nombre || user.username || 'Usuario';
    el.userChip.appendChild(strong);
    el.userChip.appendChild(document.createTextNode(` · ${user.active_role || ''}`));

    if (el.roleSelect) {
      el.roleSelect.innerHTML = '';
      (user.allowed_roles || []).forEach((role) => {
        const opt = document.createElement('option');
        opt.value = role;
        opt.textContent = role;
        if (role === user.active_role) opt.selected = true;
        el.roleSelect.appendChild(opt);
      });
    }
    if (el.btnSwitch) {
      el.btnSwitch.hidden = !(user.allowed_roles && user.allowed_roles.length > 1);
    }
  }

  async function ensureCsrf() {
    if (csrfToken) return csrfToken;
    const c = await fetchJson(AUTH_CSRF);
    csrfToken = c.csrf_token;
    return csrfToken;
  }

  async function restoreAdminGeneralIfNeeded(user, panelErr) {
    const allowed = Array.isArray(user?.allowed_roles) ? user.allowed_roles : [];
    if (
      !panelErr ||
      panelErr.code !== 403 ||
      user?.active_role !== 'admin_asociacion' ||
      !allowed.includes('admin_general')
    ) {
      return false;
    }
    await ensureCsrf();
    const switched = await fetchJson(AUTH_SWITCH, {
      method: 'POST',
      body: JSON.stringify({ role: 'admin_general', csrf_token: csrfToken }),
    });
    renderUserChip(switched.user || { ...user, active_role: 'admin_general' });
    await loadPanel();
    setMsg(
      'Se restauró Admin General: el perfil Asociación requiere club vinculado. Use «Panel admin asoc» para emular.',
      'ok'
    );
    return true;
  }

  async function bootStandalone() {
    document.body.classList.add('is-ag-dash', 'dashboard-page');
    if (el.root) el.root.hidden = false;

    try {
      const me = await fetchJson(AUTH_ME);
      const user = me.user;
      if (!user) {
        global.location.href = 'index.html';
        return;
      }
      if (!PANEL_API_BY_ROLE[user.active_role]) {
        renderUserChip(user);
        setMsg(`Rol «${user.active_role || '—'}» no soportado en el panel operativo.`, 'error');
        return;
      }
      renderUserChip(user);
      try {
        await loadPanel();
      } catch (panelErr) {
        if (await restoreAdminGeneralIfNeeded(user, panelErr)) {
          return;
        }
        setMsg(panelErr.message || 'No se pudo cargar el panel.', 'error');
        // Solo 401 vuelve al login. Un 403 aquí NO debe redirigir a index.html
        // (hydrateSession de auth.js reenviaría a dashboard → loop infinito).
        if (panelErr.code === 401) {
          global.location.href = 'index.html';
        }
      }
    } catch (err) {
      setMsg(err.message || 'Sesión inválida.', 'error');
      if (err.code === 401) {
        global.location.href = 'index.html';
      }
    }
  }

  function show(options) {
    document.body.classList.add('is-ag-dash');
    if (el.root) el.root.hidden = false;
    showHome();
    if (options?.user) {
      renderUserChip(options.user);
    }
    return loadPanel().catch((err) => {
      if (err.code === 401 && typeof options?.onUnauthorized === 'function') {
        options.onUnauthorized();
      }
      throw err;
    });
  }

  function hide() {
    document.body.classList.remove('is-ag-dash');
    if (el.root) el.root.hidden = true;
    showHome();
    panelData = null;
  }

  /* —— Listeners —— */

  if (el.opsGrid) {
    el.opsGrid.addEventListener('click', onOpsClick);
  }
  if (el.workspace) {
    el.workspace.addEventListener('submit', onWorkspaceSubmit);
    el.workspace.addEventListener('click', onWorkspaceClick);
  }
  if (el.btnHome) {
    el.btnHome.addEventListener('click', (event) => {
      event.preventDefault();
      showHome();
      loadPanel().catch(() => {});
    });
  }

  global.addEventListener('message', (event) => {
    const data = event?.data;
    if (!data || typeof data !== 'object') return;
    if (data.type === 'fvd-volver-listado-afiliaciones') {
      volverListadoAfiliaciones();
    }
  });
  if (el.noticeClose && el.noticeDialog) {
    el.noticeClose.addEventListener('click', () => el.noticeDialog.close());
    el.noticeDialog.addEventListener('click', (event) => {
      if (event.target === el.noticeDialog) el.noticeDialog.close();
    });
  }
  if (el.btnLogout) {
    el.btnLogout.addEventListener('click', async () => {
      try {
        if (!csrfToken) {
          const c = await fetchJson(AUTH_CSRF);
          csrfToken = c.csrf_token;
        }
        await fetchJson(AUTH_LOGOUT, {
          method: 'POST',
          body: JSON.stringify({ csrf_token: csrfToken }),
        });
      } catch (_err) {
        /* sesión ya inválida */
      }
      global.location.href = 'index.html';
    });
  }
  if (el.btnSwitch && el.roleDialog) {
    el.btnSwitch.addEventListener('click', () => el.roleDialog.showModal());
  }
  if (el.btnCancelRole && el.roleDialog) {
    el.btnCancelRole.addEventListener('click', () => el.roleDialog.close());
  }
  if (el.roleForm) {
    el.roleForm.addEventListener('submit', async (event) => {
      event.preventDefault();
      const role = String(el.roleSelect?.value || '').trim();
      try {
        if (!csrfToken) {
          const c = await fetchJson(AUTH_CSRF);
          csrfToken = c.csrf_token;
        }
        const data = await fetchJson(AUTH_SWITCH, {
          method: 'POST',
          body: JSON.stringify({ role, csrf_token: csrfToken }),
        });
        el.roleDialog?.close();
        if (!PANEL_API_BY_ROLE[data.user?.active_role]) {
          global.location.href = 'index.html';
          return;
        }
        renderUserChip(data.user);
        await loadPanel();
      } catch (err) {
        notify('Cambio de rol', err.message || 'No se pudo cambiar el perfil.');
      }
    });
  }

  global.FvdAdminDashboard = {
    show,
    hide,
    load: loadPanel,
    Maps,
    showHome,
    getPanel: () => panelData,
    getRoute: () => currentRoute,
  };

  // Boot automático en dashboard.html
  if (document.body.classList.contains('dashboard-page') || document.getElementById('dashboard-boot')) {
    bootStandalone();
  }
})(window);
