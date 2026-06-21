<?php
// layout.php
// La autenticación ya se verificó en index.php. Usar $page pasado por index.php para no perder la página en entornos donde $_GET se pierde (proxy/beta).
$user = $_SESSION['user'] ?? null;
if (!$user || !is_array($user)) {
    if (!headers_sent()) {
        require_once __DIR__ . '/../../config/auth_service.php';
        AuthService::requireAuth();
        exit;
    }
    echo '<div class="container p-4"><div class="alert alert-warning">Sesión no válida. <a href="' . (class_exists('AppHelpers') ? AppHelpers::getPublicUrl() . '/login.php' : 'login.php') . '">Iniciar sesión</a>.</div></div>';
    return;
}
require_once __DIR__ . '/../../config/auth.php';
if (!class_exists('FvdConfig', false) && is_file(__DIR__ . '/../../lib/FvdConfig.php')) {
    require_once __DIR__ . '/../../lib/FvdConfig.php';
}
require_once __DIR__ . '/../../lib/FvdAdminGate.php';
require_once __DIR__ . '/../../lib/FvdInstitutionalScope.php';
$layout_modulos_extendidos = FvdAdminGate::isEnabled();
$layout_torneos_solo = FvdAdminGate::isRestricted() && ! FvdInstitutionalScope::isEnabled();
$layout_institutional_only = FvdInstitutionalScope::isEnabled();
$current_page = (isset($page) && $page !== '') ? $page : ($_GET['page'] ?? 'home');
/** Panel operativo asociación: sin menú secundario (navegación en header + panel). */
$layout_operativo_asoc = Auth::isOperativoSoloAsociacion()
    || ($layout_institutional_only && ($user['role'] ?? '') === 'admin_club');
$layout_hide_sidebar = true;
$layout_on_asoc_panel = ($current_page ?? '') === 'asociacion_panel';
$layout_show_top_nav = false;
$layout_show_page_search = false;
$layout_nav_action = trim((string) ($_GET['action'] ?? ''));
require_once __DIR__ . '/../../lib/ReportReturnNavigation.php';
ReportReturnNavigation::updateSessionFromRequest($current_page, $layout_nav_action);

require_once __DIR__ . '/../../lib/app_helpers.php';
if (!class_exists('FvdBranding', false) && is_file(__DIR__ . '/../../lib/FvdBranding.php')) {
    require_once __DIR__ . '/../../lib/FvdBranding.php';
}

// Base web de public/: path para <base> y assets; URL completa para fetch/AJAX
$layout_public_href = class_exists('AppHelpers') ? AppHelpers::getPublicBaseHref() : '/';
$layout_asset_base = class_exists('AppHelpers') ? AppHelpers::getPublicUrl() : '';
if ($layout_asset_base === '') {
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $layout_asset_base = $scheme . '://' . $host . rtrim($layout_public_href, '/');
}
$layout_asset_href = static function (string $rel) use ($layout_public_href): string {
    return htmlspecialchars(AppHelpers::assetHref($rel, rtrim($layout_public_href, '/')));
};
$layout_logo_href = rtrim($layout_public_href, '/');

// Base del menú: usar URL_BASE (path) para que enlaces no apunten a la raíz del dominio y la sesión persista en subcarpeta
if (defined('URL_BASE') && URL_BASE !== '' && URL_BASE !== '/') {
    // Enlaces con path absoluto desde raíz del servidor: /pruebas/public/index.php?page=...
    $dashboard_href = function ($page, array $params = []) {
        $params['page'] = $page;
        return URL_BASE . 'index.php?' . http_build_query($params);
    };
    $menu_url = function ($path) {
        return URL_BASE . ltrim($path, '/');
    };
} else {
    $menu_base = '';
    if (!empty($_SERVER['SCRIPT_NAME'])) {
        $menu_script_dir = dirname($_SERVER['SCRIPT_NAME']);
        if ($menu_script_dir !== '.' && $menu_script_dir !== '') {
            $menu_scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $menu_host = $_SERVER['HTTP_HOST'] ?? 'localhost';
            $menu_base = $menu_scheme . '://' . $menu_host . str_replace('\\', '/', $menu_script_dir);
        }
    }
    if ($menu_base === '') {
        $menu_base = rtrim($layout_asset_base, '/');
    }
    $dashboard_href = function ($page, array $params = []) use ($menu_base) {
        $params['page'] = $page;
        return $menu_base . '/index.php?' . http_build_query($params);
    };
    $menu_url = function ($path) use ($menu_base) {
        return $menu_base . '/' . ltrim($path, '/');
    };
}

// Logo y nombre para el identificador del dashboard (organización cuando no es admin_general)
$dashboard_org = Auth::getDashboardOrganizacion();

// Rol base real (útil cuando admin_general usa switch de perfil)
$role_original_layout = (string)($user['role_original'] ?? $user['role'] ?? '');
$role_activo_layout = (string)($user['role'] ?? '');
$is_admin_general_base = ($role_original_layout === 'admin_general');

