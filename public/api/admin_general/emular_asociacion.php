<?php

declare(strict_types=1);

/**
 * Emulación del panel de asociación — admin_general.
 * Layout: sidebar asociaciones + panel operativo regional (como atletas/usuarios).
 */

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . '_bootstrap.php';

use V2\Config\Database;
use V2\Core\Auth;
use V2\Core\CatalogoOperativo;
use V2\Core\Support\JsonResponse;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    JsonResponse::error('Método no permitido. Use GET.', 405);
}

Auth::startSession();

if (!Auth::check()) {
    JsonResponse::error('No autenticado.', 401, [
        'data' => ['csrf_token' => Auth::generateCsrfToken()],
    ]);
}

if (Auth::activeRole() !== Auth::ROLE_ADMIN_GENERAL) {
    JsonResponse::error('Permiso denegado: se requiere admin_general.', 403);
}

try {
    $catalogo = new CatalogoOperativo(Database::primaryValidated());
    $asociacionId = isset($_GET['asociacion_id']) ? (int) $_GET['asociacion_id'] : 0;
    $vista = isset($_GET['vista']) ? trim((string) $_GET['vista']) : '';

    $payload = $catalogo->panelEmulacionAsociacion($asociacionId, $vista);

    JsonResponse::ok([
        'rol_activo' => Auth::ROLE_ADMIN_GENERAL,
        'asociacion_id' => $payload['asociacion_id'],
        'asociaciones_sidebar' => $payload['asociaciones_sidebar'],
        'asociacion' => $payload['asociacion'],
        'panel' => $payload['panel'],
        'gestion' => $payload['gestion'],
        'csrf_token' => Auth::generateCsrfToken(),
    ], $asociacionId > 0 ? 'Panel admin asoc (emulación)' : 'Seleccione asociación');
} catch (\InvalidArgumentException $e) {
    JsonResponse::error($e->getMessage(), 400);
} catch (\Throwable $e) {
    $code = (int) $e->getCode();
    JsonResponse::error($e->getMessage(), ($code >= 400 && $code <= 599) ? $code : 500);
}
