<?php

declare(strict_types=1);

/**
 * Cambia el perfil operativo de la sesión (matriz de tres vertientes).
 * POST JSON/async — requiere autenticación + CSRF.
 *
 * HTTP:
 *  200 — éxito
 *  400 — falta token CSRF o rol vacío/malformado
 *  401 — no autenticado
 *  403 — CSRF inválido o rol no permitido para el usuario
 *  405 — método distinto de POST
 */

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . '_bootstrap.php';

use V2\Core\Auth;
use V2\Core\Support\JsonResponse;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    JsonResponse::error('Método no permitido. Use POST.', 405);
}

$body = v2_read_json_body();
$csrf = Auth::extractCsrfFromRequest($body);

if ($csrf === null || $csrf === '') {
    JsonResponse::error('Token CSRF requerido.', 400);
}

Auth::startSession();

if (!Auth::check()) {
    JsonResponse::error('No autenticado.', 401);
}

if (!Auth::validateCsrfToken($csrf)) {
    JsonResponse::error('Token CSRF inválido o expirado.', 403);
}

$role = trim((string) ($body['role'] ?? $body['active_role'] ?? ''));

if ($role === '') {
    JsonResponse::error('Debe indicar el rol operativo a activar.', 400);
}

if (!Auth::isValidOperationalRole($role)) {
    JsonResponse::error('Rol solicitado inválido. Use: admin_general, admin_asociacion o usuario_comun.', 400);
}

try {
    $profile = Auth::switchRole($role);
    JsonResponse::ok([
        'user' => $profile,
        'csrf_token' => Auth::generateCsrfToken(),
    ], 'Perfil operativo actualizado');
} catch (RuntimeException $e) {
    $code = (int) $e->getCode();
    if ($code === 403) {
        JsonResponse::error($e->getMessage(), 403);
    }
    if ($code === 401) {
        JsonResponse::error($e->getMessage(), 401);
    }
    if ($code === 400) {
        JsonResponse::error($e->getMessage(), 400);
    }
    JsonResponse::error($e->getMessage(), 403);
} catch (Throwable $e) {
    JsonResponse::error('Error interno al cambiar de rol.', 500);
}