$solicitudes_pendientes = 0;

// Contar actas pendientes de verificación (admin_club, admin_general y admin_torneo)
$actas_pendientes_count = 0;
if (in_array($user['role'], ['admin_club', 'admin_general', 'admin_torneo'], true)) {
    try {
        require_once __DIR__ . '/../../lib/ActasPendientesHelper.php';
        $actas_pendientes_count = ActasPendientesHelper::contar();
    } catch (Exception $e) {
        $actas_pendientes_count = 0;
    }
}

$show_link_panel_asociacion = false;
try {
    require_once __DIR__ . '/../../config/db.php';
    require_once __DIR__ . '/../../lib/AsociacionAdminHelper.php';
    $show_link_panel_asociacion = ! $layout_torneos_solo
        && FvdConfig::adminModuleEnabled()
        && (
            ($user['role'] ?? '') === 'admin_general'
            || Auth::isOperativoSoloAsociacion()
            || AsociacionAdminHelper::usuarioEsDelegadoAsociacion(DB::pdo(), (int) ($user['id'] ?? 0))
        )
        && ($current_page ?? '') !== 'asociacion_panel';
    $layout_en_flujo_asoc_panel = Auth::isOperativoSoloAsociacion()
        || (Auth::isAdminGeneral() && AsociacionAdminHelper::enContextoAdminAsoc());
    $layout_show_panel_control_asoc = !empty($layout_operativo_asoc)
        || ($layout_en_flujo_asoc_panel && AsociacionAdminHelper::paginaUsaContextoAdminAsoc($current_page));
    if ($layout_show_panel_control_asoc) {
        $show_link_panel_asociacion = false;
    }
} catch (Throwable $e) {
    $show_link_panel_asociacion = false;
    $layout_en_flujo_asoc_panel = Auth::isOperativoSoloAsociacion();
    $layout_show_panel_control_asoc = !empty($layout_operativo_asoc);
}
if (!isset($layout_en_flujo_asoc_panel)) {
    $layout_en_flujo_asoc_panel = Auth::isOperativoSoloAsociacion();
}
if (!isset($layout_show_panel_control_asoc)) {
    $layout_show_panel_control_asoc = !empty($layout_operativo_asoc);
}

$url_mi_organizacion_topbar = null;
$url_mi_organizacion_topbar_active = false;
if (in_array($user['role'] ?? '', ['admin_club', 'admin_general', 'admin_torneo'], true)) {
    try {
        if (Auth::isOperativoSoloAsociacion()) {
            $url_mi_organizacion_topbar = AsociacionAdminHelper::urlMiOrganizacion(
                DB::pdo(),
                (int) ($user['id'] ?? 0),
                (string) ($user['role'] ?? '')
            );
            $url_mi_organizacion_topbar_active = AsociacionAdminHelper::esPaginaMiOrganizacionActiva(
                (string) $current_page,
                $_GET,
                DB::pdo()
            );
        } elseif (($user['role'] ?? '') === 'admin_general') {
            $orgFvdTop = class_exists('FvdConfig') ? (int) FvdConfig::ORGANIZACION_ID : 1;
            $url_mi_organizacion_topbar = AppHelpers::dashboard('organizaciones', ['id' => $orgFvdTop]);
            $url_mi_organizacion_topbar_active = in_array($current_page, ['organizaciones', 'mi_organizacion'], true)
                && (int) ($_GET['id'] ?? $orgFvdTop) === $orgFvdTop;
        } else {
            $orgIdTop = Auth::getUserOrganizacionId();
            if ($orgIdTop) {
                $url_mi_organizacion_topbar = AppHelpers::dashboard('organizaciones', ['id' => (int) $orgIdTop]);
                $url_mi_organizacion_topbar_active = ($current_page === 'organizaciones')
                    && (int) ($_GET['id'] ?? 0) === (int) $orgIdTop;
            }
        }
    } catch (Throwable $e) {
        $url_mi_organizacion_topbar = null;
    }
}

$layout_mi_org_club_detail = ($current_page ?? '') === 'organizaciones'
    && (int) ($_GET['club_id'] ?? 0) > 0;
