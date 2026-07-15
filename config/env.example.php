<?php

declare(strict_types=1);

/**
 * Plantilla de entorno para v2_sandbox.
 * Copiar a env.local.php y ajustar credenciales.
 * NO versionar env.local.php con secretos reales.
 */

return [
    'APP_ENV' => 'development',
    'APP_DEBUG' => true,
    'APP_NAME' => 'FVD Admin Panel v2',
    'APP_URL' => 'http://localhost/adminpanel_fvd/public',
    'APP_KEY' => 'cambiar_por_clave_aleatoria_de_64_caracteres',

    'DB_HOST' => 'localhost',
    'DB_PORT' => '3306',
    'DB_DATABASE' => 'mistorneos_fvd',
    'DB_USERNAME' => 'root',
    'DB_PASSWORD' => '',
    'DB_CHARSET' => 'utf8mb4',

    'DB_SECONDARY_HOST' => 'localhost',
    'DB_SECONDARY_PORT' => '3306',
    'DB_SECONDARY_DATABASE' => 'fvdadmin',
    'DB_SECONDARY_USERNAME' => 'root',
    'DB_SECONDARY_PASSWORD' => '',
    'DB_SECONDARY_CHARSET' => 'utf8mb4',

    'SESSION_NAME' => 'fvd_v2_session',
    'SESSION_LIFETIME' => 120,
    'CSRF_TOKEN_LIFETIME' => 3600,

    'LOG_LEVEL' => 'debug',
    'LOG_PATH' => 'storage/logs/app.log',

    /** true = Supervisión + Finanzas + módulos extendidos del panel AG */
    'FVD_ADMIN_ENABLED' => true,
    /** true = Campeonatos institucionales; false = torneo_gestion clásico */
    'FVD_INSTITUTIONAL_ONLY' => true,
];
