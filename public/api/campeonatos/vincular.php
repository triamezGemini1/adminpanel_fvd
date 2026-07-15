<?php

declare(strict_types=1);

/**
 * Asociar / desasociar torneos bajo un campeonato (parent_event_id).
 * GET  ?parent_id= — datos de vinculación
 * POST JSON {accion: vincular|desvincular, parent_id, torneos_ids[]|torneo_id, csrf_token}
 */

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . '_bootstrap.php';

use V2\Config\Database;
use V2\Core\Atleta;
use V2\Core\Auth;
use V2\Core\Support\JsonResponse;
use V2\Core\Torneo;

Auth::startSession();

if (!Auth::check()) {
    JsonResponse::error('No autenticado.', 401, [
        'data' => ['csrf_token' => Auth::generateCsrfToken()],
    ]);
}

$role = Auth::activeRole();
if ($role !== Auth::ROLE_ADMIN_GENERAL && $role !== Auth::ROLE_ADMIN_ASOCIACION) {
    JsonResponse::error('Permiso denegado para el perfil operativo actual.', 403);
}

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));

try {
    $pdo = Database::primaryValidated();
    $svc = new Torneo($pdo, new Atleta($pdo));

    if ($method === 'GET') {
        $parentId = isset($_GET['parent_id']) ? (int) $_GET['parent_id'] : 0;
        if ($parentId <= 0) {
            JsonResponse::error('Indique parent_id del campeonato.', 400);
        }
        $data = $svc->datosVinculacion($parentId);
        JsonResponse::ok(array_merge($data, [
            'rol_activo' => $role,
            'csrf_token' => Auth::generateCsrfToken(),
        ]), 'Datos de vinculación');
    }

    if ($method !== 'POST') {
        JsonResponse::error('Método no permitido. Use GET o POST.', 405);
    }

    $body = v2_read_json_body();
    $csrf = Auth::extractCsrfFromRequest($body);
    if ($csrf === null || $csrf === '') {
        JsonResponse::error('Token CSRF requerido.', 400);
    }
    if (!Auth::validateCsrfToken($csrf)) {
        JsonResponse::error('Token CSRF inválido o expirado.', 403);
    }

    $accion = strtolower(trim((string) ($body['accion'] ?? 'vincular')));
    $parentId = (int) ($body['parent_id'] ?? 0);

    if ($accion === 'desvincular') {
        $torneoId = (int) ($body['torneo_id'] ?? 0);
        if ($torneoId <= 0) {
            JsonResponse::error('Indique torneo_id a desvincular.', 400);
        }
        $svc->desvincular($torneoId);
        $data = $parentId > 0
            ? $svc->datosVinculacion($parentId)
            : ['parent' => null, 'vinculados' => [], 'disponibles' => []];
        JsonResponse::ok(array_merge($data, [
            'rol_activo' => $role,
            'csrf_token' => Auth::generateCsrfToken(),
        ]), 'Torneo desvinculado');
    }

    if ($parentId <= 0) {
        JsonResponse::error('Indique parent_id del campeonato.', 400);
    }
    $ids = $body['torneos_ids'] ?? [];
    if (!is_array($ids)) {
        $ids = [];
    }
    $data = $svc->vincular($parentId, $ids);
    JsonResponse::ok(array_merge($data, [
        'rol_activo' => $role,
        'csrf_token' => Auth::generateCsrfToken(),
    ]), 'Vinculación aplicada');
} catch (InvalidArgumentException $e) {
    JsonResponse::error($e->getMessage(), 422);
} catch (Throwable $e) {
    $code = (int) $e->getCode();
    if (in_array($code, [404, 422], true)) {
        JsonResponse::error($e->getMessage(), $code);
    }
    JsonResponse::error('Error al vincular torneos.', 500);
}
