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
 * Campeonatos / torneos: elegibilidad, alta e inscripción atómica.
 * Tablas: tournaments, inscritos, movimiento_torneo, usuarios.
 */
final class Torneo
{
    public const ESTATUS_OPERATIVO = 1;

    public const INSCRITO_PENDIENTE = 0;
    public const INSCRITO_CONFIRMADO = 1;
    public const INSCRITO_RETIRADO = 9;

    private static bool $cuposEnsured = false;

    public function __construct(
        private readonly PDO $pdo,
        private readonly Atleta $atleta
    ) {
        $this->ensureCuposColumns();
    }

    /**
     * Valida elegibilidad del atleta para el torneo.
     *
     * @return array{
     *   elegible: bool,
     *   motivos: list<string>,
     *   categoria_atleta: string,
     *   categoria_evento: string,
     *   atleta: ?array<string, mixed>,
     *   torneo: ?array<string, mixed>
     * }
     */
    public function validarElegibilidadAtleta(int $atletaId, int $torneoId): array
    {
        $motivos = [];
        $categoriaAtleta = '';
        $categoriaEvento = '';

        $atleta = $this->atleta->encontrarPorId($atletaId);
        $torneo = $this->obtener($torneoId);

        if ($atleta === null) {
            return [
                'elegible' => false,
                'motivos' => ['Atleta no encontrado.'],
                'categoria_atleta' => '',
                'categoria_evento' => '',
                'atleta' => null,
                'torneo' => $torneo,
            ];
        }

        if ($torneo === null) {
            return [
                'elegible' => false,
                'motivos' => ['Torneo/campeonato no encontrado.'],
                'categoria_atleta' => '',
                'categoria_evento' => '',
                'atleta' => $atleta,
                'torneo' => null,
            ];
        }

        $categoriaEvento = $this->categoriaEventoDeTorneo($torneo);

        // a) Atleta activo
        $status = (int) ($atleta['status'] ?? 1);
        $isActive = (int) ($atleta['is_active'] ?? 0);
        if ($status !== Atleta::STATUS_ACTIVO || $isActive !== Atleta::IS_ACTIVE) {
            $motivos[] = 'El atleta no está con estatus Activo.';
        }

        // Categoría por edad del atleta
        $fechnac = trim((string) ($atleta['fechnac'] ?? ''));
        if ($fechnac === '') {
            $motivos[] = 'El atleta no tiene fecha de nacimiento registrada.';
        } else {
            try {
                $categoriaAtleta = $this->atleta->calcularCategoria($fechnac);
            } catch (Throwable $e) {
                $motivos[] = $e->getMessage();
            }
        }

        // b) Cumplir categoría / edad del torneo
        $edadMax = (int) ($torneo['edad_maxima'] ?? 0);
        if ($edadMax > 0 && $fechnac !== '') {
            $fechaRef = trim((string) ($torneo['fechator'] ?? '')) ?: date('Y-m-d');
            $edad = $this->edadAlDia($fechnac, $fechaRef);
            if ($edad === null) {
                $motivos[] = 'No se pudo calcular la edad para la categoría del evento.';
            } elseif ($edad > $edadMax) {
                $motivos[] = sprintf(
                    'No cumple la edad máxima del evento (%s): edad %d > %d.',
                    $categoriaEvento !== '' ? $categoriaEvento : ('SUB ' . $edadMax),
                    $edad,
                    $edadMax
                );
            }
        }

        $generoReq = strtoupper(trim((string) ($torneo['genero_requerido'] ?? '')));
        if ($generoReq === 'M' || $generoReq === 'F') {
            $sexo = strtoupper(trim((string) ($atleta['sexo'] ?? '')));
            if ($sexo === '' || $sexo !== $generoReq) {
                $motivos[] = 'El atleta no cumple el género requerido del campeonato.';
            }
        }

        // c) No preinscrito / inscrito previamente
        if ($this->yaInscrito($atletaId, $torneoId)) {
            $motivos[] = 'El atleta ya está preinscrito o inscrito en este evento.';
        }

        if ((int) ($torneo['finalizado'] ?? 0) === 1 || (int) ($torneo['locked'] ?? 0) === 1) {
            $motivos[] = 'El campeonato está cerrado o bloqueado.';
        }

        $cuposRestantes = $torneo['cupos_restantes'] ?? null;
        if ($cuposRestantes !== null && (int) $cuposRestantes <= 0 && (int) ($torneo['cupos'] ?? 0) > 0) {
            $motivos[] = 'No hay cupos disponibles en el torneo.';
        }

        return [
            'elegible' => $motivos === [],
            'motivos' => $motivos,
            'categoria_atleta' => $categoriaAtleta,
            'categoria_evento' => $categoriaEvento,
            'atleta' => $atleta,
            'torneo' => $torneo,
        ];
    }

