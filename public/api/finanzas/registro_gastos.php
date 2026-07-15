<?php

declare(strict_types=1);

/**
 * Registro / listado de gastos de torneo.
 * GET  ?torneo_id= → listado
 * POST JSON { torneo_id, fecha, concepto, monto, categoria?, proveedor?, notas?, csrf_token }
 */

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . '_bootstrap.php';

use V2\Config\Database;
use V2\Core\Auth;
use V2\Core\Finanzas;
use V2\Core\Support\JsonResponse;

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));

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

try {
    $pdo = Database::primaryValidated();
    $finanzas = new Finanzas($pdo);

    if ($method === 'GET') {
        $torneoId = isset($_GET['torneo_id']) ? (int) $_GET['torneo_id'] : 0;
        JsonResponse::ok([
            'rol_activo' => $role,
            'torneos' => $finanzas->listarTorneosFinancieros(),
            'categorias' => Finanzas::CATEGORIAS_EGRESO,
            'egresos' => $torneoId > 0 ? $finanzas->listarEgresosTorneo($torneoId) : [],
            'torneo_id' => $torneoId > 0 ? $torneoId : null,
            'csrf_token' => Auth::generateCsrfToken(),
        ], 'Gastos listados');
    }

    if ($method !== 'POST') {
        JsonResponse::error('Método no permitido. Use GET o POST.', 405);
    }

    $body = v2_read_json_body();
    $csrf = Auth::extractCsrfFromRequest($body);
    if ($csrf === null || $csrf === '') {
        JsonResponse::error('Token CSRF requerido.', 400);
    }
    if (!Auth::validateCsrfToken($csrf)) {
        JsonResponse::error('Token CSRF inválido o expirado.', 403);
    }

    // Solo admin general registra gastos nacionales; asociación puede registrar de su ámbito operativo
    $user = Auth::publicProfile();
    $datos = [
        'torneo_id' => (int) ($body['torneo_id'] ?? 0),
        'fecha' => (string) ($body['fecha'] ?? ''),
        'concepto' => (string) ($body['concepto'] ?? ''),
        'categoria' => (string) ($body['categoria'] ?? 'otros'),
        'proveedor' => (string) ($body['proveedor'] ?? ''),
        'notas' => (string) ($body['notas'] ?? ''),
        'monto' => $body['monto'] ?? 0,
        'moneda' => (string) ($body['moneda'] ?? 'EUR'),
        'registrado_por' => (int) $user['user_id'],
    ];

    $ok = $finanzas->registrarGasto($datos);
    if (!$ok) {
        JsonResponse::error('No se pudo registrar el gasto.', 500);
    }

    $torneoId = (int) $datos['torneo_id'];
    JsonResponse::ok([
        'registrado' => true,
        'torneo_id' => $torneoId,
        'egresos' => $finanzas->listarEgresosTorneo($torneoId),
        'csrf_token' => Auth::generateCsrfToken(),
    ], 'Gasto registrado');
} catch (InvalidArgumentException $e) {
    JsonResponse::error($e->getMessage(), 400);
} catch (Throwable $e) {
    JsonResponse::error('Error en registro de gastos.', 500);
}
