<?php

declare(strict_types=1);

/**
 * Aprueba, rechaza o elimina (pendiente) una solicitud.
 * POST JSON: { id, accion: 'aprobar'|'rechazar'|'eliminar', motivo?, csrf_token }
 *
 * - aprobar / rechazar: solo admin_general
 * - eliminar: admin_general o admin_asociacion (solo pendientes de su asociación)
 */

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . '_bootstrap.php';

use V2\Config\Database;
use V2\Core\Atleta;
use V2\Core\Auth;
use V2\Core\Solicitud;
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

$role = Auth::activeRole();
if ($role !== Auth::ROLE_ADMIN_GENERAL && $role !== Auth::ROLE_ADMIN_ASOCIACION) {
    JsonResponse::error('Permiso denegado para el perfil operativo actual.', 403);
}

$id = (int) ($body['id'] ?? 0);
$accion = strtolower(trim((string) ($body['accion'] ?? '')));
$motivo = trim((string) ($body['motivo'] ?? ''));

if ($id <= 0) {
    JsonResponse::error('Debe indicar el id de la solicitud.', 400);
}
if (!in_array($accion, ['aprobar', 'rechazar', 'eliminar'], true)) {
    JsonResponse::error("Acción inválida. Use 'aprobar', 'rechazar' o 'eliminar'.", 400);
}
if ($accion === 'rechazar' && $motivo === '') {
    JsonResponse::error('El motivo es obligatorio para rechazar.', 400);
}

if ($role === Auth::ROLE_ADMIN_ASOCIACION && ($accion === 'aprobar' || $accion === 'rechazar')) {
    JsonResponse::error('El admin de asociación no puede aprobar ni rechazar solicitudes. Solo la FVD.', 403);
}

$user = Auth::publicProfile();
$adminId = (int) $user['user_id'];
$asociacionFiltro = null;
if ($role === Auth::ROLE_ADMIN_ASOCIACION) {
    $asociacionFiltro = (int) ($user['club_id'] ?? 0);
    if ($asociacionFiltro <= 0) {
        $asociacionFiltro = (int) ($user['entidad'] ?? 0);
    }
}

try {
    $pdo = Database::primaryValidated();
    $atleta = new Atleta($pdo);
    $servicio = new Solicitud($pdo, $atleta);

    $actual = $servicio->obtener($id);
    if (
        $asociacionFiltro !== null
        && $asociacionFiltro > 0
        && (int) ($actual['asociacion_id'] ?? 0) !== $asociacionFiltro
    ) {
        JsonResponse::error('La solicitud no pertenece a su asociación.', 403);
    }

    if ($accion === 'eliminar') {
        $resultado = $servicio->eliminarPendiente($id, $asociacionFiltro);
        JsonResponse::ok([
            'solicitud' => $resultado,
            'csrf_token' => Auth::generateCsrfToken(),
        ], 'Solicitud eliminada');
    }

    $resultado = $accion === 'aprobar'
        ? $servicio->aprobar($id, $adminId)
        : $servicio->rechazar($id, $adminId, $motivo);

    JsonResponse::ok([
        'solicitud' => $resultado,
        'csrf_token' => Auth::generateCsrfToken(),
    ], $accion === 'aprobar' ? 'Solicitud aprobada' : 'Solicitud rechazada');
} catch (InvalidArgumentException $e) {
    JsonResponse::error($e->getMessage(), 400);
} catch (RuntimeException $e) {
    $code = (int) $e->getCode();
    $http = in_array($code, [403, 404, 409, 422], true) ? $code : 500;
    JsonResponse::error($e->getMessage(), $http === 500 ? 500 : $http);
} catch (Throwable $e) {
    JsonResponse::error('Error interno al procesar la solicitud.', 500);
}
