/**
 * Auth + Panel de control administrativo (tarjetas → resultado automático).
 */
(function () {
  'use strict';

  const API_BASE = 'api/auth';

  /** @type {string|null} */
  let csrfToken = null;

  /** @type {object|null} */
  let currentUser = null;

  /** @type {string|null} */
  let activeModuleId = null;

  const ROLE_LABELS = {
    admin_general: 'Admin General · supervisión total',
    admin_asociacion: 'Admin Asociación · alcance regional',
    usuario_comun: 'Usuario · acceso personal',
  };

  const MODULES = {
    admin_general: [
      {
        id: 'solicitudes',
        title: 'Solicitudes',
        desc: 'Aprobar/rechazar afiliaciones, traspasos y carnets a nivel nacional.',
        type: 'frame',
        src: 'solicitudes.html?embed=1',
      },
      {
        id: 'campeonatos',
        title: 'Campeonatos',
        desc: 'Torneos, inscritos, bitácora e inscripción de atletas.',
        type: 'frame',
        src: 'campeonatos.html?embed=1',
      },
      {
        id: 'finanzas',
        title: 'Finanzas',
        desc: 'Estado de cuenta, gastos y resultado de eventos.',
        type: 'frame',
        src: 'finanzas.html?embed=1',
      },
      {
        id: 'perfil',
        title: 'Mi sesión',
        desc: 'Datos del perfil operativo y roles disponibles.',
        type: 'profile',
      },
    ],
    admin_asociacion: [
      {
        id: 'solicitudes',
        title: 'Solicitudes',
        desc: 'Trámites de su asociación filtrados automáticamente.',
        type: 'frame',
        src: 'solicitudes.html?embed=1',
      },
      {
        id: 'campeonatos',
        title: 'Campeonatos',
        desc: 'Inscripciones y seguimiento de eventos de su región.',
        type: 'frame',
        src: 'campeonatos.html?embed=1',
      },
      {
        id: 'finanzas',
        title: 'Finanzas',
        desc: 'Estado de cuenta y egresos de su asociación.',
        type: 'frame',
        src: 'finanzas.html?embed=1',
      },
      {
        id: 'perfil',
        title: 'Mi sesión',
        desc: 'Datos del perfil y cambio de rol operativo.',
        type: 'profile',
      },
    ],
    usuario_comun: [
      {
        id: 'perfil',
        title: 'Mi perfil',
        desc: 'Consulta de datos personales y rol activo.',
        type: 'profile',
      },
    ],
  };

  const el = {
    loginView: document.getElementById('login-view'),
    dashView: document.getElementById('dash-view'),
    loginForm: document.getElementById('login-form'),
    loginMsg: document.getElementById('login-msg'),
    dashMsg: document.getElementById('dash-msg'),
    userChip: document.getElementById('user-chip'),
    btnLogout: document.getElementById('btn-logout'),
    btnSwitch: document.getElementById('btn-switch-role'),
    roleDialog: document.getElementById('role-dialog'),
    roleForm: document.getElementById('role-form'),
    roleSelect: document.getElementById('role-select'),
    btnCancelRole: document.getElementById('btn-cancel-role'),
    fieldNombre: document.getElementById('field-nombre'),
    fieldUsername: document.getElementById('field-username'),
    fieldEmail: document.getElementById('field-email'),
    fieldDbRole: document.getElementById('field-db-role'),
    fieldActiveRole: document.getElementById('field-active-role'),
    fieldEntidad: document.getElementById('field-entidad'),
    fieldClub: document.getElementById('field-club'),
    moduleCards: document.getElementById('module-cards'),
    panelRoleLabel: document.getElementById('panel-role-label'),
    workspaceTitle: document.getElementById('workspace-title'),
    workspaceStatus: document.getElementById('workspace-status'),
    workspaceProfile: document.getElementById('workspace-profile'),
    workspaceFrame: document.getElementById('workspace-frame'),
  };

  function displayValue(value) {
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

  function setWorkspaceStatus(text) {
    if (el.workspaceStatus) el.workspaceStatus.textContent = text || '';
  }

  async function api(path, options = {}) {
    const headers = Object.assign(
      { Accept: 'application/json' },
      options.headers || {}
    );

    if (options.body && !headers['Content-Type']) {
      headers['Content-Type'] = 'application/json';
    }

    if (csrfToken && (options.method || 'GET').toUpperCase() !== 'GET') {
      headers['X-CSRF-Token'] = csrfToken;
    }

    const response = await fetch(`${API_BASE}/${path}`, {
      credentials: 'same-origin',
      ...options,
      headers,
    });

    let payload = null;
    try {
      payload = await response.json();
    } catch (err) {
      throw new Error('Respuesta no JSON del servidor.');
    }

    if (payload && payload.data && payload.data.csrf_token) {
      csrfToken = payload.data.csrf_token;
    }

    return { response, payload };
  }

  async function ensureCsrf() {
    const { response, payload } = await api('csrf.php', { method: 'GET' });
    if (!response.ok || !payload?.ok) {
      throw new Error(payload?.message || 'No se pudo obtener CSRF.');
    }
    csrfToken = payload.data.csrf_token;
  }

  function modulesForRole(role) {
    return MODULES[role] || MODULES.usuario_comun;
  }

  function fillProfileFields(user) {
    const emptyClass = 'muted-empty';
    const fill = (node, value, capitalize) => {
      if (!node) return;
      const text = displayValue(value);
      node.textContent = text;
      node.classList.toggle(emptyClass, text === '-');
      node.classList.toggle('name-cap', Boolean(capitalize) && text !== '-');
    };

    fill(el.fieldNombre, user.nombre, true);
    fill(el.fieldUsername, user.username, false);
    fill(el.fieldEmail, user.email, false);
    fill(el.fieldDbRole, user.db_role, false);
    fill(el.fieldActiveRole, user.active_role, false);
    fill(el.fieldEntidad, user.entidad || null, false);
    fill(el.fieldClub, user.club_id || null, false);
  }

  function renderUser(user) {
    currentUser = user;
    fillProfileFields(user);

    if (el.userChip) {
      const name = displayValue(user.nombre);
      el.userChip.innerHTML = '';
      const strong = document.createElement('strong');
      strong.className = name === '-' ? 'muted-empty' : 'name-cap';
      strong.textContent = name;
      el.userChip.appendChild(strong);
      el.userChip.appendChild(
        document.createTextNode(` · ${displayValue(user.active_role)}`)
      );
    }

    if (el.panelRoleLabel) {
      el.panelRoleLabel.textContent =
        ROLE_LABELS[user.active_role] || displayValue(user.active_role);
    }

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

    const multi = (user.allowed_roles || []).length > 1;
    if (el.btnSwitch) el.btnSwitch.hidden = !multi;
  }

  function renderModuleCards(user) {
    if (!el.moduleCards) return;
    const mods = modulesForRole(user.active_role);
    el.moduleCards.innerHTML = '';

    mods.forEach((mod) => {
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'module-card';
      btn.dataset.moduleId = mod.id;
      btn.setAttribute('role', 'listitem');

      const title = document.createElement('span');
      title.className = 'card-title';
      title.textContent = mod.title;

      const desc = document.createElement('span');
      desc.className = 'card-desc';
      desc.textContent = mod.desc;

      btn.appendChild(title);
      btn.appendChild(desc);
      el.moduleCards.appendChild(btn);
    });
  }

  function openModule(moduleId, { forceReload = false } = {}) {
    if (!currentUser) return;
    const mods = modulesForRole(currentUser.active_role);
    const mod = mods.find((m) => m.id === moduleId) || mods[0];
    if (!mod) return;

    activeModuleId = mod.id;

    el.moduleCards?.querySelectorAll('.module-card').forEach((card) => {
      card.classList.toggle('is-active', card.dataset.moduleId === mod.id);
    });

    if (el.workspaceTitle) el.workspaceTitle.textContent = mod.title;

    if (mod.type === 'profile') {
      if (el.workspaceFrame) {
        el.workspaceFrame.hidden = true;
        el.workspaceFrame.removeAttribute('src');
      }
      if (el.workspaceProfile) el.workspaceProfile.hidden = false;
      setWorkspaceStatus('Perfil cargado');
      return;
    }

    if (el.workspaceProfile) el.workspaceProfile.hidden = true;
    if (!el.workspaceFrame) return;

    el.workspaceFrame.hidden = false;
    setWorkspaceStatus('Cargando…');

    const nextSrc = mod.src;
    const currentSrc = el.workspaceFrame.getAttribute('src') || '';
    if (forceReload || currentSrc !== nextSrc) {
      el.workspaceFrame.onload = () => setWorkspaceStatus('');
      el.workspaceFrame.onerror = () => setWorkspaceStatus('Error al cargar');
      el.workspaceFrame.src = nextSrc;
    } else {
      setWorkspaceStatus('');
    }
  }

  function showDashboard(_user) {
    // Fase 6: los tres roles operativos usan el orquestador SPA.
    // Evitar reasignar location si ya estamos en dashboard (rompe loops).
    const path = String(window.location.pathname || '');
    if (path.endsWith('/dashboard.html') || path.endsWith('dashboard.html')) {
      return;
    }
    window.location.href = 'dashboard.html';
  }

  function showLogin() {
    currentUser = null;
    activeModuleId = null;
    if (window.FvdAdminDashboard) {
      window.FvdAdminDashboard.hide();
    }
    if (el.dashView) {
      el.dashView.hidden = true;
      el.dashView.classList.remove('visible');
    }
    if (el.loginView) el.loginView.hidden = false;
    if (el.userChip) el.userChip.textContent = '';
    if (el.btnSwitch) el.btnSwitch.hidden = true;
    if (el.workspaceFrame) {
      el.workspaceFrame.hidden = true;
      el.workspaceFrame.removeAttribute('src');
    }
    if (el.workspaceProfile) el.workspaceProfile.hidden = true;
  }

  async function login(username, password) {
    await ensureCsrf();
    const { response, payload } = await api('login.php', {
      method: 'POST',
      body: JSON.stringify({
        username,
        password,
        csrf_token: csrfToken,
      }),
    });

    if (!response.ok || !payload?.ok) {
      throw new Error(payload?.message || `Error HTTP ${response.status}`);
    }

    return payload.data.user;
  }

  async function switchRole(role) {
    if (!csrfToken) await ensureCsrf();

    const { response, payload } = await api('switch_role.php', {
      method: 'POST',
      body: JSON.stringify({
        role,
        csrf_token: csrfToken,
      }),
    });

    if (response.status === 400) {
      throw new Error(payload?.message || 'Solicitud incompleta (400).');
    }
    if (response.status === 401) {
      showLogin();
      throw new Error(payload?.message || 'No autenticado (401).');
    }
    if (response.status === 403) {
      throw new Error(payload?.message || 'Rol no permitido (403).');
    }
    if (!response.ok || !payload?.ok) {
      throw new Error(payload?.message || `Error HTTP ${response.status}`);
    }

    return payload.data.user;
  }

  async function logout() {
    try {
      await api('logout.php', {
        method: 'POST',
        body: JSON.stringify({ csrf_token: csrfToken }),
      });
    } catch (_err) {
      /* sesión ya inválida */
    }
    csrfToken = null;
    showLogin();
    await ensureCsrf();
  }

  async function hydrateSession() {
    await ensureCsrf();
    const { response, payload } = await api('me.php', { method: 'GET' });
    if (response.ok && payload?.ok && payload.data?.user) {
      showDashboard(payload.data.user);
      return;
    }
    showLogin();
  }

  if (el.moduleCards) {
    el.moduleCards.addEventListener('click', (event) => {
      const card = event.target.closest('.module-card[data-module-id]');
      if (!card) return;
      openModule(card.dataset.moduleId, { forceReload: true });
    });
  }

  if (el.loginForm) {
    el.loginForm.addEventListener('submit', async (event) => {
      event.preventDefault();
      const form = event.currentTarget;
      const username = String(new FormData(form).get('username') || '').trim();
      const password = String(new FormData(form).get('password') || '');
      const submitBtn = form.querySelector('button[type="submit"]');

      setMsg(el.loginMsg, '');
      if (submitBtn) submitBtn.disabled = true;

      try {
        const user = await login(username, password);
        setMsg(el.loginMsg, 'Acceso correcto.', 'ok');
        showDashboard(user);
        form.reset();
      } catch (err) {
        setMsg(el.loginMsg, err.message || 'Error de autenticación.', 'error');
      } finally {
        if (submitBtn) submitBtn.disabled = false;
      }
    });
  }

  if (el.btnLogout) {
    el.btnLogout.addEventListener('click', async () => {
      setMsg(el.dashMsg, '');
      await logout();
      setMsg(el.loginMsg, 'Sesión cerrada.', 'ok');
    });
  }

  if (el.btnSwitch && el.roleDialog) {
    el.btnSwitch.addEventListener('click', () => {
      if (!currentUser) return;
      el.roleDialog.showModal();
    });
  }

  if (el.btnCancelRole && el.roleDialog) {
    el.btnCancelRole.addEventListener('click', () => el.roleDialog.close());
  }

  if (el.roleForm) {
    el.roleForm.addEventListener('submit', async (event) => {
      event.preventDefault();
      const role = String(el.roleSelect?.value || '').trim();
      setMsg(el.dashMsg, '');
      try {
        const user = await switchRole(role);
        activeModuleId = null;
        showDashboard(user);
        setMsg(el.dashMsg, 'Perfil operativo actualizado.', 'ok');
        el.roleDialog?.close();
      } catch (err) {
        setMsg(el.dashMsg, err.message || 'No se pudo cambiar el rol.', 'error');
      }
    });
  }

  if (el.roleDialog) {
    el.roleDialog.addEventListener('click', (event) => {
      if (event.target === el.roleDialog) el.roleDialog.close();
    });
  }

  hydrateSession().catch((err) => {
    setMsg(el.loginMsg, err.message || 'No se pudo inicializar la sesión.', 'error');
    showLogin();
  });
})();
