<?php

declare(strict_types=1);

/**
 * Resumen nacional KPIs — solo admin_general.
 */

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . '_bootstrap.php';

use V2\Config\Database;
use V2\Core\Auth;
use V2\Core\Dashboard;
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

Auth::requireRole(Auth::ROLE_ADMIN_GENERAL);

try {
    $pdo = Database::primaryValidated();
    $dash = new Dashboard($pdo);
    $kpis = $dash->resumenNacional();

    JsonResponse::ok([
        'rol_activo' => Auth::activeRole(),
        'fecha' => date('d/m/Y'),
        'kpis' => $kpis,
        'csrf_token' => Auth::generateCsrfToken(),
    ], 'Resumen nacional');
} catch (\Throwable $e) {
    $code = (int) $e->getCode();
    if ($code < 400 || $code > 599) {
        $code = 500;
    }
    JsonResponse::error($e->getMessage(), $code);
}
