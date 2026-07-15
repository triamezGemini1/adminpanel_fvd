<?php

declare(strict_types=1);

/**
 * Registrar reporte de pago de asociación.
 * POST JSON: entidad_id|asociacion_id, torneo_id, fecha, hora, tipo_pago, monto,
 *            banco?, referencia?, monto_bs?, tasa_cambio?, comentarios?, csrf_token
 */

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . '_bootstrap.php';

use V2\Config\Database;
use V2\Core\Auth;
use V2\Core\Finanzas;
use V2\Core\Support\JsonResponse;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    JsonResponse::error('Método no permitido. Use POST.', 405);
}

Auth::startSession();

if (!Auth::check()) {
    JsonResponse::error('No autenticado.', 401, [
        'data' => ['csrf_token' => Auth::generateCsrfToken()],
    ]);
}

$role = Auth::activeRole();
if ($role !== Auth::ROLE_ADMIN_GENERAL && $role !== Auth::ROLE_ADMIN_ASOCIACION) {
    JsonResponse::error('Permiso denegado para el perfil operativo actual.', 403);
}

$body = v2_read_json_body();
$csrf = Auth::extractCsrfFromRequest($body);
if ($csrf === null || $csrf === '') {
    JsonResponse::error('Token CSRF requerido.', 400);
}
if (!Auth::validateCsrfToken($csrf)) {
    JsonResponse::error('Token CSRF inválido o expirado.', 403);
}

$user = Auth::publicProfile();
$asociacionId = (int) ($body['asociacion_id'] ?? $body['entidad_id'] ?? 0);

if ($role === Auth::ROLE_ADMIN_ASOCIACION) {
    $propia = (int) ($user['club_id'] ?? 0);
    if ($propia <= 0) {
        $propia = (int) ($user['entidad'] ?? 0);
    }
    if ($propia <= 0) {
        JsonResponse::error('El admin de asociación no tiene entidad vinculada.', 403);
    }
    $asociacionId = $propia;
}

if ($asociacionId <= 0) {
    JsonResponse::error('Indique asociacion_id.', 400);
}

try {
    $finanzas = new Finanzas(Database::primaryValidated());
    $activo = $finanzas->obtenerTorneoActivo();
    $torneoActivoId = (int) ($activo['id'] ?? 0);
    $torneoId = (int) ($body['torneo_id'] ?? 0);
    if ($torneoActivoId <= 0) {
        JsonResponse::error('No hay torneo activo para registrar pagos.', 422);
    }
    // Solo se acepta el torneo activo (no finales / pasados)
    if ($torneoId > 0 && $torneoId !== $torneoActivoId) {
        $check = $finanzas->obtenerTorneoActivo($torneoId);
        if ($check === null) {
            JsonResponse::error('Solo se permiten pagos del torneo activo.', 422);
        }
        $torneoActivoId = (int) $check['id'];
    }

    $pago = $finanzas->registrarPagoAsociacion([
        'entidad_id' => $asociacionId,
        'asociacion_id' => $asociacionId,
        'club_id' => (int) ($body['club_id'] ?? $asociacionId),
        'torneo_id' => $torneoActivoId,
        'fecha' => (string) ($body['fecha'] ?? ''),
        'hora' => (string) ($body['hora'] ?? ''),
        'tipo_pago' => (string) ($body['tipo_pago'] ?? ''),
        'banco' => (string) ($body['banco'] ?? ''),
        'monto' => $body['monto'] ?? 0,
        'monto_bs' => $body['monto_bs'] ?? 0,
        'tasa_cambio' => $body['tasa_cambio'] ?? 0,
        'referencia' => (string) ($body['referencia'] ?? ''),
        'comentarios' => (string) ($body['comentarios'] ?? ''),
        'id_usuario_reporta' => (int) ($user['user_id'] ?? 0),
    ]);

    $estado = $finanzas->obtenerEstadoCuentaAsociacion($asociacionId, $torneoActivoId);

    JsonResponse::ok([
        'rol_activo' => $role,
        'pago' => $pago,
        'asociacion_id' => $asociacionId,
        'estado_cuenta' => $estado,
        'csrf_token' => Auth::generateCsrfToken(),
    ], 'Pago registrado. Pendiente de verificación.');
} catch (InvalidArgumentException $e) {
    JsonResponse::error($e->getMessage(), 422);
} catch (Throwable $e) {
    JsonResponse::error('Error al registrar el pago.', 500);
}
