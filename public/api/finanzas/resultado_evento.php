<?php

declare(strict_types=1);

/**
 * Resultado contable de un evento/torneo.
 * GET ?torneo_id=
 */

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . '_bootstrap.php';

use V2\Config\Database;
use V2\Core\Auth;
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

$torneoId = isset($_GET['torneo_id']) ? (int) $_GET['torneo_id'] : 0;
if ($torneoId <= 0) {
    JsonResponse::error('Indique torneo_id.', 400);
}

try {
    $pdo = Database::primaryValidated();
    $finanzas = new Finanzas($pdo);

    // Restricción regional: admin_asociacion solo ve torneos de su entidad
    if ($role === Auth::ROLE_ADMIN_ASOCIACION) {
        $user = Auth::publicProfile();
        $entidad = (int) ($user['entidad'] ?? 0);
        $clubId = (int) ($user['club_id'] ?? 0);
        $st = $pdo->prepare('SELECT id, entidad, club_responsable FROM tournaments WHERE id = ? LIMIT 1');
        $st->execute([$torneoId]);
        $t = $st->fetch(PDO::FETCH_ASSOC);
        if (!is_array($t)) {
            JsonResponse::error('Torneo no encontrado.', 404);
        }
        $tEnt = (int) ($t['entidad'] ?? 0);
        $tClub = (int) ($t['club_responsable'] ?? 0);
        $ok = ($entidad > 0 && $tEnt === $entidad)
            || ($clubId > 0 && ($tClub === $clubId || $tEnt === $clubId));
        if (!$ok && $entidad > 0) {
            // permitir si es torneo nacional (entidad 0) solo lectura? System Manager: restringir a su entidad
            if ($tEnt !== $entidad && $tClub !== $clubId) {
                JsonResponse::error('El evento no pertenece a su asociación.', 403);
            }
        }
    }

    $resultado = $finanzas->calcularResultadoEvento($torneoId);

    JsonResponse::ok([
        'rol_activo' => $role,
        'resultado_evento' => $resultado,
        'csrf_token' => Auth::generateCsrfToken(),
    ], 'Resultado de evento calculado');
} catch (InvalidArgumentException $e) {
    JsonResponse::error($e->getMessage(), 400);
} catch (RuntimeException $e) {
    $code = (int) $e->getCode();
    JsonResponse::error($e->getMessage(), $code === 404 ? 404 : 500);
} catch (Throwable $e) {
    JsonResponse::error('Error al calcular resultado del evento.', 500);
}
