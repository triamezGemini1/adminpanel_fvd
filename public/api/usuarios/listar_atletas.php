<?php

declare(strict_types=1);

/**
 * Listado paginado de atletas por asociación (sidebar + stats + foto).
 * Roles: admin_general | admin_asociacion.
 * admin_asociacion → fuerza su asociación (mismo criterio que finanzas/solicitudes).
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

$role = Auth::activeRole();
if ($role !== Auth::ROLE_ADMIN_GENERAL && $role !== Auth::ROLE_ADMIN_ASOCIACION) {
    JsonResponse::error('Permiso denegado.', 403);
}

try {
    $user = Auth::publicProfile();
    $q = isset($_GET['q']) ? trim((string) $_GET['q']) : '';
    $page = isset($_GET['page']) ? (int) $_GET['page'] : 1;
    $perPage = isset($_GET['per_page']) ? (int) $_GET['per_page'] : 15;
    $asociacionId = isset($_GET['asociacion_id']) ? (int) $_GET['asociacion_id'] : 0;

    if ($role === Auth::ROLE_ADMIN_ASOCIACION) {
        $asociacionId = (int) ($user['club_id'] ?? 0);
        if ($asociacionId <= 0) {
            $asociacionId = (int) ($user['entidad'] ?? 0);
        }
        if ($asociacionId <= 0) {
            JsonResponse::error('El admin de asociación no tiene entidad vinculada.', 403);
        }
    }

    $result = (new CatalogoOperativo(Database::primaryValidated()))->listarAtletas(
        $q,
        $page,
        $perPage > 0 ? $perPage : 15,
        $asociacionId
    );

    $sidebar = $result['asociaciones_sidebar'];
    if ($role === Auth::ROLE_ADMIN_ASOCIACION) {
        $sidebar = array_values(array_filter(
            is_array($sidebar) ? $sidebar : [],
            static fn(array $a): bool => (int) ($a['id'] ?? 0) === $asociacionId
        ));
    }

    JsonResponse::ok([
        'rol_activo' => $role,
        'atletas' => $result['items'],
        'total' => $result['total'],
        'page' => $result['page'],
        'per_page' => $result['per_page'],
        'q' => $result['q'],
        'asociacion_id' => $result['asociacion_id'],
        'asociacion' => $result['asociacion'] ?? null,
        'asociaciones_sidebar' => $sidebar,
        'stats' => $result['stats'],
        'csrf_token' => Auth::generateCsrfToken(),
    ], 'Atletas listados');
} catch (\Throwable $e) {
    JsonResponse::error($e->getMessage(), 500);
}
