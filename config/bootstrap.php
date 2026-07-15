<?php

declare(strict_types=1);

/**
 * Bootstrap de la aplicación v2 (raíz del proyecto).
 * Punto de entrada para endpoints en public/api/*.php
 */

if (defined('V2_BOOTSTRAPPED')) {
    return;
}

define('V2_BOOTSTRAPPED', true);
define('V2_ROOT', dirname(__DIR__));
define('V2_CONFIG_DIR', __DIR__);
define('V2_PUBLIC_DIR', V2_ROOT . DIRECTORY_SEPARATOR . 'public');
define('V2_CORE_DIR', V2_ROOT . DIRECTORY_SEPARATOR . 'core');
define('V2_STORAGE_DIR', V2_ROOT . DIRECTORY_SEPARATOR . 'storage');

spl_autoload_register(static function (string $class): void {
    $prefix = 'V2\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $relative = substr($class, strlen($prefix));
    $relativePath = str_replace('\\', DIRECTORY_SEPARATOR, $relative) . '.php';

    $candidates = [
        V2_ROOT . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . $relativePath,
        V2_CORE_DIR . DIRECTORY_SEPARATOR . $relativePath,
        V2_CORE_DIR . DIRECTORY_SEPARATOR . 'Auth' . DIRECTORY_SEPARATOR . basename($relativePath),
        V2_CORE_DIR . DIRECTORY_SEPARATOR . 'Services' . DIRECTORY_SEPARATOR . basename($relativePath),
        V2_CORE_DIR . DIRECTORY_SEPARATOR . 'Repositories' . DIRECTORY_SEPARATOR . basename($relativePath),
        V2_CORE_DIR . DIRECTORY_SEPARATOR . 'Support' . DIRECTORY_SEPARATOR . basename($relativePath),
    ];

    // Mapear V2\Config\* → config/
    if (str_starts_with($relative, 'Config' . DIRECTORY_SEPARATOR) || str_starts_with($relative, 'Config\\')) {
        $configFile = V2_CONFIG_DIR . DIRECTORY_SEPARATOR . substr($relativePath, strlen('Config' . DIRECTORY_SEPARATOR));
        if (is_file($configFile)) {
            require_once $configFile;
            return;
        }
    }

    // Mapear V2\Core\* → core/
    if (str_starts_with($relative, 'Core' . DIRECTORY_SEPARATOR) || str_starts_with($relative, 'Core\\')) {
        $coreFile = V2_CORE_DIR . DIRECTORY_SEPARATOR . substr($relativePath, strlen('Core' . DIRECTORY_SEPARATOR));
        if (is_file($coreFile)) {
            require_once $coreFile;
            return;
        }
    }

    foreach ($candidates as $file) {
        if (is_file($file)) {
            require_once $file;
            return;
        }
    }
});

require_once V2_CONFIG_DIR . DIRECTORY_SEPARATOR . 'EnvLoader.php';
require_once V2_CONFIG_DIR . DIRECTORY_SEPARATOR . 'database.php';

use V2\Config\EnvLoader;

$env = EnvLoader::load(V2_CONFIG_DIR);

// Exponer a $_ENV/putenv para FvdConfig y código legacy (FVD_ADMIN_ENABLED, etc.).
foreach ($env as $key => $value) {
    if (!is_string($key) || $key === '') {
        continue;
    }
    if (is_bool($value)) {
        $str = $value ? 'true' : 'false';
    } elseif (is_scalar($value) || $value === null) {
        $str = (string) ($value ?? '');
    } else {
        continue;
    }
    $_ENV[$key] = $str;
    $_SERVER[$key] = $str;
    if (function_exists('putenv')) {
        @putenv($key . '=' . $str);
    }
}

if (!is_dir(V2_STORAGE_DIR . DIRECTORY_SEPARATOR . 'logs')) {
    @mkdir(V2_STORAGE_DIR . DIRECTORY_SEPARATOR . 'logs', 0755, true);
}

date_default_timezone_set('America/Caracas');

if (function_exists('mb_internal_encoding')) {
    mb_internal_encoding('UTF-8');
}
ini_set('default_charset', 'UTF-8');

$debug = (bool) ($env['APP_DEBUG'] ?? false);
if ($debug) {
    error_reporting(E_ALL);
    ini_set('display_errors', '0');
} else {
    error_reporting(E_ALL & ~E_NOTICE & ~E_DEPRECATED);
    ini_set('display_errors', '0');
}
