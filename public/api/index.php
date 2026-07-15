<?php

declare(strict_types=1);

/**
 * Índice JSON del API v2.
 * Evita 403 de Apache al acceder a /public/api/ con Options -Indexes.
 */

http_response_code(200);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

echo json_encode([
    'ok' => true,
    'message' => 'API FVD v2 operativa',
    'base' => '/adminpanel_fvd/public/api/',
    'endpoints' => [
        'auth' => [
            'GET  api/auth/csrf.php',
            'POST api/auth/login.php',
            'POST api/auth/logout.php',
            'GET  api/auth/me.php',
            'POST api/auth/switch_role.php',
        ],
        'solicitudes' => [
            'GET  api/solicitudes/listar.php',
            'POST api/solicitudes/procesar.php',
        ],
        'finanzas' => [
            'GET  api/finanzas/resumen_asociacion.php',
            'POST api/finanzas/pago_asociacion.php',
            'GET|POST api/finanzas/registro_gastos.php',
            'GET  api/finanzas/ranking_listar.php',
            'GET  api/finanzas/resultado_evento.php',
        ],
        'campeonatos' => [
            'GET  api/campeonatos/listar.php',
            'GET  api/campeonatos/torneo_activo.php',
            'GET|POST api/campeonatos/detalle.php',
            'GET|POST api/campeonatos/vincular.php',
            'POST api/campeonatos/inscribir_atleta.php',
        ],
    ],
    'ui' => [
        'login' => '/adminpanel_fvd/public/index.html',
        'solicitudes' => '/adminpanel_fvd/public/solicitudes.html',
        'campeonatos' => '/adminpanel_fvd/public/campeonatos.html',
        'finanzas' => '/adminpanel_fvd/public/finanzas.html',
    ],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
