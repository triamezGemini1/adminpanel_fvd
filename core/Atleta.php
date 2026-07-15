<?php

declare(strict_types=1);

namespace V2\Core;

use DateTimeImmutable;
use InvalidArgumentException;
use PDO;
use PDOException;
use RuntimeException;
use Throwable;

/**
 * Identidad del atleta sobre la tabla central `usuarios`.
 * Categorías según reglamento FVD (edad = año actual − año de nacimiento).
 */
final class Atleta
{
    public const STATUS_ACTIVO = 0;
    public const IS_ACTIVE = 1;

    /** Códigos internos para usuarios.categ */
    public const CATEG_DESCONOCIDA = 0;
    public const CATEG_INFANTIL = 1;
    public const CATEG_JUVENIL = 2;
    public const CATEG_ABSOLUTO = 3;
    public const CATEG_MASTER_A = 4;
    public const CATEG_MASTER_B = 5;
    public const CATEG_MASTER_C = 6;

    /** @var list<array{min:int,max:int,label:string,code:int}> */
    private const TABLA_CATEGORIAS = [
        ['min' => 0, 'max' => 12, 'label' => 'Infantil', 'code' => self::CATEG_INFANTIL],
        ['min' => 13, 'max' => 17, 'label' => 'Juvenil', 'code' => self::CATEG_JUVENIL],
        ['min' => 18, 'max' => 49, 'label' => 'Mayor / Absoluto', 'code' => self::CATEG_ABSOLUTO],
        ['min' => 50, 'max' => 59, 'label' => 'Máster A', 'code' => self::CATEG_MASTER_A],
        ['min' => 60, 'max' => 69, 'label' => 'Máster B', 'code' => self::CATEG_MASTER_B],
        ['min' => 70, 'max' => 120, 'label' => 'Máster C', 'code' => self::CATEG_MASTER_C],
    ];

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Categoría FVD comparando año actual vs año de nacimiento.
     */
    public function calcularCategoria(string $fechaNacimiento): string
    {
        $fechaNacimiento = trim($fechaNacimiento);
        if ($fechaNacimiento === '') {
            throw new InvalidArgumentException('La fecha de nacimiento es obligatoria.');
        }

        try {
            $nac = new DateTimeImmutable(substr($fechaNacimiento, 0, 10));
        } catch (Throwable $e) {
            throw new InvalidArgumentException('Fecha de nacimiento inválida.', 0, $e);
        }

        $edadAnios = (int) date('Y') - (int) $nac->format('Y');
        if ($edadAnios < 0 || $edadAnios > 120) {
            throw new InvalidArgumentException('Edad fuera de rango reglamentario.');
        }

        foreach (self::TABLA_CATEGORIAS as $rango) {
            if ($edadAnios >= $rango['min'] && $edadAnios <= $rango['max']) {
                return $rango['label'];
            }
        }

        return 'Fuera de tabla';
    }

    public function codigoCategoria(string $label): int
    {
        $label = trim($label);
        foreach (self::TABLA_CATEGORIAS as $rango) {
            if ($rango['label'] === $label) {
                return $rango['code'];
            }
        }

        return self::CATEG_DESCONOCIDA;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function encontrarPorId(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }

        $st = $this->pdo->prepare(
            'SELECT id, nombre, username, email, cedula, nacionalidad, sexo, fechnac,
                    numfvd, categ, club_id, entidad, status, is_active, role, celular
             FROM usuarios WHERE id = ? LIMIT 1'
        );
        $st->execute([$id]);
        $row = $st->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $this->normalizarFila($row) : null;
    }

