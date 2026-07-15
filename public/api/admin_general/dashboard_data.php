<?php

declare(strict_types=1);

/**
 * Fase 5 — Panel operativo Admin General (SPA).
 * Contrato matriz: id, label, action, page, api, params, status, enabled, renderer, badge.
 * Solo rol activo admin_general. Contadores PDO reales + JsonResponse::trimDeep.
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

if (Auth::activeRole() !== Auth::ROLE_ADMIN_GENERAL) {
    JsonResponse::error('Permiso denegado: se requiere rol activo admin_general.', 403);
}

try {
    $pdo = Database::primaryValidated();
    $dash = new Dashboard($pdo);
    $panel = $dash->dashboardData();

    JsonResponse::ok([
        'rol_activo' => Auth::ROLE_ADMIN_GENERAL,
        'user' => Auth::publicProfile(),
        'panel' => $panel,
        'matriz' => $panel['matriz'] ?? [],
        'badges' => $panel['badges'] ?? [],
        'kpis' => $panel['kpis'] ?? [],
        'csrf_token' => Auth::generateCsrfToken(),
    ], 'Panel operativo Admin General');
} catch (\Throwable $e) {
    $code = (int) $e->getCode();
    if ($code < 400 || $code > 599) {
        $code = 500;
    }
    JsonResponse::error($e->getMessage(), $code);
}