$layout_toolbar_mi_org = null;
if ($layout_mi_org_club_detail) {
    try {
        $clubIdToolbar = (int) $_GET['club_id'];
        $clubToolbar = null;
        if (Auth::isOperativoSoloAsociacion()) {
            $clubToolbar = AsociacionAdminHelper::clubOperativo(
                DB::pdo(),
                (int) ($user['id'] ?? 0),
                (string) ($user['role'] ?? '')
            );
            if ($clubToolbar !== null && (int) ($clubToolbar['id'] ?? 0) !== $clubIdToolbar) {
                $clubToolbar = null;
            }
        } else {
            $stClubToolbar = DB::pdo()->prepare('SELECT id, nombre, logo FROM clubes WHERE id = ? AND estatus = 1 LIMIT 1');
            $stClubToolbar->execute([$clubIdToolbar]);
            $clubToolbar = $stClubToolbar->fetch(PDO::FETCH_ASSOC) ?: null;
        }
        if (is_array($clubToolbar) && $clubToolbar !== []) {
            $nombreToolbar = trim((string) ($clubToolbar['nombre'] ?? ''));
            $logoToolbar = !empty($clubToolbar['logo']) && class_exists('AppHelpers')
                ? AppHelpers::imageUrl((string) $clubToolbar['logo'])
                : null;
            $inicialToolbar = $nombreToolbar !== ''
                ? (function_exists('mb_substr')
                    ? mb_strtoupper(mb_substr($nombreToolbar, 0, 1, 'UTF-8'), 'UTF-8')
                    : strtoupper(substr($nombreToolbar, 0, 1)))
                : '?';
            $layout_toolbar_mi_org = [
                'url' => $logoToolbar,
                'nombre' => $nombreToolbar,
                'inicial' => $inicialToolbar,
            ];
        }
    } catch (Throwable $e) {
        $layout_toolbar_mi_org = null;
    }
}

$layout_asoc_branding = null;
$layout_mostrar_branding_asoc = !empty($layout_operativo_asoc)
    || (!empty($layout_en_flujo_asoc_panel) && Auth::isAdminGeneral());
if ($layout_mostrar_branding_asoc) {
    try {
        $layout_asoc_branding = AsociacionAdminHelper::brandingOperativo(
            DB::pdo(),
            (int) ($user['id'] ?? 0),
            (string) ($user['role'] ?? '')
        );
    } catch (Throwable $e) {
        $layout_asoc_branding = null;
    }
}
$url_panel_asoc_topbar = $dashboard_href('asociacion_panel');
$url_panel_admin_gral_topbar = $dashboard_href('home');
if (Auth::isAdminGeneral() && AsociacionAdminHelper::enContextoAdminAsoc()) {
    $url_panel_asoc_topbar = AsociacionAdminHelper::urlPanelAsociacion();
    $url_panel_admin_gral_topbar = AsociacionAdminHelper::urlPanelAdminGeneral();
}

