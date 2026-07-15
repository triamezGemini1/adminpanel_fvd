<?php

declare(strict_types=1);

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . '_bootstrap.php';

use V2\Core\Auth;
use V2\Core\Support\JsonResponse;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    JsonResponse::error('Método no permitido. Use GET.', 405);
}

Auth::startSession();

if (!Auth::check()) {
    JsonResponse::send([
        'ok' => false,
        'message' => 'No autenticado.',
        'data' => [
            'csrf_token' => Auth::generateCsrfToken(),
        ],
    ], 401);
}

JsonResponse::ok([
    'user' => Auth::publicProfile(),
    'csrf_token' => Auth::generateCsrfToken(),
], 'Sesión activa');
