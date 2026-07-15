<?php

declare(strict_types=1);

/**
 * Detalle / actualización / toggle de asociación (club).
 * GET ?id= | POST JSON o multipart | POST {action:toggle_estatus,id}
 * admin_general: cualquier asociación.
 * admin_asociacion: solo la asociación vinculada a su sesión (GET/POST save; sin toggle).
 */

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . '_bootstrap.php';

use V2\Config\Database;
use V2\Core\Auth;
use V2\Core\CatalogoOperativo;
use V2\Core\Support\JsonResponse;

Auth::startSession();

if (!Auth::check()) {
    JsonResponse::error('No autenticado.', 401, [
        'data' => ['csrf_token' => Auth::generateCsrfToken()],
    ]);
}

$role = Auth::activeRole();
if ($role !== Auth::ROLE_ADMIN_GENERAL && $role !== Auth::ROLE_ADMIN_ASOCIACION) {
    JsonResponse::error('Permiso denegado.', 403);
}

$user = Auth::publicProfile();
$sessionAsocId = 0;
if ($role === Auth::ROLE_ADMIN_ASOCIACION) {
    $sessionAsocId = (int) ($user['club_id'] ?? 0);
    if ($sessionAsocId <= 0) {
        $sessionAsocId = (int) ($user['entidad'] ?? 0);
    }
    if ($sessionAsocId <= 0) {
        JsonResponse::error('El admin de asociación no tiene entidad vinculada.', 403);
    }
}

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$catalogo = new CatalogoOperativo(Database::primaryValidated());

try {
    if ($method === 'GET') {
        $id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
        if ($role === Auth::ROLE_ADMIN_ASOCIACION) {
            $id = $sessionAsocId;
        }
        if ($id <= 0) {
            JsonResponse::error('Indique id de asociación.', 400);
        }

        JsonResponse::ok([
            'rol_activo' => $role,
            'asociacion' => $catalogo->asociacionDetalle($id),
            'mi_organizacion' => $role === Auth::ROLE_ADMIN_ASOCIACION,
            'csrf_token' => Auth::generateCsrfToken(),
        ], 'Asociación cargada');
    }

    if ($method !== 'POST') {
        JsonResponse::error('Método no permitido. Use GET o POST.', 405);
    }

    $contentType = (string) ($_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? '');
    $isMultipart = stripos($contentType, 'multipart/form-data') !== false;

    if ($isMultipart) {
        /** @var array<string, mixed> $body */
        $body = JsonResponse::trimDeep($_POST);
    } else {
        $body = v2_read_json_body();
    }

    $csrf = Auth::extractCsrfFromRequest($body);
    if ($csrf === null || $csrf === '') {
        JsonResponse::error('Token CSRF requerido.', 400);
    }
    if (!Auth::validateCsrfToken($csrf)) {
        JsonResponse::error('Token CSRF inválido o expirado.', 403);
    }

    $id = isset($body['id']) ? (int) $body['id'] : 0;
    if ($role === Auth::ROLE_ADMIN_ASOCIACION) {
        $id = $sessionAsocId;
        $body['id'] = $id;
    }
    if ($id <= 0) {
        JsonResponse::error('Indique id de asociación.', 400);
    }

    $action = isset($body['action']) ? trim((string) $body['action']) : 'save';

    if ($action === 'toggle_estatus') {
        if ($role !== Auth::ROLE_ADMIN_GENERAL) {
            JsonResponse::error('Permiso denegado: solo admin_general puede activar/desactivar.', 403);
        }
        $asoc = $catalogo->toggleEstatusAsociacion($id);
        JsonResponse::ok([
            'rol_activo' => $role,
            'asociacion' => $asoc,
            'csrf_token' => Auth::generateCsrfToken(),
        ], $asoc['activo'] ? 'Asociación activada' : 'Asociación desactivada');
    }

    if (
        $isMultipart
        && isset($_FILES['logo'])
        && is_array($_FILES['logo'])
        && (int) ($_FILES['logo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE
    ) {
        $body['logo'] = $catalogo->guardarLogoAsociacionDesdeUpload($id, $_FILES['logo']);
    }

    // Admin asoc no puede cambiar estatus de la asociación.
    if ($role === Auth::ROLE_ADMIN_ASOCIACION) {
        unset($body['estatus'], $body['action']);
    }

    $asoc = $catalogo->actualizarAsociacion($id, $body);

    JsonResponse::ok([
        'rol_activo' => $role,
        'asociacion' => $asoc,
        'mi_organizacion' => $role === Auth::ROLE_ADMIN_ASOCIACION,
        'csrf_token' => Auth::generateCsrfToken(),
    ], 'Asociación actualizada');
} catch (\InvalidArgumentException $e) {
    JsonResponse::error($e->getMessage(), 400);
} catch (\Throwable $e) {
    JsonResponse::error($e->getMessage(), 500);
}