$fvd_nombre_layout = FvdBranding::nombre();
$header_title = 'Dashboard - ' . htmlspecialchars($fvd_nombre_layout);
$modo_prueba_activo = ($role_original_layout === 'admin_general' && $role_activo_layout !== 'admin_general');
$role_human = [
  'admin_general' => 'Admin General',
  'admin_club' => 'Admin Organización',
  'admin_torneo' => 'Admin Torneo',
  'operador' => 'Operador',
  'usuario' => 'Usuario Común',
];
$role_activo_human = $role_human[$role_activo_layout] ?? $role_activo_layout;
$role_badge_class = [
  'admin_club' => 'bg-primary text-white',
  'admin_torneo' => 'bg-info text-dark',
  'operador' => 'bg-danger text-white',
  'usuario' => 'bg-success text-white',
];
$modo_prueba_badge_class = $role_badge_class[$role_activo_layout] ?? 'bg-warning text-dark';
?>
<!DOCTYPE html>
<html lang="es">
<head>
<?php $header_embedded = true; include_once __DIR__ . '/../../includes/header.php'; ?>
  <base href="<?= htmlspecialchars($layout_public_href) ?>">
  <meta name="description" content="Panel de administración de <?= htmlspecialchars(class_exists('FvdBranding') ? FvdBranding::nombre() : 'FVD') ?> — Gestión de torneos, inscripciones y resultados">
  <?php if (class_exists('FvdBranding', false)): ?>
  <style><?= FvdBranding::inlineCssBlock() ?></style>
  <?php endif; ?>
  <meta name="robots" content="noindex, nofollow">
  <meta name="language" content="es">
  <?php require_once __DIR__ . '/vendor_assets.php'; ?>
  <link href="<?= $layout_asset_href('assets/vendor/bootstrap/css/bootstrap.min.css') ?>" rel="stylesheet">
  <link href="<?= $layout_asset_href('assets/vendor/fontawesome/css/all.min.css') ?>" rel="stylesheet">
  <link href="<?= $layout_asset_href('assets/vendor/sweetalert2/sweetalert2.min.css') ?>" rel="stylesheet">
  <link rel="stylesheet" href="<?= $layout_asset_href('assets/dist/output.css') ?>">
  <link rel="stylesheet" href="<?= $layout_asset_href('assets/dashboard.css') ?>">
  <link rel="stylesheet" href="<?= $layout_asset_href('assets/app-search.css') ?>">
  <link rel="stylesheet" href="<?= $layout_asset_href('assets/css/custom-13inch.css') ?>">
  <link rel="stylesheet" href="<?= $layout_asset_href('assets/css/fvd-dashboard-compact.css') ?>">
  <link rel="stylesheet" href="<?= $layout_asset_href('assets/css/fvd-tokens.css') ?>">
  <link rel="stylesheet" href="<?= $layout_asset_href('assets/css/fvd-identidad.css') ?>">
  <link rel="stylesheet" href="<?= $layout_asset_href('assets/css/fvd-app-page.css') ?>">
  <link rel="stylesheet" href="<?= $layout_asset_href('assets/css/fvd-top-nav.css') ?>">
  <link rel="stylesheet" href="<?= $layout_asset_href('assets/css/fvd-page-chrome.css') ?>">
  <?php if (in_array($current_page ?? '', ['home', 'campeonatos'], true)): ?>
  <link rel="stylesheet" href="<?= $layout_asset_href('assets/css/fvd-dashboard-home-page.css') ?>">
  <?php endif; ?>
  <?php if (($current_page ?? '') === 'organizaciones' && (int) ($_GET['id'] ?? 0) > 0 && empty($_GET['club_id'])): ?>
  <link rel="stylesheet" href="<?= $layout_asset_href('assets/css/fvd-organizacion-page.css') ?>">
  <?php endif; ?>
  <?php if (($current_page ?? '') === 'mi_organizacion'): ?>
  <link rel="stylesheet" href="<?= $layout_asset_href('assets/css/fvd-organizacion-page.css') ?>">
  <?php endif; ?>
  <?php
  $layout_es_listado_fvd = in_array($current_page ?? '', ['clubes_asociados'], true)
      || (($current_page ?? '') === 'clubs' && in_array($_GET['action'] ?? 'list', ['list', 'detail', 'afiliado_detail'], true))
      || (($current_page ?? '') === 'organizaciones'
          && (int) ($_GET['id'] ?? 0) > 0
          && ((int) ($_GET['club_id'] ?? 0) > 0 || (int) ($_GET['entidad_id'] ?? 0) > 0));
  if ($layout_es_listado_fvd):
  ?>
  <link rel="stylesheet" href="<?= $layout_asset_href('assets/css/fvd-listado-page.css') ?>">
  <?php endif; ?>
  <?php if (($current_page ?? '') === 'registrants'): ?>
  <link rel="stylesheet" href="<?= $layout_asset_href('assets/css/registrants-page.css') ?>">
  <?php endif; ?>
  <?php if (($current_page ?? '') === 'importacion_torneo_externo'): ?>
  <link rel="stylesheet" href="<?= $layout_asset_href('assets/css/importacion-torneo-externo-page.css') ?>">
  <?php endif; ?>
  <?php if (($current_page ?? '') === 'torneo_gestion' && ($_GET['action'] ?? '') === 'inscribir_sitio'): ?>
  <link rel="stylesheet" href="<?= $layout_asset_href('assets/css/inscribir-sitio-page.css') ?>">
  <?php endif; ?>
  <?php
  $layout_accion_tg = trim((string) ($_GET['action'] ?? ''));
  $layout_es_reporte_resultados = ($current_page ?? '') === 'torneo_gestion' && in_array($layout_accion_tg, [
      'posiciones', 'resultados_general', 'resultados_por_club', 'resultados_equipos_resumido',
      'resultados_equipos_detallado', 'resultados_reportes', 'podios', 'podios_equipos', 'equipos_detalle',
  ], true);
  if ($layout_es_reporte_resultados):
  ?>
  <link rel="stylesheet" href="<?= $layout_asset_href('assets/css/fvd-reportes-resultados.css') ?>">
  <?php endif; ?>
  <?php include_once __DIR__ . '/analytics-tracker.php'; ?>
