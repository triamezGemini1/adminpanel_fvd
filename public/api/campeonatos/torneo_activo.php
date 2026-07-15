<?php

declare(strict_types=1);

/**
 * Torneo activo + contexto de operaciones de inscripción (admin asociación / general).
 * GET ?con_inscritos=1&modo=inscribir|inscritos
 */

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . '_bootstrap.php';

use V2\Config\Database;
use V2\Core\Atleta;
use V2\Core\Auth;
use V2\Core\CatalogoOperativo;
use V2\Core\DashboardAsociacion;
use V2\Core\Support\JsonResponse;
use V2\Core\Torneo;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    JsonResponse::error('Método no permitido. Use GET.', 405);
}

Auth::startSession();

if (!Auth::check()) {
    JsonResponse::error('No autenticado.', 401, [
        'data' => ['csrf_token' => Auth::generateCsrfToken()],
    ]);
}

$role = Auth::activeRole();
if ($role !== Auth::ROLE_ADMIN_GENERAL && $role !== Auth::ROLE_ADMIN_ASOCIACION) {
    JsonResponse::error('Permiso denegado.', 403);
}

$conInscritos = isset($_GET['con_inscritos']) && (string) $_GET['con_inscritos'] === '1';
$modo = isset($_GET['modo']) ? trim((string) $_GET['modo']) : 'inscribir';
if (!in_array($modo, ['inscribir', 'inscritos'], true)) {
    $modo = 'inscribir';
}

$user = Auth::publicProfile();
$asociacionId = 0;
if ($role === Auth::ROLE_ADMIN_ASOCIACION) {
    $asociacionId = DashboardAsociacion::asociacionIdFromProfile($user);
    if ($asociacionId <= 0) {
        JsonResponse::error('El admin de asociación no tiene entidad vinculada.', 403);
    }
} else {
    $asociacionId = isset($_GET['asociacion_id']) ? (int) $_GET['asociacion_id'] : 0;
}

try {
    $pdo = Database::primaryValidated();
    $torneoSvc = new Torneo($pdo, new Atleta($pdo));
    $torneo = $torneoSvc->obtenerTorneoActivo();
    $torneoId = (int) ($torneo['id'] ?? 0);

    $asoc = null;
    if ($asociacionId > 0) {
        $asoc = (new CatalogoOperativo($pdo))->asociacionDetalle($asociacionId);
    }

    $inscritos = [];
    if ($conInscritos || $modo === 'inscritos') {
        if ($torneoId > 0) {
            $inscritos = $torneoSvc->listarInscritos($torneoId, 500, $asociacionId);
        }
    }

    JsonResponse::ok([
        'rol_activo' => $role,
        'modo' => $modo,
        'torneo' => $torneo,
        'torneo_id' => $torneoId,
        'tiene_torneo_activo' => $torneoId > 0,
        'asociacion_id' => $asociacionId,
        'asociacion' => $asoc !== null ? [
            'id' => (int) ($asoc['id'] ?? $asociacionId),
            'nombre' => (string) ($asoc['nombre'] ?? ''),
            'logo_url' => (string) ($asoc['logo_url'] ?? ''),
        ] : null,
        'inscritos' => $inscritos,
        'con_inscritos' => $conInscritos || $modo === 'inscritos',
        'total_inscritos' => count($inscritos),
        'csrf_token' => Auth::generateCsrfToken(),
    ], $torneoId > 0 ? 'Torneo activo listo' : 'No hay torneo activo');
} catch (Throwable $e) {
    JsonResponse::error($e->getMessage(), 500);
}
