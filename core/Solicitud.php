<?php

declare(strict_types=1);

namespace V2\Core;

use InvalidArgumentException;
use PDO;
use PDOException;
use RuntimeException;
use Throwable;

/**
 * Flujo de trámites Afiliación / Traspaso / Carnet sobre `movimiento_torneo`.
 * Al aprobar afiliación: estatus aprobada + atleta activo, en la misma transacción.
 */
final class Solicitud
{
    public const ESTATUS_PENDIENTE = 0;
    public const ESTATUS_APROBADA = 1;
    public const ESTATUS_RECHAZADA = 2;

    public const TIPO_AFILIACION = 'afiliacion';
    public const TIPO_TRASPASO = 'traspaso';
    public const TIPO_CARNET = 'carnet';

    /** @var list<string> */
    public const TIPOS = [
        self::TIPO_AFILIACION,
        self::TIPO_TRASPASO,
        self::TIPO_CARNET,
    ];

    public function __construct(
        private readonly PDO $pdo,
        private readonly Atleta $atleta
    ) {
    }

    /**
     * @return array{total:int,pendiente:int,afiliacion:int,traspaso:int,carnet:int}
     */
    public function contadoresPendientes(?int $asociacionId = null): array
    {
        $out = [
            'total' => 0,
            'pendiente' => 0,
            'afiliacion' => 0,
            'traspaso' => 0,
            'carnet' => 0,
        ];

        try {
            [$where, $params] = $this->whereBase(null, $asociacionId, true);
            $sqlBase = 'FROM movimiento_torneo m WHERE ' . $where;

            $st = $this->pdo->prepare("SELECT COUNT(*) {$sqlBase}");
            $st->execute($params);
            $out['total'] = (int) $st->fetchColumn();

            [$whereP, $paramsP] = $this->whereBase(self::ESTATUS_PENDIENTE, $asociacionId, true);
            $st = $this->pdo->prepare('SELECT COUNT(*) FROM movimiento_torneo m WHERE ' . $whereP);
            $st->execute($paramsP);
            $out['pendiente'] = (int) $st->fetchColumn();

            foreach ([self::TIPO_AFILIACION, self::TIPO_TRASPASO, self::TIPO_CARNET] as $tipo) {
                [$w, $p] = $this->whereBase(self::ESTATUS_PENDIENTE, $asociacionId, true, $tipo);
                $col = $tipo;
                $st = $this->pdo->prepare(
                    "SELECT COALESCE(SUM(m.{$col}), 0) FROM movimiento_torneo m WHERE {$w}"
                );
                $st->execute($p);
                $out[$tipo] = (int) $st->fetchColumn();
            }
        } catch (Throwable $e) {
            throw new RuntimeException('Error al calcular contadores: ' . $e->getMessage(), 0, $e);
        }

        return $out;
    }

