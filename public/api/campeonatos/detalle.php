<?php

declare(strict_types=1);

/**
 * Detalle / crear / actualizar torneo o campeonato.
 * GET ?id= | POST JSON {id?, ...campos, csrf_token}
 * Roles: admin_general | admin_asociacion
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
        $id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
        if ($id <= 0) {
            JsonResponse::error('Indique id del torneo.', 400);
        }
        $torneo = $svc->obtener($id);
        if ($torneo === null) {
            JsonResponse::error('Torneo no encontrado.', 404);
        }

        JsonResponse::ok([
            'rol_activo' => $role,
            'torneo' => $torneo,
            'csrf_token' => Auth::generateCsrfToken(),
        ], 'Torneo cargado');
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

    $user = Auth::publicProfile();
    $ownerId = (int) ($user['user_id'] ?? 0);
    if ($role === Auth::ROLE_ADMIN_ASOCIACION) {
        $club = (int) ($user['club_id'] ?? 0);
        if ($club <= 0) {
            $club = (int) ($user['entidad'] ?? 0);
        }
        if ($club > 0) {
            $body['entidad'] = $club;
            $body['club_responsable'] = $club;
        }
    } else {
        if (empty($body['club_responsable'])) {
            $body['club_responsable'] = 1;
        }
    }

    $torneo = $svc->guardar($body, $ownerId);
    $msg = ((int) ($body['id'] ?? 0) > 0) ? 'Torneo actualizado' : 'Torneo creado';

    JsonResponse::ok([
        'rol_activo' => $role,
        'torneo' => $torneo,
        'csrf_token' => Auth::generateCsrfToken(),
    ], $msg);
} catch (InvalidArgumentException $e) {
    JsonResponse::error($e->getMessage(), 422);
} catch (Throwable $e) {
    $code = (int) $e->getCode();
    if ($code === 404) {
        JsonResponse::error($e->getMessage(), 404);
    }
    if ($code === 422) {
        JsonResponse::error($e->getMessage(), 422);
    }
    JsonResponse::error('Error al guardar el torneo.', 500);
}
