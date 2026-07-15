<?php

declare(strict_types=1);

/**
 * Lista solicitudes (afiliación / traspaso / carnet) según rol activo.
 * Panel SPA: sidebar por asociaciones con movimiento del tipo + reporte paginado.
 * Legacy (solicitudes.html): listado plano si no envía page/asociacion_id.
 */

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . '_bootstrap.php';

use V2\Config\Database;
use V2\Core\Atleta;
use V2\Core\Auth;
use V2\Core\CatalogoOperativo;
use V2\Core\Solicitud;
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
        JsonResponse::error('El admin de asociación no tiene asociación vinculada.', 403);
    }
}

$estatusParam = isset($_GET['estatus']) ? trim((string) $_GET['estatus']) : 'pendiente';
$estatus = match ($estatusParam) {
    'aprobada', '1' => Solicitud::ESTATUS_APROBADA,
    'rechazada', '2' => Solicitud::ESTATUS_RECHAZADA,
    'todas', 'all' => null,
    default => Solicitud::ESTATUS_PENDIENTE,
};

$tipo = isset($_GET['tipo']) ? trim((string) $_GET['tipo']) : 'todas';
$q = isset($_GET['q']) ? trim((string) $_GET['q']) : '';
$page = isset($_GET['page']) ? (int) $_GET['page'] : 1;
$perPage = isset($_GET['per_page']) ? (int) $_GET['per_page'] : 15;
$limiteLegacy = isset($_GET['limite']) ? (int) $_GET['limite'] : 200;

$modoPanel = array_key_exists('asociacion_id', $_GET) || array_key_exists('page', $_GET);

$asociacionId = isset($_GET['asociacion_id']) ? (int) $_GET['asociacion_id'] : 0;
if ($restrictAsociacionId !== null) {
    $asociacionId = $restrictAsociacionId;
}

try {
    $pdo = Database::primaryValidated();
    $atleta = new Atleta($pdo);
    $servicio = new Solicitud($pdo, $atleta);
    $catalogo = new CatalogoOperativo($pdo);

    $sidebar = $servicio->listarAsociacionesConMovimientos(
        $tipo,
        $estatus,
        $restrictAsociacionId
    );

    if (!$modoPanel) {
        $scope = $restrictAsociacionId;
        $contadores = $servicio->contadoresPendientes($scope);
        $items = $servicio->listar($estatus, $scope, $tipo, $limiteLegacy);

        JsonResponse::ok([
            'rol_activo' => $role,
            'asociacion_id' => $scope,
            'asociaciones_sidebar' => $sidebar,
            'filtros' => [
                'estatus' => $estatusParam,
                'tipo' => $tipo,
            ],
            'contadores' => [
                'pendientes_total' => (int) ($contadores['pendiente'] ?? 0),
                'afiliaciones' => (int) ($contadores['afiliacion'] ?? 0),
                'traspasos' => (int) ($contadores['traspaso'] ?? 0),
                'carnets' => (int) ($contadores['carnet'] ?? 0),
            ],
            'items' => $items,
            'csrf_token' => Auth::generateCsrfToken(),
        ], 'Solicitudes listadas');
    }

    $contadoresScope = ($asociacionId > 0) ? $asociacionId : $restrictAsociacionId;
    $contadores = $servicio->contadoresPendientes($contadoresScope);

    $asociacion = null;
    $stats = [
        'pendientes_total' => (int) ($contadores['pendiente'] ?? 0),
        'afiliaciones' => (int) ($contadores['afiliacion'] ?? 0),
        'traspasos' => (int) ($contadores['traspaso'] ?? 0),
        'carnets' => (int) ($contadores['carnet'] ?? 0),
        'asociacion_nombre' => '',
        'logo_url' => '',
    ];

    if ($asociacionId > 0) {
        foreach ($sidebar as $side) {
            if ((int) ($side['id'] ?? 0) === $asociacionId) {
                $stats['asociacion_nombre'] = (string) ($side['nombre'] ?? '');
                break;
            }
        }

        try {
            $detalle = $catalogo->asociacionDetalle($asociacionId);
            $asociacion = [
                'id' => (int) ($detalle['id'] ?? $asociacionId),
                'nombre' => (string) ($detalle['nombre'] ?? $stats['asociacion_nombre']),
                'logo_url' => (string) ($detalle['logo_url'] ?? ''),
            ];
            $stats['asociacion_nombre'] = (string) ($asociacion['nombre'] ?? '');
            $stats['logo_url'] = (string) ($asociacion['logo_url'] ?? '');
        } catch (Throwable) {
            $asociacion = [
                'id' => $asociacionId,
                'nombre' => $stats['asociacion_nombre'],
                'logo_url' => '',
            ];
        }

        $pageData = $servicio->listarPaginado(
            $estatus,
            $asociacionId,
            $tipo,
            $q,
            $page,
            $perPage
        );
    } else {
        $pageData = [
            'items' => [],
            'total' => 0,
            'page' => 1,
            'per_page' => max(1, min(50, $perPage)),
        ];
    }

    JsonResponse::ok([
        'rol_activo' => $role,
        'asociacion_id' => $asociacionId > 0 ? $asociacionId : 0,
        'asociacion' => $asociacion,
        'asociaciones_sidebar' => $sidebar,
        'filtros' => [
            'estatus' => $estatusParam,
            'tipo' => $tipo,
            'q' => $q,
        ],
        'q' => $q,
        'page' => $pageData['page'],
        'per_page' => $pageData['per_page'],
        'total' => $pageData['total'],
        'contadores' => [
            'pendientes_total' => $stats['pendientes_total'],
            'afiliaciones' => $stats['afiliaciones'],
            'traspasos' => $stats['traspasos'],
            'carnets' => $stats['carnets'],
        ],
        'stats' => $stats,
        'items' => $pageData['items'],
        'csrf_token' => Auth::generateCsrfToken(),
    ], 'Solicitudes listadas');
} catch (Throwable $e) {
    JsonResponse::error('Error al listar solicitudes.', 500);
}
