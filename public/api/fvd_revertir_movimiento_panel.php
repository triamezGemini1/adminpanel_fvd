<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=UTF-8');

require_once __DIR__ . '/../../config/bootstrap.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../config/csrf.php';
require_once __DIR__ . '/../../lib/AsociacionAdminHelper.php';
require_once __DIR__ . '/../../lib/FvdAfiliacionAtletaService.php';
require_once __DIR__ . '/../../lib/FvdDelegadoMovimientoService.php';
require_once __DIR__ . '/../../lib/FvdAdminGate.php';

FvdAdminGate::rejectApiIfDisabled();

if (!Auth::user()) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'message' => 'No autenticado']);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'message' => 'Método no permitido']);
    exit;
}

$raw = file_get_contents('php://input') ?: '';
$data = json_decode($raw, true);
if (!is_array($data)) {
    $data = $_POST;
}
CSRF::validateApi();

$userId = (int) ($data['user_id'] ?? 0);
$torneoId = (int) ($data['torneo_id'] ?? 0);
$modo = (string) ($data['modo'] ?? '');
$pdo = DB::pdo();
$user = Auth::user();
$role = (string) ($user['role'] ?? '');
$esAdmin = Auth::isAdminGeneral();
$clubAcceso = AsociacionAdminHelper::resolverClubApiContexto($pdo, $data);

if ($clubAcceso === null) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'message' => 'Sin asociación activa.']);
    exit;
}

if ($userId < 1 || $torneoId < 1) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => 'Datos incompletos.']);
    exit;
}

$ver = FvdAfiliacionAtletaService::verificarAccesoPorId($pdo, $userId, $clubAcceso, $esAdmin);
if (!$ver['allowed']) {
    if (empty($ver['otra_asociacion']) || !$esAdmin) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'message' => $ver['message'] ?? 'Acceso denegado.']);
        exit;
    }
}

try {
    FvdDelegadoMovimientoService::revertirMovimientoPanel(
        $pdo,
        $userId,
        $torneoId,
        (int) ($clubAcceso['id'] ?? 0),
        $modo
    );
    echo json_encode(['ok' => true, 'message' => 'Movimiento revertido.'], JSON_UNESCAPED_UNICODE);
} catch (InvalidArgumentException $e) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'Error al revertir el movimiento.'], JSON_UNESCAPED_UNICODE);
}
