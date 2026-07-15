<?php

declare(strict_types=1);

/**
 * Fase 6 — Panel usuario_comun: perfil + categoría Atleta + historial movimiento_torneo.
 */

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . '_bootstrap.php';

use V2\Config\Database;
use V2\Core\Atleta;
use V2\Core\Auth;
use V2\Core\DashboardUsuario;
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

if (Auth::activeRole() !== Auth::ROLE_USUARIO_COMUN) {
    JsonResponse::error('Permiso denegado: se requiere rol activo usuario_comun.', 403);
}

try {
    $profile = Auth::publicProfile();
    $userId = (int) ($profile['user_id'] ?? 0);
    if ($userId <= 0) {
        JsonResponse::error('Sesión sin usuario válido.', 401);
    }

    $pdo = Database::primaryValidated();
    $dash = new DashboardUsuario($pdo, new Atleta($pdo));
    $panel = $dash->dashboardData($userId);

    JsonResponse::ok([
        'rol_activo' => Auth::ROLE_USUARIO_COMUN,
        'user' => $profile,
        'panel' => $panel,
        'perfil' => $panel['perfil'] ?? [],
        'historial' => $panel['historial'] ?? [],
        'matriz' => $panel['matriz'] ?? [],
        'kpis' => $panel['kpis'] ?? [],
        'csrf_token' => Auth::generateCsrfToken(),
    ], 'Panel usuario común');
} catch (\Throwable $e) {
    $code = (int) $e->getCode();
    if ($code < 400 || $code > 599) {
        $code = 500;
    }
    JsonResponse::error($e->getMessage(), $code);
}