    /**
     * Asociaciones con al menos un movimiento del tipo/estatus dado.
     *
     * @return list<array{id:int,nombre:string,movimientos:int}>
     */
    public function listarAsociacionesConMovimientos(
        string $tipo = 'todas',
        ?int $estatus = self::ESTATUS_PENDIENTE,
        ?int $restrictAsociacionId = null
    ): array {
        $tipo = trim($tipo);
        if ($tipo !== 'todas' && !in_array($tipo, self::TIPOS, true)) {
            $tipo = 'todas';
        }

        $asocFiltro = ($restrictAsociacionId !== null && $restrictAsociacionId > 0)
            ? $restrictAsociacionId
            : null;
        [$where, $params] = $this->whereBase(
            $estatus,
            $asocFiltro,
            true,
            $tipo === 'todas' ? null : $tipo
        );
        $where .= ' AND m.asociacion_id > 0';

        try {
            $sql = "
                SELECT c.id, c.nombre, COUNT(m.id) AS movimientos
                FROM movimiento_torneo m
                INNER JOIN clubes c ON c.id = m.asociacion_id
                WHERE {$where}
                GROUP BY c.id, c.nombre
                HAVING movimientos > 0
                ORDER BY c.nombre ASC
            ";
            $st = $this->pdo->prepare($sql);
            $st->execute($params);
            $out = [];
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $out[] = [
                    'id' => (int) ($row['id'] ?? 0),
                    'nombre' => trim((string) ($row['nombre'] ?? '')),
                    'movimientos' => (int) ($row['movimientos'] ?? 0),
                ];
            }

            return $out;
        } catch (PDOException $e) {
            throw new RuntimeException('Error al listar asociaciones con movimientos: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * @return array{items:list<array<string,mixed>>,total:int,page:int,per_page:int}
     */
    public function listarPaginado(
        ?int $estatus = self::ESTATUS_PENDIENTE,
        ?int $asociacionId = null,
        string $tipo = 'todas',
        string $q = '',
        int $page = 1,
        int $perPage = 15
    ): array {
        $tipo = trim($tipo);
        if ($tipo !== 'todas' && !in_array($tipo, self::TIPOS, true)) {
            $tipo = 'todas';
        }

        [$where, $params] = $this->whereBase($estatus, $asociacionId, true, $tipo === 'todas' ? null : $tipo);
        $q = trim($q);
        if ($q !== '') {
            $where .= ' AND (u.nombre LIKE ? OR m.cedula LIKE ? OR CAST(m.numfvd AS CHAR) LIKE ?)';
            $like = '%' . $q . '%';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        $perPage = max(1, min(50, $perPage));
        $page = max(1, $page);
        $offset = ($page - 1) * $perPage;

        try {
            $stCount = $this->pdo->prepare(
                "SELECT COUNT(*)
                 FROM movimiento_torneo m
                 LEFT JOIN usuarios u ON u.id = m.id_usuario AND m.id_usuario > 0
                 WHERE {$where}"
            );
            $stCount->execute($params);
            $total = (int) $stCount->fetchColumn();

            $sql = "
                SELECT m.id, m.id_usuario, m.cedula, m.numfvd, m.sexo, m.asociacion_id,
                       m.estatus, m.afiliacion, m.traspaso, m.carnet, m.grupo_nombre,
                       m.created_at, m.updated_at,
                       u.nombre AS atleta_nombre, u.email AS atleta_email, u.fechnac,
                       u.club_id AS atleta_club_id, u.status AS atleta_status,
                       c.nombre AS asociacion_nombre
                FROM movimiento_torneo m
                LEFT JOIN usuarios u ON u.id = m.id_usuario AND m.id_usuario > 0
                LEFT JOIN clubes c ON c.id = m.asociacion_id
                WHERE {$where}
                ORDER BY m.created_at DESC, m.id DESC
                LIMIT {$perPage} OFFSET {$offset}
            ";
            $st = $this->pdo->prepare($sql);
            $st->execute($params);
            $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

            $items = [];
            foreach ($rows as $row) {
                $items[] = $this->formatearFila($row);
            }

            return [
                'items' => $items,
                'total' => $total,
                'page' => $page,
                'per_page' => $perPage,
            ];
        } catch (PDOException $e) {
            throw new RuntimeException('Error al listar solicitudes: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listar(
        ?int $estatus = self::ESTATUS_PENDIENTE,
        ?int $asociacionId = null,
        string $tipo = 'todas',
        int $limite = 200
    ): array {
        $tipo = trim($tipo);
        if ($tipo !== 'todas' && !in_array($tipo, self::TIPOS, true)) {
            $tipo = 'todas';
        }

        [$where, $params] = $this->whereBase($estatus, $asociacionId, true, $tipo === 'todas' ? null : $tipo);
        $limite = max(1, min(500, $limite));

        try {
            $sql = "
                SELECT m.id, m.id_usuario, m.cedula, m.numfvd, m.sexo, m.asociacion_id,
                       m.estatus, m.afiliacion, m.traspaso, m.carnet, m.grupo_nombre,
                       m.created_at, m.updated_at,
                       u.nombre AS atleta_nombre, u.email AS atleta_email, u.fechnac,
                       u.club_id AS atleta_club_id, u.status AS atleta_status,
                       c.nombre AS asociacion_nombre
                FROM movimiento_torneo m
                LEFT JOIN usuarios u ON u.id = m.id_usuario AND m.id_usuario > 0
                LEFT JOIN clubes c ON c.id = m.asociacion_id
                WHERE {$where}
                ORDER BY m.created_at DESC, m.id DESC
                LIMIT {$limite}
            ";
            $st = $this->pdo->prepare($sql);
            $st->execute($params);
            $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

            $out = [];
            foreach ($rows as $row) {
                $out[] = $this->formatearFila($row);
            }

            return $out;
        } catch (PDOException $e) {
            throw new RuntimeException('Error al listar solicitudes: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function obtener(int $id): array
    {
        if ($id <= 0) {
            throw new InvalidArgumentException('ID de solicitud inválido.');
        }

        $st = $this->pdo->prepare(
            "SELECT m.*, u.nombre AS atleta_nombre, u.email AS atleta_email, u.fechnac,
                    u.club_id AS atleta_club_id, u.status AS atleta_status,
                    c.nombre AS asociacion_nombre
             FROM movimiento_torneo m
             LEFT JOIN usuarios u ON u.id = m.id_usuario AND m.id_usuario > 0
             LEFT JOIN clubes c ON c.id = m.asociacion_id
             WHERE m.id = ? AND " . $this->sqlEsSolicitud('m') . '
             LIMIT 1'
        );
        $st->execute([$id]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            throw new RuntimeException('Solicitud no encontrada.', 404);
        }

        return $this->formatearFila($row);
    }

    /**
     * Aprueba la solicitud. En afiliación: estatus aprobada + atleta activo + sync movimiento (atómico).
     *
     * @return array<string, mixed>
     */
    public function aprobar(int $id, int $adminId): array
    {
        if ($adminId <= 0) {
            throw new InvalidArgumentException('Administrador inválido.');
        }

        try {
            $this->pdo->beginTransaction();

            $st = $this->pdo->prepare(
                'SELECT * FROM movimiento_torneo WHERE id = ? FOR UPDATE'
            );
            $st->execute([$id]);
            $row = $st->fetch(PDO::FETCH_ASSOC);
            if (!is_array($row) || !$this->filaEsSolicitud($row)) {
                throw new RuntimeException('Solicitud no encontrada.', 404);
            }
            if ((int) ($row['estatus'] ?? -1) !== self::ESTATUS_PENDIENTE) {
                throw new RuntimeException('La solicitud no está pendiente.', 409);
            }

            $tipo = $this->resolverTipo($row);
            $userId = (int) ($row['id_usuario'] ?? 0);

            if ($tipo === self::TIPO_AFILIACION) {
                if ($userId <= 0) {
                    throw new RuntimeException('La afiliación no tiene atleta asociado.', 422);
                }
                $numfvd = $this->atleta->asignarNumFvdSiFalta($userId);
                $this->atleta->activar($userId);

                $ced = trim((string) ($row['cedula'] ?? ''));
                $atleta = $this->atleta->encontrarPorId($userId);
                if ($atleta !== null && trim((string) ($atleta['cedula'] ?? '')) !== '') {
                    $ced = trim((string) $atleta['cedula']);
                }

                $up = $this->pdo->prepare(
                    'UPDATE movimiento_torneo
                     SET estatus = :estatus, numfvd = :numfvd, cedula = :cedula, updated_at = CURRENT_TIMESTAMP
                     WHERE id = :id AND estatus = :pendiente LIMIT 1'
                );
                $up->execute([
                    'estatus' => self::ESTATUS_APROBADA,
                    'numfvd' => $numfvd,
                    'cedula' => $ced,
                    'id' => $id,
                    'pendiente' => self::ESTATUS_PENDIENTE,
                ]);
                if ($up->rowCount() < 1) {
                    throw new RuntimeException('No se pudo aprobar la afiliación.', 409);
                }
            } elseif ($tipo === self::TIPO_TRASPASO) {
                $destClub = $this->parseDestinoClub((string) ($row['grupo_nombre'] ?? ''));
                $up = $this->pdo->prepare(
                    'UPDATE movimiento_torneo
                     SET estatus = :estatus, updated_at = CURRENT_TIMESTAMP
                     WHERE id = :id AND estatus = :pendiente LIMIT 1'
                );
                $up->execute([
                    'estatus' => self::ESTATUS_APROBADA,
                    'id' => $id,
                    'pendiente' => self::ESTATUS_PENDIENTE,
                ]);
                if ($up->rowCount() < 1) {
                    throw new RuntimeException('No se pudo aprobar el traspaso.', 409);
                }
                if ($destClub > 0 && $userId > 0) {
                    $this->atleta->actualizar($userId, ['club_id' => $destClub]);
                }
            } elseif ($tipo === self::TIPO_CARNET) {
                $up = $this->pdo->prepare(
                    'UPDATE movimiento_torneo
                     SET estatus = :estatus, updated_at = CURRENT_TIMESTAMP
                     WHERE id = :id AND estatus = :pendiente LIMIT 1'
                );
                $up->execute([
                    'estatus' => self::ESTATUS_APROBADA,
                    'id' => $id,
                    'pendiente' => self::ESTATUS_PENDIENTE,
                ]);
                if ($up->rowCount() < 1) {
                    throw new RuntimeException('No se pudo aprobar el carnet.', 409);
                }
            } else {
                throw new RuntimeException('Tipo de solicitud no reconocido.', 422);
            }

            $this->pdo->commit();

            return $this->obtener($id);
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            if ($e instanceof RuntimeException || $e instanceof InvalidArgumentException) {
                throw $e;
            }
            throw new RuntimeException('Error al aprobar solicitud: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rechazar(int $id, int $adminId, string $motivo): array
    {
        if ($adminId <= 0) {
            throw new InvalidArgumentException('Administrador inválido.');
        }
        $motivo = trim($motivo);
        if ($motivo === '') {
            throw new InvalidArgumentException('El motivo de rechazo es obligatorio.');
        }

        try {
            $this->pdo->beginTransaction();

            $st = $this->pdo->prepare('SELECT * FROM movimiento_torneo WHERE id = ? FOR UPDATE');
            $st->execute([$id]);
            $row = $st->fetch(PDO::FETCH_ASSOC);
            if (!is_array($row) || !$this->filaEsSolicitud($row)) {
                throw new RuntimeException('Solicitud no encontrada.', 404);
            }
            if ((int) ($row['estatus'] ?? -1) !== self::ESTATUS_PENDIENTE) {
                throw new RuntimeException('La solicitud no está pendiente.', 409);
            }

            $nota = 'RECHAZO: ' . $motivo;
            $prev = trim((string) ($row['grupo_nombre'] ?? ''));
            if ($prev !== '' && !str_starts_with($prev, 'RECHAZO:')) {
                $nota = $prev . ' | ' . $nota;
            }

            $up = $this->pdo->prepare(
                'UPDATE movimiento_torneo
                 SET estatus = :estatus, grupo_nombre = :nota, updated_at = CURRENT_TIMESTAMP
                 WHERE id = :id AND estatus = :pendiente LIMIT 1'
            );
            $up->execute([
                'estatus' => self::ESTATUS_RECHAZADA,
                'nota' => mb_substr($nota, 0, 255),
                'id' => $id,
                'pendiente' => self::ESTATUS_PENDIENTE,
            ]);
            if ($up->rowCount() < 1) {
                throw new RuntimeException('No se pudo rechazar la solicitud.', 409);
            }

            $this->pdo->commit();

            return $this->obtener($id);
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            if ($e instanceof RuntimeException || $e instanceof InvalidArgumentException) {
                throw $e;
            }
            throw new RuntimeException('Error al rechazar solicitud: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * Elimina una solicitud pendiente (borrado físico del movimiento).
     * Solo pendientes; opcionalmente restringida a una asociación.
     *
     * @return array{id:int,eliminado:bool,cedula:string,tipo:string}
     */
    public function eliminarPendiente(int $id, ?int $asociacionId = null): array
    {
        if ($id <= 0) {
            throw new InvalidArgumentException('ID de solicitud inválido.');
        }

        try {
            $this->pdo->beginTransaction();

            $st = $this->pdo->prepare('SELECT * FROM movimiento_torneo WHERE id = ? FOR UPDATE');
            $st->execute([$id]);
            $row = $st->fetch(PDO::FETCH_ASSOC);
            if (!is_array($row) || !$this->filaEsSolicitud($row)) {
                throw new RuntimeException('Solicitud no encontrada.', 404);
            }
            if ((int) ($row['estatus'] ?? -1) !== self::ESTATUS_PENDIENTE) {
                $est = (int) ($row['estatus'] ?? -1);
                if ($est === self::ESTATUS_APROBADA) {
                    throw new RuntimeException(
                        'La afiliación ya fue aprobada por la FVD. No puede eliminarse y el estatus permanece aprobado.',
                        409
                    );
                }
                throw new RuntimeException('Solo se pueden eliminar solicitudes pendientes.', 409);
            }
            if (
                $asociacionId !== null
                && $asociacionId > 0
                && (int) ($row['asociacion_id'] ?? 0) !== $asociacionId
            ) {
                throw new RuntimeException('La solicitud no pertenece a su asociación.', 403);
            }

            $tipo = $this->resolverTipo($row);
            $cedula = (string) ($row['cedula'] ?? '');

            $del = $this->pdo->prepare(
                'DELETE FROM movimiento_torneo WHERE id = ? AND estatus = ? LIMIT 1'
            );
            $del->execute([$id, self::ESTATUS_PENDIENTE]);
            if ($del->rowCount() < 1) {
                throw new RuntimeException('No se pudo eliminar la solicitud.', 409);
            }

            $this->pdo->commit();

            return [
                'id' => $id,
                'eliminado' => true,
                'cedula' => $cedula,
                'tipo' => $tipo,
            ];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            if ($e instanceof RuntimeException || $e instanceof InvalidArgumentException) {
                throw $e;
            }
            throw new RuntimeException('Error al eliminar solicitud: ' . $e->getMessage(), 0, $e);
        }
    }

    public function etiquetaEstatus(int $estatus): string
    {
        return match ($estatus) {
            self::ESTATUS_APROBADA => 'aprobada',
            self::ESTATUS_RECHAZADA => 'rechazada',
            default => 'pendiente',
        };
    }

    public function resolverTipo(array $row): string
    {
        if ((int) ($row['afiliacion'] ?? 0) > 0) {
            return self::TIPO_AFILIACION;
        }
        if ((int) ($row['traspaso'] ?? 0) > 0) {
            return self::TIPO_TRASPASO;
        }
        if ((int) ($row['carnet'] ?? 0) > 0) {
            return self::TIPO_CARNET;
        }

        return 'otro';
    }

    private function sqlEsSolicitud(string $alias = 'm'): string
    {
        return "({$alias}.afiliacion > 0 OR {$alias}.traspaso > 0 OR {$alias}.carnet > 0)";
    }

    private function filaEsSolicitud(array $row): bool
    {
        return (int) ($row['afiliacion'] ?? 0) > 0
            || (int) ($row['traspaso'] ?? 0) > 0
            || (int) ($row['carnet'] ?? 0) > 0;
    }

    /**
     * @return array{0:string,1:list<mixed>}
     */
    private function whereBase(
        ?int $estatus,
        ?int $asociacionId,
        bool $soloSolicitudes,
        ?string $tipo = null
    ): array {
        $parts = [];
        $params = [];

        if ($soloSolicitudes) {
            $parts[] = $this->sqlEsSolicitud('m');
        }
        if ($estatus !== null) {
            $parts[] = 'm.estatus = ?';
            $params[] = $estatus;
        }
        if ($asociacionId !== null && $asociacionId > 0) {
            $parts[] = 'm.asociacion_id = ?';
            $params[] = $asociacionId;
        }
        if ($tipo === self::TIPO_AFILIACION) {
            $parts[] = 'm.afiliacion > 0';
        } elseif ($tipo === self::TIPO_TRASPASO) {
            $parts[] = 'm.traspaso > 0 AND COALESCE(m.afiliacion, 0) <= 0';
        } elseif ($tipo === self::TIPO_CARNET) {
            $parts[] = 'm.carnet > 0 AND COALESCE(m.afiliacion, 0) <= 0 AND COALESCE(m.traspaso, 0) <= 0';
        }

        $where = $parts !== [] ? implode(' AND ', $parts) : '1=1';

        return [$where, $params];
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function formatearFila(array $row): array
    {
        foreach ($row as $k => $v) {
            if (is_string($v)) {
                $row[$k] = trim($v);
            }
        }

        $tipo = $this->resolverTipo($row);
        $estatus = (int) ($row['estatus'] ?? 0);
        $fechnac = (string) ($row['fechnac'] ?? '');
        $categoria = '';
        if ($fechnac !== '') {
            try {
                $categoria = $this->atleta->calcularCategoria($fechnac);
            } catch (Throwable) {
                $categoria = '';
            }
        }

        $observaciones = $this->observacionesHumanas((string) ($row['grupo_nombre'] ?? ''));
        $clubDestinoId = $this->parseDestinoClub((string) ($row['grupo_nombre'] ?? ''));
        $clubDestinoNombre = $clubDestinoId > 0 ? $this->nombreClub($clubDestinoId) : '';
        if ($tipo === self::TIPO_TRASPASO && $clubDestinoNombre !== '') {
            $observaciones = $observaciones !== ''
                ? ($observaciones . ' · Destino: ' . $clubDestinoNombre)
                : ('Destino: ' . $clubDestinoNombre);
        } elseif ($tipo === self::TIPO_TRASPASO && $clubDestinoId > 0) {
            $observaciones = $observaciones !== ''
                ? ($observaciones . ' · Destino #' . $clubDestinoId)
                : ('Destino #' . $clubDestinoId);
        }

        return [
            'id' => (int) ($row['id'] ?? 0),
            'tipo' => $tipo,
            'tipo_label' => match ($tipo) {
                self::TIPO_AFILIACION => 'Afiliación',
                self::TIPO_TRASPASO => 'Traspaso',
                self::TIPO_CARNET => 'Carnet',
                default => 'Solicitud',
            },
            'estatus' => $estatus,
            'estatus_label' => $this->etiquetaEstatus($estatus),
            'id_usuario' => (int) ($row['id_usuario'] ?? 0),
            'nombre' => (string) ($row['atleta_nombre'] ?? ''),
            'cedula' => (string) ($row['cedula'] ?? ''),
            'email' => (string) ($row['atleta_email'] ?? ''),
            'numfvd' => (int) ($row['numfvd'] ?? 0),
            'asociacion_id' => (int) ($row['asociacion_id'] ?? 0),
            'asociacion' => (string) ($row['asociacion_nombre'] ?? ''),
            'asociacion_nombre' => (string) ($row['asociacion_nombre'] ?? ''),
            'categoria' => $categoria,
            'observaciones' => $observaciones,
            'club_destino_id' => $clubDestinoId,
            'club_destino_nombre' => $clubDestinoNombre,
            'created_at' => (string) ($row['created_at'] ?? ''),
            'updated_at' => (string) ($row['updated_at'] ?? ''),
        ];
    }

    /** @var array<int, string> */
    private array $cacheNombresClub = [];

    private function nombreClub(int $clubId): string
    {
        if ($clubId <= 0) {
            return '';
        }
        if (isset($this->cacheNombresClub[$clubId])) {
            return $this->cacheNombresClub[$clubId];
        }
        try {
            $st = $this->pdo->prepare('SELECT nombre FROM clubes WHERE id = ? LIMIT 1');
            $st->execute([$clubId]);
            $n = trim((string) ($st->fetchColumn() ?: ''));
            $this->cacheNombresClub[$clubId] = $n;

            return $n;
        } catch (Throwable) {
            return '';
        }
    }

    /**
     * Alta de solicitud pendiente (afiliación / carnet / traspaso) para una asociación.
     *
     * @param array<string, mixed> $datos
     */
    public function crearPendiente(int $asociacionId, array $datos): array
    {
        if ($asociacionId <= 0) {
            throw new InvalidArgumentException('Asociación inválida.');
        }

        $tipo = trim((string) ($datos['tipo'] ?? ''));
        if (!in_array($tipo, self::TIPOS, true)) {
            throw new InvalidArgumentException('Tipo de solicitud no válido.');
        }

        $idUsuario = (int) ($datos['id_usuario'] ?? 0);
        $cedula = trim((string) ($datos['cedula'] ?? ''));
        if ($idUsuario <= 0 && $cedula === '') {
            throw new InvalidArgumentException('Indique cédula o id de usuario del atleta.');
        }

        $numfvd = 0;
        $sexo = 0;
        $nombre = '';

        if ($idUsuario > 0) {
            $stU = $this->pdo->prepare(
                'SELECT id, cedula, numfvd, sexo, nombre FROM usuarios WHERE id = ? LIMIT 1'
            );
            $stU->execute([$idUsuario]);
            $u = $stU->fetch(PDO::FETCH_ASSOC);
            if (!$u) {
                throw new InvalidArgumentException('Usuario no encontrado.');
            }
            $cedula = trim((string) ($u['cedula'] ?? ''));
            $numfvd = (int) ($u['numfvd'] ?? 0);
            $sexo = is_numeric($u['sexo'] ?? '') ? (int) $u['sexo'] : 0;
            $nombre = trim((string) ($u['nombre'] ?? ''));
        } else {
            $stU = $this->pdo->prepare(
                'SELECT id, numfvd, sexo, nombre FROM usuarios WHERE cedula = ? LIMIT 1'
            );
            $stU->execute([$cedula]);
            $u = $stU->fetch(PDO::FETCH_ASSOC);
            if ($u) {
                $idUsuario = (int) ($u['id'] ?? 0);
                $numfvd = (int) ($u['numfvd'] ?? 0);
                $sexo = is_numeric($u['sexo'] ?? '') ? (int) $u['sexo'] : 0;
                $nombre = trim((string) ($u['nombre'] ?? ''));
            }
        }

        if ($tipo === self::TIPO_TRASPASO || $tipo === self::TIPO_CARNET) {
            if ($idUsuario <= 0) {
                throw new InvalidArgumentException(
                    'Para carnet o traspaso el atleta debe existir en el sistema (cédula registrada).'
                );
            }
        }

        $torneoId = (int) ($datos['torneo_id'] ?? 0);
        $nota = trim((string) ($datos['nota'] ?? ''));
        $clubDestino = (int) ($datos['club_destino_id'] ?? 0);

        if ($tipo === self::TIPO_TRASPASO) {
            if ($clubDestino <= 0) {
                throw new InvalidArgumentException('Indique la asociación destino del traspaso.');
            }
            if ($clubDestino === $asociacionId) {
                throw new InvalidArgumentException('La asociación destino debe ser distinta a la activa.');
            }
            $prefix = '__DEST_CLUB=' . $clubDestino;
            $nota = $nota !== '' ? ($prefix . ' ' . $nota) : $prefix;
        }

        $af = $tipo === self::TIPO_AFILIACION ? 1 : 0;
        $ca = $tipo === self::TIPO_CARNET ? 1 : 0;
        $tr = $tipo === self::TIPO_TRASPASO ? 1 : 0;

        try {
            $st = $this->pdo->prepare(
                'INSERT INTO movimiento_torneo
                    (id_usuario, cedula, numfvd, sexo, asociacion_id, id_club, estatus,
                     afiliacion, anualidad, carnet, traspaso, inscripcion, torneo_id, grupo_nombre)
                 VALUES
                    (:id_usuario, :cedula, :numfvd, :sexo, :asociacion_id, :id_club, :estatus,
                     :afiliacion, 0, :carnet, :traspaso, 0, :torneo_id, :grupo_nombre)'
            );
            $st->execute([
                'id_usuario' => max(0, $idUsuario),
                'cedula' => $cedula,
                'numfvd' => $numfvd,
                'sexo' => $sexo,
                'asociacion_id' => $asociacionId,
                'id_club' => $asociacionId,
                'estatus' => self::ESTATUS_PENDIENTE,
                'afiliacion' => $af,
                'carnet' => $ca,
                'traspaso' => $tr,
                'torneo_id' => max(0, $torneoId),
                'grupo_nombre' => $nota !== '' ? $nota : null,
            ]);
        } catch (PDOException $e) {
            // Fallback si no existe asociacion_id (solo id_club).
            if (!str_contains($e->getMessage(), 'asociacion_id')) {
                throw new RuntimeException('No se pudo registrar la solicitud: ' . $e->getMessage(), 0, $e);
            }
            $st = $this->pdo->prepare(
                'INSERT INTO movimiento_torneo
                    (id_usuario, cedula, numfvd, sexo, id_club, estatus,
                     afiliacion, anualidad, carnet, traspaso, inscripcion, torneo_id, grupo_nombre)
                 VALUES
                    (?, ?, ?, ?, ?, ?, ?, 0, ?, ?, 0, ?, ?)'
            );
            $st->execute([
                max(0, $idUsuario),
                $cedula,
                $numfvd,
                $sexo,
                $asociacionId,
                self::ESTATUS_PENDIENTE,
                $af,
                $ca,
                $tr,
                max(0, $torneoId),
                $nota !== '' ? $nota : null,
            ]);
        }

        $id = (int) $this->pdo->lastInsertId();

        $this->notificarAdminGeneralNueva($id, $asociacionId, $tipo);

        return [
            'id' => $id,
            'tipo' => $tipo,
            'tipo_label' => match ($tipo) {
                self::TIPO_AFILIACION => 'Afiliación',
                self::TIPO_TRASPASO => 'Traspaso',
                self::TIPO_CARNET => 'Carnet',
                default => $tipo,
            },
            'id_usuario' => $idUsuario,
            'nombre' => $nombre,
            'cedula' => $cedula,
            'asociacion_id' => $asociacionId,
            'torneo_id' => max(0, $torneoId),
            'club_destino_id' => $clubDestino,
            'estatus' => self::ESTATUS_PENDIENTE,
            'estatus_label' => $this->etiquetaEstatus(self::ESTATUS_PENDIENTE),
        ];
    }

    /**
     * Aviso a admin_general: nueva solicitud pendiente de revisión.
     */
    private function notificarAdminGeneralNueva(int $movimientoId, int $asociacionId, string $tipo): void
    {
        if ($movimientoId <= 0 || $asociacionId <= 0) {
            return;
        }
        try {
            $svc = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR . 'SolicitudesAsociacionService.php';
            if (!is_file($svc)) {
                return;
            }
            require_once $svc;
            if (!class_exists('SolicitudesAsociacionService', false)) {
                return;
            }

            $st = $this->pdo->prepare('SELECT id, nombre FROM clubes WHERE id = ? LIMIT 1');
            $st->execute([$asociacionId]);
            $club = $st->fetch(PDO::FETCH_ASSOC);
            if (!is_array($club)) {
                $club = ['id' => $asociacionId, 'nombre' => 'Asociación #' . $asociacionId];
            }

            \SolicitudesAsociacionService::notificarNuevaSolicitudAdmin(
                $this->pdo,
                $movimientoId,
                $club,
                $tipo
            );
        } catch (Throwable $e) {
            error_log('Solicitud::notificarAdminGeneralNueva: ' . $e->getMessage());
        }
    }

    private function observacionesHumanas(string $grupo): string
    {
        $grupo = trim($grupo);
        if ($grupo === '' || str_starts_with($grupo, '__DEST_CLUB=')) {
            return '';
        }

        return $grupo;
    }

    private function parseDestinoClub(string $grupo): int
    {
        if (preg_match('/__DEST_CLUB=(\d+)/', $grupo, $m) === 1) {
            return (int) $m[1];
        }

        return 0;
    }
}
