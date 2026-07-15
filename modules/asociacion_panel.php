<?php
/**
 * Panel operativo — Administración de asociación (delegado / admin club).
 * Vista ancho completo. Solo solicitudes, inscripciones y consulta (sin crear entidades ni gestionar torneo).
 */
if (!defined('APP_BOOTSTRAPPED')) {
    require_once __DIR__ . '/../config/bootstrap.php';
}
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../lib/AsociacionAdminHelper.php';
require_once __DIR__ . '/../lib/app_helpers.php';
require_once __DIR__ . '/../lib/FvdConfig.php';
require_once __DIR__ . '/../lib/FvdAdminGate.php';

FvdAdminGate::rejectPageIfDisabled('asociacion_panel');

if (!Auth::user()) {
    header('Location: ' . AppHelpers::url('login.php'));
    exit;
}

$pdo = DB::pdo();
$uid = Auth::id();
$user = Auth::user();
$role = (string) ($user['role'] ?? '');
$isAdminGeneralPanel = Auth::isAdminGeneral();

$club = AsociacionAdminHelper::clubOperativo($pdo, $uid, $role);
$esOperativoAcotado = Auth::isOperativoSoloAsociacion();

if ($club === null) {
    if ($isAdminGeneralPanel) {
        // Admin general: listar todas las asociaciones activas (sin filtrar por cod_org).
        $clubesSidebar = AsociacionAdminHelper::listarClubesActivosParaPanelAdminGral($pdo);
        if ($clubesSidebar === []) {
            ?>
            <link rel="stylesheet" href="<?= htmlspecialchars(AppHelpers::assetVersion('assets/css/asociacion-panel-operativo.css')) ?>">
            <div class="asoc-admin-gral-shell">
                <div class="asoc-admin-gral-shell__main">
                    <div class="container-fluid py-4">
                        <div class="alert alert-warning mb-0">
                            <i class="fas fa-info-circle me-2"></i>No hay asociaciones activas registradas.
                        </div>
                    </div>
                </div>
                <aside class="asoc-admin-gral-shell__rail" aria-label="Asociaciones">
                    <div class="asoc-admin-gral-rail__head">
                        <span class="asoc-admin-gral-rail__title">Asociaciones</span>
                    </div>
                    <nav class="asoc-admin-gral-rail__nav">
                        <p class="asoc-admin-gral-rail__empty">Sin registros</p>
                    </nav>
                </aside>
            </div>
            <?php
            return;
        }
        $redirParams = ['club_id' => (int) $clubesSidebar[0]['id']];
        foreach (['torneo_id', 'torneo_nuevo'] as $keepKey) {
            if (isset($_GET[$keepKey]) && (string) $_GET[$keepKey] !== '') {
                $redirParams[$keepKey] = $_GET[$keepKey];
            }
        }
        if (!headers_sent()) {
            header('Location: ' . AppHelpers::dashboardAsociacionPanel($redirParams));
            exit;
        }
        echo '<meta http-equiv="refresh" content="0;url=' . htmlspecialchars(AppHelpers::dashboardAsociacionPanel($redirParams)) . '">';
        return;
    }
    echo '<div class="alert alert-warning m-4"><i class="fas fa-info-circle me-2"></i>'
        . 'Esta pantalla es para el administrador de asociación: debe ser <strong>delegado</strong> del club en la ficha del club, '
        . 'o usuario <strong>admin club</strong> con club asignado (por <code>club_id</code>, <code>admin_club_id</code> en el club o entidad del usuario).'
        . '</div>';
    return;
}

if ($isAdminGeneralPanel) {
    // Admin general: no validar códigos de organización; solo club activo.
    $clubesSidebar = AsociacionAdminHelper::listarClubesActivosParaPanelAdminGral($pdo);
    if (!AsociacionAdminHelper::clubActivoExiste($pdo, (int) ($club['id'] ?? 0))) {
        echo '<div class="alert alert-danger m-4">La asociación seleccionada no está activa o no existe.</div>';
        return;
    }
}

$entidadNombre = trim((string) ($club['entidad_nombre'] ?? ''));
$clubNombre = trim((string) ($club['nombre'] ?? 'Asociación'));
$cid = (int) ($club['id'] ?? 0);
if ($isAdminGeneralPanel && $cid > 0) {
    AsociacionAdminHelper::syncAdminAsocClubContext($pdo);
}
$entidadId = (int) ($club['entidad'] ?? 0);
$orgClub = (int) ($club['organizacion_id'] ?? 0);
$orgFvd = class_exists('FvdConfig') ? (int) FvdConfig::ORGANIZACION_ID : 1;
if ($isAdminGeneralPanel) {
    $delegadoNombre = trim((string) ($club['delegado'] ?? ''));
    if ($delegadoNombre === '') {
        $delegadoNombre = 'Sin delegado asignado';
    }
} else {
    $delegadoNombre = trim((string) ($user['nombre'] ?? $user['username'] ?? 'Usuario'));
}

$truncLabel = static function (string $s, int $max = 42): string {
    if (function_exists('mb_strimwidth')) {
        return mb_strimwidth($s, 0, $max, '…', 'UTF-8');
    }
    return strlen($s) <= $max ? $s : (substr($s, 0, $max - 1) . '…');
};
$upperLabel = static function (string $s): string {
    return function_exists('mb_strtoupper') ? mb_strtoupper($s, 'UTF-8') : strtoupper($s);
};
$normalizeLabel = static function (string $s): string {
    $t = trim(preg_replace('/\s+/u', ' ', $s) ?? $s);
    return $t;
};
$clubNombreDisplay = $upperLabel($normalizeLabel($clubNombre));
$entidadDisplay = $normalizeLabel($entidadNombre);

