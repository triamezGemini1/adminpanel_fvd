<?php

declare(strict_types=1);

/**
 * Proxy V2: inscribir / desinscribir / cambiar club (formulario individual embebido).
 * Sincroniza $_SESSION['user'] legacy en la misma sesión SPA y reutiliza RegistrationHandler.
 */

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . '_bootstrap.php';

use V2\Core\Auth;
use V2\Core\DashboardAsociacion;

Auth::startSession();

header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Método no permitido'], JSON_UNESCAPED_UNICODE);
    exit;
}

if (!Auth::check()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Sesión no válida. Recargue el panel.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$role = Auth::activeRole();
if ($role !== Auth::ROLE_ADMIN_ASOCIACION && $role !== Auth::ROLE_ADMIN_GENERAL) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Permiso denegado.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$profile = Auth::publicProfile();
$legacyRole = $role === Auth::ROLE_ADMIN_GENERAL ? 'admin_general' : 'admin_club';
$_SESSION['user'] = [
    'id' => (int) ($profile['user_id'] ?? 0),
    'username' => (string) ($profile['username'] ?? ''),
    'role' => $legacyRole,
    'role_original' => $legacyRole,
    'email' => (string) ($profile['email'] ?? ''),
    'uuid' => '',
    'photo_path' => '',
    'club_id' => (int) ($profile['club_id'] ?? 0),
    'entidad' => (int) ($profile['entidad'] ?? 0),
    'organizacion_id' => 1,
];
if ($role === Auth::ROLE_ADMIN_ASOCIACION) {
    $asocId = DashboardAsociacion::asociacionIdFromProfile($profile);
    if ($asocId > 0) {
        $_SESSION['user']['club_id'] = $asocId;
        $_POST['id_club'] = (string) $asocId;
    }
}

// CSRF del formulario embed (token legacy generado en la misma sesión SPA).
$csrf = (string) ($_POST['csrf_token'] ?? '');
$sessionToken = (string) ($_SESSION['csrf_token'] ?? '');
if ($csrf === '' || $sessionToken === '' || !hash_equals($sessionToken, $csrf)) {
    // Aceptar también token V2 si el formulario lo envía.
    $v2 = Auth::extractCsrfFromRequest($_POST);
    if ($v2 === null || !Auth::validateCsrfToken($v2)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Token CSRF inválido. Recargue el formulario.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $_SESSION['csrf_token'] = $csrf !== '' ? $csrf : (string) $v2;
}

if (!defined('APP_BOOTSTRAPPED')) {
    define('APP_BOOTSTRAPPED', true);
}
if (!defined('APP_ROOT')) {
    define('APP_ROOT', dirname(__DIR__, 3));
}
if (!defined('APP_CONFIG_DIR')) {
    define('APP_CONFIG_DIR', APP_ROOT . DIRECTORY_SEPARATOR . 'config_legacy');
}

require_once APP_ROOT . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR . 'Env.php';
\Env::load();
require_once APP_CONFIG_DIR . DIRECTORY_SEPARATOR . 'db.php';
require_once APP_CONFIG_DIR . DIRECTORY_SEPARATOR . 'csrf.php';
require_once APP_CONFIG_DIR . DIRECTORY_SEPARATOR . 'auth.php';
require_once APP_ROOT . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR . 'InscritosHelper.php';
require_once APP_ROOT . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR . 'Tournament' . DIRECTORY_SEPARATOR . 'Handlers' . DIRECTORY_SEPARATOR . 'RegistrationHandler.php';
require_once APP_ROOT . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR . 'AsociacionAdminHelper.php';
require_once APP_ROOT . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR . 'FvdConfig.php';

try {
    $pdo = DB::pdo();
    $action = (string) ($_POST['action'] ?? '');
    $torneoId = (int) ($_POST['torneo_id'] ?? 0);
    $idUsuario = (int) ($_POST['id_usuario'] ?? 0);
    $idClub = !empty($_POST['id_club']) ? (int) $_POST['id_club'] : null;

    if ($role === Auth::ROLE_ADMIN_ASOCIACION) {
        $forced = (int) ($_SESSION['user']['club_id'] ?? 0);
        if ($forced > 0) {
            $idClub = $forced;
        }
    }

    $estatus = InscritosHelper::ESTATUS_PENDIENTE_NUM;
    $actorId = (int) ($_SESSION['user']['id'] ?? 0);

    if ($action === 'inscribir') {
        if ($torneoId <= 0 || $idUsuario <= 0) {
            echo json_encode(['success' => false, 'error' => 'Parámetros inválidos'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $out = \Tournament\Handlers\RegistrationHandler::apiInscribirUsuarioExistente(
            $pdo,
            $torneoId,
            $idUsuario,
            $idClub,
            $estatus,
            $actorId,
            $idClub
        );
        echo json_encode($out, JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'desinscribir') {
        if ($torneoId <= 0 || $idUsuario <= 0) {
            echo json_encode(['success' => false, 'error' => 'Parámetros inválidos'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $out = \Tournament\Handlers\RegistrationHandler::apiDesinscribirUsuario($pdo, $torneoId, $idUsuario);
        echo json_encode($out, JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'cambiar_club') {
        $nuevoClub = (int) ($_POST['id_club'] ?? 0);
        $out = \Tournament\Handlers\RegistrationHandler::apiCambiarClubInscrito(
            $pdo,
            $torneoId,
            $idUsuario,
            $nuevoClub
        );
        echo json_encode($out, JSON_UNESCAPED_UNICODE);
        exit;
    }

    echo json_encode(['success' => false, 'error' => 'Acción no reconocida'], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log('api/asociacion/inscribir_sitio_toggle: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Error al procesar inscripción: ' . $e->getMessage(),
    ], JSON_UNESCAPED_UNICODE);
}
