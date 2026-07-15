<?php

declare(strict_types=1);

/**
 * Fase 6 — Panel operativo Admin Asociación (alcance regional desde sesión).
 * Prohibido: asociacion_id por GET/POST.
 */

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . '_bootstrap.php';

use V2\Config\Database;
use V2\Core\Atleta;
use V2\Core\Auth;
use V2\Core\DashboardAsociacion;
use V2\Core\Finanzas;
use V2\Core\Solicitud;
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

if (Auth::activeRole() !== Auth::ROLE_ADMIN_ASOCIACION) {
    JsonResponse::error('Permiso denegado: se requiere rol activo admin_asociacion.', 403);
}

try {
    $profile = Auth::publicProfile();
    $asociacionId = DashboardAsociacion::asociacionIdFromProfile($profile);
    if ($asociacionId <= 0) {
        JsonResponse::error('El admin de asociación no tiene entidad vinculada en sesión.', 403);
    }

    $pdo = Database::primaryValidated();
    $atleta = new Atleta($pdo);
    $dash = new DashboardAsociacion($pdo, $atleta, new Solicitud($pdo, $atleta), new Finanzas($pdo));
    $panel = $dash->dashboardData($asociacionId);

    JsonResponse::ok([
        'rol_activo' => Auth::ROLE_ADMIN_ASOCIACION,
        'user' => $profile,
        'panel' => $panel,
        'matriz' => $panel['matriz'] ?? [],
        'badges' => $panel['badges'] ?? [],
        'kpis' => $panel['kpis'] ?? [],
        'csrf_token' => Auth::generateCsrfToken(),
    ], 'Panel operativo Admin Asociación');
} catch (\Throwable $e) {
    $code = (int) $e->getCode();
    if ($code < 400 || $code > 599) {
        $code = 500;
    }
    JsonResponse::error($e->getMessage(), $code);
}
