<?php

declare(strict_types=1);

if (!defined('APP_BOOTSTRAPPED')) {
    require_once __DIR__ . '/../../../config/bootstrap.php';
}
require_once __DIR__ . '/../../../config/auth.php';
require_once __DIR__ . '/../../../config/db.php';
require_once __DIR__ . '/../../../config/csrf.php';
require_once __DIR__ . '/../../../lib/AsociacionAdminHelper.php';
require_once __DIR__ . '/../../../lib/FvdAfiliacionAtletaService.php';
require_once __DIR__ . '/../../../lib/EntidadFvdCatalogo.php';
require_once __DIR__ . '/../../../lib/FvdDelegadoReporteService.php';
require_once __DIR__ . '/../../../lib/FvdMovimientoTorneoHelper.php';
require_once __DIR__ . '/../../../lib/app_helpers.php';
require_once __DIR__ . '/../../../lib/FvdAdminGate.php';

$pageGate = trim((string) ($_GET['page'] ?? 'asociacion/reportes'));
FvdAdminGate::rejectPageIfDisabled($pageGate);

Auth::requireRole(['admin_general', 'admin_torneo', 'admin_club']);

if (!AsociacionAdminHelper::usuarioTieneAccesoModulosAsociacion()) {
    http_response_code(403);
    echo '<div class="alert alert-danger m-4">Acceso restringido al administrador de asociación.</div>';
    exit;
}

$pdo = DB::pdo();
$club = AsociacionAdminHelper::clubReporteAsociacion($pdo);
if ($club === null) {
    if (class_exists('Auth', false) && Auth::isOperativoSoloAsociacion()) {
        echo '<div class="alert alert-warning m-4">No se encontró la asociación activa de su usuario. Contacte al administrador FVD.</div>';
        exit;
    }
    echo '<div class="alert alert-warning m-4">Seleccione una asociación desde el <a href="'
        . htmlspecialchars(AppHelpers::dashboard('clubs')) . '">listado de asociaciones</a>.</div>';
    exit;
}
if (class_exists('Auth', false) && Auth::isOperativoSoloAsociacion()) {
    $clubIdGet = (int) ($_GET['club_id'] ?? 0);
    if ($clubIdGet > 0 && $clubIdGet !== (int) ($club['id'] ?? 0)) {
        http_response_code(403);
        echo '<div class="alert alert-danger m-4">Acceso restringido a su asociación activa.</div>';
        exit;
    }
}

$torneoId = (int) ($_GET['torneo_id'] ?? 0);
if ($torneoId < 1) {
    $torneoId = (int) (FvdMovimientoTorneoHelper::torneoActivoId($pdo) ?? 0);
}
$clubId = (int) ($club['id'] ?? 0);
if (class_exists('Auth', false) && Auth::isAdminGeneral() && $clubId > 0) {
    AsociacionAdminHelper::syncAdminAsocClubContext($pdo);
}
$esAdmin = class_exists('Auth', false) && Auth::isAdminGeneral();
$clubContextId = (int) ($_GET['club_context_id'] ?? $_GET['club_id'] ?? 0);
if ($clubContextId < 1) {
    $clubContextId = $clubId;
}
$clubAcceso = FvdAfiliacionAtletaService::resolverClubContexto($pdo, $club, $clubContextId);
if ($clubAcceso !== null && $clubContextId < 1) {
    $clubContextId = (int) ($clubAcceso['id'] ?? 0);
}
$clubesOrganizacion = [];
if ($esAdmin) {
    // Admin general en panel asoc: no filtrar por código de organización.
    $clubesOrganizacion = AsociacionAdminHelper::listarClubesActivosParaPanelAdminGral($pdo);
}
$q = trim((string) ($_GET['q'] ?? ''));
$filtro = trim((string) ($_GET['filtro'] ?? 'todos'));
$pagina = max(1, (int) ($_GET['p'] ?? 1));
$porPagina = 10;

$urlPanel = AsociacionAdminHelper::urlPanelAsociacion(array_filter(['torneo_id' => $torneoId ?: null]));
$cssFvd = AppHelpers::assetVersion('assets/css/fvd-afiliacion-forms.css');
$csrf = CSRF::token();

/**
 * @param list<array<string, mixed>> $rows
 * @return array{items: list<array<string, mixed>>, total: int, paginas: int, pagina: int}
 */
function fvd_reporte_paginar(array $rows, int $pagina, int $porPagina): array
{
    $total = count($rows);
    $paginas = max(1, (int) ceil($total / $porPagina));
    $pagina = min($pagina, $paginas);
    $offset = ($pagina - 1) * $porPagina;

    return [
        'items' => array_slice($rows, $offset, $porPagina),
        'total' => $total,
        'paginas' => $paginas,
        'pagina' => $pagina,
    ];
}

function fvd_reporte_url(string $page, array $extra = []): string
{
    global $torneoId;
    $q = $extra;
    if ($torneoId > 0) {
        $q['torneo_id'] = $torneoId;
    }

    return AppHelpers::dashboard($page, AsociacionAdminHelper::paramsAdminAsoc($q));
}

/** Campos ocultos GET para conservar torneo y club (admin asoc). */
function fvd_reporte_hidden_contexto(): void
{
    global $torneoId, $clubId;
    if ($torneoId > 0) {
        echo '<input type="hidden" name="torneo_id" value="' . (int) $torneoId . '">';
    }
    if ($clubId > 0 && class_exists('Auth', false) && Auth::isAdminGeneral()) {
        echo '<input type="hidden" name="club_id" value="' . (int) $clubId . '">';
    }
}

function fvd_reporte_pager_html(string $page, int $pagina, int $paginas, string $q, string $filtro): string
{
    if ($paginas <= 1) {
        return '';
    }
    $base = ['q' => $q, 'filtro' => $filtro];
    $html = '<nav class="fvd-reporte-pager" aria-label="Paginación"><ul class="pagination pagination-sm mb-0">';
    for ($p = 1; $p <= $paginas; $p++) {
        if ($p > 12 && $p < $paginas - 1 && abs($p - $pagina) > 2) {
            if ($p === 2 || $p === $paginas - 1) {
                $html .= '<li class="page-item disabled"><span class="page-link">…</span></li>';
            }
            continue;
        }
        $active = $p === $pagina ? ' active' : '';
        $html .= '<li class="page-item' . $active . '"><a class="page-link" href="'
            . htmlspecialchars(fvd_reporte_url($page, $base + ['p' => $p])) . '">' . $p . '</a></li>';
    }
    $html .= '</ul></nav>';

    return $html;
}

/**
 * Separa filas entre disponibles (izquierda) y en movimiento (derecha).
 *
 * @param list<array<string, mixed>> $filas
 * @return array{disponibles: list<array<string, mixed>>, movimiento: list<array<string, mixed>>}
 */
function fvd_reporte_partir_filas_movimiento(array $filas, string $modo, int $clubId = 0): array
{
    $disp = [];
    $mov = [];
    foreach ($filas as $r) {
        $enMov = FvdDelegadoReporteService::filaEnColumnaMovimiento($r, $modo, $clubId);
        if ($enMov) {
            $mov[] = $r;
        } else {
            $disp[] = $r;
        }
    }

    return ['disponibles' => $disp, 'movimiento' => $mov];
}
