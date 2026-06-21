<?php

declare(strict_types=1);

/**
 * Reporte de resultado financiero del evento (ingresos automáticos vs egresos registrados).
 */

if (!defined('APP_BOOTSTRAPPED')) {
    require_once __DIR__ . '/../../config/bootstrap.php';
}
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../lib/FvdConfig.php';
require_once __DIR__ . '/../../lib/app_helpers.php';
require_once __DIR__ . '/../../lib/FinanzasAsociacionData.php';
require_once __DIR__ . '/../../lib/FvdMovimientoTorneoHelper.php';
require_once __DIR__ . '/../../lib/GastosTorneoService.php';
require_once __DIR__ . '/../../lib/FvdAdminGate.php';

FvdAdminGate::rejectPageIfDisabled('finanzas/resultado_evento');

$pdo = DB::pdo();
$user = Auth::user();
if (!is_array($user)) {
    echo '<div class="alert alert-danger">Sesión no válida.</div>';
    return;
}

if (!Auth::isAdminGeneral()) {
    http_response_code(403);
    echo '<div class="alert alert-danger mb-0"><i class="fas fa-lock me-2"></i>'
        . 'El reporte de resultados está disponible para administración general FVD.'
        . '</div>';
    return;
}

$torneoId = (int) ($_GET['torneo_id'] ?? 0);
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

$resumen = $torneoId > 0 ? GastosTorneoService::resumenFinancieroTorneo($pdo, $torneoId) : [];
$lineasIngreso = $torneoId > 0 ? GastosTorneoService::lineasIngresosAutomaticos($pdo, $torneoId) : [];

$fmtMoney = static fn (float $n): string => FinanzasAsociacionData::formatearImporte($n);
$urlBase = static fn (array $extra = []): string => AppHelpers::dashboard(
    'finanzas/resultado_evento',
    array_filter(['torneo_id' => $torneoId > 0 ? $torneoId : null] + $extra)
);
$urlRegistroGastos = static fn (): string => AppHelpers::dashboard(
    'finanzas/registro_gastos',
    array_filter(['torneo_id' => $torneoId > 0 ? $torneoId : null])
);
$urlPanel = AppHelpers::dashboard('home');

require __DIR__ . '/_vista_resultado_evento.php';