</head>
<?php
require_once __DIR__ . '/../../lib/FvdAppPage.php';
$layout_fvd_app_shell = FvdAppPage::shouldApplyGlobalShell(
    (string) ($current_page ?? 'home'),
    trim((string) ($_GET['action'] ?? ''))
);
$is_panel_control_torneos = ($current_page === 'torneo_gestion' && ($_GET['action'] ?? '') === 'panel');
$nav_origin = '';
$from_url = $_GET['from'] ?? $_GET['return_to'] ?? '';
if ($from_url !== '') {
    $decoded = rawurldecode($from_url);
    $safe = false;
    if (strpos($decoded, 'http') !== 0) {
        $safe = true;
    } elseif (isset($_SERVER['HTTP_HOST'])) {
        $host = parse_url($decoded, PHP_URL_HOST);
        $safe = ($host === null || $host === $_SERVER['HTTP_HOST']);
    }
    if ($safe) {
        $nav_origin = htmlspecialchars($decoded, ENT_QUOTES, 'UTF-8');
    }
}
if ($nav_origin === '' && ReportReturnNavigation::isReportView($current_page, $layout_nav_action)) {
    $storedReturn = ReportReturnNavigation::getStoredReturnRelativeUrl();
    $nav_origin = htmlspecialchars($storedReturn !== '' ? $storedReturn : AppHelpers::landingUrl(), ENT_QUOTES, 'UTF-8');
}
$body_page_extra = '';
if ($current_page === 'torneo_gestion') {
    $body_page_extra .= ' page-torneo-gestion';
    $tg_action_layout = trim((string)($_GET['action'] ?? 'index'));
    if ($tg_action_layout === '') {
        $tg_action_layout = 'index';
    }
    if ($tg_action_layout === 'index') {
        $body_page_extra .= ' page-torneo-gestion-index';
    }
    if ($tg_action_layout === 'registrar_resultados' || $tg_action_layout === 'registrar_resultados_v2') {
        $body_page_extra .= ' page-registrar-resultados';
    }
    if ($tg_action_layout === 'inscribir_sitio') {
        $body_page_extra .= ' page-inscribir-sitio';
    }
}
if ($current_page === 'estadisticas_torneos') {
    $body_page_extra .= ' page-estadisticas-torneos';
}
if ($current_page === 'registrants') {
    $body_page_extra .= ' page-registrants';
}
if ($current_page === 'home') {
    $body_page_extra .= ' page-dashboard-home';
}
if ($current_page === 'importacion_torneo_externo') {
    $body_page_extra .= ' page-importacion-torneo-externo';
}
if ($current_page === 'organizaciones' && (int) ($_GET['id'] ?? 0) > 0 && empty($_GET['club_id'])) {
    $body_page_extra .= ' page-organizacion-detalle';
}
if (!empty($layout_mi_org_club_detail)) {
    $body_page_extra .= ' page-mi-org-club-detail';
}
if ($current_page === 'mi_organizacion') {
    $body_page_extra .= ' page-mi-organizacion';
}
if (($current_page ?? '') === 'asociacion_panel' && ($user['role'] ?? '') === 'admin_general') {
    $body_page_extra .= ' page-admin-asoc-panel';
}
if ($layout_es_listado_fvd ?? false) {
    $body_page_extra .= ' page-fvd-listado';
}
if ($layout_fvd_app_shell) {
    $body_page_extra .= ' page-fvd-app-shell';
}
if (!empty($layout_operativo_asoc)) {
    $body_page_extra .= ' page-asoc-operativo';
}
if (($current_page ?? '') === 'fvd_guia_ui') {
    $body_page_extra .= ' page-fvd-guia-ui';
}
$layout_skip_volver = ($current_page ?? '') === 'asociacion_panel'
    || ($layout_en_flujo_asoc_panel && AsociacionAdminHelper::paginaUsaContextoAdminAsoc($current_page))
    || ($current_page ?? '') === 'asociacion/afiliar_atleta'
    || (($current_page ?? '') === 'organizaciones'
        && (int) ($_GET['club_id'] ?? 0) > 0
        && $layout_operativo_asoc)
    || (($current_page ?? '') === 'organizaciones'
        && (int) ($_GET['id'] ?? 0) > 0
        && (int) ($_GET['club_id'] ?? 0) === 0
        && (int) ($_GET['entidad_id'] ?? 0) === 0
        && Auth::isAdminGeneral())
    || (($current_page ?? '') === 'mi_organizacion' && Auth::isAdminGeneral())
    || (($current_page ?? '') === 'torneo_gestion' && in_array(($_GET['action'] ?? ''), [
        'inscribir_sitio',
        'inscripciones',
        'registrar_resultados',
        'registrar_resultados_v2',
        'cuadricula',
        'hojas_anotacion',
    ], true));
