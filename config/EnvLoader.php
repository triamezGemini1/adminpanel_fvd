<?php

declare(strict_types=1);

namespace V2\Config;

/**
 * Carga de variables de entorno para v2.
 * Prioridad: env.local.php > .env en la raíz del proyecto (padre de config/) > defaults.
 */
final class EnvLoader
{
    private static ?array $vars = null;

    public static function load(string $configDir): array
    {
        if (self::$vars !== null) {
            return self::$vars;
        }

        $defaults = require $configDir . DIRECTORY_SEPARATOR . 'env.example.php';
        $merged = $defaults;

        // Raíz del proyecto = directorio padre de config/
        $projectEnv = dirname($configDir) . DIRECTORY_SEPARATOR . '.env';
        if (is_file($projectEnv) && is_readable($projectEnv)) {
            $merged = array_merge($merged, self::parseDotEnv($projectEnv));
        }

        $local = $configDir . DIRECTORY_SEPARATOR . 'env.local.php';
        if (is_file($local) && is_readable($local)) {
            $localVars = require $local;
            if (is_array($localVars)) {
                $merged = array_merge($merged, $localVars);
            }
        }

        self::$vars = $merged;

        return self::$vars;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        if (self::$vars === null) {
            throw new \RuntimeException('EnvLoader::load() debe ejecutarse antes de get().');
        }

        return self::$vars[$key] ?? $default;
    }

    public static function all(): array
    {
        if (self::$vars === null) {
            throw new \RuntimeException('EnvLoader::load() debe ejecutarse antes de all().');
        }

        return self::$vars;
    }

    private static function parseDotEnv(string $path): array
    {
        $result = [];
        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            return $result;
        }

        $allowed = [
            'APP_ENV', 'APP_DEBUG', 'APP_URL', 'APP_KEY',
            'DB_HOST', 'DB_PORT', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD', 'DB_CHARSET',
            'DB_SECONDARY_HOST', 'DB_SECONDARY_PORT', 'DB_SECONDARY_DATABASE',
            'DB_SECONDARY_USERNAME', 'DB_SECONDARY_PASSWORD', 'DB_SECONDARY_CHARSET',
            'SESSION_NAME', 'SESSION_LIFETIME', 'CSRF_KEY', 'CSRF_TOKEN_LIFETIME',
            'FVD_ADMIN_ENABLED', 'FVD_INSTITUTIONAL_ONLY',
        ];

        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            if (!str_contains($line, '=')) {
                continue;
            }
            [$key, $value] = explode('=', $line, 2);
            $key = trim($key);
            if (!in_array($key, $allowed, true)) {
                continue;
            }
            $value = trim($value);
            if (
                (str_starts_with($value, '"') && str_ends_with($value, '"'))
                || (str_starts_with($value, "'") && str_ends_with($value, "'"))
            ) {
                $value = substr($value, 1, -1);
            }
            if ($key === 'APP_DEBUG') {
                $result[$key] = filter_var($value, FILTER_VALIDATE_BOOLEAN);
            } elseif (in_array($key, ['SESSION_LIFETIME', 'CSRF_TOKEN_LIFETIME', 'DB_PORT', 'DB_SECONDARY_PORT'], true)) {
                $result[$key] = (int) $value;
            } else {
                $result[$key] = $value;
            }
        }

        return $result;
    }
}
