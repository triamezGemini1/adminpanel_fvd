<?php

declare(strict_types=1);

/**
 * Bootstrap común para endpoints JSON de public/api/
 */

require_once dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'bootstrap.php';

use V2\Core\Support\JsonResponse;

/**
 * @return array<string, mixed>
 */
function v2_read_json_body(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return [];
    }

    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        JsonResponse::error('JSON de entrada inválido.', 400);
    }

    /** @var array<string, mixed> $decoded */
    return JsonResponse::trimDeep($decoded);
}