?>
<body class="bg-light fvd-dashboard-compact layout-no-sidebar<?= !empty($layout_show_top_nav) ? ' layout-top-nav' : '' ?><?= $is_panel_control_torneos ? ' page-panel-control-torneos' : '' ?><?= htmlspecialchars($body_page_extra, ENT_QUOTES, 'UTF-8') ?>"<?= $nav_origin !== '' ? ' data-nav-origin="' . $nav_origin . '"' : '' ?><?= !empty($layout_skip_volver) ? ' data-skip-volver="1"' : '' ?>>
  <!-- Contenedor para notificaciones toast (Push + tarjeta visual) -->
  <div id="notification-container" aria-live="polite"></div>

  <!-- Mensajes flash (éxito/error) superpuestos, no desplazan el contenido -->
  <div id="app-flash-messages" class="app-flash-messages" aria-live="polite">
    <?php
    $flash_success = $_SESSION['success'] ?? $_SESSION['success_message'] ?? null;
    $flash_error   = $_SESSION['error'] ?? $_SESSION['error_message'] ?? null;
    $flash_warning = $_SESSION['warning'] ?? $_SESSION['warning_message'] ?? null;
    $flash_info    = $_SESSION['info'] ?? $_SESSION['info_message'] ?? null;
    if ($flash_success) { unset($_SESSION['success'], $_SESSION['success_message']); ?>
    <div class="alert alert-success alert-dismissible fade show app-flash-item" role="alert">
      <?= htmlspecialchars($flash_success) ?>
      <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
    </div>
    <?php }
    if ($flash_error) { unset($_SESSION['error'], $_SESSION['error_message']); ?>
    <div class="alert alert-danger alert-dismissible fade show app-flash-item" role="alert">
      <?= htmlspecialchars($flash_error) ?>
      <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
    </div>
    <?php }
    if ($flash_warning) { unset($_SESSION['warning'], $_SESSION['warning_message']); ?>
    <div class="alert alert-warning alert-dismissible fade show app-flash-item" role="alert">
      <?= htmlspecialchars($flash_warning) ?>
      <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
    </div>
    <?php }
    if ($flash_info) { unset($_SESSION['info'], $_SESSION['info_message']); ?>
    <div class="alert alert-info alert-dismissible fade show app-flash-item" role="alert">
      <?= htmlspecialchars($flash_info) ?>
      <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
    </div>
    <?php } ?>
  </div>

  <div class="d-flex fvd-app-shell" id="wrapper">

    <!-- Contenido principal -->
    <div id="page-content-wrapper" class="flex-grow-1" style="min-width:0; width:100%;">
      <!-- Topbar -->
      <nav class="navbar navbar-expand-lg fvd-app-topbar border-bottom shadow-sm">
        <div class="container-fluid">
          
          <div class="navbar-nav me-auto d-flex align-items-center">
            <?php
            $topbar_logo_src = FvdBranding::logoHref($layout_logo_href);
            $topbar_nombre = htmlspecialchars($fvd_nombre_layout);
            ?>
            <img src="<?= htmlspecialchars($topbar_logo_src) ?>" alt="<?= $topbar_nombre ?>" height="32" class="me-2 fvd-topbar-logo" style="object-fit: contain; width: auto; max-height: 32px;">
            <h5 class="mb-0 text-white d-none d-md-block fvd-topbar-fvd-name"><?= $topbar_nombre ?></h5>
            <h6 class="mb-0 text-white d-md-none fvd-topbar-fvd-name"><?= strlen($topbar_nombre) > 20 ? 'Dashboard' : $topbar_nombre ?></h6>
            <?php if (!empty($layout_asoc_branding) && is_array($layout_asoc_branding)): ?>
            <span class="fvd-topbar-asoc-sep d-none d-sm-inline" aria-hidden="true"></span>
            <div class="fvd-topbar-asoc-brand d-flex align-items-center ms-2 ms-sm-3" title="<?= htmlspecialchars((string) ($layout_asoc_branding['nombre'] ?? '')) ?>">
                <?php if (!empty($layout_asoc_branding['logo_url'])): ?>
                    <img src="<?= htmlspecialchars((string) $layout_asoc_branding['logo_url']) ?>"
                         alt="<?= htmlspecialchars((string) ($layout_asoc_branding['nombre'] ?? 'Asociación')) ?>"
                         class="fvd-topbar-asoc-logo me-2"
                         height="36">
                <?php else: ?>
                    <span class="fvd-topbar-asoc-logo fvd-topbar-asoc-logo--placeholder me-2" aria-hidden="true"><?= htmlspecialchars((string) ($layout_asoc_branding['inicial'] ?? '?')) ?></span>
                <?php endif; ?>
                <span class="fvd-topbar-asoc-name mb-0 text-white fw-semibold"><?= htmlspecialchars((string) ($layout_asoc_branding['nombre'] ?? '')) ?></span>
            </div>
            <?php endif; ?>
            <?php if (!empty($layout_show_panel_control_asoc)): ?>
            <?php
            $on_asoc_panel = ($current_page ?? '') === 'asociacion_panel';
            $admin_asoc_ctx = Auth::isAdminGeneral() && AsociacionAdminHelper::enContextoAdminAsoc();
            ?>
            <a href="<?= htmlspecialchars($url_panel_asoc_topbar) ?>" class="btn btn-sm ms-2 ms-md-3 <?= $on_asoc_panel ? 'btn-light text-dark' : 'btn-primary' ?>"<?= $on_asoc_panel ? ' aria-current="page"' : '' ?>>
              <i class="fas fa-home me-1"></i><span>Panel de control</span>
            </a>
            <?php if ($admin_asoc_ctx): ?>
            <?php $on_home_admin = ($current_page ?? '') === 'home'; ?>
            <a href="<?= htmlspecialchars($url_panel_admin_gral_topbar) ?>" class="btn btn-sm btn-outline-light ms-2 ms-md-2<?= $on_home_admin ? ' active' : '' ?>" title="Salir del panel de la asociación">
              <i class="fas fa-arrow-left me-1"></i><span class="d-none d-md-inline">Regresar panel admin gral</span><span class="d-inline d-md-none">Admin gral</span>
            </a>
            <?php endif; ?>
            <?php elseif (($user['role'] ?? '') === 'admin_general'): ?>
            <?php $on_home = ($current_page ?? '') === 'home'; ?>
            <a href="<?= htmlspecialchars($dashboard_href('home')) ?>" class="btn btn-sm ms-2 ms-md-3 <?= $on_home ? 'btn-light text-dark' : 'btn-primary' ?>"<?= $on_home ? ' aria-current="page"' : '' ?>>
              <i class="fas fa-home me-1"></i><span>Panel admin gral</span>
            </a>
            <?php elseif (!empty($show_link_panel_asociacion)): ?>
            <a href="<?= htmlspecialchars($dashboard_href('asociacion_panel')) ?>" class="btn btn-sm btn-outline-primary ms-2 ms-md-3">
              <i class="fas fa-city me-1"></i><span class="d-none d-sm-inline">Panel</span> asociación
            </a>
            <?php else: ?>
            <?php $on_home = ($current_page ?? '') === 'home'; ?>
            <a href="<?= htmlspecialchars($dashboard_href('home')) ?>" class="btn btn-sm ms-2 ms-md-3 <?= $on_home ? 'btn-light text-dark' : 'btn-primary' ?>"<?= $on_home ? ' aria-current="page"' : '' ?>>
              <i class="fas fa-home me-1"></i><span>Panel de control</span>
            </a>
            <?php endif; ?>
          </div>
          
          <div class="d-flex align-items-center">
            <?php if (false): ?>
            <!-- Indicador de Solicitudes Pendientes (FVD: deshabilitado) -->
            <div class="me-3">
              <a href="<?= htmlspecialchars($dashboard_href('affiliate_requests')) ?>" class="btn btn-warning position-relative" title="Solicitudes de Afiliación Pendientes">
                <i class="fas fa-user-clock"></i>
                <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger">
                  <?= $solicitudes_pendientes ?>
                  <span class="visually-hidden">solicitudes pendientes</span>
                </span>
              </a>
            </div>
            <?php endif; ?>
            
            <?php if ($is_admin_general_base && ! $layout_torneos_solo): ?>
            <a href="<?= htmlspecialchars($dashboard_href('estadisticas_web')) ?>" class="btn btn-outline-secondary fvd-topbar-chip me-2<?= ($current_page ?? '') === 'estadisticas_web' ? ' active' : '' ?>" title="Estadísticas web (Umami)">
              <i class="fas fa-chart-line"></i>
              <span class="d-none d-xl-inline ms-1">Estadísticas</span>
            </a>
            <?php endif; ?>

            <!-- Campanita: notificaciones web pendientes -->
            <a href="<?= htmlspecialchars($dashboard_href('user_notificaciones')) ?>" class="btn btn-outline-secondary fvd-topbar-chip fvd-topbar-chip--notify position-relative me-2" id="campana-link" title="Notificaciones">
              <i class="fas fa-bell"></i>
              <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger" id="campana-badge" style="display: none;">0</span>
            </a>

            <?php if ($modo_prueba_activo): ?>
            <span class="badge <?= htmlspecialchars($modo_prueba_badge_class) ?> me-2" title="Estás simulando permisos de otro perfil">
              <i class="fas fa-vial me-1"></i>MODO PRUEBA: Actuando como <?= htmlspecialchars($role_activo_human) ?>
            </span>
            <?php endif; ?>
            
            <?php if (in_array($user['role'] ?? '', ['admin_club', 'admin_general', 'admin_torneo'], true)): ?>
            <?php if ($url_mi_organizacion_topbar): ?>
            <a href="<?= htmlspecialchars($url_mi_organizacion_topbar) ?>" class="btn btn-outline-primary fvd-topbar-chip fvd-topbar-chip--org me-2<?= $url_mi_organizacion_topbar_active ? ' active' : '' ?>" title="Mi organización">
              <i class="fas fa-building me-1"></i>
              <span class="d-none d-md-inline">Mi organización</span>
            </a>
            <?php else: ?>
            <button type="button" class="btn btn-outline-primary fvd-topbar-chip fvd-topbar-chip--org me-2" disabled aria-disabled="true" title="Mi organización (no disponible)">
              <i class="fas fa-building me-1"></i>
              <span class="d-none d-md-inline">Mi organización</span>
            </button>
            <?php endif; ?>
            <?php endif; ?>
            
            <?php include __DIR__ . '/user_menu_dropdown.php'; ?>
          </div>
        </div>
      </nav>

      <?php if ($actas_pendientes_count > 0 && in_array($user['role'], ['admin_club', 'admin_general', 'admin_torneo'], true)): ?>
      <!-- Banner de alerta: actas pendientes de validación -->
      <div class="alert alert-warning alert-dismissible fade show rounded-0 mb-0 border-0 border-bottom border-warning" role="alert">
        <div class="container-fluid d-flex align-items-center justify-content-between flex-wrap gap-2">
          <span><i class="fas fa-exclamation-triangle me-2"></i><strong>Atención:</strong> Tienes actas de mesa esperando validación visual.</span>
          <a href="<?= htmlspecialchars($dashboard_href('torneo_gestion', ['action' => 'verificar_actas_index'])) ?>" class="btn btn-warning btn-sm">
            <i class="fas fa-qrcode me-1"></i>Abrir Verificador
          </a>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
      </div>
      <?php endif; ?>

      <!-- Contenido dinámico -->
      <main class="container-fluid fvd-main-scroll max-w-full">
        <div class="fvd-page-chrome">
          <?php if ($current_page !== 'home' && empty($layout_skip_volver)): ?>
          <div id="global-volver-container"></div>
          <?php endif; ?>
          <?php include __DIR__ . '/layout_page_toolbar.php'; ?>
        </div>
        <div class="fvd-page-body">
        <?php
        $content = __DIR__ . "/../../modules/$current_page.php";
        $action_get = $_GET['action'] ?? '';
        try {
          ob_start();
          if (file_exists($content)) {
            include $content;
          } else {
            if (function_exists('error_log')) {
              error_log("layout: Página no reconocida page=" . ($current_page ?: '(vacío)') . ", 404.");
            }
            include __DIR__ . "/../../modules/404.php";
          }
          $main_output = ob_get_clean();
          // Si el módulo hizo exit() (p. ej. redirect que falló por headers ya enviados), el buffer puede estar vacío
          if ($main_output === '' || $main_output === false) {
            if ($current_page === 'torneo_gestion' && $action_get === 'inscribir_sitio') {
              $torneo_id = (int)($_GET['torneo_id'] ?? 0);
              $panel_url = (function_exists('dashboard_href') && is_callable($dashboard_href))
                ? $dashboard_href('torneo_gestion', $torneo_id > 0 ? ['action' => 'panel', 'torneo_id' => $torneo_id] : ['action' => 'index'])
                : 'index.php?page=torneo_gestion&action=index';
              echo '<div class="alert alert-warning mx-3"><strong>No se pudo cargar el formulario de Inscripción en sitio.</strong> ';
              echo 'Compruebe que ha seleccionado un torneo y que tiene permisos. ';
              echo '<a href="' . htmlspecialchars($panel_url) . '" class="alert-link">Volver al panel de torneos</a>.</div>';
            } else {
              echo '<div class="alert alert-info mx-3">Contenido no disponible. <a href="' . htmlspecialchars($dashboard_href('home')) . '">Ir a Estadísticas</a>.</div>';
            }
          } else {
            echo $main_output;
          }
        } catch (Throwable $e) {
          if (ob_get_level()) ob_end_clean();
          error_log("layout: Error en página '{$current_page}': " . $e->getMessage() . " en " . $e->getFile() . ":" . $e->getLine());
          echo '<div class="alert alert-danger mx-3"><strong>Error al cargar la página.</strong> ';
          echo (defined('APP_DEBUG') && APP_DEBUG) ? htmlspecialchars($e->getMessage()) : 'Revisa el log del servidor o contacta al administrador.';
          echo '</div>';
        }
        ?>
        </div>
      </main>
    </div>
  </div>

  <!-- Bootstrap JS (una sola carga; footer.php no lo repite si $layout_already_loaded_bootstrap está definido) -->
  <script src="<?= $layout_asset_href('assets/vendor/bootstrap/js/bootstrap.bundle.min.js') ?>" defer></script>
  <script src="<?= $layout_asset_href('assets/vendor/sweetalert2/sweetalert2.min.js') ?>" defer></script>
  <?php