    /**
     * @param array<string, mixed> $datos
     * @return array<string, mixed>
     */
    public function crear(array $datos): array
    {
        $nombre = trim((string) ($datos['nombre'] ?? ''));
        if ($nombre === '') {
            throw new InvalidArgumentException('El nombre del torneo es obligatorio.');
        }

        $fechator = trim((string) ($datos['fechator'] ?? date('Y-m-d')));
        $cupos = max(0, (int) ($datos['cupos'] ?? 0));
        $edadMax = isset($datos['edad_maxima']) && $datos['edad_maxima'] !== ''
            ? (int) $datos['edad_maxima']
            : null;
        $grupo = trim((string) ($datos['campeonato_grupo'] ?? ''));
        $genero = strtoupper(trim((string) ($datos['genero_requerido'] ?? '')));
        if ($genero !== '' && !in_array($genero, ['M', 'F'], true)) {
            $genero = '';
        }

        try {
            if ($this->tieneCupos()) {
                $st = $this->pdo->prepare(
                    'INSERT INTO tournaments
                        (nombre, fechator, hora_torneo, tipo_torneo, clase, modalidad, estatus,
                         edad_maxima, campeonato_grupo, genero_requerido, permite_inscripcion_linea,
                         cupos, cupos_restantes, entidad)
                     VALUES
                        (:nombre, :fechator, :hora_torneo, :tipo_torneo, :clase, :modalidad, :estatus,
                         :edad_maxima, :campeonato_grupo, :genero_requerido, 1,
                         :cupos, :cupos_restantes, :entidad)'
                );
                $st->execute([
                    'nombre' => $nombre,
                    'fechator' => $fechator,
                    'hora_torneo' => trim((string) ($datos['hora_torneo'] ?? '09:00:00')) ?: '09:00:00',
                    'tipo_torneo' => (int) ($datos['tipo_torneo'] ?? 1),
                    'clase' => (int) ($datos['clase'] ?? 1),
                    'modalidad' => (int) ($datos['modalidad'] ?? 1),
                    'estatus' => self::ESTATUS_OPERATIVO,
                    'edad_maxima' => $edadMax,
                    'campeonato_grupo' => $grupo !== '' ? $grupo : null,
                    'genero_requerido' => $genero !== '' ? $genero : null,
                    'cupos' => $cupos,
                    'cupos_restantes' => $cupos > 0 ? $cupos : null,
                    'entidad' => (int) ($datos['entidad'] ?? 0),
                ]);
            } else {
                $st = $this->pdo->prepare(
                    'INSERT INTO tournaments
                        (nombre, fechator, hora_torneo, tipo_torneo, clase, modalidad, estatus,
                         edad_maxima, campeonato_grupo, genero_requerido, permite_inscripcion_linea, entidad)
                     VALUES
                        (:nombre, :fechator, :hora_torneo, :tipo_torneo, :clase, :modalidad, :estatus,
                         :edad_maxima, :campeonato_grupo, :genero_requerido, 1, :entidad)'
                );
                $st->execute([
                    'nombre' => $nombre,
                    'fechator' => $fechator,
                    'hora_torneo' => trim((string) ($datos['hora_torneo'] ?? '09:00:00')) ?: '09:00:00',
                    'tipo_torneo' => (int) ($datos['tipo_torneo'] ?? 1),
                    'clase' => (int) ($datos['clase'] ?? 1),
                    'modalidad' => (int) ($datos['modalidad'] ?? 1),
                    'estatus' => self::ESTATUS_OPERATIVO,
                    'edad_maxima' => $edadMax,
                    'campeonato_grupo' => $grupo !== '' ? $grupo : null,
                    'genero_requerido' => $genero !== '' ? $genero : null,
                    'entidad' => (int) ($datos['entidad'] ?? 0),
                ]);
            }

            $id = (int) $this->pdo->lastInsertId();
            $creado = $this->obtener($id);
            if ($creado === null) {
                throw new RuntimeException('Torneo creado pero no se pudo releer.');
            }

            return $creado;
        } catch (PDOException $e) {
            throw new RuntimeException('No se pudo crear el torneo: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * Inscribe atleta: valida elegibilidad + transacción (inscritos + bitácora movimiento + cupos).
     *
     * @return array<string, mixed>
     */
    public function inscribirAtleta(int $atletaId, int $torneoId, int $inscritoPor): array
    {
        if ($atletaId <= 0 || $torneoId <= 0) {
            throw new InvalidArgumentException('atleta_id y torneo_id son obligatorios.');
        }
        if ($inscritoPor <= 0) {
            throw new InvalidArgumentException('inscrito_por inválido.');
        }

        $check = $this->validarElegibilidadAtleta($atletaId, $torneoId);
        if (!$check['elegible']) {
            throw new RuntimeException(implode(' ', $check['motivos']), 422);
        }

        /** @var array<string, mixed> $atleta */
        $atleta = $check['atleta'];
        /** @var array<string, mixed> $torneo */
        $torneo = $check['torneo'];
        $categoria = trim((string) $check['categoria_atleta']);
        if ($categoria === '' && !empty($atleta['fechnac'])) {
            $categoria = $this->atleta->calcularCategoria((string) $atleta['fechnac']);
        }

        try {
            $this->pdo->beginTransaction();

            // Revalidar cupo bajo bloqueo
            $stLock = $this->pdo->prepare('SELECT * FROM tournaments WHERE id = ? FOR UPDATE');
            $stLock->execute([$torneoId]);
            $torneoLocked = $stLock->fetch(PDO::FETCH_ASSOC);
            if (!is_array($torneoLocked)) {
                throw new RuntimeException('Torneo no encontrado.', 404);
            }

            $cupos = (int) ($torneoLocked['cupos'] ?? 0);
            $restantes = $torneoLocked['cupos_restantes'];
            if ($cupos > 0) {
                $restantesInt = $restantes === null ? $cupos : (int) $restantes;
                if ($restantesInt <= 0) {
                    throw new RuntimeException('No hay cupos disponibles en el torneo.', 422);
                }
            }

            if ($this->yaInscrito($atletaId, $torneoId)) {
                throw new RuntimeException('El atleta ya está inscrito en este evento.', 422);
            }

            $numero = $this->siguienteNumero($torneoId);
            $sexoMov = $this->sexoToInt($atleta['sexo'] ?? 'M');
            $asociacionId = (int) ($atleta['club_id'] ?? 0);
            if ($asociacionId <= 0) {
                $asociacionId = (int) ($atleta['entidad'] ?? 0);
            }

            $ins = $this->pdo->prepare(
                'INSERT INTO inscritos
                    (nacionalidad, cedula, id_usuario, numfvd, torneo_id, id_club, codigo_equipo,
                     numero, clasiequi, estatus, inscrito_por, fecha_inscripcion)
                 VALUES
                    (:nacionalidad, :cedula, :id_usuario, :numfvd, :torneo_id, :id_club, :codigo_equipo,
                     :numero, 0, :estatus, :inscrito_por, CURRENT_TIMESTAMP)'
            );
            $ins->execute([
                'nacionalidad' => trim((string) ($atleta['nacionalidad'] ?? 'V')) ?: 'V',
                'cedula' => trim((string) ($atleta['cedula'] ?? '')),
                'id_usuario' => $atletaId,
                'numfvd' => (int) ($atleta['numfvd'] ?? 0),
                'torneo_id' => $torneoId,
                'id_club' => $asociacionId > 0 ? $asociacionId : null,
                'codigo_equipo' => '000-000',
                'numero' => $numero,
                'estatus' => self::INSCRITO_CONFIRMADO,
                'inscrito_por' => $inscritoPor,
            ]);
            $inscritoId = (int) $this->pdo->lastInsertId();

            $bitacora = 'CATEG:' . ($categoria !== '' ? $categoria : 'Sin categoría');
            if ($check['categoria_evento'] !== '') {
                $bitacora .= '|EVENTO:' . $check['categoria_evento'];
            }

            $mov = $this->pdo->prepare(
                'INSERT INTO movimiento_torneo
                    (id_usuario, cedula, numfvd, sexo, asociacion_id, estatus,
                     afiliacion, anualidad, carnet, traspaso, inscripcion, torneo_id, grupo_nombre)
                 VALUES
                    (:id_usuario, :cedula, :numfvd, :sexo, :asociacion_id, :estatus,
                     0, 0, 0, 0, 1, :torneo_id, :grupo_nombre)'
            );
            $mov->execute([
                'id_usuario' => $atletaId,
                'cedula' => trim((string) ($atleta['cedula'] ?? '')),
                'numfvd' => (int) ($atleta['numfvd'] ?? 0),
                'sexo' => $sexoMov,
                'asociacion_id' => $asociacionId > 0 ? $asociacionId : null,
                'estatus' => 1,
                'torneo_id' => $torneoId,
                'grupo_nombre' => mb_substr($bitacora, 0, 255),
            ]);
            $movimientoId = (int) $this->pdo->lastInsertId();

            $cuposDespués = null;
            if ($this->tieneCupos() && $cupos > 0) {
                $stCupo = $this->pdo->prepare(
                    'UPDATE tournaments
                     SET cupos_restantes = GREATEST(0, COALESCE(cupos_restantes, cupos) - 1),
                         updated_at = CURRENT_TIMESTAMP
                     WHERE id = ? AND COALESCE(cupos_restantes, cupos) > 0
                     LIMIT 1'
                );
                $stCupo->execute([$torneoId]);
                if ($stCupo->rowCount() < 1) {
                    throw new RuntimeException('No hay cupos disponibles en el torneo.', 422);
                }
                $stR = $this->pdo->prepare('SELECT cupos_restantes FROM tournaments WHERE id = ? LIMIT 1');
                $stR->execute([$torneoId]);
                $cuposDespués = $stR->fetchColumn();
                $cuposDespués = $cuposDespués === false ? null : (int) $cuposDespués;
            }

            $this->pdo->commit();

            return [
                'inscrito_id' => $inscritoId,
                'movimiento_id' => $movimientoId,
                'torneo_id' => $torneoId,
                'atleta_id' => $atletaId,
                'numero' => $numero,
                'categoria' => $categoria,
                'categoria_evento' => (string) $check['categoria_evento'],
                'cupos_restantes' => $cuposDespués,
                'nombre_atleta' => (string) ($atleta['nombre'] ?? ''),
                'nombre_torneo' => (string) ($torneo['nombre'] ?? ''),
            ];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            if ($e instanceof RuntimeException || $e instanceof InvalidArgumentException) {
                throw $e;
            }
            throw new RuntimeException('Error al inscribir atleta: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * Listado admin con búsqueda y paginación (estilo asociaciones).
     *
     * @return array{
     *   items:list<array<string,mixed>>,
     *   total:int,
     *   page:int,
     *   per_page:int,
     *   q:string,
     *   estatus:string,
     *   clase:string,
     *   totales:array<string,int>
     * }
     */
    public function listarAdmin(
        string $q = '',
        int $page = 1,
        int $perPage = 15,
        string $estatus = 'todos',
        string $clase = 'todas'
    ): array {
        $perPage = max(1, min(50, $perPage));
        $page = max(1, $page);
        $q = trim($q);
        $where = ['1=1'];
        $params = [];

        if ($q !== '') {
            $where[] = '(t.nombre LIKE ? OR t.lugar LIKE ? OR CAST(t.id AS CHAR) LIKE ?)';
            $like = '%' . $q . '%';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }
        if ($estatus === '1' || $estatus === '0') {
            $where[] = 't.estatus = ?';
            $params[] = (int) $estatus;
        }
        if ($clase === '1' || $clase === '2') {
            $where[] = 't.clase = ?';
            $params[] = (int) $clase;
        }

        $sqlWhere = implode(' AND ', $where);
        $stCount = $this->pdo->prepare("SELECT COUNT(*) FROM tournaments t WHERE {$sqlWhere}");
        $stCount->execute($params);
        $total = (int) $stCount->fetchColumn();
        $offset = ($page - 1) * $perPage;

        $parentCol = $this->tieneColumna('parent_event_id') ? 't.parent_event_id,' : '0 AS parent_event_id,';
        $tipoCol = $this->tieneColumna('tipo_torneo') ? 't.tipo_torneo,' : '0 AS tipo_torneo,';
        $cupoCols = $this->tieneCupos()
            ? 't.cupos, t.cupos_restantes,'
            : '0 AS cupos, NULL AS cupos_restantes,';

        $sql = "SELECT t.id, t.nombre, t.fechator, t.hora_torneo, t.estatus, t.finalizado, t.locked,
                       t.permite_inscripcion_linea, t.edad_maxima, t.campeonato_grupo, t.genero_requerido,
                       t.clase, t.modalidad, t.entidad, t.lugar, t.tiempo, t.puntos, t.rondas, t.costo,
                       t.ranking, t.pareclub, t.es_evento_masivo, {$tipoCol} {$parentCol} {$cupoCols}
                       (SELECT COUNT(*) FROM inscritos i WHERE i.torneo_id = t.id AND i.estatus <> ?) AS inscritos_count
                FROM tournaments t
                WHERE {$sqlWhere}
                ORDER BY t.fechator DESC, t.id DESC
                LIMIT {$perPage} OFFSET {$offset}";
        $st = $this->pdo->prepare($sql);
        $st->execute(array_merge([self::INSCRITO_RETIRADO], $params));
        $items = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $items[] = $this->formatearTorneo($row);
        }

        $totales = $this->contarPorEstatusOperativo();

        return [
            'items' => $items,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'q' => $q,
            'estatus' => $estatus,
            'clase' => $clase,
            'totales' => $totales,
        ];
    }

    /**
     * @return array{abiertos:int,cerrados:int,finalizados:int,otros:int,todos:int}
     */
    public function contarPorEstatusOperativo(): array
    {
        $agrupados = $this->listarPorEstatusOperativo();

        return [
            'abiertos' => count($agrupados['abiertos']),
            'cerrados' => count($agrupados['cerrados']),
            'finalizados' => count($agrupados['finalizados']),
            'otros' => count($agrupados['otros']),
            'todos' => count($agrupados['abiertos'])
                + count($agrupados['cerrados'])
                + count($agrupados['finalizados'])
                + count($agrupados['otros']),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listarClasificados(?string $filtroEstatus = null): array
    {
        $cupoCols = $this->tieneCupos()
            ? 't.cupos, t.cupos_restantes,'
            : '0 AS cupos, NULL AS cupos_restantes,';
        $parentCol = $this->tieneColumna('parent_event_id') ? 't.parent_event_id,' : '0 AS parent_event_id,';
        $tipoCol = $this->tieneColumna('tipo_torneo') ? 't.tipo_torneo,' : '0 AS tipo_torneo,';

        $sql = "SELECT t.id, t.nombre, t.fechator, t.hora_torneo, t.estatus, t.finalizado, t.locked,
                       t.permite_inscripcion_linea, t.edad_maxima, t.campeonato_grupo, t.genero_requerido,
                       t.clase, t.modalidad, t.entidad, t.lugar, t.tiempo, t.puntos, t.rondas, t.costo,
                       t.ranking, t.pareclub, t.es_evento_masivo, {$tipoCol} {$parentCol} {$cupoCols}
                       (SELECT COUNT(*) FROM inscritos i WHERE i.torneo_id = t.id AND i.estatus <> :retirado) AS inscritos_count
                FROM tournaments t
                ORDER BY t.fechator DESC, t.id DESC";
        $st = $this->pdo->prepare($sql);
        $st->execute(['retirado' => self::INSCRITO_RETIRADO]);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $out = [];
        foreach ($rows as $row) {
            $item = $this->formatearTorneo($row);
            if ($filtroEstatus !== null && $filtroEstatus !== '' && $filtroEstatus !== 'todos') {
                if ($item['estatus_operativo'] !== $filtroEstatus) {
                    continue;
                }
            }
            $out[] = $item;
        }

        return $out;
    }

    /**
     * Alta o actualización de torneo/campeonato (campos del CRUD legacy).
     *
     * @param array<string, mixed> $datos
     * @return array<string, mixed>
     */
    public function guardar(array $datos, int $ownerUserId = 0): array
    {
        $id = (int) ($datos['id'] ?? 0);
        if ($id > 0) {
            return $this->actualizar($id, $datos);
        }

        return $this->crearCompleto($datos, $ownerUserId);
    }

    /**
     * @param array<string, mixed> $datos
     * @return array<string, mixed>
     */
    public function actualizar(int $id, array $datos): array
    {
        if ($id <= 0) {
            throw new InvalidArgumentException('ID de torneo inválido.');
        }
        if ($this->obtener($id) === null) {
            throw new RuntimeException('Torneo no encontrado.', 404);
        }

        $payload = $this->normalizarDatosFormulario($datos);
        $baseCols = [
            'nombre', 'fechator', 'lugar', 'clase', 'modalidad', 'tiempo', 'puntos',
            'rondas', 'costo', 'ranking', 'pareclub', 'estatus', 'es_evento_masivo',
            'club_responsable', 'cuenta_id',
        ];
        $optCols = [
            'hora_torneo', 'tipo_torneo', 'permite_inscripcion_linea', 'publicar_landing',
            'genero_requerido', 'edad_maxima', 'campeonato_grupo', 'entidad', 'cod_org',
        ];
        $sets = [];
        $params = [];
        foreach (array_merge($baseCols, $optCols) as $col) {
            if (!array_key_exists($col, $payload)) {
                continue;
            }
            if (!in_array($col, $baseCols, true) && !$this->tieneColumna($col)) {
                continue;
            }
            $sets[] = "{$col} = ?";
            $params[] = $payload[$col];
        }
        if ($sets === []) {
            throw new InvalidArgumentException('No hay campos para actualizar.');
        }
        $params[] = $id;

        try {
            $st = $this->pdo->prepare(
                'UPDATE tournaments SET ' . implode(', ', $sets) . ' WHERE id = ? LIMIT 1'
            );
            $st->execute($params);
            $out = $this->obtener($id);
            if ($out === null) {
                throw new RuntimeException('Torneo actualizado pero no se pudo releer.');
            }

            return $out;
        } catch (PDOException $e) {
            throw new RuntimeException('No se pudo actualizar el torneo: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * @param list<int> $hijosIds
     * @return array{parent:array<string,mixed>,vinculados:list<array<string,mixed>>,disponibles:list<array<string,mixed>>}
     */
    public function vincular(int $parentId, array $hijosIds): array
    {
        if ($parentId <= 0) {
            throw new InvalidArgumentException('Torneo principal inválido.');
        }
        if (!$this->tieneColumna('parent_event_id')) {
            throw new RuntimeException('La vinculación no está disponible en este esquema.', 422);
        }
        $parent = $this->obtener($parentId);
        if ($parent === null) {
            throw new RuntimeException('Torneo principal no encontrado.', 404);
        }
        if ((int) ($parent['clase'] ?? 0) !== 2) {
            throw new RuntimeException('Solo se pueden asociar torneos bajo un campeonato (clase 2).', 422);
        }

        $ids = [];
        foreach ($hijosIds as $raw) {
            $hid = (int) $raw;
            if ($hid > 0 && $hid !== $parentId) {
                $ids[] = $hid;
            }
        }
        $ids = array_values(array_unique($ids));

        try {
            $stSelf = $this->pdo->prepare('UPDATE tournaments SET parent_event_id = ? WHERE id = ?');
            $stSelf->execute([$parentId, $parentId]);
            if ($ids !== []) {
                $ph = implode(',', array_fill(0, count($ids), '?'));
                $st = $this->pdo->prepare(
                    "UPDATE tournaments SET parent_event_id = ? WHERE id IN ({$ph})"
                );
                $st->execute(array_merge([$parentId], $ids));
            }

            return $this->datosVinculacion($parentId);
        } catch (PDOException $e) {
            throw new RuntimeException('No se pudo vincular: ' . $e->getMessage(), 0, $e);
        }
    }

    public function desvincular(int $torneoId): void
    {
        if ($torneoId <= 0) {
            throw new InvalidArgumentException('Torneo inválido.');
        }
        if (!$this->tieneColumna('parent_event_id')) {
            throw new RuntimeException('La vinculación no está disponible en este esquema.', 422);
        }
        $st = $this->pdo->prepare('UPDATE tournaments SET parent_event_id = NULL WHERE id = ? LIMIT 1');
        $st->execute([$torneoId]);
    }

    /**
     * @return array{parent:array<string,mixed>,vinculados:list<array<string,mixed>>,disponibles:list<array<string,mixed>>}
     */
    public function datosVinculacion(int $parentId): array
    {
        $parent = $this->obtener($parentId);
        if ($parent === null) {
            throw new RuntimeException('Torneo no encontrado.', 404);
        }
        if (!$this->tieneColumna('parent_event_id')) {
            return ['parent' => $parent, 'vinculados' => [], 'disponibles' => []];
        }

        $stV = $this->pdo->prepare(
            'SELECT id, nombre, fechator, clase, modalidad, parent_event_id, estatus
             FROM tournaments
             WHERE parent_event_id = ? AND id <> ?
             ORDER BY fechator DESC, id DESC'
        );
        $stV->execute([$parentId, $parentId]);
        $vinculados = [];
        foreach ($stV->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $vinculados[] = $this->formatearTorneo($row + [
                'inscritos_count' => 0,
                'finalizado' => 0,
                'locked' => 0,
                'permite_inscripcion_linea' => 1,
            ]);
        }

        $stD = $this->pdo->prepare(
            'SELECT id, nombre, fechator, clase, modalidad, parent_event_id, estatus
             FROM tournaments
             WHERE (parent_event_id IS NULL OR parent_event_id = 0) AND id <> ?
             ORDER BY fechator DESC, id DESC
             LIMIT 200'
        );
        $stD->execute([$parentId]);
        $disponibles = [];
        foreach ($stD->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $disponibles[] = $this->formatearTorneo($row + [
                'inscritos_count' => 0,
                'finalizado' => 0,
                'locked' => 0,
                'permite_inscripcion_linea' => 1,
            ]);
        }

        return [
            'parent' => $parent,
            'vinculados' => $vinculados,
            'disponibles' => $disponibles,
        ];
    }

    /**
     * @return array<string, list<array<string, mixed>>>
     */
    public function listarPorEstatusOperativo(): array
    {
        $all = $this->listarClasificados(null);
        $grupos = [
            'abiertos' => [],
            'cerrados' => [],
            'finalizados' => [],
            'otros' => [],
        ];
        foreach ($all as $item) {
            $key = $item['estatus_operativo'];
            if (!isset($grupos[$key])) {
                $grupos['otros'][] = $item;
            } else {
                $grupos[$key][] = $item;
            }
        }

        return $grupos;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function obtener(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }
        $st = $this->pdo->prepare(
            'SELECT t.*,
                    (SELECT COUNT(*) FROM inscritos i WHERE i.torneo_id = t.id AND i.estatus <> ?) AS inscritos_count
             FROM tournaments t WHERE t.id = ? LIMIT 1'
        );
        $st->execute([self::INSCRITO_RETIRADO, $id]);
        $row = $st->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $this->formatearTorneo($row) : null;
    }

    /**
     * Torneo operativo vigente (no finalizado), más reciente por fecha.
     *
     * @return array<string, mixed>|null
     */
    public function obtenerTorneoActivo(): ?array
    {
        try {
            $hasFin = $this->pdo->query("SHOW COLUMNS FROM tournaments LIKE 'finalizado'")->rowCount() > 0;
            $where = $hasFin ? '(COALESCE(finalizado, 0) = 0)' : '1=1';
            $st = $this->pdo->query(
                "SELECT id FROM tournaments WHERE {$where} ORDER BY fechator DESC, id DESC LIMIT 1"
            );
            if ($st === false) {
                return null;
            }
            $id = (int) $st->fetchColumn();

            return $id > 0 ? $this->obtener($id) : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listarInscritos(int $torneoId, int $limite = 500, int $asociacionId = 0): array
    {
        $limite = max(1, min(500, $limite));
        $asociacionId = max(0, $asociacionId);
        $params = [$torneoId];
        $whereAsoc = '';

        if ($asociacionId > 0) {
            $entidad = $this->entidadDeAsociacion($asociacionId);
            $entidadRef = $entidad > 0 ? $entidad : $asociacionId;
            $whereAsoc = ' AND (
                COALESCE(NULLIF(i.id_club, 0), 0) IN (?, ?)
                OR COALESCE(NULLIF(u.club_id, 0), 0) = ?
                OR COALESCE(NULLIF(u.entidad, 0), 0) IN (?, ?)
                OR COALESCE(NULLIF(c.entidad, 0), 0) IN (?, ?)
            )';
            array_push(
                $params,
                $asociacionId,
                $entidadRef,
                $asociacionId,
                $asociacionId,
                $entidadRef,
                $asociacionId,
                $entidadRef
            );
        }

        $st = $this->pdo->prepare(
            'SELECT i.id, i.id_usuario, i.cedula, i.numfvd, i.numero, i.estatus, i.fecha_inscripcion,
                    i.id_club, u.nombre, u.fechnac, u.email, u.club_id AS usuario_club_id,
                    COALESCE(NULLIF(i.id_club, 0), NULLIF(u.club_id, 0), 0) AS asociacion_id,
                    COALESCE(NULLIF(TRIM(c.nombre), \'\'), NULLIF(TRIM(c2.nombre), \'\'), \'\') AS asociacion_nombre
             FROM inscritos i
             LEFT JOIN usuarios u ON u.id = i.id_usuario
             LEFT JOIN clubes c ON c.id = NULLIF(i.id_club, 0)
             LEFT JOIN clubes c2 ON c2.id = NULLIF(u.club_id, 0)
             WHERE i.torneo_id = ?' . $whereAsoc . '
             ORDER BY asociacion_nombre ASC, i.numero ASC, i.id ASC
             LIMIT ' . $limite
        );
        $st->execute($params);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $out = [];
        foreach ($rows as $row) {
            foreach ($row as $k => $v) {
                if (is_string($v)) {
                    $row[$k] = trim($v);
                }
            }
            $fechnac = (string) ($row['fechnac'] ?? '');
            $categoria = '';
            if ($fechnac !== '') {
                try {
                    $categoria = $this->atleta->calcularCategoria($fechnac);
                } catch (Throwable) {
                    $categoria = '';
                }
            }
            $estatus = (int) ($row['estatus'] ?? 0);
            $asociacionId = (int) ($row['asociacion_id'] ?? 0);
            $asociacionNombre = (string) ($row['asociacion_nombre'] ?? '');
            if ($asociacionNombre === '') {
                $asociacionNombre = 'Sin asociación';
            }
            $out[] = [
                'id' => (int) ($row['id'] ?? 0),
                'id_usuario' => (int) ($row['id_usuario'] ?? 0),
                'nombre' => (string) ($row['nombre'] ?? ''),
                'cedula' => (string) ($row['cedula'] ?? ''),
                'numfvd' => (int) ($row['numfvd'] ?? 0),
                'numero' => (int) ($row['numero'] ?? 0),
                'estatus' => $estatus,
                'estatus_label' => match ($estatus) {
                    self::INSCRITO_CONFIRMADO => 'inscrito',
                    self::INSCRITO_RETIRADO => 'retirado',
                    default => 'preinscrito',
                },
                'categoria' => $categoria,
                'email' => (string) ($row['email'] ?? ''),
                'fecha_inscripcion' => (string) ($row['fecha_inscripcion'] ?? ''),
                'asociacion_id' => $asociacionId,
                'asociacion_nombre' => $asociacionNombre,
            ];
        }

        return $out;
    }

    /**
     * Bitácora reciente de inscripciones (movimiento_torneo.inscripcion > 0).
     *
     * @return list<array<string, mixed>>
     */
    public function bitacoraInscripciones(int $limite = 30): array
    {
        $limite = max(1, min(100, $limite));
        $st = $this->pdo->query(
            'SELECT m.id, m.id_usuario, m.cedula, m.numfvd, m.torneo_id, m.grupo_nombre, m.created_at,
                    u.nombre AS atleta_nombre, t.nombre AS torneo_nombre
             FROM movimiento_torneo m
             LEFT JOIN usuarios u ON u.id = m.id_usuario
             LEFT JOIN tournaments t ON t.id = m.torneo_id
             WHERE m.inscripcion > 0
             ORDER BY m.created_at DESC, m.id DESC
             LIMIT ' . $limite
        );
        $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $out = [];
        foreach ($rows as $row) {
            foreach ($row as $k => $v) {
                if (is_string($v)) {
                    $row[$k] = trim($v);
                }
            }
            $grupo = (string) ($row['grupo_nombre'] ?? '');
            $categoria = '';
            if (preg_match('/CATEG:([^|]+)/', $grupo, $m) === 1) {
                $categoria = trim($m[1]);
            }
            $out[] = [
                'id' => (int) ($row['id'] ?? 0),
                'id_usuario' => (int) ($row['id_usuario'] ?? 0),
                'atleta_nombre' => (string) ($row['atleta_nombre'] ?? ''),
                'cedula' => (string) ($row['cedula'] ?? ''),
                'torneo_id' => (int) ($row['torneo_id'] ?? 0),
                'torneo_nombre' => (string) ($row['torneo_nombre'] ?? ''),
                'categoria' => $categoria,
                'created_at' => (string) ($row['created_at'] ?? ''),
            ];
        }

        return $out;
    }

    public function yaInscrito(int $atletaId, int $torneoId): bool
    {
        $st = $this->pdo->prepare(
            'SELECT id, estatus FROM inscritos WHERE id_usuario = ? AND torneo_id = ? LIMIT 1'
        );
        $st->execute([$atletaId, $torneoId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return false;
        }

        return (int) ($row['estatus'] ?? 0) !== self::INSCRITO_RETIRADO;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function formatearTorneo(array $row): array
    {
        foreach ($row as $k => $v) {
            if (is_string($v)) {
                $row[$k] = trim($v);
            }
        }

        $finalizado = (int) ($row['finalizado'] ?? 0) === 1;
        $locked = (int) ($row['locked'] ?? 0) === 1;
        $estatus = (int) ($row['estatus'] ?? 0);
        $permite = (int) ($row['permite_inscripcion_linea'] ?? 1) === 1;

        if ($finalizado) {
            $op = 'finalizados';
        } elseif ($locked || !$permite || $estatus !== self::ESTATUS_OPERATIVO) {
            $op = 'cerrados';
        } elseif ($estatus === self::ESTATUS_OPERATIVO) {
            $op = 'abiertos';
        } else {
            $op = 'otros';
        }

        $cupos = array_key_exists('cupos', $row) ? (int) $row['cupos'] : 0;
        $restantes = array_key_exists('cupos_restantes', $row) && $row['cupos_restantes'] !== null
            ? (int) $row['cupos_restantes']
            : null;

        $clase = (int) ($row['clase'] ?? 0);
        $modalidad = (int) ($row['modalidad'] ?? 0);
        $tipoTorneo = (int) ($row['tipo_torneo'] ?? 0);
        $hora = (string) ($row['hora_torneo'] ?? '');
        if (strlen($hora) >= 5) {
            $hora = substr($hora, 0, 5);
        }
        $parentId = (int) ($row['parent_event_id'] ?? 0);

        return [
            'id' => (int) ($row['id'] ?? 0),
            'nombre' => (string) ($row['nombre'] ?? ''),
            'fechator' => (string) ($row['fechator'] ?? ''),
            'hora_torneo' => $hora,
            'lugar' => (string) ($row['lugar'] ?? ''),
            'estatus' => $estatus,
            'estatus_label' => $estatus === 1 ? 'Activo' : 'Inactivo',
            'estatus_operativo' => $op,
            'finalizado' => $finalizado,
            'locked' => $locked,
            'permite_inscripcion' => $permite,
            'permite_inscripcion_linea' => $permite ? 1 : 0,
            'publicar_landing' => (int) ($row['publicar_landing'] ?? 0),
            'edad_maxima' => isset($row['edad_maxima']) && $row['edad_maxima'] !== null && $row['edad_maxima'] !== ''
                ? (int) $row['edad_maxima']
                : null,
            'campeonato_grupo' => (string) ($row['campeonato_grupo'] ?? ''),
            'genero_requerido' => (string) ($row['genero_requerido'] ?? ''),
            'categoria_evento' => $this->categoriaEventoDeTorneo($row),
            'clase' => $clase,
            'clase_label' => $clase === 2 ? 'Campeonato' : 'Torneo',
            'modalidad' => $modalidad,
            'modalidad_label' => match ($modalidad) {
                1 => 'Individual',
                2 => 'Parejas',
                3 => 'Equipos',
                4 => 'Parejas fijas',
                default => '—',
            },
            'tipo_torneo' => $tipoTorneo,
            'tipo_torneo_label' => match ($tipoTorneo) {
                1 => 'Interclubes',
                2 => 'Suizo puro',
                3 => 'Suizo sin repetir',
                default => 'No definido',
            },
            'tiempo' => (int) ($row['tiempo'] ?? 0),
            'puntos' => (int) ($row['puntos'] ?? 0),
            'rondas' => (int) ($row['rondas'] ?? 0),
            'costo' => (float) ($row['costo'] ?? 0),
            'ranking' => (int) ($row['ranking'] ?? 0),
            'pareclub' => (int) ($row['pareclub'] ?? 0),
            'es_evento_masivo' => (int) ($row['es_evento_masivo'] ?? 0),
            'evento_label' => match ((int) ($row['es_evento_masivo'] ?? 0)) {
                1 => 'Nacional',
                2 => 'Regional',
                3 => 'Local',
                4 => 'Privado',
                default => 'Ninguno',
            },
            'club_responsable' => (int) ($row['club_responsable'] ?? 0),
            'cuenta_id' => (int) ($row['cuenta_id'] ?? 0),
            'parent_event_id' => $parentId,
            'es_campeonato' => $clase === 2,
            'entidad' => (int) ($row['entidad'] ?? 0),
            'cupos' => $cupos,
            'cupos_restantes' => $restantes,
            'inscritos_count' => (int) ($row['inscritos_count'] ?? 0),
        ];
    }

    /**
     * @param array<string, mixed> $datos
     * @return array<string, mixed>
     */
    private function crearCompleto(array $datos, int $ownerUserId): array
    {
        $payload = $this->normalizarDatosFormulario($datos);
        $clase = (int) $payload['clase'];
        $campeonatoTipo = trim((string) ($datos['campeonato_tipo'] ?? ''));
        $variantes = $this->variantesCampeonato(
            $clase,
            $campeonatoTipo,
            (int) $payload['modalidad'],
            (int) $payload['rondas']
        );

        try {
            $this->pdo->beginTransaction();

            if ($variantes === null) {
                $id = $this->insertarFilaTorneo($payload, $ownerUserId);
                $this->pdo->commit();
                $out = $this->obtener($id);
                if ($out === null) {
                    throw new RuntimeException('Torneo creado pero no se pudo releer.');
                }

                return $out;
            }

            $nombreBase = (string) $payload['nombre'];
            $primerId = 0;
            foreach ($variantes as $idx => $var) {
                $row = $payload;
                $row['nombre'] = $nombreBase . ' - ' . $var['suffix'];
                $row['genero_requerido'] = $var['genero_requerido'];
                $row['edad_maxima'] = $var['edad_maxima'];
                $row['campeonato_grupo'] = $var['campeonato_grupo'];
                if ($var['rondas'] !== null) {
                    $row['rondas'] = $var['rondas'];
                }
                $row['parent_event_id'] = 0;
                $newId = $this->insertarFilaTorneo($row, $ownerUserId);
                if ($idx === 0) {
                    $primerId = $newId;
                    if ($this->tieneColumna('parent_event_id')) {
                        $st = $this->pdo->prepare('UPDATE tournaments SET parent_event_id = ? WHERE id = ?');
                        $st->execute([$primerId, $primerId]);
                    }
                } elseif ($this->tieneColumna('parent_event_id') && $primerId > 0) {
                    $st = $this->pdo->prepare('UPDATE tournaments SET parent_event_id = ? WHERE id = ?');
                    $st->execute([$primerId, $newId]);
                }
            }

            $this->pdo->commit();
            $out = $this->obtener($primerId);
            if ($out === null) {
                throw new RuntimeException('Campeonato creado pero no se pudo releer.');
            }

            return $out;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            if ($e instanceof InvalidArgumentException || $e instanceof RuntimeException) {
                throw $e;
            }
            throw new RuntimeException('No se pudo crear el torneo: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function insertarFilaTorneo(array $payload, int $ownerUserId): int
    {
        $cols = ['nombre', 'fechator', 'lugar', 'clase', 'modalidad', 'tiempo', 'puntos', 'rondas',
            'costo', 'ranking', 'pareclub', 'estatus', 'es_evento_masivo', 'club_responsable', 'cuenta_id'];
        $vals = [
            $payload['nombre'], $payload['fechator'], $payload['lugar'], $payload['clase'],
            $payload['modalidad'], $payload['tiempo'], $payload['puntos'], $payload['rondas'],
            $payload['costo'], $payload['ranking'], $payload['pareclub'], $payload['estatus'],
            $payload['es_evento_masivo'], $payload['club_responsable'], $payload['cuenta_id'],
        ];

        $optional = [
            'hora_torneo' => $payload['hora_torneo'] ?? '09:00:00',
            'tipo_torneo' => $payload['tipo_torneo'] ?? 0,
            'permite_inscripcion_linea' => $payload['permite_inscripcion_linea'] ?? 1,
            'publicar_landing' => $payload['publicar_landing'] ?? 0,
            'genero_requerido' => $payload['genero_requerido'] ?? null,
            'edad_maxima' => $payload['edad_maxima'] ?? null,
            'campeonato_grupo' => $payload['campeonato_grupo'] ?? null,
            'parent_event_id' => $payload['parent_event_id'] ?? 0,
            'entidad' => $payload['entidad'] ?? 0,
            'cod_org' => $payload['cod_org'] ?? $payload['club_responsable'] ?? 0,
            'owner_user_id' => $ownerUserId > 0 ? $ownerUserId : null,
        ];
        foreach ($optional as $col => $val) {
            if ($this->tieneColumna($col)) {
                $cols[] = $col;
                $vals[] = $val;
            }
        }

        $ph = implode(', ', array_fill(0, count($cols), '?'));
        $st = $this->pdo->prepare(
            'INSERT INTO tournaments (' . implode(', ', $cols) . ') VALUES (' . $ph . ')'
        );
        $st->execute($vals);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @param array<string, mixed> $datos
     * @return array<string, mixed>
     */
    private function normalizarDatosFormulario(array $datos): array
    {
        $nombre = trim((string) ($datos['nombre'] ?? ''));
        if ($nombre === '') {
            throw new InvalidArgumentException('El nombre del torneo es obligatorio.');
        }
        $fechator = trim((string) ($datos['fechator'] ?? ''));
        if ($fechator === '') {
            throw new InvalidArgumentException('La fecha del torneo es obligatoria.');
        }
        $hora = $this->normalizarHora((string) ($datos['hora_torneo'] ?? ''));
        if ($hora === '') {
            throw new InvalidArgumentException('La hora del torneo es obligatoria.');
        }
        $clase = (int) ($datos['clase'] ?? 0);
        if (!in_array($clase, [1, 2], true)) {
            throw new InvalidArgumentException('La clase del torneo es inválida.');
        }
        $modalidad = (int) ($datos['modalidad'] ?? 0);
        if (!in_array($modalidad, [1, 2, 3, 4], true)) {
            throw new InvalidArgumentException('La modalidad del torneo es inválida.');
        }
        $rondas = max(1, (int) ($datos['rondas'] ?? 9));
        $puntos = (int) ($datos['puntos'] ?? 200);
        if ($puntos <= 0) {
            $puntos = 200;
        }
        $esEvento = (int) ($datos['es_evento_masivo'] ?? 0);
        if (!in_array($esEvento, [0, 1, 2, 3, 4], true)) {
            $esEvento = 0;
        }
        $ranking = (int) ($datos['ranking'] ?? 0);
        if ($esEvento === 1) {
            $ranking = 0;
        }
        $permiteRaw = $datos['permite_inscripcion_linea'] ?? 1;
        $permite = ($permiteRaw === 'on' || $permiteRaw === true || (int) $permiteRaw === 1) ? 1 : 0;
        $publicarRaw = $datos['publicar_landing'] ?? 0;
        $publicar = ($publicarRaw === 'on' || $publicarRaw === true || (int) $publicarRaw === 1) ? 1 : 0;

        $genero = strtoupper(trim((string) ($datos['genero_requerido'] ?? '')));
        if ($genero !== 'M' && $genero !== 'F') {
            $genero = null;
        }
        $edadMax = (int) ($datos['edad_maxima'] ?? 0);
        $grupo = trim((string) ($datos['campeonato_grupo'] ?? ''));

        return [
            'nombre' => $nombre,
            'fechator' => $fechator,
            'hora_torneo' => $hora,
            'lugar' => trim((string) ($datos['lugar'] ?? '')),
            'clase' => $clase,
            'modalidad' => $modalidad,
            'tipo_torneo' => in_array((int) ($datos['tipo_torneo'] ?? 0), [1, 2, 3], true)
                ? (int) $datos['tipo_torneo']
                : 0,
            'tiempo' => max(0, (int) ($datos['tiempo'] ?? 35)),
            'puntos' => $puntos,
            'rondas' => $rondas,
            'costo' => max(0, (float) ($datos['costo'] ?? 0)),
            'ranking' => $ranking ? 1 : 0,
            'pareclub' => max(0, (int) ($datos['pareclub'] ?? 0)),
            'estatus' => ((int) ($datos['estatus'] ?? 1)) === 0 ? 0 : 1,
            'es_evento_masivo' => $esEvento,
            'club_responsable' => max(0, (int) ($datos['club_responsable'] ?? 1)),
            'cuenta_id' => max(0, (int) ($datos['cuenta_id'] ?? 0)) ?: null,
            'permite_inscripcion_linea' => $permite,
            'publicar_landing' => $publicar,
            'genero_requerido' => $genero,
            'edad_maxima' => $edadMax > 0 ? $edadMax : null,
            'campeonato_grupo' => $grupo !== '' ? $grupo : null,
            'parent_event_id' => max(0, (int) ($datos['parent_event_id'] ?? 0)),
            'entidad' => max(0, (int) ($datos['entidad'] ?? 0)),
            'cod_org' => max(0, (int) ($datos['cod_org'] ?? $datos['club_responsable'] ?? 0)),
        ];
    }

    /**
     * @return list<array{suffix:string,genero_requerido:?string,edad_maxima:?int,rondas:?int,campeonato_grupo:string}>|null
     */
    private function variantesCampeonato(int $clase, string $tipo, int $modalidad, int $rondasBase): ?array
    {
        unset($modalidad, $rondasBase);
        if ($clase !== 2 || $tipo === '') {
            return null;
        }
        if ($tipo === 'genero') {
            return [
                [
                    'suffix' => 'EQUIPOS MASCULINO',
                    'genero_requerido' => 'M',
                    'edad_maxima' => null,
                    'rondas' => null,
                    'campeonato_grupo' => 'MASCULINO',
                ],
                [
                    'suffix' => 'EQUIPOS FEMENINO',
                    'genero_requerido' => 'F',
                    'edad_maxima' => null,
                    'rondas' => null,
                    'campeonato_grupo' => 'FEMENINO',
                ],
            ];
        }
        if ($tipo === 'categoria_sub') {
            return [
                [
                    'suffix' => 'SUB 12',
                    'genero_requerido' => null,
                    'edad_maxima' => 12,
                    'rondas' => 5,
                    'campeonato_grupo' => 'SUB 12',
                ],
                [
                    'suffix' => 'SUB 15',
                    'genero_requerido' => null,
                    'edad_maxima' => 15,
                    'rondas' => null,
                    'campeonato_grupo' => 'SUB 15',
                ],
                [
                    'suffix' => 'SUB 18',
                    'genero_requerido' => null,
                    'edad_maxima' => 18,
                    'rondas' => null,
                    'campeonato_grupo' => 'SUB 18',
                ],
            ];
        }

        return null;
    }

    private function normalizarHora(string $raw): string
    {
        $hora = trim($raw);
        if ($hora === '') {
            return '';
        }
        if (preg_match('/^\d{1,2}:\d{2}$/', $hora) === 1) {
            return $hora . ':00';
        }
        if (preg_match('/^\d{1,2}:\d{2}:\d{2}$/', $hora) === 1) {
            return $hora;
        }

        return '';
    }

    private function tieneColumna(string $nombre): bool
    {
        static $cols = null;
        if ($cols === null) {
            try {
                $cols = array_map(
                    'strval',
                    $this->pdo->query('SHOW COLUMNS FROM tournaments')->fetchAll(PDO::FETCH_COLUMN) ?: []
                );
            } catch (Throwable) {
                $cols = [];
            }
        }

        return in_array($nombre, $cols, true);
    }

    /**
     * @param array<string, mixed> $torneo
     */
    private function categoriaEventoDeTorneo(array $torneo): string
    {
        $grupo = trim((string) ($torneo['campeonato_grupo'] ?? ''));
        if ($grupo !== '') {
            return $grupo;
        }
        $edadMax = (int) ($torneo['edad_maxima'] ?? 0);
        if ($edadMax > 0) {
            return 'SUB ' . $edadMax;
        }

        return 'Libre / Absoluto';
    }

    private function edadAlDia(string $fechnac, string $fechaRef): ?int
    {
        try {
            $nac = new DateTimeImmutable(substr($fechnac, 0, 10));
            $ref = new DateTimeImmutable(substr($fechaRef, 0, 10));
            // Reglamento v2 sandbox: diferencia de años (año ref − año nac)
            return (int) $ref->format('Y') - (int) $nac->format('Y');
        } catch (Throwable) {
            return null;
        }
    }

    private function entidadDeAsociacion(int $asociacionId): int
    {
        if ($asociacionId <= 0) {
            return 0;
        }
        try {
            $st = $this->pdo->prepare('SELECT entidad FROM clubes WHERE id = ? LIMIT 1');
            $st->execute([$asociacionId]);

            return (int) ($st->fetchColumn() ?: 0);
        } catch (Throwable) {
            return 0;
        }
    }

    private function siguienteNumero(int $torneoId): int
    {
        $st = $this->pdo->prepare('SELECT COALESCE(MAX(numero), 0) FROM inscritos WHERE torneo_id = ?');
        $st->execute([$torneoId]);

        return ((int) $st->fetchColumn()) + 1;
    }

    private function sexoToInt(mixed $sexo): int
    {
        $s = strtoupper(trim((string) $sexo));
        if ($s === 'M' || $s === '1') {
            return 1;
        }
        if ($s === 'F' || $s === '2') {
            return 2;
        }

        return 0;
    }

    private function tieneCupos(): bool
    {
        static $has = null;
        if ($has !== null) {
            return $has;
        }
        try {
            $cols = $this->pdo->query('SHOW COLUMNS FROM tournaments')->fetchAll(PDO::FETCH_COLUMN);
            $has = in_array('cupos', array_map('strval', $cols), true)
                && in_array('cupos_restantes', array_map('strval', $cols), true);
        } catch (Throwable) {
            $has = false;
        }

        return $has;
    }

    private function ensureCuposColumns(): void
    {
        if (self::$cuposEnsured) {
            return;
        }
        self::$cuposEnsured = true;

        try {
            $cols = $this->pdo->query('SHOW COLUMNS FROM tournaments')->fetchAll(PDO::FETCH_COLUMN);
            $cols = array_map('strval', $cols);
            if (!in_array('cupos', $cols, true)) {
                $this->pdo->exec(
                    'ALTER TABLE tournaments ADD COLUMN cupos INT NOT NULL DEFAULT 0 AFTER permite_inscripcion_linea'
                );
                $cols[] = 'cupos';
            }
            if (!in_array('cupos_restantes', $cols, true)) {
                $this->pdo->exec(
                    'ALTER TABLE tournaments ADD COLUMN cupos_restantes INT NULL DEFAULT NULL AFTER cupos'
                );
            }
        } catch (Throwable $e) {
            // Si no hay privilegio ALTER, la inscripción funciona con cupos ilimitados (0).
            error_log('V2 Torneo::ensureCuposColumns: ' . $e->getMessage());
        }
    }
}
