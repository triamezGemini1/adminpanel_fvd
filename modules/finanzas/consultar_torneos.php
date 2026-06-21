<?php

declare(strict_types=1);

/**
 * Consulta de estado de cuenta por torneo (panel asociación).
 * Selector del periodo lectivo; torneo suelto (1) o campeonato (2–3 variantes).
 */

if (!defined('APP_BOOTSTRAPPED')) {
    require_once __DIR__ . '/../../config/bootstrap.php';
}
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../lib/FvdConfig.php';
require_once __DIR__ . '/../../lib/app_helpers.php';
require_once __DIR__ . '/../../lib/AsociacionAdminHelper.php';
require_once __DIR__ . '/../../lib/FinanzasAsociacionData.php';
require_once __DIR__ . '/../../lib/FvdAdminGate.php';

FvdAdminGate::rejectPageIfDisabled('finanzas/consultar_torneos');

$pdo = DB::pdo();
$user = Auth::user();
if (!is_array($user)) {
    echo '<div class="alert alert-danger">Sesión no válida.</div>';
    return;
}

$isAdminGeneral = Auth::isAdminGeneral();
$uid = (int) ($user['id'] ?? 0);
$role = (string) ($user['role'] ?? '');

$modoAsociacionPanel = Auth::isOperativoSoloAsociacion()
    || ($isAdminGeneral && AsociacionAdminHelper::enContextoAdminAsoc());

if (!$modoAsociacionPanel) {
    http_response_code(403);
    echo '<div class="alert alert-danger mb-0"><i class="fas fa-lock me-2"></i>'
        . 'Esta consulta está disponible desde el panel operativo de asociación.'
        . '</div>';
    return;
}

if ($isAdminGeneral) {
    AsociacionAdminHelper::syncAdminAsocClubContext($pdo);
}

$clubOperativo = AsociacionAdminHelper::clubOperativo($pdo, $uid, $role);
if (Auth::isOperativoSoloAsociacion()) {
    $clubOperativo = AsociacionAdminHelper::clubReporteAsociacion($pdo) ?? $clubOperativo;
}

if ($clubOperativo === null) {
    echo '<div class="alert alert-warning mb-0">No se encontró la asociación activa.</div>';
    return;
}

$entidadId = (int) ($clubOperativo['entidad'] ?? 0);
if ($entidadId <= 0) {
    $entidadId = (int) ($clubOperativo['id'] ?? 0);
}
$clubIdFin = (int) ($clubOperativo['id'] ?? 0);
$orgFvd = class_exists('FvdConfig') ? (int) FvdConfig::ORGANIZACION_ID : 1;

$periodoLectivo = AsociacionAdminHelper::periodoLectivoUltimo();
$torneosRaw = AsociacionAdminHelper::listarTorneosPeriodoLectivo($pdo, $orgFvd, null, 200);
$gruposTorneo = AsociacionAdminHelper::agruparTorneosConsultaEstadoCuenta($torneosRaw);

$torneoIdFin = (int) ($_GET['torneo_id'] ?? 0);
$torneoNombreFin = '';
$alertaTorneo = '';
$mostrarDetalleMov = !empty($_GET['detalle']);

if ($torneoIdFin > 0) {
    if (!AsociacionAdminHelper::usuarioPuedeVerTorneo($pdo, $torneoIdFin, $clubOperativo)) {
        $alertaTorneo = 'No tiene permiso para consultar ese torneo.';
        $torneoIdFin = 0;
    }
}

$conceptoVer = trim((string) ($_GET['concepto'] ?? ''));
$conceptosFin = [
    'afiliacion' => ['titulo' => 'Afiliados'],
    'anualidad' => ['titulo' => 'Anualidad'],
    'traspaso' => ['titulo' => 'Traspasos'],
    'carnet' => ['titulo' => 'Carnets / credenciales'],
    'inscripcion' => ['titulo' => 'Inscripciones al torneo'],
    'pagos_torneo' => ['titulo' => 'Pagos reportados (torneo activo)'],
];
if (!isset($conceptosFin[$conceptoVer])) {
    $conceptoVer = '';
}

$urlBase = static function (array $extra = []) use ($torneoIdFin, $mostrarDetalleMov): string {
    $q = $extra;
    if ($torneoIdFin > 0 && !isset($q['torneo_id'])) {
        $q['torneo_id'] = $torneoIdFin;
    }
    if ($mostrarDetalleMov && !isset($q['detalle'])) {
        $q['detalle'] = 1;
    }

    return AppHelpers::dashboard('finanzas/consultar_torneos', AsociacionAdminHelper::paramsAdminAsoc($q));
};

$urlFin = $urlBase;
$urlModulo = static function (string $page, array $extra = []) use ($torneoIdFin, $mostrarDetalleMov): string {
    $q = $extra;
    if ($torneoIdFin > 0 && !isset($q['torneo_id'])) {
        $q['torneo_id'] = $torneoIdFin;
    }
    if ($mostrarDetalleMov && !isset($q['detalle'])) {
        $q['detalle'] = 1;
    }

    return AppHelpers::dashboard($page, AsociacionAdminHelper::paramsAdminAsoc($q));
};

$fmtMoney = static function (float $n): string {
    return FinanzasAsociacionData::formatearImporte($n);
};

$historial = [];
$variantesMostrar = $torneoIdFin > 0
    ? AsociacionAdminHelper::variantesEstadoCuentaDesdeDb($pdo, $torneoIdFin)
    : [];
