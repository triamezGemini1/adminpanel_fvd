<?php

declare(strict_types=1);

namespace V2\Core;

use InvalidArgumentException;
use PDO;
use RuntimeException;

/**
 * Catálogos operativos SPA: calendario, organización FVD, asociaciones, atletas, ranking.
 */
final class CatalogoOperativo
{
    public const FVD_ORG_ID = 1;

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Eventos ordenados cronológicamente (legado: modules/calendario.php).
     * Por defecto solo torneos activos (estatus = 1), con organización e inscritos.
     *
     * @return list<array<string, mixed>>
     */
    public function calendario(
        ?string $desde = null,
        ?string $hasta = null,
        int $limite = 400,
        bool $soloActivos = true,
        int $asociacionId = 0
    ): array {
        $limite = max(1, min(500, $limite));
        $asociacionId = max(0, $asociacionId);
        $params = [];
        $where = ['1=1'];

        // Params del COUNT van primero (subquery en SELECT).
        $inscritosCountSql = $this->sqlCountInscritosCalendario($asociacionId, $params);

        if ($soloActivos) {
            $where[] = 't.estatus = 1';
        }
        if ($desde !== null && trim($desde) !== '') {
            $where[] = 't.fechator >= ?';
            $params[] = substr(trim($desde), 0, 10);
        }
        if ($hasta !== null && trim($hasta) !== '') {
            $where[] = 't.fechator <= ?';
            $params[] = substr(trim($hasta), 0, 10);
        }

        $hasCodOrg = $this->columnaExiste('organizaciones', 'cod_org');
        $orgJoin = $hasCodOrg
            ? 'LEFT JOIN organizaciones o ON (t.club_responsable = o.id OR t.club_responsable = o.cod_org)'
            : 'LEFT JOIN organizaciones o ON t.club_responsable = o.id';

        $sql = "SELECT t.id, t.nombre, t.fechator, t.hora_torneo, t.lugar, t.estatus, t.ranking,
                       t.modalidad, t.clase, t.tipo_torneo,
                       o.nombre AS organizacion_nombre,
                       ({$inscritosCountSql}) AS total_inscritos
                FROM tournaments t
                {$orgJoin}
                WHERE " . implode(' AND ', $where) . '
                ORDER BY t.fechator ASC, t.hora_torneo ASC, t.id ASC
                LIMIT ' . $limite;

        try {
            $st = $this->pdo->prepare($sql);
            $st->execute($params);
            $out = [];
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $nombre = $this->limpiarNombreTorneo(trim((string) ($row['nombre'] ?? '')));
                $fecha = trim((string) ($row['fechator'] ?? ''));
                $fechaKey = $fecha !== '' ? substr($fecha, 0, 10) : '';
                $out[] = [
                    'id' => (int) ($row['id'] ?? 0),
                    'nombre' => $nombre,
                    'fechator' => $fecha,
                    'fecha_key' => $fechaKey,
                    'hora_torneo' => trim((string) ($row['hora_torneo'] ?? '')),
                    'lugar' => trim((string) ($row['lugar'] ?? '')),
                    'estatus' => (int) ($row['estatus'] ?? 0),
                    'ranking' => (int) ($row['ranking'] ?? 0),
                    'modalidad' => (int) ($row['modalidad'] ?? 0),
                    'clase' => trim((string) ($row['clase'] ?? '')),
                    'tipo_torneo' => trim((string) ($row['tipo_torneo'] ?? '')),
                    'organizacion_nombre' => trim((string) ($row['organizacion_nombre'] ?? '')),
                    'total_inscritos' => (int) ($row['total_inscritos'] ?? 0),
                ];
            }

            return $out;
        } catch (\Throwable $e) {
            throw new RuntimeException('No se pudo listar el calendario: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function organizacionDetalle(int $orgId = self::FVD_ORG_ID): array
    {
        if ($orgId <= 0) {
            $orgId = self::FVD_ORG_ID;
        }

        try {
            $st = $this->pdo->prepare(
                'SELECT o.id, o.cod_org, o.nombre, o.siglas, o.direccion, o.responsable, o.telefono, o.email,
                        o.entidad, o.admin_user_id, o.logo, o.estatus, o.tipo_org, o.created_at, o.updated_at,
                        e.nombre AS entidad_nombre, u.nombre AS admin_nombre, u.email AS admin_email
                 FROM organizaciones o
                 LEFT JOIN entidad e ON e.id = o.entidad
                 LEFT JOIN usuarios u ON u.id = o.admin_user_id
                 WHERE o.id = ? LIMIT 1'
            );
            $st->execute([$orgId]);
            $row = $st->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                return [
                    'id' => self::FVD_ORG_ID,
                    'nombre' => 'FEDERACION VENEZOLANA DE DOMINO',
                    'siglas' => 'FVD',
                    'direccion' => '',
                    'responsable' => '',
                    'telefono' => '',
                    'email' => '',
                    'entidad' => 0,
                    'entidad_nombre' => '',
                    'admin_nombre' => '',
                    'admin_email' => '',
                    'logo' => '',
                    'logo_url' => '',
                    'estatus' => 1,
                    'tipo_org' => '',
                ];
            }

            $logo = trim((string) ($row['logo'] ?? ''));

            return [
                'id' => (int) ($row['id'] ?? 0),
                'cod_org' => trim((string) ($row['cod_org'] ?? '')),
                'nombre' => trim((string) ($row['nombre'] ?? '')),
                'siglas' => trim((string) ($row['siglas'] ?? '')),
                'direccion' => trim((string) ($row['direccion'] ?? '')),
                'responsable' => trim((string) ($row['responsable'] ?? '')),
                'telefono' => trim((string) ($row['telefono'] ?? '')),
                'email' => trim((string) ($row['email'] ?? '')),
                'entidad' => (int) ($row['entidad'] ?? 0),
                'entidad_nombre' => trim((string) ($row['entidad_nombre'] ?? '')),
                'admin_user_id' => (int) ($row['admin_user_id'] ?? 0),
                'admin_nombre' => trim((string) ($row['admin_nombre'] ?? '')),
                'admin_email' => trim((string) ($row['admin_email'] ?? '')),
                'logo' => $logo,
                'logo_url' => self::logoPublicUrl($logo),
                'estatus' => (int) ($row['estatus'] ?? 0),
                'tipo_org' => trim((string) ($row['tipo_org'] ?? '')),
                'created_at' => trim((string) ($row['created_at'] ?? '')),
                'updated_at' => trim((string) ($row['updated_at'] ?? '')),
            ];
        } catch (\Throwable $e) {
            throw new RuntimeException('No se pudo cargar la organización: ' . $e->getMessage(), 0, $e);
        }
    }

    public static function logoPublicUrl(string $logo): string
    {
        $logo = trim($logo);
        if ($logo === '') {
            return '';
        }
        if (preg_match('#^https?://#i', $logo) === 1) {
            return $logo;
        }
        if (str_starts_with($logo, 'data:')) {
            return $logo;
        }

        return 'api/media/image.php?path=' . rawurlencode($logo);
    }

    /**
     * Guarda un logo subido y retorna la ruta relativa persistida en BD.
     *
     * @param array<string, mixed> $file entrada de $_FILES['logo']
     */
    public function guardarLogoDesdeUpload(int $orgId, array $file): string
    {
        if ($orgId <= 0) {
            $orgId = self::FVD_ORG_ID;
        }

        $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error === UPLOAD_ERR_NO_FILE) {
            throw new InvalidArgumentException('No se recibió archivo de logo.');
        }
        if ($error !== UPLOAD_ERR_OK) {
            throw new InvalidArgumentException('Error al subir el logo (código ' . $error . ').');
        }

        $tmp = (string) ($file['tmp_name'] ?? '');
        if ($tmp === '' || !is_uploaded_file($tmp)) {
            throw new InvalidArgumentException('Archivo de logo inválido.');
        }

        $size = (int) ($file['size'] ?? 0);
        if ($size <= 0 || $size > 2 * 1024 * 1024) {
            throw new InvalidArgumentException('El logo debe pesar como máximo 2 MB.');
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = (string) $finfo->file($tmp);
        $extByMime = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/gif' => 'gif',
            'image/webp' => 'webp',
        ];
        if (!isset($extByMime[$mime])) {
            throw new InvalidArgumentException('Tipo de archivo no permitido. Use JPG, PNG, GIF o WEBP.');
        }

        $root = dirname(__DIR__);
        $uploadDir = $root . DIRECTORY_SEPARATOR . 'upload' . DIRECTORY_SEPARATOR . 'organizaciones';
        if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
            throw new RuntimeException('No se pudo crear el directorio de logos.');
        }

