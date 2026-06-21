<?php

declare(strict_types=1);

/**
 * Gestionar pagos de asociación: formulario + reporte anexo (movimientos y pagos).
 * Admin general: listado de asociaciones → detalle por asociación.
 */

if (!defined('APP_BOOTSTRAPPED')) {
    require_once __DIR__ . '/../../config/bootstrap.php';
}
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../config/csrf.php';
require_once __DIR__ . '/../../lib/FvdConfig.php';
require_once __DIR__ . '/../../lib/app_helpers.php';
require_once __DIR__ . '/../../lib/AsociacionAdminHelper.php';
require_once __DIR__ . '/../../lib/FinanzasAsociacionData.php';
require_once __DIR__ . '/../../lib/FvdMovimientoTorneoHelper.php';
require_once __DIR__ . '/../../lib/ReportePagoAsociacionService.php';
require_once __DIR__ . '/../../lib/TasaCambioService.php';
require_once __DIR__ . '/../../lib/FvdAdminGate.php';

FvdAdminGate::rejectPageIfDisabled('finanzas/gestionar_pago');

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

if ($isAdminGeneral) {
    AsociacionAdminHelper::syncAdminAsocClubContext($pdo);
}

$clubOperativo = AsociacionAdminHelper::clubOperativo($pdo, $uid, $role);
$entidadForzada = 0;

if ($isAdminGeneral) {
    $entidadForzada = (int) ($_GET['entidad_id'] ?? $_POST['entidad_id'] ?? 0);
} elseif (Auth::isOperativoSoloAsociacion()) {
    $clubOperativo = AsociacionAdminHelper::clubReporteAsociacion($pdo);
    if ($clubOperativo !== null) {
        $entidadForzada = (int) ($clubOperativo['entidad'] ?? 0);
        if ($entidadForzada <= 0) {
            $entidadForzada = (int) ($clubOperativo['id'] ?? 0);
        }
    }
} elseif ($clubOperativo !== null) {
    $entidadForzada = (int) ($clubOperativo['entidad'] ?? 0);
} elseif ($role === 'admin_club' && (int) ($user['entidad'] ?? 0) > 0) {
    $entidadForzada = (int) $user['entidad'];
} else {
    http_response_code(403);
    echo '<div class="alert alert-danger mb-0"><i class="fas fa-lock me-2"></i>No tiene permisos para gestionar pagos de asociación.</div>';
    return;
}

if ($modoAsociacionPanel && $entidadForzada <= 0 && $clubOperativo !== null) {
    $entidadForzada = (int) ($clubOperativo['entidad'] ?? 0);
    if ($entidadForzada <= 0) {
        $entidadForzada = (int) ($clubOperativo['id'] ?? 0);
    }
}

$torneoId = (int) ($_GET['torneo_id'] ?? $_POST['torneo_id'] ?? 0);
if ($modoAsociacionPanel && $clubOperativo !== null) {
    $orgFvdGp = class_exists('FvdConfig') ? (int) FvdConfig::ORGANIZACION_ID : 1;
    $torneoPreferido = isset($_GET['torneo_id']) || isset($_POST['torneo_id']) ? $torneoId : 0;
    $torneoId = AsociacionAdminHelper::resolverTorneoPanelAsociacion($pdo, $clubOperativo, $orgFvdGp, $torneoPreferido);
} elseif ($torneoId <= 0) {
    $torneoId = (int) (FvdMovimientoTorneoHelper::torneoActivoId($pdo) ?? 0);
}

$torneoNombre = '';
$torneoCuenta = null;
if ($torneoId > 0) {
    $stTor = $pdo->prepare(
        'SELECT t.nombre, t.cuenta_id, cb.banco, cb.numero_cuenta, cb.tipo_cuenta,
                cb.telefono_afiliado, cb.nombre_propietario
         FROM tournaments t
         LEFT JOIN cuentas_bancarias cb ON cb.id = t.cuenta_id
         WHERE t.id = ? LIMIT 1'
    );
    $stTor->execute([$torneoId]);
    $torRow = $stTor->fetch(PDO::FETCH_ASSOC);
    if ($torRow) {
        $torneoNombre = trim((string) ($torRow['nombre'] ?? ''));
        if (!empty($torRow['cuenta_id'])) {
            $torneoCuenta = $torRow;
        }
    } else {
        $torneoId = 0;
    }
}

