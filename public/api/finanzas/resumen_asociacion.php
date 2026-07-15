<?php

declare(strict_types=1);

/**
 * Estado de cuenta de asociación.
 * GET ?asociacion_id=
 * admin_general → sidebar de asociaciones; detalle solo si hay selección.
 * admin_asociacion → fuerza su asociación.
 */

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . '_bootstrap.php';

use V2\Config\Database;
use V2\Core\Auth;
use V2\Core\CatalogoOperativo;
use V2\Core\Finanzas;
use V2\Core\Support\JsonResponse;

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
    JsonResponse::error('Permiso denegado para el perfil operativo actual.', 403);
}

$user = Auth::publicProfile();
$restrictAsociacionId = null;
if ($role === Auth::ROLE_ADMIN_ASOCIACION) {
    $restrictAsociacionId = (int) ($user['club_id'] ?? 0);
    if ($restrictAsociacionId <= 0) {
        $restrictAsociacionId = (int) ($user['entidad'] ?? 0);
    }
    if ($restrictAsociacionId <= 0) {
        JsonResponse::error('El admin de asociación no tiene entidad vinculada.', 403);
    }
}

$asociacionId = isset($_GET['asociacion_id']) ? (int) $_GET['asociacion_id'] : 0;
if ($restrictAsociacionId !== null) {
    $asociacionId = $restrictAsociacionId;
}

try {
    $pdo = Database::primaryValidated();
    $finanzas = new Finanzas($pdo);
    $catalogo = new CatalogoOperativo($pdo);

    $sidebar = $catalogo->listarAsociacionesSidebar();
    if ($restrictAsociacionId !== null) {
        $sidebar = array_values(array_filter(
            $sidebar,
            static fn(array $a): bool => (int) ($a['id'] ?? 0) === $restrictAsociacionId
        ));
    }

    $asociacion = null;
    $estado = null;

    if ($asociacionId > 0) {
        try {
            $detalle = $catalogo->asociacionDetalle($asociacionId);
            $asociacion = [
                'id' => (int) ($detalle['id'] ?? $asociacionId),
                'nombre' => (string) ($detalle['nombre'] ?? ''),
                'logo_url' => (string) ($detalle['logo_url'] ?? ''),
            ];
        } catch (Throwable) {
            $asociacion = [
                'id' => $asociacionId,
                'nombre' => '',
                'logo_url' => '',
            ];
        }

        $torneoPreferido = isset($_GET['torneo_id']) ? (int) $_GET['torneo_id'] : 0;
        $estado = $finanzas->obtenerEstadoCuentaAsociacion($asociacionId, $torneoPreferido);
        if ($asociacion['nombre'] === '' && !empty($estado['asociacion_nombre'])) {
            $asociacion['nombre'] = (string) $estado['asociacion_nombre'];
        }
    }

    $torneoActivo = is_array($estado) && isset($estado['torneo']) && is_array($estado['torneo'])
        ? $estado['torneo']
        : $finanzas->obtenerTorneoActivo();

    JsonResponse::ok([
        'rol_activo' => $role,
        'asociacion_id' => $asociacionId > 0 ? $asociacionId : 0,
        'asociacion' => $asociacion,
        'asociaciones_sidebar' => $sidebar,
        'estado_cuenta' => $estado,
        'torneo_activo' => $torneoActivo,
        'torneos' => $asociacionId > 0 ? $finanzas->listarTorneosFinancieros(20, true) : [],
        'csrf_token' => Auth::generateCsrfToken(),
    ], 'Estado de cuenta listo');
} catch (InvalidArgumentException $e) {
    JsonResponse::error($e->getMessage(), 400);
} catch (Throwable $e) {
    JsonResponse::error('Error al generar estado de cuenta.', 500);
}
