<?php

declare(strict_types=1);

/**
 * Proxy SPA: consulta afiliación por cédula (misma sesión V2).
 */

header('Content-Type: application/json; charset=UTF-8');

require_once dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR . 'V2LegacyBridge.php';

V2LegacyBridge::boot(true);

require_once APP_ROOT . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR . 'FvdAfiliacionAtletaService.php';
require_once APP_ROOT . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR . 'AsociacionAdminHelper.php';

FvdAdminGate::rejectApiIfDisabled();

$cedula = trim((string) ($_GET['cedula'] ?? ''));
if ($cedula === '') {
    echo json_encode(['ok' => false, 'message' => 'Cédula requerida'], JSON_UNESCAPED_UNICODE);
    exit;
}

$pdo = DB::pdo();
$user = Auth::user();
$role = (string) ($user['role'] ?? '');
$club = AsociacionAdminHelper::clubOperativo($pdo, (int) Auth::id(), $role);
$esAdmin = Auth::isAdminGeneral();
$clubContextId = (int) ($_GET['club_context_id'] ?? $_GET['club_id'] ?? 0);
$clubAcceso = FvdAfiliacionAtletaService::resolverClubContexto($pdo, $club, $clubContextId);

$ver = FvdAfiliacionAtletaService::verificarAccesoConsultaCedula($pdo, $cedula, $clubAcceso, $esAdmin);
$payload = FvdAfiliacionAtletaService::respuestaConsultaApi($ver);

if (($payload['ok'] ?? false) && !empty($payload['user']) && is_array($payload['user'])) {
    $u = &$payload['user'];
    $foto = trim((string) ($u['foto_url'] ?? $u['urlimgfoto'] ?? $u['photo_path'] ?? ''));
    $cedImg = trim((string) ($u['cedula_img_url'] ?? $u['urlimgcedula'] ?? $u['foto_cedula'] ?? ''));
    $u['foto_prev_url'] = $foto !== '' ? AppHelpers::userPhotoUrl($foto) : '';
    $u['cedula_prev_url'] = $cedImg !== '' ? AppHelpers::userPhotoUrl($cedImg) : '';
}

echo json_encode($payload, JSON_UNESCAPED_UNICODE);
