<?php

declare(strict_types=1);

/**
 * Proxy V2: búsqueda / lista de disponibles (inscripción individual).
 * Usa sesión SPA (fvd_v2_session); evita el 500 por sesión legacy distinta.
 *
 * GET/POST: modo=disponibles|buscar, torneo_id, id_club?, busqueda?, nacionalidad?
 */

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . '_bootstrap.php';

use V2\Config\Database;
use V2\Core\Auth;
use V2\Core\DashboardAsociacion;
use V2\Core\Support\JsonResponse;

Auth::startSession();

if (!Auth::check()) {
    http_response_code(401);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'success' => false,
        'error' => 'Sesión no válida. Recargue el panel e inicie sesión.',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$role = Auth::activeRole();
if ($role !== Auth::ROLE_ADMIN_ASOCIACION && $role !== Auth::ROLE_ADMIN_GENERAL) {
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'error' => 'Permiso denegado.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$input = array_merge($_GET, $_POST);
$torneoId = (int) ($input['torneo_id'] ?? 0);
$clubPost = (int) ($input['id_club'] ?? $input['club_id'] ?? 0);
$modo = trim((string) ($input['modo'] ?? ''));
$nacionalidad = isset($input['nacionalidad']) ? strtoupper(trim((string) $input['nacionalidad'])) : 'V';
if (!in_array($nacionalidad, ['V', 'E', 'J', 'P'], true)) {
    $nacionalidad = 'V';
}

$raw = trim((string) ($input['busqueda'] ?? $input['cedula'] ?? ''));
$userIdParam = (int) ($input['user_id'] ?? 0);
$qNombre = trim((string) ($input['q'] ?? $input['nombre'] ?? ''));

if ($torneoId <= 0) {
    http_response_code(400);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'error' => 'Indique torneo'], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $pdo = Database::primaryValidated();

    require_once dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR . 'InscribirSitioBusquedaService.php';
    require_once dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR . 'AsociacionAdminHelper.php';

    $profile = Auth::publicProfile();
    $clubId = $clubPost > 0 ? $clubPost : null;

    if ($role === Auth::ROLE_ADMIN_ASOCIACION) {
        $forced = DashboardAsociacion::asociacionIdFromProfile($profile);
        if ($forced <= 0) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'error' => 'Sin asociación vinculada.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $clubId = $forced;
    }

    if ($modo === 'disponibles') {
        if ($clubId === null || $clubId <= 0) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'success' => false,
                'error' => 'Seleccione la asociación',
                'code' => 'club_requerido',
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $out = InscribirSitioBusquedaService::listarDisponiblesPorClub($pdo, $torneoId, $clubId);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($out, JSON_UNESCAPED_UNICODE);
        exit;
    }

    $cedula = preg_replace('/^[VEJP]/i', '', $raw);
    $cedula = preg_replace('/\D/', '', (string) $cedula);
    if ($qNombre === '' && $cedula === '' && $raw !== '') {
        $soloDig = preg_replace('/\D/', '', $raw);
        if ($soloDig === '') {
            $qNombre = $raw;
        }
    }
    if ($raw !== '' && preg_match('/^[0-9]{1,6}$/', $raw)) {
        $userIdParam = (int) $raw;
    }

    if ($raw === '') {
        http_response_code(400);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'error' => 'Indique texto de búsqueda'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $out = InscribirSitioBusquedaService::buscar(
        $pdo,
        $torneoId,
        $clubId,
        $nacionalidad,
        $raw,
        (string) $cedula,
        $userIdParam,
        $qNombre,
        (int) ($profile['user_id'] ?? 0)
    );
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($out, JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log('api/asociacion/inscribir_sitio_buscar: ' . $e->getMessage());
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'success' => false,
        'error' => 'Error al listar disponibles: ' . $e->getMessage(),
    ], JSON_UNESCAPED_UNICODE);
}