        $filename = 'org_' . $orgId . '_' . time() . '.' . $extByMime[$mime];
        $dest = $uploadDir . DIRECTORY_SEPARATOR . $filename;
        if (!move_uploaded_file($tmp, $dest)) {
            throw new RuntimeException('No se pudo guardar el archivo de logo.');
        }

        return 'upload/organizaciones/' . $filename;
    }

    /**
     * Elimina un archivo de logo relativo a la raíz del proyecto (si existe).
     */
    public function eliminarLogoRelativo(string $logoRelativo): void
    {
        $logoRelativo = trim($logoRelativo);
        if ($logoRelativo === '' || str_starts_with($logoRelativo, 'http') || str_starts_with($logoRelativo, 'data:')) {
            return;
        }
        $root = dirname(__DIR__);
        $oldPath = $root . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $logoRelativo);
        $realRoot = realpath($root);
        $realFile = realpath($oldPath);
        if ($realRoot === false || $realFile === false || !str_starts_with($realFile, $realRoot) || !is_file($realFile)) {
            return;
        }
        @unlink($realFile);
    }

    /**
     * Actualiza ficha federativa (solo admin_general vía endpoint).
     *
     * @param array<string, mixed> $datos
     */
    public function actualizarOrganizacion(int $orgId, array $datos): array
    {
        if ($orgId <= 0) {
            $orgId = self::FVD_ORG_ID;
        }

        $permitidos = ['nombre', 'siglas', 'direccion', 'responsable', 'telefono', 'email', 'logo'];
        $sets = [];
        $params = ['id' => $orgId];
        $prevLogo = '';
        if (array_key_exists('logo', $datos)) {
            $prev = $this->organizacionDetalle($orgId);
            $prevLogo = (string) ($prev['logo'] ?? '');
        }
        foreach ($permitidos as $campo) {
            if (!array_key_exists($campo, $datos)) {
                continue;
            }
            $valor = trim((string) $datos[$campo]);
            $sets[] = "{$campo} = :{$campo}";
            $params[$campo] = $valor;
        }
        if ($sets === []) {
            throw new InvalidArgumentException('No hay campos válidos para actualizar.');
        }

        try {
            $sql = 'UPDATE organizaciones SET ' . implode(', ', $sets) . ', updated_at = CURRENT_TIMESTAMP WHERE id = :id LIMIT 1';
            $st = $this->pdo->prepare($sql);
            $st->execute($params);

            $nuevoLogo = isset($datos['logo']) ? trim((string) $datos['logo']) : '';
            if ($nuevoLogo !== '' && $prevLogo !== '' && $prevLogo !== $nuevoLogo) {
                $this->eliminarLogoRelativo($prevLogo);
            }

            return $this->organizacionDetalle($orgId);
        } catch (\Throwable $e) {
            throw new RuntimeException('No se pudo actualizar la organización: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * Asociaciones regionales (clubes). Por defecto solo activas (compat. emulación).
     *
     * @return list<array<string, mixed>>
     */
    public function listarAsociaciones(int $limite = 100, ?int $estatus = 1): array
    {
        $limite = max(1, min(200, $limite));
        $paged = $this->listarAsociacionesPaginado('', 1, $limite, $estatus === null ? 'todos' : (string) $estatus);

        return is_array($paged['asociaciones'] ?? null) ? $paged['asociaciones'] : [];
    }

    /**
     * Panel admin asoc emulado (admin_general): sidebar + matriz operativa de la asociación.
     *
     * @return array{
     *   asociacion_id:int,
     *   asociaciones_sidebar:list<array<string,mixed>>,
     *   asociacion:?array<string,mixed>,
     *   panel:?array<string,mixed>,
     *   gestion:?array<string,mixed>
     * }
     */
    public function panelEmulacionAsociacion(int $asociacionId = 0, string $vista = ''): array
    {
        $sidebar = $this->listarAsociacionesSidebar();
        $vista = trim($vista);

        if ($asociacionId <= 0) {
            return [
                'asociacion_id' => 0,
                'asociaciones_sidebar' => $sidebar,
                'asociacion' => null,
                'panel' => null,
                'gestion' => null,
            ];
        }

        $asoc = $this->resolverAsociacionFiltro($asociacionId);
        if ($asoc === null) {
            throw new InvalidArgumentException('Asociación no encontrada o inactiva.');
        }

        $atleta = new Atleta($this->pdo);
        $dash = new DashboardAsociacion(
            $this->pdo,
            $atleta,
            new Solicitud($this->pdo, $atleta),
            new Finanzas($this->pdo)
        );

        if ($vista === 'gestion') {
            return [
                'asociacion_id' => $asociacionId,
                'asociaciones_sidebar' => $sidebar,
                'asociacion' => $asoc,
                'panel' => null,
                'gestion' => $dash->gestionRegional($asociacionId),
            ];
        }

        $panel = $dash->dashboardData($asociacionId);
        $panel['matriz'] = $this->adaptarMatrizEmulacion(
            is_array($panel['matriz'] ?? null) ? $panel['matriz'] : [],
            $asociacionId
        );

        return [
            'asociacion_id' => $asociacionId,
            'asociaciones_sidebar' => $sidebar,
            'asociacion' => $asoc,
            'panel' => $panel,
            'gestion' => null,
        ];
    }

    /**
     * Ajusta APIs/params de la matriz regional para ejecución bajo admin_general.
     *
     * @param list<array<string, mixed>> $matriz
     * @return list<array<string, mixed>>
     */
    private function adaptarMatrizEmulacion(array $matriz, int $asociacionId): array
    {
        $out = [];
        foreach ($matriz as $bloque) {
            if (!is_array($bloque)) {
                continue;
            }
            $items = [];
            foreach ($bloque['items'] ?? [] as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $params = is_array($item['params'] ?? null) ? $item['params'] : [];
                $params['asociacion_id'] = $asociacionId;

                $action = trim((string) ($item['action'] ?? ''));
                if ($action === 'gestion_regional') {
                    $item['api'] = 'api/admin_general/emular_asociacion.php';
                    $item['renderer'] = 'gestion_regional';
                    $params['vista'] = 'gestion';
                }

                $item['params'] = $params;
                $items[] = $item;
            }
            $bloque['items'] = $items;
            $out[] = $bloque;
        }

        return $out;
    }

    /**
     * @return array{asociaciones:list<array<string,mixed>>,total:int,page:int,per_page:int,q:string,estatus:string}
     */
    public function listarAsociacionesPaginado(
        string $q = '',
        int $page = 1,
        int $perPage = 15,
        string $estatus = 'todos'
    ): array {
        $page = max(1, $page);
        $perPage = max(1, min(50, $perPage));
        $offset = ($page - 1) * $perPage;
        $q = trim($q);
        $estatus = trim($estatus);
        if ($estatus === '') {
            $estatus = 'todos';
        }

        $where = ['1=1'];
        $params = [];
        if ($estatus === '1' || $estatus === '0') {
            $where[] = 'c.estatus = :estatus';
            $params['estatus'] = (int) $estatus;
        }
        if ($q !== '') {
            $where[] = '(c.nombre LIKE :q OR c.delegado LIKE :q2 OR c.telefono LIKE :q3 OR c.email LIKE :q4 OR e.nombre LIKE :q5)';
            $like = '%' . $q . '%';
            $params['q'] = $like;
            $params['q2'] = $like;
            $params['q3'] = $like;
            $params['q4'] = $like;
            $params['q5'] = $like;
        }
        $sqlWhere = implode(' AND ', $where);

        try {
            $stCount = $this->pdo->prepare(
                "SELECT COUNT(*) FROM clubes c LEFT JOIN entidad e ON e.id = c.entidad WHERE {$sqlWhere}"
            );
            $stCount->execute($params);
            $total = (int) $stCount->fetchColumn();

            $sql = "SELECT c.id, c.rif, c.nombre, c.direccion, c.delegado, c.telefono, c.email,
                           c.entidad, c.estatus, c.cod_org, c.logo, e.nombre AS entidad_nombre,
                           (SELECT COUNT(*) FROM usuarios u
                            WHERE u.role = 'usuario' AND u.status = 0
                              AND (u.club_id = c.id OR u.entidad = c.entidad OR u.entidad = c.id)
                           ) AS atletas_activos
                    FROM clubes c
                    LEFT JOIN entidad e ON e.id = c.entidad
                    WHERE {$sqlWhere}
                    ORDER BY c.nombre ASC
                    LIMIT {$perPage} OFFSET {$offset}";
            $st = $this->pdo->prepare($sql);
            $st->execute($params);

            $out = [];
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $out[] = $this->mapAsociacionRow($row);
            }

            return [
                'asociaciones' => $out,
                'total' => $total,
                'page' => $page,
                'per_page' => $perPage,
                'q' => $q,
                'estatus' => $estatus,
            ];
        } catch (\Throwable $e) {
            throw new RuntimeException('No se pudieron listar asociaciones: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function asociacionDetalle(int $id): array
    {
        if ($id <= 0) {
            throw new InvalidArgumentException('ID de asociación inválido.');
        }

        try {
            $st = $this->pdo->prepare(
                "SELECT c.id, c.rif, c.nombre, c.direccion, c.delegado, c.telefono, c.email,
                        c.entidad, c.estatus, c.cod_org, c.logo, e.nombre AS entidad_nombre,
                        (SELECT COUNT(*) FROM usuarios u
                         WHERE u.role = 'usuario' AND u.status = 0
                           AND (u.club_id = c.id OR u.entidad = c.entidad OR u.entidad = c.id)
                        ) AS atletas_activos
                 FROM clubes c
                 LEFT JOIN entidad e ON e.id = c.entidad
                 WHERE c.id = ?
                 LIMIT 1"
            );
            $st->execute([$id]);
            $row = $st->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                throw new InvalidArgumentException('Asociación no encontrada.');
            }

            return $this->mapAsociacionRow($row);
        } catch (InvalidArgumentException $e) {
            throw $e;
        } catch (\Throwable $e) {
            throw new RuntimeException('No se pudo cargar la asociación: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * @param array<string, mixed> $datos
     * @return array<string, mixed>
     */
    public function actualizarAsociacion(int $id, array $datos): array
    {
        if ($id <= 0) {
            throw new InvalidArgumentException('ID de asociación inválido.');
        }

        $permitidos = ['nombre', 'delegado', 'telefono', 'email', 'direccion', 'estatus', 'logo'];
        $sets = [];
        $params = ['id' => $id];
        $prevLogo = '';
        if (array_key_exists('logo', $datos)) {
            $prevLogo = (string) ($this->asociacionDetalle($id)['logo'] ?? '');
        }

        foreach ($permitidos as $campo) {
            if (!array_key_exists($campo, $datos)) {
                continue;
            }
            if ($campo === 'estatus') {
                $params[$campo] = ((int) $datos[$campo] === 1) ? 1 : 0;
            } else {
                $params[$campo] = trim((string) $datos[$campo]);
            }
            $sets[] = "{$campo} = :{$campo}";
        }
        if ($sets === []) {
            throw new InvalidArgumentException('No hay campos válidos para actualizar.');
        }
        if (isset($params['nombre']) && $params['nombre'] === '') {
            throw new InvalidArgumentException('El nombre de la asociación es obligatorio.');
        }

        try {
            $sql = 'UPDATE clubes SET ' . implode(', ', $sets) . ' WHERE id = :id LIMIT 1';
            $st = $this->pdo->prepare($sql);
            $st->execute($params);

            $nuevoLogo = isset($datos['logo']) ? trim((string) $datos['logo']) : '';
            if ($nuevoLogo !== '' && $prevLogo !== '' && $prevLogo !== $nuevoLogo) {
                $this->eliminarLogoRelativo($prevLogo);
            }

            return $this->asociacionDetalle($id);
        } catch (InvalidArgumentException $e) {
            throw $e;
        } catch (\Throwable $e) {
            throw new RuntimeException('No se pudo actualizar la asociación: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function toggleEstatusAsociacion(int $id): array
    {
        $actual = $this->asociacionDetalle($id);
        $nuevo = ((int) ($actual['estatus'] ?? 0) === 1) ? 0 : 1;

        return $this->actualizarAsociacion($id, ['estatus' => $nuevo]);
    }

    /**
     * Guarda logo de asociación (club) y retorna ruta relativa.
     *
     * @param array<string, mixed> $file
     */
    public function guardarLogoAsociacionDesdeUpload(int $asociacionId, array $file): string
    {
        if ($asociacionId <= 0) {
            throw new InvalidArgumentException('ID de asociación inválido.');
        }

        $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error === UPLOAD_ERR_NO_FILE) {
            throw new InvalidArgumentException('No se recibió archivo de logo.');
        }
        if ($error !== UPLOAD_ERR_OK) {
            throw new InvalidArgumentException('Error al subir el logo (código ' . $error . ').');
        }

        $tmp = (string) ($file['tmp_name'] ?? '');
        if ($tmp === '' || !is_uploaded_file($tmp)) {
            throw new InvalidArgumentException('Archivo de logo inválido.');
        }

        $size = (int) ($file['size'] ?? 0);
        if ($size <= 0 || $size > 2 * 1024 * 1024) {
            throw new InvalidArgumentException('El logo debe pesar como máximo 2 MB.');
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = (string) $finfo->file($tmp);
        $extByMime = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/gif' => 'gif',
            'image/webp' => 'webp',
        ];
        if (!isset($extByMime[$mime])) {
            throw new InvalidArgumentException('Tipo de archivo no permitido. Use JPG, PNG, GIF o WEBP.');
        }

        $root = dirname(__DIR__);
        $uploadDir = $root . DIRECTORY_SEPARATOR . 'upload' . DIRECTORY_SEPARATOR . 'clubes';
        if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
            throw new RuntimeException('No se pudo crear el directorio de logos.');
        }

        $filename = 'club_' . $asociacionId . '_' . time() . '.' . $extByMime[$mime];
        $dest = $uploadDir . DIRECTORY_SEPARATOR . $filename;
        if (!move_uploaded_file($tmp, $dest)) {
            throw new RuntimeException('No se pudo guardar el archivo de logo.');
        }

        return 'upload/clubes/' . $filename;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function mapAsociacionRow(array $row): array
    {
        $logo = trim((string) ($row['logo'] ?? ''));

        return [
            'id' => (int) ($row['id'] ?? 0),
            'rif' => trim((string) ($row['rif'] ?? '')),
            'nombre' => trim((string) ($row['nombre'] ?? '')),
            'direccion' => trim((string) ($row['direccion'] ?? '')),
            'delegado' => trim((string) ($row['delegado'] ?? '')),
            'telefono' => trim((string) ($row['telefono'] ?? '')),
            'email' => trim((string) ($row['email'] ?? '')),
            'entidad' => (int) ($row['entidad'] ?? 0),
            'entidad_nombre' => trim((string) ($row['entidad_nombre'] ?? '')),
            'cod_org' => trim((string) ($row['cod_org'] ?? '')),
            'estatus' => (int) ($row['estatus'] ?? 0),
            'activo' => ((int) ($row['estatus'] ?? 0) === 1),
            'logo' => $logo,
            'logo_url' => self::logoPublicUrl($logo),
            'atletas_activos' => (int) ($row['atletas_activos'] ?? 0),
        ];
    }

    /**
     * @return array{
     *   items:list<array<string,mixed>>,
     *   total:int,
     *   page:int,
     *   per_page:int,
     *   q:string,
     *   asociacion_id:int,
     *   asociaciones_sidebar:list<array<string,mixed>>,
     *   stats:array<string,mixed>
     * }
     */
    public function listarAtletas(string $q = '', int $page = 1, int $perPage = 15, int $asociacionId = 0): array
    {
        $page = max(1, $page);
        $perPage = max(5, min(100, $perPage));
        $offset = ($page - 1) * $perPage;
        $q = trim($q);
        $asociacionId = max(0, $asociacionId);

        $sidebar = $this->listarAsociacionesSidebar();
        $asocMeta = $asociacionId > 0 ? $this->resolverAsociacionFiltro($asociacionId) : null;

        if ($asociacionId <= 0 || $asocMeta === null) {
            return [
                'items' => [],
                'total' => 0,
                'page' => 1,
                'per_page' => $perPage,
                'q' => $q,
                'asociacion_id' => 0,
                'asociaciones_sidebar' => $sidebar,
                'stats' => $this->estadisticasAfiliadosAsociacion(0, null),
                'asociacion' => null,
            ];
        }

        $where = ["u.role = 'usuario'"];
        $params = [];
        $where[] = '(u.club_id = :aid OR u.entidad = :aent OR u.entidad = :aid2)';
        $params['aid'] = $asocMeta['id'];
        $params['aent'] = $asocMeta['entidad'] > 0 ? $asocMeta['entidad'] : $asocMeta['id'];
        $params['aid2'] = $asocMeta['id'];

        if ($q !== '') {
            $where[] = '(u.nombre LIKE :q OR u.cedula LIKE :q2 OR u.username LIKE :q3 OR CAST(u.numfvd AS CHAR) LIKE :q4 OR u.email LIKE :q5)';
            $like = '%' . $q . '%';
            $params['q'] = $like;
            $params['q2'] = $like;
            $params['q3'] = $like;
            $params['q4'] = $like;
            $params['q5'] = $like;
        }
        $sqlWhere = implode(' AND ', $where);
        $fotoExpr = $this->usuarioFotoSqlExpr('u');

        try {
            $stCount = $this->pdo->prepare("SELECT COUNT(*) FROM usuarios u WHERE {$sqlWhere}");
            $stCount->execute($params);
            $total = (int) $stCount->fetchColumn();

            $sql = "SELECT u.id, u.nombre, u.username, u.email, u.cedula, u.sexo, u.fechnac, u.numfvd,
                           u.club_id, u.entidad, u.status, u.celular, u.posi_rnk,
                           {$fotoExpr} AS foto,
                           c.nombre AS asociacion_nombre
                    FROM usuarios u
                    LEFT JOIN clubes c ON c.id = NULLIF(u.club_id, 0)
                    WHERE {$sqlWhere}
                    ORDER BY u.nombre ASC
                    LIMIT {$perPage} OFFSET {$offset}";
            $st = $this->pdo->prepare($sql);
            $st->execute($params);
            $items = [];
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $foto = trim((string) ($row['foto'] ?? ''));
                $sexo = strtoupper(trim((string) ($row['sexo'] ?? '')));
                if ($sexo === '1') {
                    $sexo = 'M';
                } elseif ($sexo === '2') {
                    $sexo = 'F';
                }
                $items[] = [
                    'id' => (int) ($row['id'] ?? 0),
                    'nombre' => trim((string) ($row['nombre'] ?? '')),
                    'username' => trim((string) ($row['username'] ?? '')),
                    'email' => trim((string) ($row['email'] ?? '')),
                    'cedula' => trim((string) ($row['cedula'] ?? '')),
                    'sexo' => $sexo,
                    'sexo_label' => $sexo === 'F' ? 'Femenino' : ($sexo === 'M' ? 'Masculino' : '—'),
                    'fechnac' => trim((string) ($row['fechnac'] ?? '')),
                    'numfvd' => (int) ($row['numfvd'] ?? 0),
                    'club_id' => (int) ($row['club_id'] ?? 0),
                    'entidad' => (int) ($row['entidad'] ?? 0),
                    'asociacion_nombre' => trim((string) ($row['asociacion_nombre'] ?? '')),
                    'status' => (int) ($row['status'] ?? 0),
                    'activo' => ((int) ($row['status'] ?? 0) === 0),
                    'celular' => trim((string) ($row['celular'] ?? '')),
                    'posi_rnk' => (int) ($row['posi_rnk'] ?? 0),
                    'foto' => $foto,
                    'foto_url' => self::usuarioFotoPublicUrl($foto),
                ];
            }

            $stats = $this->estadisticasAfiliadosAsociacion($asociacionId, $asocMeta);

            return [
                'items' => $items,
                'total' => $total,
                'page' => $page,
                'per_page' => $perPage,
                'q' => $q,
                'asociacion_id' => $asociacionId,
                'asociaciones_sidebar' => $sidebar,
                'stats' => $stats,
                'asociacion' => [
                    'id' => $asocMeta['id'],
                    'nombre' => $asocMeta['nombre'],
                    'logo' => $asocMeta['logo'],
                    'logo_url' => $asocMeta['logo_url'],
                ],
            ];
        } catch (\Throwable $e) {
            throw new RuntimeException('No se pudieron listar atletas: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * @return list<array{id:int,nombre:string,atletas:int}>
     */
    public function listarAsociacionesSidebar(): array
    {
        try {
            $st = $this->pdo->query(
                "SELECT c.id, c.nombre, c.entidad,
                        (SELECT COUNT(*) FROM usuarios u
                         WHERE u.role = 'usuario'
                           AND (u.club_id = c.id OR u.entidad = c.entidad OR u.entidad = c.id)
                        ) AS atletas
                 FROM clubes c
                 WHERE c.estatus = 1
                 ORDER BY c.nombre ASC"
            );
            $out = [];
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $out[] = [
                    'id' => (int) ($row['id'] ?? 0),
                    'nombre' => trim((string) ($row['nombre'] ?? '')),
                    'atletas' => (int) ($row['atletas'] ?? 0),
                ];
            }

            return $out;
        } catch (\Throwable $e) {
            throw new RuntimeException('No se pudo cargar el listado de asociaciones: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * @return array{id:int,entidad:int,nombre:string,logo:string,logo_url:string}|null
     */
    private function resolverAsociacionFiltro(int $asociacionId): ?array
    {
        if ($asociacionId <= 0) {
            return null;
        }

        try {
            $hasLogo = false;
            try {
                $col = $this->pdo->query("SHOW COLUMNS FROM clubes LIKE 'logo'");
                $hasLogo = (bool) ($col && $col->fetch(PDO::FETCH_ASSOC));
            } catch (\Throwable) {
                $hasLogo = false;
            }

            $sql = $hasLogo
                ? 'SELECT id, nombre, entidad, logo FROM clubes WHERE id = ? LIMIT 1'
                : 'SELECT id, nombre, entidad FROM clubes WHERE id = ? LIMIT 1';
            $st = $this->pdo->prepare($sql);
            $st->execute([$asociacionId]);
            $row = $st->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                return null;
            }
            $logo = $hasLogo ? trim((string) ($row['logo'] ?? '')) : '';

            return [
                'id' => (int) ($row['id'] ?? 0),
                'entidad' => (int) ($row['entidad'] ?? 0),
                'nombre' => trim((string) ($row['nombre'] ?? '')),
                'logo' => $logo,
                'logo_url' => self::logoPublicUrl($logo),
            ];
        } catch (\Throwable $e) {
            throw new RuntimeException('No se pudo resolver la asociación: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * @param array{id:int,entidad:int,nombre:string,logo?:string,logo_url?:string}|null $asocMeta
     * @return array<string, mixed>
     */
    public function estadisticasAfiliadosAsociacion(int $asociacionId, ?array $asocMeta = null): array
    {
        $empty = [
            'asociacion_id' => 0,
            'asociacion_nombre' => '',
            'logo' => '',
            'logo_url' => '',
            'total' => 0,
            'hombres' => 0,
            'mujeres' => 0,
            'activos' => 0,
            'inactivos' => 0,
        ];
        if ($asociacionId <= 0) {
            return $empty;
        }
        $asocMeta ??= $this->resolverAsociacionFiltro($asociacionId);
        if ($asocMeta === null) {
            return $empty;
        }

        try {
            $ent = $asocMeta['entidad'] > 0 ? $asocMeta['entidad'] : $asocMeta['id'];
            $st = $this->pdo->prepare(
                "SELECT
                    COUNT(*) AS total,
                    SUM(CASE WHEN u.sexo IN ('M','m','1') OR UPPER(TRIM(u.sexo)) = 'M' THEN 1 ELSE 0 END) AS hombres,
                    SUM(CASE WHEN u.sexo IN ('F','f','2') OR UPPER(TRIM(u.sexo)) = 'F' THEN 1 ELSE 0 END) AS mujeres,
                    SUM(CASE WHEN COALESCE(u.status, 0) = 0 THEN 1 ELSE 0 END) AS activos,
                    SUM(CASE WHEN COALESCE(u.status, 0) <> 0 THEN 1 ELSE 0 END) AS inactivos
                 FROM usuarios u
                 WHERE u.role = 'usuario'
                   AND (u.club_id = :aid OR u.entidad = :aent OR u.entidad = :aid2)"
            );
            $st->execute([
                'aid' => $asocMeta['id'],
                'aent' => $ent,
                'aid2' => $asocMeta['id'],
            ]);
            $row = $st->fetch(PDO::FETCH_ASSOC) ?: [];

            return [
                'asociacion_id' => $asocMeta['id'],
                'asociacion_nombre' => $asocMeta['nombre'],
                'logo' => (string) ($asocMeta['logo'] ?? ''),
                'logo_url' => (string) ($asocMeta['logo_url'] ?? ''),
                'total' => (int) ($row['total'] ?? 0),
                'hombres' => (int) ($row['hombres'] ?? 0),
                'mujeres' => (int) ($row['mujeres'] ?? 0),
                'activos' => (int) ($row['activos'] ?? 0),
                'inactivos' => (int) ($row['inactivos'] ?? 0),
            ];
        } catch (\Throwable $e) {
            throw new RuntimeException('No se pudieron calcular estadísticas: ' . $e->getMessage(), 0, $e);
        }
    }

    private function hasUsuariosColumn(string $column): bool
    {
        static $cache = [];
        if (array_key_exists($column, $cache)) {
            return $cache[$column];
        }
        try {
            $st = $this->pdo->query('SHOW COLUMNS FROM usuarios LIKE ' . $this->pdo->quote($column));
            $cache[$column] = (bool) ($st && $st->fetch(PDO::FETCH_ASSOC));
        } catch (\Throwable) {
            $cache[$column] = false;
        }

        return $cache[$column];
    }

    private function usuarioFotoSqlExpr(string $alias = 'u'): string
    {
        $parts = [];
        if ($this->hasUsuariosColumn('photo_path')) {
            $parts[] = "NULLIF(TRIM({$alias}.photo_path), '')";
        }
        if ($this->hasUsuariosColumn('urlimgfoto')) {
            $parts[] = "NULLIF(TRIM({$alias}.urlimgfoto), '')";
        }
        if ($parts === []) {
            return "''";
        }

        return 'COALESCE(' . implode(', ', $parts) . ", '')";
    }

    public static function usuarioFotoPublicUrl(string $foto): string
    {
        $foto = trim($foto);
        if ($foto === '') {
            return '';
        }
        if (preg_match('#^https?://#i', $foto) === 1 || str_starts_with($foto, 'data:')) {
            return $foto;
        }

        $root = dirname(__DIR__);
        $candidates = [$foto];
        if (!str_contains($foto, '/') && !str_contains($foto, '\\')) {
            $candidates[] = 'upload/' . $foto;
            $candidates[] = 'uploads/photos/' . $foto;
        }
        foreach ($candidates as $cand) {
            $full = $root . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $cand);
            if (is_file($full)) {
                return self::logoPublicUrl($cand);
            }
        }

        return self::logoPublicUrl($foto);
    }

    /**
     * Ranking nacional por puntaje (suma ptosrnk) descendente.
     * Criterio legado (ranking_numfvd_admin): solo afiliados FVD (entidad > 0),
     * torneos con ranking = Sí, orden por ptosrnk.
     *
     * @return list<array<string, mixed>>
     */
    public function rankingNumfvd(int $limite = 200, string $sexo = ''): array
    {
        $limite = max(1, min(500, $limite));
        $sexo = strtoupper(trim($sexo));
        $params = [];
        $sexoSql = '';
        if ($sexo === 'M' || $sexo === 'F') {
            $sexoSql = ' AND (u.sexo = :sexo OR UPPER(TRIM(u.sexo)) = :sexo2)';
            $params['sexo'] = $sexo;
            $params['sexo2'] = $sexo;
        }

        try {
            $sql = "SELECT u.id, u.nombre, u.cedula, u.numfvd, u.sexo, u.posi_rnk, u.club_id, u.entidad, u.celular,
                           e.nombre AS entidad_nombre,
                           COALESCE(SUM(CASE WHEN COALESCE(t.ranking, 0) = 1 THEN COALESCE(i.ptosrnk, 0) ELSE 0 END), 0) AS puntaje,
                           COALESCE(SUM(CASE WHEN COALESCE(t.ranking, 0) = 1 THEN COALESCE(i.efectividad, 0) ELSE 0 END), 0) AS efectividad,
                           COALESCE(SUM(CASE WHEN COALESCE(t.ranking, 0) = 1 THEN COALESCE(i.ganados, 0) ELSE 0 END), 0) AS pg,
                           COALESCE(SUM(CASE WHEN COALESCE(t.ranking, 0) = 1 THEN COALESCE(i.perdidos, 0) ELSE 0 END), 0) AS pp,
                           COUNT(DISTINCT CASE WHEN COALESCE(t.ranking, 0) = 1 AND COALESCE(i.ptosrnk, 0) > 0 THEN i.torneo_id END) AS torneos
                    FROM usuarios u
                    LEFT JOIN entidad e ON e.id = u.entidad
                    LEFT JOIN inscritos i ON i.id_usuario = u.id
                    LEFT JOIN tournaments t ON t.id = i.torneo_id
                    WHERE u.role = 'usuario'
                      AND COALESCE(u.numfvd, 0) > 0
                      AND COALESCE(u.entidad, 0) > 0
                      {$sexoSql}
                    GROUP BY u.id, u.nombre, u.cedula, u.numfvd, u.sexo, u.posi_rnk, u.club_id, u.entidad, u.celular, e.nombre
                    HAVING puntaje > 0 OR COALESCE(u.posi_rnk, 0) > 0
                    ORDER BY puntaje DESC, efectividad DESC, pg DESC, u.nombre ASC
                    LIMIT {$limite}";
            $st = $this->pdo->prepare($sql);
            $st->execute($params);
            $out = [];
            $pos = 0;
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $pos++;
                $pg = (int) ($row['pg'] ?? 0);
                $pp = (int) ($row['pp'] ?? 0);
                $out[] = [
                    'posicion' => $pos,
                    'rank' => $pos,
                    'id' => (int) ($row['id'] ?? 0),
                    'nombre' => trim((string) ($row['nombre'] ?? '')),
                    'cedula' => trim((string) ($row['cedula'] ?? '')),
                    'numfvd' => (int) ($row['numfvd'] ?? 0),
                    'sexo' => trim((string) ($row['sexo'] ?? '')),
                    'puntaje' => (int) ($row['puntaje'] ?? 0),
                    'total_ptosrnk' => (int) ($row['puntaje'] ?? 0),
                    'efectividad' => (int) ($row['efectividad'] ?? 0),
                    'pg' => $pg,
                    'pp' => $pp,
                    'pj' => $pg + $pp,
                    'torneos' => (int) ($row['torneos'] ?? 0),
                    'tj' => (int) ($row['torneos'] ?? 0),
                    'posi_rnk' => (int) ($row['posi_rnk'] ?? 0),
                    'club_id' => (int) ($row['club_id'] ?? 0),
                    'entidad' => (int) ($row['entidad'] ?? 0),
                    'asociacion' => trim((string) ($row['entidad_nombre'] ?? '')),
                    'celular' => trim((string) ($row['celular'] ?? '')),
                ];
            }

            return $out;
        } catch (\Throwable $e) {
            throw new RuntimeException('No se pudo calcular el ranking: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * Subquery COUNT inscritos para calendario (opcionalmente acotada a asociación).
     *
     * @param list<mixed> $params
     */
    private function sqlCountInscritosCalendario(int $asociacionId, array &$params): string
    {
        if ($asociacionId <= 0) {
            return "SELECT COUNT(*) FROM inscritos i
                    WHERE i.torneo_id = t.id
                      AND COALESCE(i.estatus, 0) <> 9";
        }

        $entidad = 0;
        try {
            $st = $this->pdo->prepare('SELECT entidad FROM clubes WHERE id = ? LIMIT 1');
            $st->execute([$asociacionId]);
            $entidad = (int) ($st->fetchColumn() ?: 0);
        } catch (\Throwable) {
            $entidad = 0;
        }
        $entidadRef = $entidad > 0 ? $entidad : $asociacionId;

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

        return "SELECT COUNT(*)
                FROM inscritos i
                LEFT JOIN usuarios u ON u.id = i.id_usuario
                LEFT JOIN clubes c ON c.id = NULLIF(i.id_club, 0)
                WHERE i.torneo_id = t.id
                  AND COALESCE(i.estatus, 0) <> 9
                  AND (
                    COALESCE(NULLIF(i.id_club, 0), 0) IN (?, ?)
                    OR COALESCE(NULLIF(u.club_id, 0), 0) = ?
                    OR COALESCE(NULLIF(u.entidad, 0), 0) IN (?, ?)
                    OR COALESCE(NULLIF(c.entidad, 0), 0) IN (?, ?)
                  )";
    }

    private function limpiarNombreTorneo(string $nombre): string
    {
        if ($nombre === '') {
            return $nombre;
        }
        $nombre = (string) preg_replace('/\bmasivos?\b/i', '', $nombre);
        $nombre = (string) preg_replace('/\s+/', ' ', $nombre);

        return trim($nombre);
    }

    private function columnaExiste(string $tabla, string $columna): bool
    {
        static $cache = [];
        $key = $tabla . '.' . $columna;
        if (array_key_exists($key, $cache)) {
            return $cache[$key];
        }
        try {
            $tablaSafe = preg_replace('/[^a-zA-Z0-9_]/', '', $tabla) ?: '';
            $colSafe = preg_replace('/[^a-zA-Z0-9_]/', '', $columna) ?: '';
            if ($tablaSafe === '' || $colSafe === '') {
                return $cache[$key] = false;
            }
            $st = $this->pdo->query("SHOW COLUMNS FROM `{$tablaSafe}` LIKE " . $this->pdo->quote($colSafe));
            $cache[$key] = (bool) ($st && $st->fetch(PDO::FETCH_ASSOC));
        } catch (\Throwable) {
            $cache[$key] = false;
        }

        return $cache[$key];
    }

    /**
     * Emulación de panel asociativo (solo admin_general elige asociación).
     *
     * @return array<string, mixed>
     */
    public function emularAsociacion(int $asociacionId): array
    {
        if ($asociacionId <= 0) {
            throw new InvalidArgumentException('Indique asociacion_id válido.');
        }

        $atleta = new Atleta($this->pdo);
        $dash = new DashboardAsociacion(
            $this->pdo,
            $atleta,
            new Solicitud($this->pdo, $atleta),
            new Finanzas($this->pdo)
        );

        return $dash->gestionRegional($asociacionId);
    }
}
