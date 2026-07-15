<?php

declare(strict_types=1);

/**
 * Inscribe atleta en campeonato.
 * POST JSON: { torneo_id, atleta_id, csrf_token }
 * HTTP: 200 | 400 | 403 | 422
 */

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . '_bootstrap.php';

use V2\Config\Database;
use V2\Core\Atleta;
use V2\Core\Auth;
use V2\Core\Support\JsonResponse;
use V2\Core\Torneo;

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

$role = Auth::activeRole();
if ($role !== Auth::ROLE_ADMIN_GENERAL && $role !== Auth::ROLE_ADMIN_ASOCIACION) {
    JsonResponse::error('Permiso denegado para el perfil operativo actual.', 403);
}

$torneoId = (int) ($body['torneo_id'] ?? 0);
$atletaId = (int) ($body['atleta_id'] ?? $body['usuario_id'] ?? 0);

if ($torneoId <= 0 || $atletaId <= 0) {
    JsonResponse::error('Debe indicar torneo_id y atleta_id.', 400);
}

$user = Auth::publicProfile();
$inscritoPor = (int) $user['user_id'];

try {
    $pdo = Database::primaryValidated();
    $atletaSvc = new Atleta($pdo);
    $torneoSvc = new Torneo($pdo, $atletaSvc);

    if ($role === Auth::ROLE_ADMIN_ASOCIACION) {
        $asociacionId = (int) ($user['club_id'] ?? 0);
        if ($asociacionId <= 0) {
            $asociacionId = (int) ($user['entidad'] ?? 0);
        }
        if ($asociacionId <= 0) {
            JsonResponse::error('El admin de asociación no tiene entidad vinculada.', 403);
        }
        $atleta = $atletaSvc->encontrarPorId($atletaId);
        if (!is_array($atleta)) {
            JsonResponse::error('Atleta no encontrado.', 404);
        }
        $clubAtleta = (int) ($atleta['club_id'] ?? 0);
        if ($clubAtleta <= 0) {
            $clubAtleta = (int) ($atleta['entidad'] ?? 0);
        }
        if ($clubAtleta !== $asociacionId) {
            JsonResponse::error('Solo puede inscribir atletas de su asociación.', 403);
        }
    }

    // Pre-check elegibilidad para mensajes claros (422)
    $check = $torneoSvc->validarElegibilidadAtleta($atletaId, $torneoId);
    if (!$check['elegible']) {
        JsonResponse::send([
            'ok' => false,
            'message' => implode(' ', $check['motivos']),
            'data' => [
                'elegibilidad' => JsonResponse::trimDeep($check),
                'csrf_token' => Auth::generateCsrfToken(),
            ],
        ], 422);
    }

    $resultado = $torneoSvc->inscribirAtleta($atletaId, $torneoId, $inscritoPor);

    JsonResponse::ok([
        'inscripcion' => $resultado,
        'csrf_token' => Auth::generateCsrfToken(),
    ], 'Atleta inscrito correctamente');
} catch (InvalidArgumentException $e) {
    JsonResponse::error($e->getMessage(), 400);
} catch (RuntimeException $e) {
    $code = (int) $e->getCode();
    if ($code === 422) {
        JsonResponse::error($e->getMessage(), 422);
    }
    if ($code === 403) {
        JsonResponse::error($e->getMessage(), 403);
    }
    if ($code === 404) {
        JsonResponse::error($e->getMessage(), 404);
    }
    JsonResponse::error($e->getMessage(), 500);
} catch (Throwable $e) {
    JsonResponse::error('Error interno al inscribir atleta.', 500);
}
