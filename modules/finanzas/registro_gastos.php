<?php

declare(strict_types=1);

/**
 * Registro de egresos operativos del torneo (independiente del reporte de resultados).
 */

if (!defined('APP_BOOTSTRAPPED')) {
    require_once __DIR__ . '/../../config/bootstrap.php';
}
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../config/csrf.php';
require_once __DIR__ . '/../../lib/FvdConfig.php';
require_once __DIR__ . '/../../lib/app_helpers.php';
require_once __DIR__ . '/../../lib/FinanzasAsociacionData.php';
require_once __DIR__ . '/../../lib/FvdMovimientoTorneoHelper.php';
require_once __DIR__ . '/../../lib/GastosTorneoService.php';
require_once __DIR__ . '/../../lib/FvdAdminGate.php';

FvdAdminGate::rejectPageIfDisabled('finanzas/registro_gastos');

$pdo = DB::pdo();
$user = Auth::user();
if (!is_array($user)) {
    echo '<div class="alert alert-danger">Sesión no válida.</div>';
    return;
}

if (!Auth::isAdminGeneral()) {
    http_response_code(403);
    echo '<div class="alert alert-danger mb-0"><i class="fas fa-lock me-2"></i>'
        . 'El registro de gastos está disponible para administración general FVD.'
        . '</div>';
    return;
}

$uid = (int) ($user['id'] ?? 0);
$error = trim((string) ($_GET['error'] ?? ''));
$success = trim((string) ($_GET['success'] ?? ''));
$tablaGastos = GastosTorneoService::tablaDisponible($pdo);

$torneoId = (int) ($_GET['torneo_id'] ?? $_POST['torneo_id'] ?? 0);
if ($torneoId <= 0) {
    $torneoId = (int) (FvdMovimientoTorneoHelper::torneoActivoId($pdo) ?? 0);
}

$torneosLista = GastosTorneoService::listarTorneosActivos($pdo);
$torneoNombre = '';
$torneoFecha = '';
if ($torneoId > 0) {
    $meta = GastosTorneoService::metaTorneo($pdo, $torneoId);
    if ($meta === null) {
        $torneoId = 0;
    } else {
        $torneoNombre = $meta['nombre'];
        $torneoFecha = $meta['fechator'];
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $tablaGastos) {
    CSRF::validate();
    $accion = trim((string) ($_POST['accion'] ?? 'guardar'));
    $tidPost = (int) ($_POST['torneo_id'] ?? $torneoId);

    if ($accion === 'eliminar') {
        $movId = (int) ($_POST['movimiento_id'] ?? $_POST['gasto_id'] ?? 0);
        $res = GastosTorneoService::eliminarEgreso($pdo, $movId, $tidPost);
        $q = array_filter(['torneo_id' => $tidPost ?: null]);
        $q[$res['ok'] ? 'success' : 'error'] = $res['message'];
        header('Location: ' . AppHelpers::dashboard('finanzas/registro_gastos', $q));
        exit;
    }

    $payload = [
        'torneo_id' => $tidPost,
        'fecha' => (string) ($_POST['fecha'] ?? ''),
        'categoria' => (string) ($_POST['categoria'] ?? ''),
        'concepto' => (string) ($_POST['concepto'] ?? ''),
        'proveedor' => (string) ($_POST['proveedor'] ?? ''),
        'monto' => (float) ($_POST['monto'] ?? 0),
        'notas' => (string) ($_POST['notas'] ?? ''),
    ];

    if ($accion === 'actualizar') {
        $movId = (int) ($_POST['movimiento_id'] ?? $_POST['gasto_id'] ?? 0);
        $res = GastosTorneoService::actualizarEgreso($pdo, $movId, $payload, $uid);
        $q = array_filter(['torneo_id' => $tidPost > 0 ? $tidPost : null]);
        $q[$res['ok'] ? 'success' : 'error'] = $res['message'];
        header('Location: ' . AppHelpers::dashboard('finanzas/registro_gastos', $q));
        exit;
    }

    $res = GastosTorneoService::registrarEgreso($pdo, $payload, $uid);

    $q = array_filter(['torneo_id' => $tidPost > 0 ? $tidPost : null]);
    $q[$res['ok'] ? 'success' : 'error'] = $res['message'];
    header('Location: ' . AppHelpers::dashboard('finanzas/registro_gastos', $q));
    exit;
}

$egresos = $torneoId > 0 && $tablaGastos ? GastosTorneoService::listarEgresosPorTorneo($pdo, $torneoId) : [];
$totalEgresos = $torneoId > 0 ? GastosTorneoService::totalEgresosTorneo($pdo, $torneoId) : 0.0;

$fmtMoney = static fn (float $n): string => FinanzasAsociacionData::formatearImporte($n);
$urlBase = static fn (array $extra = []): string => AppHelpers::dashboard(
    'finanzas/registro_gastos',
    array_filter(['torneo_id' => $torneoId > 0 ? $torneoId : null] + $extra)
);
$urlResultado = static fn (): string => AppHelpers::dashboard(
    'finanzas/resultado_evento',
    array_filter(['torneo_id' => $torneoId > 0 ? $torneoId : null])
);
$urlPanel = AppHelpers::dashboard('home');
$csrfToken = CSRF::token();
$categoriasEgreso = GastosTorneoService::CATEGORIAS_EGRESO;
$fechaHoy = date('Y-m-d');

require __DIR__ . '/_vista_registro_gastos.php';
