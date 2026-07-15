<?php

declare(strict_types=1);

namespace V2\Core;

use PDO;
use RuntimeException;
use V2\Config\Database;
use V2\Config\EnvLoader;

/**
 * Autenticación, sesión segura, CSRF y matriz RBAC de tres vertientes.
 * Roles operativos v2: admin_general | admin_asociacion | usuario_comun
 */
final class Auth
{
    public const ROLE_ADMIN_GENERAL = 'admin_general';
    public const ROLE_ADMIN_ASOCIACION = 'admin_asociacion';
    public const ROLE_USUARIO_COMUN = 'usuario_comun';

    public const ROLES = [
        self::ROLE_ADMIN_GENERAL,
        self::ROLE_ADMIN_ASOCIACION,
        self::ROLE_USUARIO_COMUN,
    ];

    private const SESSION_AUTH_KEY = 'v2_auth';
    private const SESSION_CSRF_KEY = 'v2_csrf';

    /** Mapeo rol BD → perfiles operativos permitidos (prioridad descendente). */
    private const DB_ROLE_CAPABILITIES = [
        'admin_general' => [
            self::ROLE_ADMIN_GENERAL,
            self::ROLE_ADMIN_ASOCIACION,
            self::ROLE_USUARIO_COMUN,
        ],
        'admin_club' => [
            self::ROLE_ADMIN_ASOCIACION,
            self::ROLE_USUARIO_COMUN,
        ],
        'admin_torneo' => [
            self::ROLE_USUARIO_COMUN,
        ],
        'operador' => [
            self::ROLE_USUARIO_COMUN,
        ],
        'usuario' => [
            self::ROLE_USUARIO_COMUN,
        ],
    ];

    private static bool $sessionStarted = false;

    public static function startSession(): void
    {
        if (self::$sessionStarted || session_status() === PHP_SESSION_ACTIVE) {
            self::$sessionStarted = true;
            return;
        }

        $name = (string) EnvLoader::get('SESSION_NAME', 'fvd_v2_session');
        $lifetimeMinutes = (int) EnvLoader::get('SESSION_LIFETIME', 120);

        if (session_status() === PHP_SESSION_NONE) {
            if (!headers_sent()) {
                session_name($name);
                session_set_cookie_params([
                    'lifetime' => $lifetimeMinutes * 60,
                    'path' => '/',
                    'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
                    'httponly' => true,
                    'samesite' => 'Lax',
                ]);
            }

            $started = @session_start();
            if (!$started && PHP_SAPI !== 'cli') {
                throw new RuntimeException('No se pudo iniciar la sesión.');
            }
            // En CLI, si ya hubo output, PHP puede fallar el cookie de sesión; la sesión en memoria sigue siendo útil en tests.
            if (!$started && PHP_SAPI === 'cli' && session_status() !== PHP_SESSION_ACTIVE) {
                // Fallback: forzar array de sesión en proceso
                if (!isset($_SESSION) || !is_array($_SESSION)) {
                    $_SESSION = [];
                }
            }
        }

        self::$sessionStarted = true;
    }

    /**
     * Autentica por username o email + contraseña.
     *
     * @return array<string, mixed> Perfil de sesión
     * @throws RuntimeException Credenciales inválidas o cuenta inactiva
     */
    public static function login(string $identifier, string $password): array
    {
        self::startSession();

        $identifier = trim($identifier);
        $password = trim($password);

        if ($identifier === '' || $password === '') {
            throw new RuntimeException('Usuario y contraseña son obligatorios.');
        }

        $pdo = Database::primaryValidated();
        $stmt = $pdo->prepare(
            'SELECT id, nombre, username, email, password_hash, role,
                    club_id, entidad, status, is_active
             FROM usuarios
             WHERE username = :username OR email = :email
             LIMIT 1'
        );
        $stmt->execute([
            'username' => $identifier,
            'email' => $identifier,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row === false) {
            throw new RuntimeException('Credenciales inválidas.');
        }

        $hash = (string) ($row['password_hash'] ?? '');
        if ($hash === '' || !password_verify($password, $hash)) {
            throw new RuntimeException('Credenciales inválidas.');
        }

        $status = (int) ($row['status'] ?? 1);
        $isActive = (int) ($row['is_active'] ?? 0);
        // Convención legado: status=0 activo; is_active=1 activo
        if ($status !== 0 || $isActive !== 1) {
            throw new RuntimeException('La cuenta no está activa.');
        }

        $dbRole = trim((string) ($row['role'] ?? 'usuario'));
        $allowed = self::capabilitiesForDbRole($dbRole);
        if ($allowed === []) {
            throw new RuntimeException('El rol de la cuenta no está habilitado en v2.');
        }

        $profile = [
            'user_id' => (int) $row['id'],
            'nombre' => trim((string) ($row['nombre'] ?? '')),
            'username' => trim((string) ($row['username'] ?? '')),
            'email' => trim((string) ($row['email'] ?? '')),
            'db_role' => $dbRole,
            'active_role' => $allowed[0],
            'allowed_roles' => $allowed,
            'club_id' => (int) ($row['club_id'] ?? 0),
            'entidad' => (int) ($row['entidad'] ?? 0),
            'logged_at' => time(),
        ];

        session_regenerate_id(true);
        $_SESSION[self::SESSION_AUTH_KEY] = $profile;
        self::rotateCsrfToken();

        return self::publicProfile();
    }

    public static function logout(): void
    {
        self::startSession();
        unset($_SESSION[self::SESSION_AUTH_KEY], $_SESSION[self::SESSION_CSRF_KEY]);

        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION = [];
            if (ini_get('session.use_cookies')) {
                $params = session_get_cookie_params();
                setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'] ?? '', (bool) $params['secure'], (bool) $params['httponly']);
            }
            session_destroy();
        }

        self::$sessionStarted = false;
    }

