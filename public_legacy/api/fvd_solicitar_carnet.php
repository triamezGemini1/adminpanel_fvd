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
require_once __DIR__ . '/../../lib/FvdMovimientoTorneoHelper.php';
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
$clubDestino = (int) ($data['club_destino_id'] ?? 0);
$transferir = !empty($data['transferir_asociacion']);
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

$ver = FvdAfiliacionAtletaService::verificarAccesoPorId($pdo, $userId, $clubAcceso, $esAdmin);
if (!$ver['allowed']) {
    if (empty($ver['otra_asociacion']) || !$esAdmin) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'message' => $ver['message'] ?? 'Acceso denegado.']);
        exit;
    }
}

$userRow = FvdAfiliacionAtletaService::buscarPorId($pdo, $userId);
if ($userRow === null) {
    http_response_code(404);
    echo json_encode(['ok' => false, 'message' => 'Atleta no encontrado.']);
    exit;
}

try {
    FvdMovimientoTorneoHelper::assertTorneoEditable($pdo, $torneoId);
    $clubCarnet = (int) ($clubAcceso['id'] ?? 0);

    if ($esAdmin && !empty($ver['otra_asociacion'])) {
        if (!$transferir) {
            throw new InvalidArgumentException(
                'El atleta pertenece a otra asociación. Use la opción de transferir antes de solicitar carnet.'
            );
        }
        if ($clubDestino < 1) {
            $clubDestino = $clubCarnet;
        }
        if ($clubDestino < 1) {
            throw new InvalidArgumentException('Seleccione la asociación destino.');
        }
        FvdAfiliacionAtletaService::actualizarAsociacionUsuario($pdo, $userId, $clubDestino);
        $clubCarnet = $clubDestino;
    } elseif (!$esAdmin && !FvdAfiliacionAtletaService::usuarioPerteneceAClubOperativo($userRow, $clubAcceso)) {
        throw new InvalidArgumentException(
            FvdAfiliacionAtletaService::mensajeAfiliadoOtraAsociacion(
                (string) ($ver['asociacion_nombre'] ?? 'otra asociación')
            )
        );
    }

    if ($clubCarnet < 1) {
        throw new InvalidArgumentException('No se pudo determinar la asociación para el carnet.');
    }

    $mid = FvdDelegadoMovimientoService::solicitarCarnet($pdo, $userId, $torneoId, $clubCarnet);
    echo json_encode([
        'ok' => true,
        'message' => 'Solicitud de carnet registrada (ref. #' . $mid . ').',
        'movimiento_id' => $mid,
    ]);
} catch (Throwable $e) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => $e->getMessage()]);
}
