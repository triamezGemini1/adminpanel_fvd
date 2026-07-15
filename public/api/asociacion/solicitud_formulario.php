<?php

declare(strict_types=1);

/**
 * Formulario de solicitud regional (afiliación / carnet / traspaso).
 * GET  ?tipo= → contexto del formulario
 * POST JSON → registra solicitud pendiente para validación FVD
 */

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . '_bootstrap.php';

use V2\Config\Database;
use V2\Core\Atleta;
use V2\Core\Auth;
use V2\Core\CatalogoOperativo;
use V2\Core\DashboardAsociacion;
use V2\Core\Solicitud;
use V2\Core\Support\JsonResponse;

Auth::startSession();

if (!Auth::check()) {
    JsonResponse::error('No autenticado.', 401, [
        'data' => ['csrf_token' => Auth::generateCsrfToken()],
    ]);
}

$role = Auth::activeRole();
if ($role !== Auth::ROLE_ADMIN_ASOCIACION && $role !== Auth::ROLE_ADMIN_GENERAL) {
    JsonResponse::error('Permiso denegado.', 403);
}

$user = Auth::publicProfile();
$asociacionId = 0;

if ($role === Auth::ROLE_ADMIN_ASOCIACION) {
    $asociacionId = DashboardAsociacion::asociacionIdFromProfile($user);
    if ($asociacionId <= 0) {
        JsonResponse::error('El admin de asociación no tiene entidad vinculada.', 403);
    }
} else {
    $asociacionId = isset($_GET['asociacion_id']) ? (int) $_GET['asociacion_id'] : 0;
}

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$body = [];

try {
    $pdo = Database::primaryValidated();
    $solicitud = new Solicitud($pdo, new Atleta($pdo));
    $catalogo = new CatalogoOperativo($pdo);

    $tipo = isset($_GET['tipo']) ? trim((string) $_GET['tipo']) : 'afiliacion';

    if ($method === 'POST') {
        $body = v2_read_json_body();
        $tipo = isset($body['tipo']) ? trim((string) $body['tipo']) : $tipo;
        if ($role === Auth::ROLE_ADMIN_GENERAL) {
            $fromBody = (int) ($body['asociacion_id'] ?? 0);
            if ($fromBody > 0) {
                $asociacionId = $fromBody;
            }
        }
    }

    if (!in_array($tipo, Solicitud::TIPOS, true)) {
        $tipo = Solicitud::TIPO_AFILIACION;
    }

    if ($asociacionId <= 0) {
        JsonResponse::error('Indique asociacion_id.', 400);
    }

    $asoc = $catalogo->asociacionDetalle($asociacionId);
    $torneoId = 0;
    try {
        $helper = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR . 'FvdMovimientoTorneoHelper.php';
        if (is_file($helper)) {
            require_once $helper;
            if (class_exists('FvdMovimientoTorneoHelper', false)) {
                $torneoId = (int) (FvdMovimientoTorneoHelper::torneoActivoId($pdo) ?? 0);
            }
        }
    } catch (Throwable $e) {
        $torneoId = 0;
    }

    if ($method === 'GET') {
        $destinos = [];
        if ($tipo === Solicitud::TIPO_TRASPASO) {
            $side = $catalogo->listarAsociacionesPaginado('', 1, 50, '1');
            foreach ($side['asociaciones'] ?? [] as $row) {
                $id = (int) ($row['id'] ?? 0);
                if ($id <= 0 || $id === $asociacionId) {
                    continue;
                }
                $destinos[] = [
                    'id' => $id,
                    'nombre' => (string) ($row['nombre'] ?? ''),
                ];
            }
        }

        JsonResponse::ok([
            'rol_activo' => $role,
            'tipo' => $tipo,
            'titulo' => match ($tipo) {
                Solicitud::TIPO_AFILIACION => 'Solicitud de afiliación',
                Solicitud::TIPO_CARNET => 'Solicitud de carnet',
                Solicitud::TIPO_TRASPASO => 'Solicitud de traspaso',
                default => 'Solicitud',
            },
            'descripcion' => match ($tipo) {
                Solicitud::TIPO_AFILIACION => 'Registre una nueva afiliación. Quedará pendiente hasta validación de la FVD.',
                Solicitud::TIPO_CARNET => 'Solicite carnet para un atleta ya afiliado a su asociación.',
                Solicitud::TIPO_TRASPASO => 'Solicite traspaso de un atleta hacia otra asociación.',
                default => '',
            },
            'asociacion_id' => $asociacionId,
            'asociacion' => [
                'id' => (int) ($asoc['id'] ?? $asociacionId),
                'nombre' => (string) ($asoc['nombre'] ?? ''),
                'logo_url' => (string) ($asoc['logo_url'] ?? ''),
            ],
            'torneo_id' => $torneoId,
            'destinos' => $destinos,
            'csrf_token' => Auth::generateCsrfToken(),
        ], 'Formulario listo');
    }

    if ($method !== 'POST') {
        JsonResponse::error('Método no permitido. Use GET o POST.', 405);
    }

    $csrf = Auth::extractCsrfFromRequest($body);
    if ($csrf === null || $csrf === '') {
        JsonResponse::error('Token CSRF requerido.', 400);
    }
    if (!Auth::validateCsrfToken($csrf)) {
        JsonResponse::error('Token CSRF inválido o expirado.', 403);
    }

    if ($torneoId > 0 && empty($body['torneo_id'])) {
        $body['torneo_id'] = $torneoId;
    }
    $body['tipo'] = $tipo;

    $creada = $solicitud->crearPendiente($asociacionId, $body);

    JsonResponse::ok([
        'rol_activo' => $role,
        'solicitud' => $creada,
        'tipo' => $tipo,
        'asociacion_id' => $asociacionId,
        'csrf_token' => Auth::generateCsrfToken(),
    ], 'Solicitud registrada. La FVD la validará administrativamente.');
} catch (InvalidArgumentException $e) {
    JsonResponse::error($e->getMessage(), 422);
} catch (Throwable $e) {
    JsonResponse::error($e->getMessage(), 500);
}
