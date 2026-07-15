<?php

declare(strict_types=1);

namespace V2\Config;

use PDO;
use PDOException;
use RuntimeException;
use Throwable;

/**
 * Conexión PDO estricta para v2_sandbox (principal + secundaria).
 * En Windows NTFS no puede coexistir Database.php / database.php: este es el único archivo.
 */
final class Database
{
    private static ?PDO $primary = null;
    private static ?PDO $secondary = null;

    public static function primary(): PDO
    {
        if (self::$primary === null) {
            self::$primary = self::connect('primary');
        }

        return self::$primary;
    }

    public static function secondary(): PDO
    {
        if (self::$secondary === null) {
            self::$secondary = self::connect('secondary');
        }

        return self::$secondary;
    }

    public static function trySecondary(): ?PDO
    {
        try {
            return self::secondary();
        } catch (PDOException | RuntimeException $e) {
            return null;
        }
    }

    /**
     * PDO principal validado con SELECT 1.
     *
     * @throws RuntimeException
     */
    public static function primaryValidated(): PDO
    {
        try {
            $pdo = self::primary();
            $stmt = $pdo->query('SELECT 1 AS ok');
            $row = $stmt !== false ? $stmt->fetch(PDO::FETCH_ASSOC) : false;

            if ($row === false || (int) ($row['ok'] ?? 0) !== 1) {
                throw new RuntimeException('La validación SELECT 1 no retornó el resultado esperado.');
            }

            return $pdo;
        } catch (PDOException $e) {
            throw new RuntimeException(
                'Fallo de conexión/validación PDO: ' . $e->getMessage(),
                (int) $e->getCode(),
                $e
            );
        } catch (Throwable $e) {
            if ($e instanceof RuntimeException) {
                throw $e;
            }
            throw new RuntimeException(
                'Error al inicializar la base de datos: ' . $e->getMessage(),
                (int) $e->getCode(),
                $e
            );
        }
    }

    private static function connect(string $type): PDO
    {
        $label = $type;

        try {
            if ($type === 'secondary') {
                $host = (string) EnvLoader::get('DB_SECONDARY_HOST', 'localhost');
                $port = (string) EnvLoader::get('DB_SECONDARY_PORT', '3306');
                $name = (string) EnvLoader::get('DB_SECONDARY_DATABASE', 'fvdadmin');
                $user = (string) EnvLoader::get('DB_SECONDARY_USERNAME', '');
                $pass = (string) EnvLoader::get('DB_SECONDARY_PASSWORD', '');
                $charset = (string) EnvLoader::get('DB_SECONDARY_CHARSET', 'utf8mb4');
                $label = 'secundaria';
            } else {
                $host = (string) EnvLoader::get('DB_HOST', 'localhost');
                $port = (string) EnvLoader::get('DB_PORT', '3306');
                $name = (string) EnvLoader::get('DB_DATABASE', 'mistorneos_fvd');
                $user = (string) EnvLoader::get('DB_USERNAME', 'root');
                $pass = (string) EnvLoader::get('DB_PASSWORD', '');
                $charset = (string) EnvLoader::get('DB_CHARSET', 'utf8mb4');
                $label = 'principal';
            }

            if ($user === '' && $type === 'secondary') {
                throw new RuntimeException('Credenciales de BD secundaria no configuradas.');
            }

            $dsn = sprintf(
                'mysql:host=%s;port=%s;dbname=%s;charset=%s',
                $host,
                $port,
                $name,
                $charset
            );

            return new PDO($dsn, $user, $pass, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_TIMEOUT => 5,
                PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES {$charset} COLLATE {$charset}_unicode_ci",
            ]);
        } catch (PDOException $e) {
            throw new PDOException(
                sprintf('Error de conexión PDO (%s): %s', $label, $e->getMessage()),
                (int) $e->getCode(),
                $e
            );
        }
    }

    public static function reset(): void
    {
        self::$primary = null;
        self::$secondary = null;
    }
}

/**
 * Atajo procedural: conexión principal + SELECT 1.
 *
 * @throws RuntimeException
 */
function database(): PDO
{
    return Database::primaryValidated();
}
