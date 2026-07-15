<?php

declare(strict_types=1);

/**
 * Ranking nacional NUMFVD — puntaje descendente.
 * Roles: admin_general | admin_asociacion | usuario_comun (lectura).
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
if (!in_array($role, [Auth::ROLE_ADMIN_GENERAL, Auth::ROLE_ADMIN_ASOCIACION, Auth::ROLE_USUARIO_COMUN], true)) {
    JsonResponse::error('Permiso denegado.', 403);
}

try {
    $limite = isset($_GET['limite']) ? (int) $_GET['limite'] : 200;
    $sexo = isset($_GET['sexo']) ? strtoupper(trim((string) $_GET['sexo'])) : '';
    if ($sexo !== 'M' && $sexo !== 'F') {
        $sexo = '';
    }
    $items = (new CatalogoOperativo(Database::primaryValidated()))->rankingNumfvd($limite, $sexo);

    JsonResponse::ok([
        'rol_activo' => $role,
        'ranking' => $items,
        'total' => count($items),
        'sexo' => $sexo,
        'limite' => $limite,
        'criterio' => 'Afiliados FVD (entidad>0). Torneos con ranking=Sí. Orden: ptosrnk, efectividad, PG.',
        'csrf_token' => Auth::generateCsrfToken(),
    ], 'Ranking NUMFVD');
} catch (\Throwable $e) {
    JsonResponse::error($e->getMessage(), 500);
}
