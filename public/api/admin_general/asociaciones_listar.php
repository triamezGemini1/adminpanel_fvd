<?php

declare(strict_types=1);

/**
 * Listado paginado de asociaciones (10 por página por defecto).
 * Solo admin_general.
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
    $q = isset($_GET['q']) ? trim((string) $_GET['q']) : '';
    $page = isset($_GET['page']) ? (int) $_GET['page'] : 1;
    $perPage = isset($_GET['per_page']) ? (int) $_GET['per_page'] : 15;
    $estatus = isset($_GET['estatus']) ? trim((string) $_GET['estatus']) : 'todos';

    $result = (new CatalogoOperativo(Database::primaryValidated()))->listarAsociacionesPaginado(
        $q,
        $page,
        $perPage > 0 ? $perPage : 15,
        $estatus
    );

    JsonResponse::ok(array_merge($result, [
        'rol_activo' => Auth::ROLE_ADMIN_GENERAL,
        'csrf_token' => Auth::generateCsrfToken(),
    ]), 'Asociaciones listadas');
} catch (\Throwable $e) {
    JsonResponse::error($e->getMessage(), 500);
}