$app_base_for_js = $layout_asset_base;
if (str_ends_with($app_base_for_js, '/public')) {
    $app_base_for_js = rtrim(substr($app_base_for_js, 0, -7), '/');
} else {
    $app_base_for_js = rtrim($app_base_for_js, '/');
}
?>
  <script>window.APP_BASE_URL = '<?= htmlspecialchars($app_base_for_js) ?>'; window.APP_PUBLIC_BASE = '<?= htmlspecialchars(rtrim($layout_asset_base, '/')) ?>'; window.notifAjaxUrl = '<?= htmlspecialchars($layout_asset_base . "/notificaciones_ajax.php") ?>';</script>

  <?php
  $pages_needing_image_preview = ['mi_organizacion', 'admin_org', 'tournaments', 'tournament_admin', 'users', 'users/profile', 'clubs', 'clubes_asociados', 'admin_clubs', 'directorio_clubes'];
  $action = $_GET['action'] ?? '';
  $needs_image_preview = in_array($current_page, $pages_needing_image_preview)
    || str_starts_with($current_page, 'users/')
    || ($current_page === 'torneo_gestion' && in_array($action, ['galeria_fotos', 'index']));
  if ($needs_image_preview): ?>
  <script src="<?= $layout_asset_href('assets/image-preview.js') ?>" defer></script>
  <?php endif; ?>
  <script src="<?= $layout_asset_href('assets/notifications-toast.js') ?>" defer></script>
  <script src="<?= $layout_asset_href('assets/breadcrumb-back.js') ?>" defer></script>
  <script src="<?= $layout_asset_href('assets/single-tab-enforcer.js') ?>" defer></script>
  <script src="<?= $layout_asset_href('assets/app-search.js') ?>" defer></script>
  <script src="<?= $layout_asset_href('assets/dashboard-init.js') ?>" defer></script>
  <?php if ($current_page === 'registrants'): ?>
  <script src="<?= $layout_asset_href('assets/registrants-inscripciones.js') ?>" defer></script>
  <?php endif; ?>
<?php
$layout_asset_base = $layout_asset_base ?? '';
$layout_already_loaded_bootstrap = true; // Evitar doble carga de Bootstrap (rompe dropdown del usuario)
include_once __DIR__ . '/../../includes/footer.php';
