<?php

declare(strict_types=1);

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

if (!Auth::validateCsrfToken($csrf)) {
    JsonResponse::error('Token CSRF inválido o expirado.', 403);
}

Auth::logout();

JsonResponse::ok([], 'Sesión cerrada');
