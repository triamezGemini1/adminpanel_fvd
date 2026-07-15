<?php

declare(strict_types=1);

/**
 * Ficha federativa FVD — GET detalle / POST actualización (CSRF).
 * Acepta JSON o multipart/form-data (campo logo).
 * Solo admin_general.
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

if (Auth::activeRole() !== Auth::ROLE_ADMIN_GENERAL) {
    JsonResponse::error('Permiso denegado: se requiere admin_general.', 403);
}

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$catalogo = new CatalogoOperativo(Database::primaryValidated());
$orgId = CatalogoOperativo::FVD_ORG_ID;

try {
    if ($method === 'GET') {
        JsonResponse::ok([
            'rol_activo' => Auth::ROLE_ADMIN_GENERAL,
            'organizacion' => $catalogo->organizacionDetalle($orgId),
            'csrf_token' => Auth::generateCsrfToken(),
        ], 'Organización FVD');
    }

    if ($method !== 'POST') {
        JsonResponse::error('Método no permitido. Use GET o POST.', 405);
    }

    $contentType = (string) ($_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? '');
    $isMultipart = stripos($contentType, 'multipart/form-data') !== false;

    if ($isMultipart) {
        /** @var array<string, mixed> $body */
        $body = JsonResponse::trimDeep($_POST);
        if (
            isset($_FILES['logo'])
            && is_array($_FILES['logo'])
            && (int) ($_FILES['logo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE
        ) {
            $body['logo'] = $catalogo->guardarLogoDesdeUpload($orgId, $_FILES['logo']);
        }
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

    $org = $catalogo->actualizarOrganizacion($orgId, $body);

    JsonResponse::ok([
        'rol_activo' => Auth::ROLE_ADMIN_GENERAL,
        'organizacion' => $org,
        'csrf_token' => Auth::generateCsrfToken(),
    ], 'Organización actualizada');
} catch (\InvalidArgumentException $e) {
    JsonResponse::error($e->getMessage(), 400);
} catch (\Throwable $e) {
    JsonResponse::error($e->getMessage(), 500);
}