    /**
     * @param array<string, mixed> $datos
     */
    public function crear(array $datos): int
    {
        $nombre = trim((string) ($datos['nombre'] ?? ''));
        $cedula = trim((string) ($datos['cedula'] ?? ''));
        $username = trim((string) ($datos['username'] ?? ''));
        $email = trim((string) ($datos['email'] ?? ''));
        $passwordHash = (string) ($datos['password_hash'] ?? '');
        $fechnac = trim((string) ($datos['fechnac'] ?? ''));

        if ($nombre === '' || $cedula === '' || $username === '' || $passwordHash === '') {
            throw new InvalidArgumentException('Faltan campos obligatorios del atleta.');
        }

        $categoriaLabel = $fechnac !== '' ? $this->calcularCategoria($fechnac) : '';
        $categ = $categoriaLabel !== '' ? $this->codigoCategoria($categoriaLabel) : self::CATEG_DESCONOCIDA;

        try {
            $st = $this->pdo->prepare(
                'INSERT INTO usuarios
                    (nombre, cedula, nacionalidad, sexo, fechnac, email, celular, username, password_hash,
                     role, club_id, entidad, categ, status, is_active, numfvd)
                 VALUES
                    (:nombre, :cedula, :nacionalidad, :sexo, :fechnac, :email, :celular, :username, :password_hash,
                     :role, :club_id, :entidad, :categ, :status, :is_active, :numfvd)'
            );
            $st->execute([
                'nombre' => $nombre,
                'cedula' => $cedula,
                'nacionalidad' => trim((string) ($datos['nacionalidad'] ?? 'V')) ?: 'V',
                'sexo' => $this->normalizarSexo($datos['sexo'] ?? 'M'),
                'fechnac' => $fechnac !== '' ? $fechnac : null,
                'email' => $email,
                'celular' => trim((string) ($datos['celular'] ?? '')),
                'username' => $username,
                'password_hash' => $passwordHash,
                'role' => 'usuario',
                'club_id' => (int) ($datos['club_id'] ?? 0),
                'entidad' => (int) ($datos['entidad'] ?? 0),
                'categ' => $categ,
                'status' => (int) ($datos['status'] ?? 1),
                'is_active' => (int) ($datos['is_active'] ?? 0),
                'numfvd' => (int) ($datos['numfvd'] ?? 0),
            ]);

            return (int) $this->pdo->lastInsertId();
        } catch (PDOException $e) {
            throw new RuntimeException('No se pudo crear el atleta: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * @param array<string, mixed> $datos
     */
    public function actualizar(int $id, array $datos): bool
    {
        if ($id <= 0) {
            throw new InvalidArgumentException('ID de atleta inválido.');
        }

        $permitidos = [
            'nombre', 'email', 'celular', 'fechnac', 'sexo', 'nacionalidad',
            'club_id', 'entidad', 'numfvd', 'categ', 'status', 'is_active',
        ];

        if (array_key_exists('fechnac', $datos)) {
            $fn = trim((string) $datos['fechnac']);
            if ($fn !== '') {
                $datos['categ'] = $this->codigoCategoria($this->calcularCategoria($fn));
            }
        }

        $sets = [];
        $params = ['id' => $id];

        foreach ($permitidos as $campo) {
            if (!array_key_exists($campo, $datos)) {
                continue;
            }
            $valor = $datos[$campo];
            if (is_string($valor)) {
                $valor = trim($valor);
            }
            if ($campo === 'sexo') {
                $valor = $this->normalizarSexo($valor);
            }
            $sets[] = "{$campo} = :{$campo}";
            $params[$campo] = $valor === '' ? null : $valor;
        }

        if ($sets === []) {
            return false;
        }

        try {
            $sql = 'UPDATE usuarios SET ' . implode(', ', $sets) . ' WHERE id = :id LIMIT 1';
            $st = $this->pdo->prepare($sql);
            $st->execute($params);

            return $st->rowCount() > 0;
        } catch (PDOException $e) {
            throw new RuntimeException('No se pudo actualizar el atleta: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * Marca al atleta como activo (status=0, is_active=1) y sincroniza categoría.
     */
    public function activar(int $id, ?string $fechnac = null): void
    {
        $atleta = $this->encontrarPorId($id);
        if ($atleta === null) {
            throw new RuntimeException('Atleta no encontrado.', 404);
        }

        $fecha = $fechnac !== null && trim($fechnac) !== ''
            ? trim($fechnac)
            : (string) ($atleta['fechnac'] ?? '');

        $payload = [
            'status' => self::STATUS_ACTIVO,
            'is_active' => self::IS_ACTIVE,
        ];

        if ($fecha !== '') {
            $label = $this->calcularCategoria($fecha);
            $payload['fechnac'] = $fecha;
            $payload['categ'] = $this->codigoCategoria($label);
        }

        $this->actualizar($id, $payload);
    }

    public function asignarNumFvdSiFalta(int $id): int
    {
        $atleta = $this->encontrarPorId($id);
        if ($atleta === null) {
            throw new RuntimeException('Atleta no encontrado.', 404);
        }

        $actual = (int) ($atleta['numfvd'] ?? 0);
        if ($actual > 0) {
            return $actual;
        }

        try {
            $max = (int) $this->pdo->query('SELECT COALESCE(MAX(numfvd), 0) FROM usuarios')->fetchColumn();
            $nuevo = max(1, $max + 1);
            $st = $this->pdo->prepare(
                'UPDATE usuarios SET numfvd = ? WHERE id = ? AND COALESCE(numfvd, 0) < 1 LIMIT 1'
            );
            $st->execute([$nuevo, $id]);
            if ($st->rowCount() < 1) {
                $refresco = $this->encontrarPorId($id);

                return (int) ($refresco['numfvd'] ?? 0);
            }

            return $nuevo;
        } catch (PDOException $e) {
            throw new RuntimeException('No se pudo asignar Nº FVD: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function normalizarFila(array $row): array
    {
        foreach ($row as $k => $v) {
            if (is_string($v)) {
                $row[$k] = trim($v);
            }
        }
        $fechnac = (string) ($row['fechnac'] ?? '');
        $row['categoria'] = $fechnac !== '' ? $this->calcularCategoria($fechnac) : '';

        return $row;
    }

    private function normalizarSexo(mixed $sexo): string
    {
        $s = strtoupper(trim((string) $sexo));
        if ($s === '1' || $s === 'M') {
            return 'M';
        }
        if ($s === '2' || $s === 'F') {
            return 'F';
        }

        return in_array($s, ['M', 'F', 'O'], true) ? $s : 'M';
    }
}
