<?php

declare(strict_types=1);

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . '_bootstrap.php';

use V2\Core\Auth;
use V2\Core\Support\JsonResponse;

Auth::startSession();

JsonResponse::ok([
    'csrf_token' => Auth::generateCsrfToken(),
], 'Token CSRF listo');
