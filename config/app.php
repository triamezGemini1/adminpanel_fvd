<?php

declare(strict_types=1);

/**
 * Constantes y helpers de aplicación v2_sandbox.
 * Requiere bootstrap.php previo.
 */

use V2\Config\EnvLoader;

if (!defined('V2_BOOTSTRAPPED')) {
    require_once __DIR__ . DIRECTORY_SEPARATOR . 'bootstrap.php';
}

return [
    'name' => (string) EnvLoader::get('APP_NAME', 'FVD Admin Panel v2'),
    'env' => (string) EnvLoader::get('APP_ENV', 'development'),
    'debug' => (bool) EnvLoader::get('APP_DEBUG', false),
    'url' => (string) EnvLoader::get('APP_URL', ''),
    'key' => (string) EnvLoader::get('APP_KEY', ''),

    'roles' => [
        'admin_general' => 'admin_general',
        'admin_asociacion' => 'admin_asociacion',
        'usuario_comun' => 'usuario_comun',
    ],

    'session' => [
        'name' => (string) EnvLoader::get('SESSION_NAME', 'fvd_v2_session'),
        'lifetime' => (int) EnvLoader::get('SESSION_LIFETIME', 120),
    ],

    'csrf' => [
        'lifetime' => (int) EnvLoader::get('CSRF_TOKEN_LIFETIME', 3600),
    ],

    'db' => [
        'primary' => [
            'host' => (string) EnvLoader::get('DB_HOST', 'localhost'),
            'port' => (string) EnvLoader::get('DB_PORT', '3306'),
            'database' => (string) EnvLoader::get('DB_DATABASE', 'mistorneos_fvd'),
            'charset' => (string) EnvLoader::get('DB_CHARSET', 'utf8mb4'),
        ],
        'secondary' => [
            'host' => (string) EnvLoader::get('DB_SECONDARY_HOST', 'localhost'),
            'port' => (string) EnvLoader::get('DB_SECONDARY_PORT', '3306'),
            'database' => (string) EnvLoader::get('DB_SECONDARY_DATABASE', 'fvdadmin'),
            'charset' => (string) EnvLoader::get('DB_SECONDARY_CHARSET', 'utf8mb4'),
        ],
    ],
];
