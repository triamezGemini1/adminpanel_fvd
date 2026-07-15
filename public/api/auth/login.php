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

$identifier = (string) ($body['username'] ?? $body['email'] ?? $body['identifier'] ?? '');
$password = (string) ($body['password'] ?? '');

try {
    $profile = Auth::login($identifier, $password);
    JsonResponse::ok([
        'user' => $profile,
        'csrf_token' => Auth::generateCsrfToken(),
    ], 'Sesión iniciada');
} catch (RuntimeException $e) {
    JsonResponse::error($e->getMessage(), 401);
} catch (Throwable $e) {
    JsonResponse::error('Error interno al autenticar.', 500);
}