$entidadId = $entidadForzada;
$entidadNombre = '';
if ($entidadId > 0 && FinanzasAsociacionData::entidadExiste($pdo, $entidadId)) {
    $stE = $pdo->prepare('SELECT nombre FROM entidad WHERE id = ? LIMIT 1');
    $stE->execute([$entidadId]);
    $entidadNombre = trim((string) $stE->fetchColumn());
} elseif ($entidadId > 0) {
    $entidadId = 0;
}

$clubIdFin = $clubOperativo !== null ? (int) ($clubOperativo['id'] ?? 0) : 0;
if ($entidadId > 0 && $clubIdFin <= 0) {
    $clubIdFin = FinanzasAsociacionData::clubIdPrincipalEntidad($pdo, $entidadId);
}

$modoListaAdmin = $isAdminGeneral && !$modoAsociacionPanel && $entidadId <= 0;

$error = trim((string) ($_GET['error'] ?? ''));
$success = trim((string) ($_GET['success'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    CSRF::validate();
    $accion = trim((string) ($_POST['accion'] ?? ''));

    if ($accion === 'registrar_pago') {
        $res = ReportePagoAsociacionService::registrar($pdo, [
            'entidad_id' => (int) ($_POST['entidad_id'] ?? $entidadId),
            'club_id' => (int) ($_POST['club_id'] ?? $clubIdFin),
            'torneo_id' => (int) ($_POST['torneo_id'] ?? $torneoId),
            'id_usuario_reporta' => $uid,
            'fecha' => trim((string) ($_POST['fecha'] ?? '')),
            'hora' => trim((string) ($_POST['hora'] ?? '')),
            'tipo_pago' => trim((string) ($_POST['tipo_pago'] ?? '')),
            'banco' => trim((string) ($_POST['banco'] ?? '')),
            'monto' => (float) ($_POST['monto'] ?? 0),
            'tasa_cambio' => $_POST['tasa_cambio'] ?? '',
            'monto_bs' => $_POST['monto_bs'] ?? '',
            'referencia' => trim((string) ($_POST['referencia'] ?? '')),
            'comentarios' => trim((string) ($_POST['comentarios'] ?? '')),
        ]);
        $q = array_filter([
            'entidad_id' => (int) ($_POST['entidad_id'] ?? $entidadId) ?: null,
            'torneo_id' => $torneoId ?: null,
            'club_id' => $clubIdFin > 0 ? $clubIdFin : null,
        ]);
        if ($res['ok']) {
            $q['success'] = $res['message'];
        } else {
            $q['error'] = $res['message'];
        }
        if (!headers_sent()) {
            header('Location: ' . AppHelpers::dashboard('finanzas/gestionar_pago', AsociacionAdminHelper::paramsAdminAsoc($q)));
            exit;
        }
    } elseif ($accion === 'verificar_pago' && $isAdminGeneral) {
        $rid = (int) ($_POST['reporte_id'] ?? 0);
        $est = trim((string) ($_POST['estatus'] ?? 'confirmado'));
        $res = ReportePagoAsociacionService::cambiarEstatus($pdo, $rid, $est, $uid);
        $q = array_filter([
            'entidad_id' => $entidadId ?: null,
            'torneo_id' => $torneoId ?: null,
            'club_id' => $clubIdFin > 0 ? $clubIdFin : null,
        ]);
        $q[$res['ok'] ? 'success' : 'error'] = $res['message'];
        if (!headers_sent()) {
            header('Location: ' . AppHelpers::dashboard('finanzas/gestionar_pago', AsociacionAdminHelper::paramsAdminAsoc($q)));
            exit;
        }
    }
}

$urlGp = static function (array $extra = []) use ($entidadId, $torneoId): string {
    $q = $extra;
    if (array_key_exists('entidad_id', $extra) && $extra['entidad_id'] === null) {
        unset($q['entidad_id']);
    } elseif ($entidadId > 0 && !isset($q['entidad_id'])) {
        $q['entidad_id'] = $entidadId;
    }
    if ($torneoId > 0 && !isset($q['torneo_id'])) {
        $q['torneo_id'] = $torneoId;
    }

    return AppHelpers::dashboard('finanzas/gestionar_pago', AsociacionAdminHelper::paramsAdminAsoc($q));
};

$urlDetalleMov = $urlGp(['detalle' => 1]);

$urlEstadoCuenta = static function () use ($entidadId, $torneoId): string {
    return AppHelpers::dashboard('finanzas/resumen_asociacion', AsociacionAdminHelper::paramsAdminAsoc(array_filter([
        'entidad_id' => $entidadId ?: null,
        'torneo_id' => $torneoId ?: null,
    ])));
};

$fmtMoney = static fn (float $n): string => FinanzasAsociacionData::formatearImporte($n);

$resumenAsociaciones = [];
if ($modoListaAdmin && $torneoId > 0) {
    $resumenAsociaciones = FinanzasAsociacionData::listarResumenCuentasPorTorneo($pdo, $torneoId);
}

$encabezado = [];
$renglones = [];
$pagos = [];
$historialMov = [];
$desgloseVariantes = [];
$esCampeonatoUnificado = false;
$torneoIdPago = $torneoId;
$mostrarDetalleMov = !empty($_GET['detalle']);
$tablaPagoAsoc = ReportePagoAsociacionService::tablaDisponible($pdo);

if (!$modoListaAdmin && $entidadId > 0 && $torneoId > 0) {
    $variantesGp = AsociacionAdminHelper::variantesEstadoCuentaDesdeDb($pdo, $torneoId);
    $estadoPack = FinanzasAsociacionData::estadoCuentaAgregadoVariantes($pdo, $entidadId, $variantesGp, $clubIdFin);
    $encabezado = $estadoPack['encabezado'];
    $renglones = $estadoPack['renglones'];
    $pagos = $estadoPack['pagos'];
    $desgloseVariantes = $estadoPack['desglose_variantes'] ?? [];
    $esCampeonatoUnificado = !empty($estadoPack['es_campeonato']);
    $torneoIdPago = (int) ($estadoPack['torneo_pago_id'] ?? $torneoId);
    if ($esCampeonatoUnificado && trim((string) ($estadoPack['label_campeonato'] ?? '')) !== '') {
        $torneoNombre = trim((string) $estadoPack['label_campeonato']);
    }
    if ($mostrarDetalleMov && !empty($estadoPack['torneo_ids'])) {
        $historialMov = AsociacionAdminHelper::historialMovimientoDetalladoTorneos(
            $pdo,
            $entidadId,
            $estadoPack['torneo_ids'],
            $clubIdFin
        );
    }
}

$urlPanel = AsociacionAdminHelper::urlPanelAsociacion(array_filter(['torneo_id' => $torneoId ?: null]));
$urlConsultarTorneos = $modoAsociacionPanel
    ? AppHelpers::dashboard('finanzas/consultar_torneos', AsociacionAdminHelper::paramsAdminAsoc([]))
    : '';
$csrfToken = CSRF::token();
$saldoSugerido = (float) ($encabezado['saldo'] ?? 0);
$torneoIdRegistro = $torneoIdPago > 0 ? $torneoIdPago : $torneoId;
$tasaInicial = TasaCambioService::obtenerTasaActual();
$tasaActual = !empty($tasaInicial['success']) ? (float) ($tasaInicial['tasa'] ?? 0) : 0.0;
$tasaFuente = (string) ($tasaInicial['fuente'] ?? '');
$tasaFecha = (string) ($tasaInicial['fecha'] ?? '');
$saldoBsEstimado = TasaCambioService::montoEnBs($saldoSugerido, $tasaActual);
$urlTasaApi = AppHelpers::url('api/tasa_bcv.php');

require __DIR__ . '/_vista_gestionar_pago.php';