if ($torneoIdFin > 0 && count($variantesMostrar) <= 1) {
    $variantesPeriodo = AsociacionAdminHelper::variantesEstadoCuentaParaTorneo($torneosRaw, $torneoIdFin);
    if (count($variantesPeriodo) > count($variantesMostrar)) {
        $variantesMostrar = $variantesPeriodo;
    }
}
$estadoCampeonatoPack = null;
if ($torneoIdFin > 0 && $entidadId > 0) {
    $estadoCampeonatoPack = FinanzasAsociacionData::estadoCuentaAgregadoVariantes(
        $pdo,
        $entidadId,
        $variantesMostrar,
        $clubIdFin
    );
    if (trim($torneoNombreFin) === '' && !empty($estadoCampeonatoPack['label_campeonato'])) {
        $torneoNombreFin = trim((string) $estadoCampeonatoPack['label_campeonato']);
    }
}

$urlForm = AppHelpers::url('index.php');
$urlPanel = AsociacionAdminHelper::urlPanelAsociacion(array_filter(['torneo_id' => $torneoIdFin ?: null]));
$urlEstadoActual = AppHelpers::dashboard('finanzas/resumen_asociacion', AsociacionAdminHelper::paramsAdminAsoc(
    array_filter(['torneo_id' => AsociacionAdminHelper::resolverTorneoPanelAsociacion($pdo, $clubOperativo, $orgFvd, 0) ?: null])
));
$selectorPage = 'finanzas/consultar_torneos';
$torneoIdSeleccionado = $torneoIdFin;
$selectorHiddenExtra = array_filter(['detalle' => $mostrarDetalleMov ? 1 : null, 'concepto' => $conceptoVer !== '' ? $conceptoVer : null]);
?>
<div class="container-fluid py-3 fvd-finanzas-asoc-page">
    <nav aria-label="breadcrumb" class="mb-2">
        <ol class="breadcrumb mb-0 small">
            <li class="breadcrumb-item"><a href="<?= htmlspecialchars($urlPanel) ?>">Panel de asociación</a></li>
            <li class="breadcrumb-item active">Consultar otros torneos</li>
        </ol>
    </nav>

    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div>
            <h1 class="h4 mb-1 fw-bold text-primary">
                <i class="fas fa-trophy me-2"></i>Consultar otros torneos
            </h1>
            <p class="text-muted mb-0 small">
                Periodo lectivo <?= htmlspecialchars((string) ($periodoLectivo['etiqueta'] ?? '')) ?>.
                Seleccione un torneo o variante de campeonato para ver movimientos y pagos.
            </p>
        </div>
        <a href="<?= htmlspecialchars($urlEstadoActual) ?>" class="btn btn-sm btn-outline-primary">
            <i class="fas fa-file-invoice-dollar me-1"></i>Estado de cuenta torneo actual
        </a>
    </div>

    <?php if ($alertaTorneo !== ''): ?>
        <div class="alert alert-warning"><?= htmlspecialchars($alertaTorneo) ?></div>
    <?php endif; ?>

    <?php
    $selectorHint = 'Torneo suelto: un estado de cuenta. Campeonato: total unificado con desglose por variante (género/modalidad).';
    require __DIR__ . '/_partial_selector_torneos_periodo.php';
    ?>

    <?php if ($entidadId <= 0): ?>
        <div class="alert alert-danger">Su usuario no tiene una entidad (asociación) asignada.</div>
    <?php elseif ($torneoIdFin <= 0): ?>
        <div class="alert alert-secondary mb-0">
            <i class="fas fa-info-circle me-1"></i>Elija un torneo en el selector para ver el estado de cuenta.
        </div>
    <?php else: ?>
        <?php
        $torneoIdPago = (int) ($estadoCampeonatoPack['torneo_pago_id'] ?? $torneoIdFin);
        if ($conceptoVer !== '' && $entidadId > 0 && $torneoIdFin > 0) {
            $torneoIdsConcepto = $estadoCampeonatoPack['torneo_ids'] ?? [$torneoIdFin];
            if ($conceptoVer === 'inscripcion') {
                $historial = [];
                foreach ($torneoIdsConcepto as $tidC) {
                    $historial = array_merge(
                        $historial,
                        FinanzasAsociacionData::historialInscripcionesTorneoAsociacion($pdo, (int) $tidC, $entidadId, $clubIdFin, 400, true)
                    );
                }
                usort($historial, static fn (array $a, array $b): int => strcmp($b['fecha'] ?? '', $a['fecha'] ?? ''));
                $historial = array_slice($historial, 0, 400);
            } elseif ($conceptoVer === 'pagos_torneo') {
                $historial = FinanzasAsociacionData::listarPagosUnificadosMultiplesTorneos(
                    $pdo,
                    $torneoIdsConcepto,
                    $entidadId,
                    $clubIdFin,
                    400
                );
            } else {
                $historial = [];
                foreach ($torneoIdsConcepto as $tidC) {
                    $historial = array_merge(
                        $historial,
                        FinanzasAsociacionData::historialMovimientoPorConcepto($pdo, $entidadId, $conceptoVer, (int) $tidC, 400)
                    );
                }
                usort($historial, static fn (array $a, array $b): int => strcmp($b['fecha'] ?? '', $a['fecha'] ?? ''));
                $historial = array_slice($historial, 0, 400);
            }
        }
        $historialMov = [];
        if ($mostrarDetalleMov && $entidadId > 0 && !empty($estadoCampeonatoPack['torneo_ids'])) {
            $historialMov = AsociacionAdminHelper::historialMovimientoDetalladoTorneos(
                $pdo,
                $entidadId,
                $estadoCampeonatoPack['torneo_ids'],
                $clubIdFin
            );
        }
        $tituloEstadoCuenta = '';
        $urlConsultarTorneos = '';
        $esBloqueCampeonato = false;
        require __DIR__ . '/_vista_estado_cuenta_asoc.php';
        ?>
    <?php endif; ?>
</div>
