<?php

declare(strict_types=1);

/**
 * Lista campeonatos/torneos.
 * - Con page/q/clase → listado admin paginado (SPA)
 * - Con torneo_id → detalle (+ inscritos opcionales)
 * - Legacy → agrupación por estatus operativo
 */

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . '_bootstrap.php';

use V2\Config\Database;
use V2\Core\Atleta;
use V2\Core\Auth;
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
$filtro = isset($_GET['estatus']) ? trim((string) $_GET['estatus']) : 'todos';
$torneoId = isset($_GET['torneo_id']) ? (int) $_GET['torneo_id'] : 0;
$conInscritos = isset($_GET['con_inscritos']) && (string) $_GET['con_inscritos'] === '1';
$modoPanel = array_key_exists('page', $_GET)
    || array_key_exists('q', $_GET)
    || array_key_exists('clase', $_GET)
    || array_key_exists('per_page', $_GET);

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
}

try {
    $pdo = Database::primaryValidated();
    $torneoSvc = new Torneo($pdo, new Atleta($pdo));

    if ($torneoId > 0) {
        $detalle = $torneoSvc->obtener($torneoId);
        $inscritos = $conInscritos
            ? $torneoSvc->listarInscritos($torneoId, 500, $asociacionId)
            : [];
        JsonResponse::ok([
            'rol_activo' => Auth::activeRole(),
            'filtro' => $filtro,
            'totales' => $torneoSvc->contarPorEstatusOperativo(),
            'items' => [],
            'torneo' => $detalle,
            'inscritos' => $inscritos,
            'con_inscritos' => $conInscritos,
            'asociacion_id' => $asociacionId > 0 ? $asociacionId : 0,
            'bitacora' => $torneoSvc->bitacoraInscripciones(25),
            'csrf_token' => Auth::generateCsrfToken(),
        ], 'Campeonatos listados');
    }

    if ($modoPanel) {
        $pageData = $torneoSvc->listarAdmin(
            isset($_GET['q']) ? trim((string) $_GET['q']) : '',
            isset($_GET['page']) ? (int) $_GET['page'] : 1,
            isset($_GET['per_page']) ? (int) $_GET['per_page'] : 15,
            $filtro !== '' ? $filtro : 'todos',
            isset($_GET['clase']) ? trim((string) $_GET['clase']) : 'todas'
        );

        JsonResponse::ok([
            'rol_activo' => Auth::activeRole(),
            'filtro' => $pageData['estatus'],
            'q' => $pageData['q'],
            'page' => $pageData['page'],
            'per_page' => $pageData['per_page'],
            'total' => $pageData['total'],
            'clase' => $pageData['clase'],
            'totales' => $pageData['totales'],
            'items' => $pageData['items'],
            'torneo' => null,
            'inscritos' => [],
            'csrf_token' => Auth::generateCsrfToken(),
        ], 'Campeonatos listados');
    }

    $agrupados = $torneoSvc->listarPorEstatusOperativo();
    if ($filtro !== 'todos' && $filtro !== '' && !in_array($filtro, ['0', '1'], true)) {
        $lista = $torneoSvc->listarClasificados($filtro);
    } else {
        $lista = $torneoSvc->listarClasificados(null);
    }

    JsonResponse::ok([
        'rol_activo' => Auth::activeRole(),
        'filtro' => $filtro,
        'totales' => [
            'abiertos' => count($agrupados['abiertos']),
            'cerrados' => count($agrupados['cerrados']),
            'finalizados' => count($agrupados['finalizados']),
            'otros' => count($agrupados['otros']),
            'todos' => count($lista),
        ],
        'por_estatus' => $agrupados,
        'items' => $lista,
        'torneo' => null,
        'inscritos' => [],
        'con_inscritos' => false,
        'bitacora' => $torneoSvc->bitacoraInscripciones(25),
        'csrf_token' => Auth::generateCsrfToken(),
    ], 'Campeonatos listados');
} catch (Throwable $e) {
    JsonResponse::error('Error al listar campeonatos.', 500);
}
