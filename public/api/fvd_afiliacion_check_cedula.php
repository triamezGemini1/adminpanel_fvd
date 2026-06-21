<?php



declare(strict_types=1);



header('Content-Type: application/json; charset=UTF-8');



require_once __DIR__ . '/../../config/bootstrap.php';

require_once __DIR__ . '/../../config/auth.php';

require_once __DIR__ . '/../../config/db.php';

require_once __DIR__ . '/../../lib/FvdAfiliacionAtletaService.php';

require_once __DIR__ . '/../../lib/AsociacionAdminHelper.php';

require_once __DIR__ . '/../../lib/FvdAdminGate.php';

require_once __DIR__ . '/../../lib/app_helpers.php';



FvdAdminGate::rejectApiIfDisabled();



if (!Auth::user()) {

    http_response_code(401);

    echo json_encode(['ok' => false, 'message' => 'No autenticado']);

    exit;

}



$cedula = trim((string) ($_GET['cedula'] ?? ''));

if ($cedula === '') {

    echo json_encode(['ok' => false, 'message' => 'Cédula requerida']);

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