$torneoHighlight = (int) ($_GET['torneo_nuevo'] ?? 0);

$clubLogo = !empty($club['logo']) ? AppHelpers::imageUrl((string) $club['logo']) : '';

$periodoLectivo = AsociacionAdminHelper::periodoLectivoUltimo();
$torneosConsulta = AsociacionAdminHelper::listarTorneosPeriodoLectivo($pdo, $orgFvd, null, 200);

$torneoPreferidoGet = isset($_GET['torneo_id']) ? (int) $_GET['torneo_id'] : 0;
$torneoPanelId = AsociacionAdminHelper::resolverTorneoPanelAsociacion(
    $pdo,
    $club,
    $orgFvd,
    $torneoPreferidoGet
);
if ($torneoHighlight > 0 && !AsociacionAdminHelper::torneoEsEventoNacional($pdo, $torneoHighlight)
    && AsociacionAdminHelper::usuarioPuedeVerTorneo($pdo, $torneoHighlight, $club)) {
    $torneoPanelId = $torneoHighlight;
}

$torneoCtx = null;
$modalidadTorneo = 1;
foreach ($torneosConsulta as $tx) {
    if ((int) $tx['id'] === $torneoPanelId) {
        $torneoCtx = $tx;
        $modalidadTorneo = (int) ($tx['modalidad'] ?? 1);
        break;
    }
}
if ($torneoCtx === null && $torneoPanelId > 0) {
    $stTorCtx = $pdo->prepare('SELECT nombre, modalidad FROM tournaments WHERE id = ? LIMIT 1');
    $stTorCtx->execute([$torneoPanelId]);
    $torneoCtx = $stTorCtx->fetch(PDO::FETCH_ASSOC) ?: null;
    if ($torneoCtx !== null) {
        $modalidadTorneo = (int) ($torneoCtx['modalidad'] ?? 1);
    }
}

$urlTorneo = static function (string $action, array $extra = []) use ($torneoPanelId, $isAdminGeneralPanel, $cid): string {
    if ($torneoPanelId <= 0) {
        return '#';
    }
    $q = ['action' => $action, 'torneo_id' => $torneoPanelId] + $extra;
    if ($isAdminGeneralPanel && $cid > 0) {
        $q['club_id'] = $cid;
    }

    return AppHelpers::dashboard('torneo_gestion', $q);
};

$urlVerTorneo = $torneoPanelId > 0
    ? AppHelpers::dashboard('asociacion/torneo_ver', array_filter([
        'torneo_id' => $torneoPanelId,
        'club_id' => $isAdminGeneralPanel && $cid > 0 ? $cid : null,
    ]))
    : '#';
$urlInscripciones = $urlTorneo('inscripciones');
$urlInscribirSitio = $urlTorneo('inscribir_sitio');
$urlInscribirEquipo = $urlTorneo('inscribir_equipo_sitio');
$urlCarnetQr = $torneoPanelId > 0
    ? AppHelpers::dashboard('tournament_admin', array_filter([
        'torneo_id' => $torneoPanelId,
        'action' => 'generar_qr',
        'club_id' => $isAdminGeneralPanel && $cid > 0 ? $cid : null,
    ]))
    : '#';

$sinTorneo = $torneoPanelId <= 0
    || !AsociacionAdminHelper::usuarioPuedeVerTorneo($pdo, $torneoPanelId, $club);
$urlFinanzas = $torneoPanelId > 0
    ? AppHelpers::dashboard('finanzas/resumen_asociacion', array_filter([
        'torneo_id' => $torneoPanelId,
        'club_id' => $isAdminGeneralPanel && $cid > 0 ? $cid : null,
    ]))
    : AppHelpers::dashboard('finanzas/resumen_asociacion', array_filter([
        'club_id' => $isAdminGeneralPanel && $cid > 0 ? $cid : null,
    ]));
$urlConsultarTorneos = AppHelpers::dashboard('finanzas/consultar_torneos', array_filter([
    'club_id' => $isAdminGeneralPanel && $cid > 0 ? $cid : null,
]));
$panelError = trim((string) ($_GET['error'] ?? ''));

$urlAsoc = static function (string $page, array $extra = []) use ($torneoPanelId, $isAdminGeneralPanel, $cid): string {
    $q = $extra;
    if ($torneoPanelId > 0 && !isset($q['torneo_id'])) {
        $q['torneo_id'] = $torneoPanelId;
    }
    if ($isAdminGeneralPanel && $cid > 0 && !isset($q['club_id'])) {
        $q['club_id'] = $cid;
    }

    return AppHelpers::dashboard($page, $q);
};

$panelQs = static function (array $extra = []) use ($torneoPanelId, $torneoHighlight, $isAdminGeneralPanel, $cid): array {
    $q = $extra;
    if ($isAdminGeneralPanel && $cid > 0) {
        $q['club_id'] = $cid;
    }
    if ($torneoPanelId > 0) {
        $q['torneo_id'] = $torneoPanelId;
    }
    if ($torneoHighlight > 0) {
        $q['torneo_nuevo'] = $torneoHighlight;
    }
    return $q;
};

$listaContexto = $torneosConsulta;
$urlInscripcionPrincipal = $modalidadTorneo === 3
    ? $urlInscribirEquipo
    : $urlInscribirSitio;
$btnTorneoOff = $sinTorneo ? ' asoc-po-btn--disabled' : '';

if ($isAdminGeneralPanel) {
    include __DIR__ . '/asociacion/views/_admin_asoc_layout.php';
} else {
    include __DIR__ . '/asociacion/views/_panel_operativo_body.php';
}

