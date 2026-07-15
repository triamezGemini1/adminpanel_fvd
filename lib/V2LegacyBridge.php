<?php

declare(strict_types=1);

/**
 * Puente sesión V2 → Auth legacy (formularios afiliar / reportes / APIs FVD).
 */
final class V2LegacyBridge
{
    /**
     * @return array{profile:array<string,mixed>,legacy_role:string}
     */
    public static function boot(bool $requireAsociacion = true): array
    {
        require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'bootstrap.php';

        \V2\Core\Auth::startSession();
        if (!\V2\Core\Auth::check()) {
            http_response_code(401);
            if (self::wantsJson()) {
                header('Content-Type: application/json; charset=UTF-8');
                echo json_encode(['ok' => false, 'message' => 'No autenticado'], JSON_UNESCAPED_UNICODE);
            } else {
                // No redirigir al login SPA (rompe el iframe). Mostrar aviso local.
                header('Content-Type: text/html; charset=UTF-8');
                echo '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><title>Sesión</title></head><body style="font-family:sans-serif;padding:1.25rem">';
                echo '<p><strong>Sesión no válida.</strong> Vuelva al panel y vuelva a iniciar sesión.</p>';
                echo '</body></html>';
            }
            exit;
        }

        $role = (string) \V2\Core\Auth::activeRole();
        if ($role !== \V2\Core\Auth::ROLE_ADMIN_ASOCIACION && $role !== \V2\Core\Auth::ROLE_ADMIN_GENERAL) {
            http_response_code(403);
            if (self::wantsJson()) {
                header('Content-Type: application/json; charset=UTF-8');
                echo json_encode(['ok' => false, 'message' => 'Permiso denegado'], JSON_UNESCAPED_UNICODE);
            } else {
                echo '<p>Permiso denegado.</p>';
            }
            exit;
        }

        $profile = \V2\Core\Auth::publicProfile();
        if ($requireAsociacion && $role === \V2\Core\Auth::ROLE_ADMIN_ASOCIACION) {
            $clubId = (int) ($profile['club_id'] ?? 0);
            if ($clubId <= 0) {
                $clubId = (int) ($profile['entidad'] ?? 0);
            }
            if ($clubId <= 0) {
                http_response_code(403);
                echo $requireAsociacion && !self::wantsJson()
                    ? '<p>El admin de asociación no tiene entidad vinculada.</p>'
                    : '';
                if (self::wantsJson()) {
                    header('Content-Type: application/json; charset=UTF-8');
                    echo json_encode(['ok' => false, 'message' => 'Sin asociación vinculada'], JSON_UNESCAPED_UNICODE);
                }
                exit;
            }
        }

        if (!defined('APP_BOOTSTRAPPED')) {
            define('APP_BOOTSTRAPPED', true);
        }
        if (!defined('APP_ROOT')) {
            define('APP_ROOT', dirname(__DIR__));
        }
        if (!defined('APP_CONFIG_DIR')) {
            define('APP_CONFIG_DIR', APP_ROOT . DIRECTORY_SEPARATOR . 'config_legacy');
        }
        if (!defined('URL_BASE')) {
            define('URL_BASE', '/adminpanel_fvd/public');
        }

        // APP_BOOTSTRAPPED ya está definido (sesión V2): db_config no carga bootstrap legacy.
        // Hay que registrar Env a mano para DB::pdo() / Auth::clubOperativoAsociacion().
        require_once APP_ROOT . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR . 'Env.php';
        \Env::load();

        require_once APP_CONFIG_DIR . DIRECTORY_SEPARATOR . 'db.php';
        require_once APP_CONFIG_DIR . DIRECTORY_SEPARATOR . 'csrf.php';
        require_once APP_CONFIG_DIR . DIRECTORY_SEPARATOR . 'auth.php';
        require_once APP_ROOT . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR . 'app_helpers.php';
        require_once APP_ROOT . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR . 'FvdConfig.php';
        require_once APP_ROOT . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR . 'FvdAdminGate.php';

        $legacyRole = $role === \V2\Core\Auth::ROLE_ADMIN_GENERAL ? 'admin_general' : 'admin_club';
        $_SESSION['user'] = [
            'id' => (int) ($profile['user_id'] ?? 0),
            'username' => (string) ($profile['username'] ?? ''),
            'role' => $legacyRole,
            'role_original' => $legacyRole,
            'email' => (string) ($profile['email'] ?? ''),
            'uuid' => '',
            'photo_path' => '',
            'club_id' => (int) ($profile['club_id'] ?? 0),
            'entidad' => (int) ($profile['entidad'] ?? 0),
            'organizacion_id' => \FvdConfig::ORGANIZACION_ID,
        ];
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }

        return [
            'profile' => $profile,
            'legacy_role' => $legacyRole,
        ];
    }

    private static function wantsJson(): bool
    {
        $accept = (string) ($_SERVER['HTTP_ACCEPT'] ?? '');
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '');

        return str_contains($accept, 'application/json') || str_contains($uri, '/api/');
    }
}
