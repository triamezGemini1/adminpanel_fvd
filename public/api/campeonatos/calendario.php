<?php

declare(strict_types=1);

/**
 * Calendario de campeonatos/torneos — orden cronológico.
 * admin_asociacion: conteo de inscritos solo de la asociación activa.
 */

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . '_bootstrap.php';

use V2\Config\Database;
use V2\Core\Auth;
use V2\Core\CatalogoOperativo;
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
if (!in_array($role, [Auth::ROLE_ADMIN_GENERAL, Auth::ROLE_ADMIN_ASOCIACION, Auth::ROLE_USUARIO_COMUN], true)) {
    JsonResponse::error('Permiso denegado.', 403);
}

try {
    $catalogo = new CatalogoOperativo(Database::primaryValidated());
    $desde = isset($_GET['desde']) ? trim((string) $_GET['desde']) : null;
    $hasta = isset($_GET['hasta']) ? trim((string) $_GET['hasta']) : null;
    $limite = isset($_GET['limite']) ? (int) $_GET['limite'] : 200;

    $soloActivos = !isset($_GET['todos']) || (string) $_GET['todos'] !== '1';
    $asociacionId = isset($_GET['asociacion_id']) ? (int) $_GET['asociacion_id'] : 0;

    if ($role === Auth::ROLE_ADMIN_ASOCIACION) {
        $user = Auth::publicProfile();
        $asociacionId = (int) ($user['club_id'] ?? 0);
        if ($asociacionId <= 0) {
            $asociacionId = (int) ($user['entidad'] ?? 0);
        }
        if ($asociacionId <= 0) {
            JsonResponse::error('El admin de asociación no tiene entidad vinculada.', 403);
        }
    } elseif ($role !== Auth::ROLE_ADMIN_GENERAL) {
        // usuario_comun: sin filtro regional (solo lectura del calendario general)
        $asociacionId = 0;
    }

    $eventos = $catalogo->calendario($desde, $hasta, $limite, $soloActivos, $asociacionId);

    $porFecha = [];
    foreach ($eventos as $ev) {
        $key = (string) ($ev['fecha_key'] ?? '');
        if ($key === '') {
            continue;
        }
        if (!isset($porFecha[$key])) {
            $porFecha[$key] = [];
        }
        $porFecha[$key][] = $ev;
    }

    JsonResponse::ok([
        'rol_activo' => $role,
        'asociacion_id' => $asociacionId > 0 ? $asociacionId : 0,
        'eventos' => $eventos,
        'eventos_por_fecha' => $porFecha,
        'total' => count($eventos),
        'anio' => (int) date('Y'),
        'csrf_token' => Auth::generateCsrfToken(),
    ], 'Calendario listo');
} catch (\Throwable $e) {
    JsonResponse::error($e->getMessage(), 500);
}