    public static function check(): bool
    {
        self::startSession();
        $auth = $_SESSION[self::SESSION_AUTH_KEY] ?? null;

        return is_array($auth) && (int) ($auth['user_id'] ?? 0) > 0;
    }

    public static function requireAuth(): void
    {
        if (!self::check()) {
            throw new RuntimeException('No autenticado.', 401);
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function user(): ?array
    {
        if (!self::check()) {
            return null;
        }

        return $_SESSION[self::SESSION_AUTH_KEY];
    }

    /**
     * Perfil público (sin hash ni datos internos sensibles).
     *
     * @return array<string, mixed>
     */
    public static function publicProfile(): array
    {
        self::requireAuth();
        $u = $_SESSION[self::SESSION_AUTH_KEY];

        return [
            'user_id' => (int) $u['user_id'],
            'nombre' => trim((string) $u['nombre']),
            'username' => trim((string) $u['username']),
            'email' => trim((string) $u['email']),
            'db_role' => trim((string) $u['db_role']),
            'active_role' => trim((string) $u['active_role']),
            'allowed_roles' => array_map('trim', $u['allowed_roles'] ?? []),
            'club_id' => (int) ($u['club_id'] ?? 0),
            'entidad' => (int) ($u['entidad'] ?? 0),
        ];
    }

    public static function activeRole(): ?string
    {
        $u = self::user();

        return $u !== null ? trim((string) $u['active_role']) : null;
    }

    public static function hasRole(string $role): bool
    {
        $role = trim($role);
        $u = self::user();
        if ($u === null) {
            return false;
        }

        return in_array($role, $u['allowed_roles'] ?? [], true);
    }

    public static function requireRole(string ...$roles): void
    {
        self::requireAuth();
        $active = self::activeRole();
        foreach ($roles as $role) {
            if ($active === trim($role)) {
                return;
            }
        }
        throw new RuntimeException('Permiso denegado para el perfil operativo actual.', 403);
    }

    /**
     * Cambia el perfil operativo de la sesión si el usuario lo tiene permitido.
     *
     * @throws RuntimeException código 403 embebido si el rol no es válido
     */
    public static function switchRole(string $role): array
    {
        self::requireAuth();

        $role = trim($role);
        if ($role === '' || !in_array($role, self::ROLES, true)) {
            throw new RuntimeException('Rol solicitado inválido.', 400);
        }

        $u = $_SESSION[self::SESSION_AUTH_KEY];
        $allowed = $u['allowed_roles'] ?? [];
        if (!in_array($role, $allowed, true)) {
            throw new RuntimeException('El rol solicitado no está permitido para este usuario.', 403);
        }

        $_SESSION[self::SESSION_AUTH_KEY]['active_role'] = $role;
        self::rotateCsrfToken();

        return self::publicProfile();
    }

    public static function generateCsrfToken(): string
    {
        self::startSession();

        $existing = $_SESSION[self::SESSION_CSRF_KEY] ?? null;
        $lifetime = (int) EnvLoader::get('CSRF_TOKEN_LIFETIME', 3600);

        if (
            is_array($existing)
            && isset($existing['token'], $existing['expires'])
            && is_string($existing['token'])
            && $existing['token'] !== ''
            && (int) $existing['expires'] > time()
        ) {
            return $existing['token'];
        }

        return self::rotateCsrfToken();
    }

    public static function rotateCsrfToken(): string
    {
        self::startSession();
        $lifetime = (int) EnvLoader::get('CSRF_TOKEN_LIFETIME', 3600);
        $token = bin2hex(random_bytes(32));

        $_SESSION[self::SESSION_CSRF_KEY] = [
            'token' => $token,
            'expires' => time() + max(60, $lifetime),
        ];

        return $token;
    }

    public static function validateCsrfToken(?string $token): bool
    {
        self::startSession();

        if ($token === null || trim($token) === '') {
            return false;
        }

        $stored = $_SESSION[self::SESSION_CSRF_KEY] ?? null;
        if (!is_array($stored) || !isset($stored['token'], $stored['expires'])) {
            return false;
        }

        if ((int) $stored['expires'] < time()) {
            return false;
        }

        return hash_equals((string) $stored['token'], trim($token));
    }

    /**
     * Extrae CSRF desde header X-CSRF-Token o body JSON/form.
     */
    public static function extractCsrfFromRequest(?array $body = null): ?string
    {
        $header = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        if (is_string($header) && trim($header) !== '') {
            return trim($header);
        }

        if (is_array($body)) {
            foreach (['csrf_token', 'csrf', '_csrf'] as $key) {
                if (isset($body[$key]) && is_string($body[$key]) && trim($body[$key]) !== '') {
                    return trim($body[$key]);
                }
            }
        }

        if (isset($_POST['csrf_token']) && is_string($_POST['csrf_token'])) {
            return trim($_POST['csrf_token']);
        }

        return null;
    }

    /**
     * @return list<string>
     */
    public static function capabilitiesForDbRole(string $dbRole): array
    {
        $dbRole = trim($dbRole);

        return self::DB_ROLE_CAPABILITIES[$dbRole] ?? [];
    }

    public static function isValidOperationalRole(string $role): bool
    {
        return in_array(trim($role), self::ROLES, true);
    }
}
