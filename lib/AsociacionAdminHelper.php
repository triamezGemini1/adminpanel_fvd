<?php

declare(strict_types=1);

require_once __DIR__ . '/FinanzasAsociacionData.php';
require_once __DIR__ . '/OrganizacionDashboardStats.php';
require_once __DIR__ . '/FvdConfig.php';

/**
 * Administrador operativo de una asociación (club estatal) — delegado_user_id o admin_club acotado al club.
 */
final class AsociacionAdminHelper
{
    /** Acciones permitidas en torneo_gestion para operativo de asociación (sin gestión del torneo). */
    public const TORNEO_GESTION_ACCIONES = [
        'inscripciones',
        'inscribir_sitio',
        'inscribir_equipo_sitio',
        'inscribir_pareja_sitio',
        'carga_masiva_parejas_sitio',
        'carga_masiva_equipos_sitio',
        'carga_masiva_parejas_plantilla',
        'carga_masiva_equipos_plantilla',
    ];

    /** Acciones POST en torneo_gestion permitidas al operativo de asociación. */
    public const TORNEO_GESTION_POST_ACCIONES = [
        'cambiar_estatus_inscrito',
        'validar_pago_inscrito',
        'toggle_pago_inscrito',
        'enviar_recordatorio_pago_inscrito',
        'guardar_equipo_sitio',
        'carga_masiva_equipos_validar',
        'carga_masiva_equipos_sitio',
        'carga_masiva_parejas_validar',
        'carga_masiva_parejas_sitio',
    ];

    /** Páginas del dashboard accesibles (el resto redirige al panel). */
    public const PAGINAS_OPERATIVO = [
        'asociacion_panel',
        'asociacion/torneo_ver',
        'asociacion/solicitud',
        'asociacion/afiliar_atleta',
        'asociacion/informes',
        'torneo_gestion',
        'tournament_admin',
        'finanzas/resumen_asociacion',
        'finanzas/gestionar_pago',
        'finanzas/consultar_torneos',
        'reportes_pago_usuarios',
        'organizaciones',
        'users/profile',
        'api_search_user_persona',
        'user_notificaciones',
    ];

    /** Acciones permitidas en tournament_admin (solo credenciales / carnets). */
    public const TOURNAMENT_ADMIN_ACCIONES = [
        'generar_qr',
        'imprimir_qr_lote',
        'reporte_identificacion_jugadores',
    ];

    public static function usuarioEsDelegadoAsociacion(PDO $pdo, int $userId): bool
    {
        if ($userId <= 0) {
            return false;
        }
        $st = $pdo->prepare('SELECT 1 FROM clubes WHERE delegado_user_id = ? AND estatus = 1 LIMIT 1');
        $st->execute([$userId]);

        return (bool) $st->fetchColumn();
    }

    /**
     * Usuario con alcance solo operativo de asociación (no administra torneos ni crea entidades).
     */
    public static function esOperativoSoloAsociacion(PDO $pdo, int $userId, string $role): bool
    {
        if ($userId <= 0 || $role === 'admin_general') {
            return false;
        }
        if (self::usuarioEsDelegadoAsociacion($pdo, $userId)) {
            return true;
        }
        if ($role === 'admin_club') {
            return self::clubOperativo($pdo, $userId, $role) !== null;
        }

        return false;
    }

    /**
     * Club operativo del usuario (delegado o admin_club con club asignado).
     *
     * @return array<string, mixed>|null
     */
    public static function clubOperativo(PDO $pdo, int $userId, string $role): ?array
    {
        $club = self::clubDelegadoPrincipal($pdo, $userId);
        if ($club !== null) {
            return $club;
        }
        if ($role === 'admin_general' && class_exists('Auth', false) && Auth::isAdminGeneral()) {
            $clubIdGet = (int) ($_GET['club_id'] ?? $_POST['club_id'] ?? 0);
            if ($clubIdGet <= 0) {
                $clubIdGet = self::adminAsocClubIdActivo();
            }

            return $clubIdGet > 0 ? self::clubFilasOperativasPorId($pdo, $clubIdGet) : null;
        }
        if ($role === 'admin_torneo' && $userId > 0) {
            $cid = class_exists('Auth') ? (int) (Auth::getUserClubId() ?? 0) : 0;
            if ($cid > 0) {
                $club = self::clubFilasOperativasPorId($pdo, $cid);
                if ($club !== null) {
                    return $club;
                }
            }

            return null;
        }
        if ($role !== 'admin_club' || $userId <= 0) {
            return null;
        }
        $cid = class_exists('Auth', false) && (int) (Auth::id() ?? 0) === $userId
            ? (int) (Auth::getUserClubId() ?? 0)
            : 0;
        $entidadUsuario = class_exists('Auth', false) && (int) (Auth::id() ?? 0) === $userId
            ? (int) (Auth::user()['entidad'] ?? 0)
            : 0;
        if ($cid <= 0 || $entidadUsuario <= 0) {
            $stU = $pdo->prepare('SELECT club_id, entidad FROM usuarios WHERE id = ? LIMIT 1');
            $stU->execute([$userId]);
            $uRow = $stU->fetch(PDO::FETCH_ASSOC);
            if (is_array($uRow)) {
                if ($cid <= 0) {
                    $cid = (int) ($uRow['club_id'] ?? 0);
                }
                if ($entidadUsuario <= 0) {
                    $entidadUsuario = (int) ($uRow['entidad'] ?? 0);
                }
            }
        }
        if ($cid > 0) {
            $club = self::clubFilasOperativasPorId($pdo, $cid);
            if ($club !== null) {
                return $club;
            }
        }
        $stAdmin = $pdo->prepare('
            SELECT c.*, e.nombre AS entidad_nombre
            FROM clubes c
            LEFT JOIN entidad e ON e.id = c.entidad
            WHERE c.admin_club_id = ? AND c.estatus = 1
            ORDER BY c.id ASC
            LIMIT 1
        ');
        $stAdmin->execute([$userId]);
        $row = $stAdmin->fetch(PDO::FETCH_ASSOC);
        if (is_array($row) && $row !== []) {
            return $row;
        }
        if ($entidadUsuario > 0) {
            $stEnt = $pdo->prepare('
                SELECT c.*, e.nombre AS entidad_nombre
                FROM clubes c
                LEFT JOIN entidad e ON e.id = c.entidad
                WHERE c.entidad = ? AND c.estatus = 1
                ORDER BY c.id ASC
                LIMIT 1
            ');
            $stEnt->execute([$entidadUsuario]);
            $rowEnt = $stEnt->fetch(PDO::FETCH_ASSOC);
            if (is_array($rowEnt) && $rowEnt !== []) {
                return $rowEnt;
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function clubFilasOperativasPorId(PDO $pdo, int $clubId): ?array
    {
        if ($clubId <= 0) {
            return null;
        }
        $st = $pdo->prepare('
            SELECT c.*, e.nombre AS entidad_nombre
            FROM clubes c
            LEFT JOIN entidad e ON e.id = c.entidad
            WHERE c.id = ? AND c.estatus = 1
            LIMIT 1
        ');
        $st->execute([$clubId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);

        return is_array($row) && $row !== [] ? $row : null;
    }

    /**
     * Asociaciones activas para selector (admin general).
     *
     * @return list<array{id:int,nombre:string,entidad_nombre:string}>
     */
    public static function listarClubesActivosSelector(PDO $pdo): array
    {
        $st = $pdo->query('
            SELECT c.id, c.nombre, COALESCE(e.nombre, \'\') AS entidad_nombre
            FROM clubes c
            LEFT JOIN entidad e ON e.id = c.entidad
            WHERE c.estatus = 1
            ORDER BY e.nombre ASC, c.nombre ASC
        ');

        return $st ? ($st->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
    }

    /**
     * Asociaciones activas para el panel admin asoc del admin general.
     * No filtra por cod_org / ámbito de organización.
     *
     * @return list<array{codigo:int,id:int,nombre:string,entidad:int}>
     */
    public static function listarClubesActivosParaPanelAdminGral(PDO $pdo): array
    {
        $st = $pdo->query('
            SELECT c.id, c.nombre, c.entidad
            FROM clubes c
            WHERE c.estatus = 1
            ORDER BY COALESCE(NULLIF(c.entidad, 0), c.id) ASC, c.nombre ASC
        ');
        $rows = $st ? ($st->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
        $out = [];
        foreach ($rows as $row) {
            $id = (int) ($row['id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            $entidad = (int) ($row['entidad'] ?? 0);
            $codigo = $entidad > 0 ? $entidad : $id;
            $out[] = [
                'codigo' => $codigo,
                'id' => $id,
                'nombre' => trim((string) ($row['nombre'] ?? '')),
                'entidad' => $entidad,
            ];
        }

        return $out;
    }

    /** ¿Club activo existente? (sin validar cod_org). */
    public static function clubActivoExiste(PDO $pdo, int $clubId): bool
    {
        if ($clubId <= 0) {
            return false;
        }
        $st = $pdo->prepare('SELECT id FROM clubes WHERE id = ? AND estatus = 1 LIMIT 1');
        $st->execute([$clubId]);

        return (int) $st->fetchColumn() > 0;
    }

    /**
     * Asociaciones activas y afiliadas a una organización (una fila por código entidad).
     *
     * @return list<array{codigo:int,id:int,nombre:string,entidad:int}>
     */
    public static function listarClubesActivosPorOrganizacion(PDO $pdo, ?int $organizacionId = null): array
    {
        if (!class_exists('EntidadFvdCatalogo', false)) {
            require_once __DIR__ . '/EntidadFvdCatalogo.php';
        }
        $orgId = $organizacionId ?? (class_exists('FvdConfig') ? (int) FvdConfig::ORGANIZACION_ID : 1);
        if ($orgId <= 0) {
            return [];
        }
        $stOrg = $pdo->prepare('SELECT * FROM organizaciones WHERE id = ? AND estatus = 1 LIMIT 1');
        $stOrg->execute([$orgId]);
        $organizacion = $stOrg->fetch(PDO::FETCH_ASSOC);
        if (!is_array($organizacion) || $organizacion === []) {
            return [];
        }

        $has_cod_org = false;
        try {
            $has_cod_org = (bool) $pdo->query("SHOW COLUMNS FROM clubes LIKE 'cod_org'")->fetch(PDO::FETCH_ASSOC);
        } catch (Throwable $ignored) {
            $has_cod_org = false;
        }
        $hasUsuariosTerritorio = false;
        try {
            $hasUsuariosTerritorio = (bool) $pdo->query("SHOW COLUMNS FROM usuarios LIKE 'cod_org'")->fetch(PDO::FETCH_ASSOC);
        } catch (Throwable $ignored) {
            $hasUsuariosTerritorio = false;
        }

        $organizacion_ref = (int) ($organizacion['cod_org'] ?? 0);
        if ($organizacion_ref <= 0) {
            $organizacion_ref = (int) ($organizacion['id'] ?? $orgId);
        }
        $organizacion_entidad_ref = FvdConfig::entidadTerritorioEfectivaOrganizacion($organizacion);
        $usuarios_territorio_expr = OrganizacionDashboardStats::usuarioTerritorioCoalesceExpr($pdo);

        $normalizarOrg = static function (string $s): string {
            $s = trim($s);
            $s = strtr($s, [
                'Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ñ' => 'N',
                'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ñ' => 'n',
            ]);

            return strtoupper($s);
        };
        $esFvd = $orgId === (int) FvdConfig::ORGANIZACION_ID
            || str_contains($normalizarOrg((string) ($organizacion['nombre'] ?? '')), 'FEDERACION VENEZOLANA DE DOMINO');

        $rows = [];
        if ($hasUsuariosTerritorio && $esFvd) {
            $fedClubExpr = $has_cod_org
                ? '(' . OrganizacionDashboardStats::clubFederacionCodigoSqlExpr($pdo, 'c') . ') = ?'
                : 'c.cod_org = ?';
            $st = $pdo->prepare("
                SELECT
                    COALESCE(c.id, 0) AS id,
                    COALESCE(NULLIF(TRIM(c.nombre), ''), NULLIF(TRIM(e.nombre), ''), CONCAT('Entidad ', ue.entidad)) AS nombre,
                    ue.entidad AS entidad
                FROM (
                    SELECT DISTINCT u.entidad
                    FROM usuarios u
                    WHERE {$usuarios_territorio_expr} = ?
                      AND COALESCE(u.entidad, 0) > 0
                      AND COALESCE(u.numfvd, 0) > 0
                ) ue
                LEFT JOIN clubes c
                    ON {$fedClubExpr}
                   AND c.entidad = ue.entidad
                   AND c.estatus = 1
                LEFT JOIN entidad e ON e.id = ue.entidad
                ORDER BY ue.entidad ASC
            ");
            $st->execute($has_cod_org
                ? [$organizacion_entidad_ref, OrganizacionDashboardStats::federacionCodigoDesdeOrganizacion($organizacion)]
                : [$organizacion_entidad_ref, $organizacion_ref]);
            $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } else {
            [$clubWhere, $clubParams] = OrganizacionDashboardStats::clubScopeWhereForOrganizacion($pdo, $organizacion);
            $st = $pdo->prepare("
                SELECT c.id, c.nombre, c.entidad
                FROM clubes c
                WHERE c.estatus = 1 AND ({$clubWhere})
                ORDER BY COALESCE(NULLIF(c.entidad, 0), c.id) ASC, c.id ASC
            ");
            $st->execute($clubParams);
            $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        }

        $unicos = [];
        $seen = [];
        foreach ($rows as $row) {
            $entidadCod = (int) ($row['entidad'] ?? 0);
            $clubKey = $entidadCod > 0 ? $entidadCod : (int) ($row['id'] ?? 0);
            if ($clubKey <= 0) {
                continue;
            }
            if (isset($seen[$clubKey])) {
                $prevIdx = $seen[$clubKey];
                $prevId = (int) ($unicos[$prevIdx]['id'] ?? 0);
                $curId = (int) ($row['id'] ?? 0);
                if ($prevId <= 0 && $curId > 0) {
                    $unicos[$prevIdx] = $row;
                }
                continue;
            }
            $seen[$clubKey] = count($unicos);
            $unicos[] = $row;
        }

        $idsPermitidosOrg = OrganizacionDashboardStats::clubIdsForOrganizacion($pdo, $organizacion, $has_cod_org);
        $out = [];
        foreach ($unicos as $row) {
            $entidadCod = (int) ($row['entidad'] ?? 0);
            $codigo = $entidadCod > 0 ? $entidadCod : (int) ($row['id'] ?? 0);
            $clubIdRaw = (int) ($row['id'] ?? 0);
            if (!empty($idsPermitidosOrg) && $clubIdRaw > 0 && !in_array($clubIdRaw, $idsPermitidosOrg, true)) {
                continue;
            }
            $clubId = $clubIdRaw;
            if ($clubId <= 0 && $entidadCod > 0) {
                $clubId = (int) (self::resolverClubIdDesdeEntidad($pdo, $entidadCod) ?? 0);
            }
            if ($clubId <= 0 && $entidadCod > 0) {
                $clubId = $entidadCod;
            }
            $nombreDb = trim((string) ($row['nombre'] ?? ''));
            $out[] = [
                'codigo' => $codigo,
                'id' => $clubId,
                'nombre' => EntidadFvdCatalogo::normalizarNombre($codigo, $nombreDb),
                'entidad' => $entidadCod,
            ];
        }

        usort($out, static function (array $a, array $b): int {
            return ((int) ($a['codigo'] ?? 0)) <=> ((int) ($b['codigo'] ?? 0));
        });

        return $out;
    }

    private const SESSION_ADMIN_ASOC_CLUB = 'admin_asoc_club_id';

    /** Persiste la asociación activa del admin general (panel admin asoc). */
    public static function syncAdminAsocClubContext(PDO $pdo): void
    {
        if (!class_exists('Auth', false) || !Auth::isAdminGeneral()) {
            unset($_SESSION[self::SESSION_ADMIN_ASOC_CLUB]);
            return;
        }
        $clubIdGet = (int) ($_GET['club_id'] ?? $_POST['club_id'] ?? 0);
        if ($clubIdGet <= 0) {
            return;
        }
        // Admin general: no validar cod_org; basta club activo existente.
        if (self::clubActivoExiste($pdo, $clubIdGet)) {
            $_SESSION[self::SESSION_ADMIN_ASOC_CLUB] = $clubIdGet;
        }
    }

    public static function clearAdminAsocClubContext(): void
    {
        unset($_SESSION[self::SESSION_ADMIN_ASOC_CLUB]);
    }

    public static function adminAsocClubIdActivo(): int
    {
        if (!class_exists('Auth', false) || !Auth::isAdminGeneral()) {
            return 0;
        }

        return (int) ($_SESSION[self::SESSION_ADMIN_ASOC_CLUB] ?? 0);
    }

    public static function enContextoAdminAsoc(): bool
    {
        return self::adminAsocClubIdActivo() > 0;
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function paramsAdminAsoc(array $params = []): array
    {
        if (!self::enContextoAdminAsoc()) {
            return array_filter($params, static fn ($v) => $v !== null && $v !== '');
        }
        $cid = self::adminAsocClubIdActivo();
        if ($cid > 0 && !isset($params['club_id'])) {
            $params['club_id'] = $cid;
        }

        return array_filter($params, static fn ($v) => $v !== null && $v !== '');
    }

    public static function paginaUsaContextoAdminAsoc(string $page): bool
    {
        if ($page === 'asociacion_panel') {
            return true;
        }
        if (str_starts_with($page, 'asociacion/')) {
            return true;
        }

        return in_array($page, [
            'torneo_gestion',
            'tournament_admin',
            'finanzas/resumen_asociacion',
            'finanzas/gestionar_pago',
            'finanzas/consultar_torneos',
            'reportes_pago_usuarios',
        ], true);
    }

    /** URL de retorno al panel de la asociación activa (admin general en contexto admin asoc). */
    public static function urlPanelAsociacion(array $params = []): string
    {
        if (!class_exists('AppHelpers', false)) {
            require_once __DIR__ . '/app_helpers.php';
        }

        return AppHelpers::dashboard('asociacion_panel', self::paramsAdminAsoc($params));
    }

    /** Panel de control del admin general (sale del contexto admin asoc al cargar home). */
    public static function urlPanelAdminGeneral(): string
    {
        if (!class_exists('AppHelpers', false)) {
            require_once __DIR__ . '/app_helpers.php';
        }

        return AppHelpers::dashboard('home');
    }

    /**
     * Contexto de club para inscripciones / reportes (operativo o admin asoc).
     *
     * @return array{club_id:int, entidad_id:int, club_nombre:string, entidad_nombre:string}|null
     */
    public static function contextoPanelAsociacionActivo(PDO $pdo, ?int $userId = null, ?string $role = null): ?array
    {
        if (!class_exists('Auth', false) || !Auth::user()) {
            return null;
        }
        if (Auth::isOperativoSoloAsociacion()) {
            return self::contextoInscripcionOperativa($pdo, $userId, $role);
        }
        if (Auth::isAdminGeneral() && self::enContextoAdminAsoc()) {
            $club = self::clubOperativo($pdo, $userId ?? Auth::id(), $role ?? (string) (Auth::user()['role'] ?? ''));
            if ($club === null) {
                return null;
            }

            return [
                'club_id' => (int) ($club['id'] ?? 0),
                'entidad_id' => (int) ($club['entidad'] ?? 0),
                'club_nombre' => trim((string) ($club['nombre'] ?? '')),
                'entidad_nombre' => trim((string) ($club['entidad_nombre'] ?? '')),
            ];
        }

        return null;
    }

    /**
     * Primer club donde el usuario es delegado (una fila).
     *
     * @return array<string, mixed>|null
     */
    public static function clubDelegadoPrincipal(PDO $pdo, int $userId): ?array
    {
        if ($userId <= 0) {
            return null;
        }
        $st = $pdo->prepare("
            SELECT c.*, e.nombre AS entidad_nombre
            FROM clubes c
            LEFT JOIN entidad e ON e.id = c.entidad
            WHERE c.delegado_user_id = ? AND c.estatus = 1
            ORDER BY c.id ASC
            LIMIT 1
        ");
        $st->execute([$userId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);

        return is_array($row) && !empty($row) ? $row : null;
    }

    /**
     * URL al detalle de la asociación (club) del usuario autenticado dentro de la org FVD.
     */
    public static function urlMiOrganizacion(?PDO $pdo = null, ?int $userId = null, ?string $role = null): ?string
    {
        if (!class_exists('AppHelpers', false)) {
            require_once __DIR__ . '/app_helpers.php';
        }
        $pdo = $pdo ?? (class_exists('DB', false) ? DB::pdo() : null);
        if (!$pdo instanceof PDO) {
            return null;
        }
        $userId = $userId ?? (class_exists('Auth', false) ? Auth::id() : 0);
        $role = $role ?? (class_exists('Auth', false) ? (string) (Auth::user()['role'] ?? '') : '');
        $club = self::clubOperativo($pdo, (int) $userId, $role);
        if ($club === null) {
            return null;
        }
        $clubId = (int) ($club['id'] ?? 0);
        if ($clubId <= 0) {
            return null;
        }
        $orgFvd = class_exists('FvdConfig') ? (int) FvdConfig::ORGANIZACION_ID : 1;

        return AppHelpers::dashboard('organizaciones', [
            'id' => $orgFvd,
            'club_id' => $clubId,
        ]);
    }

    /** Operativo de asociación solo puede ver su propio club (no el listado FVD completo). */
    public static function usuarioPuedeVerClubOperativo(PDO $pdo, int $clubId): bool
    {
        if ($clubId <= 0) {
            return false;
        }
        if (!class_exists('Auth', false) || !Auth::isOperativoSoloAsociacion()) {
            return true;
        }
        $club = self::clubOperativo($pdo, Auth::id(), (string) (Auth::user()['role'] ?? ''));

        return $club !== null && (int) ($club['id'] ?? 0) === $clubId;
    }

    /**
     * @param array<string, mixed> $query
     */
    public static function esPaginaMiOrganizacionActiva(string $currentPage, array $query, ?PDO $pdo = null): bool
    {
        if ($currentPage !== 'organizaciones') {
            return false;
        }
        $clubIdGet = (int) ($query['club_id'] ?? 0);
        if ($clubIdGet <= 0) {
            return false;
        }
        if (!class_exists('Auth', false) || !Auth::isOperativoSoloAsociacion()) {
            $orgId = class_exists('FvdConfig') ? (int) FvdConfig::ORGANIZACION_ID : (int) ($query['id'] ?? 0);

            return (int) ($query['id'] ?? 0) === $orgId;
        }
        $pdo = $pdo ?? (class_exists('DB', false) ? DB::pdo() : null);
        if (!$pdo instanceof PDO) {
            return false;
        }
        $club = self::clubOperativo($pdo, Auth::id(), (string) (Auth::user()['role'] ?? ''));

        return $club !== null && (int) ($club['id'] ?? 0) === $clubIdGet;
    }

    public static function esEventoMasivo(?array $torneo): bool
    {
        return $torneo !== null && (int) ($torneo['es_evento_masivo'] ?? 0) > 0;
    }

    /**
     * Eventos masivos / nacionales FVD (sin club_responsable; cod_org de la federación).
     *
     * @return array{0: string, 1: list<mixed>}
     */
    private static function sqlWhereTorneosMasivosFvd(PDO $pdo, int $orgFvdId): array
    {
        if ($orgFvdId <= 0) {
            return ['1=0', []];
        }
        $stOrg = $pdo->prepare('SELECT id, cod_org, entidad FROM organizaciones WHERE id = ? LIMIT 1');
        $stOrg->execute([$orgFvdId]);
        $org = $stOrg->fetch(PDO::FETCH_ASSOC);
        if (!$org) {
            return ['1=0', []];
        }
        $orgPk = (int) ($org['id'] ?? 0);
        $orgRef = (int) ($org['cod_org'] ?? 0);
        if ($orgRef <= 0) {
            $orgRef = $orgPk;
        }
        $ids = array_values(array_unique(array_filter([$orgPk, $orgRef], static fn (int $v): bool => $v > 0)));
        if ($ids === []) {
            return ['1=0', []];
        }
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $flags = OrganizacionDashboardStats::columnFlags($pdo);
        if ($flags['has_tournament_cod_org']) {
            $sql = "COALESCE(t.es_evento_masivo, 0) > 0 AND t.estatus = 1 AND (
                (t.cod_org IS NOT NULL AND t.cod_org > 0 AND t.cod_org IN ({$ph}))
                OR ((t.cod_org IS NULL OR t.cod_org = 0) AND COALESCE(t.entidad, 0) IN (0, 999))
            )";

            return [$sql, $ids];
        }

        return [
            'COALESCE(t.es_evento_masivo, 0) > 0 AND t.estatus = 1 AND COALESCE(t.entidad, 0) IN (0, 999)',
            [],
        ];
    }

    /**
     * WHERE torneos FVD de la organización (sin filtro por entidad/asociación).
     *
     * @return array{0: string, 1: list<mixed>}
     */
    private static function sqlWhereTorneosOrganizacionFvd(PDO $pdo, int $orgFvdId, bool $excluirEventosMasivos = true): array
    {
        if ($orgFvdId <= 0) {
            return ['1=0', []];
        }
        $stOrg = $pdo->prepare('SELECT * FROM organizaciones WHERE id = ? LIMIT 1');
        $stOrg->execute([$orgFvdId]);
        $org = $stOrg->fetch(PDO::FETCH_ASSOC);
        if (!$org) {
            return ['1=0', []];
        }
        $hasCodOrg = false;
        try {
            $hasCodOrg = (bool) $pdo->query("SHOW COLUMNS FROM organizaciones LIKE 'cod_org'")->fetch(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            $hasCodOrg = false;
        }
        [$whereOrg, $params] = OrganizacionDashboardStats::tournamentWhereSqlAndParamsForOrganizacion(
            $pdo,
            $org,
            $hasCodOrg,
            't',
            false
        );
        $masivoSql = $excluirEventosMasivos ? '(COALESCE(t.es_evento_masivo, 0) = 0) AND (' : '(';

        return [$masivoSql . $whereOrg . ')', $params];
    }

    /**
     * WHERE torneos sede/provinciales del club (no masivos; cod_org / club_responsable).
     *
     * @return array{0: string, 1: list<mixed>}
     */
    private static function sqlWhereTorneosVisibleClub(PDO $pdo, int $orgFvdId, int $entidadClub): array
    {
        [$whereSql, $params] = self::sqlWhereTorneosOrganizacionFvd($pdo, $orgFvdId);
        if ($entidadClub > 0) {
            $whereSql .= ' AND (t.entidad = ? OR t.entidad IN (0, 999))';
            $params[] = $entidadClub;
        }

        return [$whereSql, $params];
    }

    /**
     * Periodo lectivo FVD: inicia en el 1.er trimestre (enero) y concluye en noviembre/diciembre.
     *
     * @return array{anio: int, inicio: string, fin: string, etiqueta: string}
     */
    public static function periodoLectivoActual(?\DateTimeInterface $ref = null): array
    {
        $ref = $ref ?? new \DateTimeImmutable('today');
        $anio = (int) $ref->format('Y');

        return [
            'anio' => $anio,
            'inicio' => sprintf('%04d-01-01', $anio),
            'fin' => sprintf('%04d-12-31', $anio),
            'etiqueta' => (string) $anio,
        ];
    }

    /**
     * Periodo lectivo de referencia: año en curso; si no hay torneos, el anterior.
     *
     * @return array{anio: int, inicio: string, fin: string, etiqueta: string}
     */
    public static function periodoLectivoUltimo(?\DateTimeInterface $ref = null): array
    {
        return self::periodoLectivoActual($ref);
    }

    /**
     * @return array{anio: int, inicio: string, fin: string, etiqueta: string}
     */
    public static function periodoLectivoAnterior(array $periodo): array
    {
        $anio = (int) ($periodo['anio'] ?? 0) - 1;
        if ($anio <= 0) {
            return $periodo;
        }

        return [
            'anio' => $anio,
            'inicio' => sprintf('%04d-01-01', $anio),
            'fin' => sprintf('%04d-12-31', $anio),
            'etiqueta' => (string) $anio,
        ];
    }

    /** @return string */
    private static function columnasExtraTorneosPanel(PDO $pdo): string
    {
        $hasParent = false;
        $hasFinal = false;
        try {
            $hasParent = (bool) $pdo->query("SHOW COLUMNS FROM tournaments LIKE 'parent_event_id'")->fetchColumn();
            $hasFinal = (bool) $pdo->query("SHOW COLUMNS FROM tournaments LIKE 'finalizado'")->fetchColumn();
        } catch (Throwable $e) {
            $hasParent = false;
            $hasFinal = false;
        }
        $extraCols = $hasParent ? ', t.parent_event_id' : ', NULL AS parent_event_id';
        $extraCols .= $hasFinal ? ', COALESCE(t.finalizado, 0) AS finalizado' : ', 0 AS finalizado';

        return $extraCols;
    }

    /**
     * Torneos del periodo lectivo (consulta: incluye realizados y activos de la organización FVD).
     *
     * @return list<array<string, mixed>>
     */
    public static function listarTorneosPeriodoLectivo(PDO $pdo, int $orgFvdId, ?int $anioLectivo = null, int $limite = 200): array
    {
        if ($orgFvdId <= 0) {
            return [];
        }
        $periodo = $anioLectivo !== null && $anioLectivo > 0
            ? [
                'anio' => $anioLectivo,
                'inicio' => sprintf('%04d-01-01', $anioLectivo),
                'fin' => sprintf('%04d-12-31', $anioLectivo),
                'etiqueta' => (string) $anioLectivo,
            ]
            : self::periodoLectivoUltimo();
        $rows = self::queryTorneosEnPeriodo($pdo, $orgFvdId, $periodo, $limite);

        if ($rows === [] && $anioLectivo === null) {
            $anioPrev = self::periodoLectivoAnterior($periodo);
            if ((int) $anioPrev['anio'] > 0) {
                $rows = self::queryTorneosEnPeriodo($pdo, $orgFvdId, $anioPrev, $limite);
            }
        }

        return $rows;
    }

    /**
     * @param array{anio: int, inicio: string, fin: string, etiqueta: string} $periodo
     * @return list<array<string, mixed>>
     */
    private static function queryTorneosEnPeriodo(PDO $pdo, int $orgFvdId, array $periodo, int $limite): array
    {
        [$whereSql, $params] = self::sqlWhereTorneosOrganizacionFvd($pdo, $orgFvdId, false);
        $whereSql .= ' AND t.fechator IS NOT NULL AND t.fechator >= ? AND t.fechator <= ?';
        $whereSql .= ' AND COALESCE(t.es_evento_masivo, 0) <> 4';
        $params[] = $periodo['inicio'];
        $params[] = $periodo['fin'];
        $extraCols = self::columnasExtraTorneosPanel($pdo);
        $sql = '
            SELECT t.id, t.nombre, t.es_evento_masivo, t.fechator, t.modalidad, t.clase, t.costo, t.lugar,
                   t.permite_inscripcion_linea, t.entidad' . $extraCols . '
            FROM tournaments t
            WHERE ' . $whereSql . '
            ORDER BY t.fechator DESC, t.id DESC
            LIMIT ' . (int) max(1, min(300, $limite));
        $st = $pdo->prepare($sql);
        $st->execute($params);

        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * Torneos sede/provinciales de la entidad del club (excluye eventos masivos).
     *
     * @return list<array<string, mixed>>
     */
    public static function listarTorneosFvdParaClub(PDO $pdo, array $club, int $orgFvdId, int $limite = 20): array
    {
        $entidadId = (int) ($club['entidad'] ?? 0);
        if ($orgFvdId <= 0) {
            return [];
        }
        [$whereSql, $params] = self::sqlWhereTorneosVisibleClub($pdo, $orgFvdId, $entidadId);
        $sql = '
            SELECT t.id, t.nombre, t.es_evento_masivo, t.fechator, t.modalidad, t.clase, t.costo, t.lugar,
                   t.permite_inscripcion_linea, t.entidad
            FROM tournaments t
            WHERE ' . $whereSql . '
            ORDER BY t.fechator DESC, t.id DESC
            LIMIT ' . (int) max(1, min(50, $limite));
        $st = $pdo->prepare($sql);
        $st->execute($params);

        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * Eventos masivos / nacionales organizados por la FVD (sin depender de club_responsable).
     *
     * @return list<array<string, mixed>>
     */
    public static function listarTorneosFvdMasivos(PDO $pdo, int $orgFvdId, int $limite = 20): array
    {
        if ($orgFvdId <= 0) {
            return [];
        }
        [$whereSql, $params] = self::sqlWhereTorneosMasivosFvd($pdo, $orgFvdId);
        $sql = '
            SELECT t.id, t.nombre, t.es_evento_masivo, t.fechator, t.modalidad, t.clase, t.costo, t.lugar,
                   t.permite_inscripcion_linea, t.entidad
            FROM tournaments t
            WHERE ' . $whereSql . '
            ORDER BY t.fechator DESC, t.id DESC
            LIMIT ' . (int) max(1, min(50, $limite));
        $st = $pdo->prepare($sql);
        $st->execute($params);

        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * Torneos visibles para consulta de estado de cuenta (periodo lectivo; todas las asociaciones).
     *
     * @return list<array<string, mixed>>
     */
    public static function listarTorneosConsultaEstadoCuenta(PDO $pdo, array $club, int $orgFvdId, int $limite = 80): array
    {
        unset($club);

        return self::listarTorneosPeriodoLectivo($pdo, $orgFvdId, null, $limite);
    }

    /**
     * Agrupa torneos para selector (campeonatos con variantes / torneos sueltos).
     *
     * @param list<array<string, mixed>> $torneos
     * @return list<array{key: string, label: string, tipo: string, items: list<array<string, mixed>>}>
     */
    public static function agruparTorneosConsultaEstadoCuenta(array $torneos): array
    {
        if ($torneos === []) {
            return [];
        }
        $byId = [];
        foreach ($torneos as $t) {
            $id = (int) ($t['id'] ?? 0);
            if ($id > 0) {
                $byId[$id] = $t;
            }
        }
        $grupos = [];
        $asignados = [];
        foreach ($torneos as $t) {
            $id = (int) ($t['id'] ?? 0);
            if ($id <= 0 || isset($asignados[$id])) {
                continue;
            }
            $parentId = (int) ($t['parent_event_id'] ?? 0);
            $clase = (int) ($t['clase'] ?? 1);
            $rootId = $parentId > 0 ? $parentId : $id;
            $hermanos = [];
            foreach ($byId as $candId => $cand) {
                $cParent = (int) ($cand['parent_event_id'] ?? 0);
                $cRoot = $cParent > 0 ? $cParent : $candId;
                if ($cRoot === $rootId || $candId === $rootId) {
                    $hermanos[$candId] = $cand;
                    $asignados[$candId] = true;
                }
            }
            if ($hermanos === []) {
                continue;
            }
            uasort($hermanos, static fn (array $a, array $b): int => strcmp((string) ($a['nombre'] ?? ''), (string) ($b['nombre'] ?? '')));
            $items = array_values($hermanos);
            $rootRow = $byId[$rootId] ?? $items[0];
            $esCampeonato = $clase === 2 || $parentId > 0 || count($items) > 1;
            $label = $esCampeonato && count($items) > 1
                ? self::labelCampeonatoDesdeVariantes($items)
                : (string) ($rootRow['nombre'] ?? ('Torneo #' . $rootId));
            $tipo = $esCampeonato ? 'campeonato' : 'torneo';
            $key = $tipo . '_' . $rootId;
            if (!isset($grupos[$key])) {
                $grupos[$key] = ['key' => $key, 'label' => $label, 'tipo' => $tipo, 'items' => []];
            }
            foreach ($items as $it) {
                $grupos[$key]['items'][] = $it;
            }
        }
        $out = array_values($grupos);
        usort($out, static function (array $a, array $b): int {
            $da = strtotime((string) (($a['items'][0]['fechator'] ?? '') ?: '1970-01-01'));
            $db = strtotime((string) (($b['items'][0]['fechator'] ?? '') ?: '1970-01-01'));

            return $db <=> $da;
        });

        return $out;
    }

    /**
     * Variantes de estado de cuenta: torneo suelto (1) o campeonato (2–3+ hermanos).
     *
     * @param list<array<string, mixed>> $torneosRaw
     * @return list<array<string, mixed>>
     */
    public static function variantesEstadoCuentaParaTorneo(array $torneosRaw, int $torneoId): array
    {
        if ($torneoId <= 0) {
            return [];
        }
        $byId = [];
        foreach ($torneosRaw as $t) {
            $id = (int) ($t['id'] ?? 0);
            if ($id > 0) {
                $byId[$id] = $t;
            }
        }
        if (!isset($byId[$torneoId])) {
            return [['id' => $torneoId, 'nombre' => '']];
        }
        $sel = $byId[$torneoId];
        $parentId = (int) ($sel['parent_event_id'] ?? 0);
        $clase = (int) ($sel['clase'] ?? 1);
        $rootId = $parentId > 0 ? $parentId : $torneoId;
        $hermanos = [];
        foreach ($byId as $candId => $cand) {
            $cParent = (int) ($cand['parent_event_id'] ?? 0);
            $cRoot = $cParent > 0 ? $cParent : $candId;
            if ($cRoot === $rootId || $candId === $rootId) {
                $hermanos[$candId] = $cand;
            }
        }
        $esCampeonato = $clase === 2 || $parentId > 0 || count($hermanos) > 1;
        if (!$esCampeonato || count($hermanos) <= 1) {
            return [$sel];
        }
        uasort($hermanos, static fn (array $a, array $b): int => strcmp((string) ($a['nombre'] ?? ''), (string) ($b['nombre'] ?? '')));

        return array_values($hermanos);
    }

    /**
     * Variantes de campeonato desde BD (hermanos por parent_event_id / raíz).
     *
     * @return list<array<string, mixed>>
     */
    public static function variantesEstadoCuentaDesdeDb(PDO $pdo, int $torneoId): array
    {
        if ($torneoId <= 0) {
            return [];
        }
        $hasParent = false;
        try {
            $hasParent = (bool) $pdo->query("SHOW COLUMNS FROM tournaments LIKE 'parent_event_id'")->fetchColumn();
        } catch (Throwable $e) {
            $hasParent = false;
        }
        $parentCol = $hasParent ? ', parent_event_id' : ', NULL AS parent_event_id';
        $st = $pdo->prepare(
            'SELECT id, nombre, clase, modalidad, fechator' . $parentCol . ' FROM tournaments WHERE id = ? LIMIT 1'
        );
        $st->execute([$torneoId]);
        $sel = $st->fetch(PDO::FETCH_ASSOC);
        if (!$sel) {
            return [];
        }
        $parentId = (int) ($sel['parent_event_id'] ?? 0);
        $rootId = $parentId > 0 ? $parentId : $torneoId;
        $clase = (int) ($sel['clase'] ?? 1);
        if (!$hasParent && $clase !== 2) {
            return [$sel];
        }
        if ($hasParent) {
            $stH = $pdo->prepare(
                'SELECT id, nombre, clase, modalidad, fechator, parent_event_id
                 FROM tournaments
                 WHERE id = ? OR parent_event_id = ?
                 ORDER BY nombre ASC, id ASC'
            );
            $stH->execute([$rootId, $rootId]);
            $hermanos = $stH->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } else {
            $hermanos = [$sel];
        }
        if (count($hermanos) <= 1) {
            return [$sel];
        }

        return $hermanos;
    }

    /**
     * Etiqueta legible del campeonato (p. ej. «Campeonato por equipos»).
     *
     * @param list<array<string, mixed>> $variantes
     */
    public static function labelCampeonatoDesdeVariantes(array $variantes): string
    {
        $variantes = array_values(array_filter($variantes, static fn (array $v): bool => (int) ($v['id'] ?? 0) > 0));
        if ($variantes === []) {
            return 'Campeonato';
        }
        if (count($variantes) === 1) {
            return trim((string) ($variantes[0]['nombre'] ?? '')) ?: 'Torneo';
        }

        $root = $variantes[0];
        $rootId = PHP_INT_MAX;
        foreach ($variantes as $var) {
            $id = (int) ($var['id'] ?? 0);
            $parent = (int) ($var['parent_event_id'] ?? 0);
            if ($parent === 0 && $id > 0 && $id < $rootId) {
                $rootId = $id;
                $root = $var;
            }
        }
        if ($rootId === PHP_INT_MAX) {
            $minId = min(array_map(static fn (array $v): int => (int) ($v['id'] ?? 0), $variantes));
            foreach ($variantes as $var) {
                if ((int) ($var['id'] ?? 0) === $minId) {
                    $root = $var;
                    break;
                }
            }
        }

        $clase = (int) ($root['clase'] ?? 0);
        $modalidad = (int) ($root['modalidad'] ?? 0);
        $modalidadEtiquetas = [
            1 => 'individual',
            2 => 'parejas',
            3 => 'equipos',
            4 => 'parejas fijas',
        ];
        if ($clase === 2 && isset($modalidadEtiquetas[$modalidad])) {
            return 'Campeonato por ' . $modalidadEtiquetas[$modalidad];
        }

        $label = self::normalizarNombreVarianteCampeonato(trim((string) ($root['nombre'] ?? '')));
        if ($label === '') {
            $label = self::prefijoComunNombresVariantes($variantes);
        }

        return $label !== '' ? $label : ('Campeonato #' . (int) ($root['id'] ?? 0));
    }

    public static function normalizarNombreVarianteCampeonato(string $nombre): string
    {
        if ($nombre === '') {
            return '';
        }
        $limpio = preg_replace(
            '/\s*-\s*(SUB\s*\d+|MASCULINO|FEMENINO|M|F|HOMBRES|MUJERES|EQUIPOS.*)$/iu',
            '',
            $nombre
        );
        $limpio = preg_replace(
            '/\s+(SUB\s*\d+|MASCULINO|FEMENINO|M|F|HOMBRES|MUJERES)$/iu',
            '',
            $limpio ?? $nombre
        );

        return trim((string) ($limpio ?? $nombre));
    }

    /**
     * @param list<array<string, mixed>> $variantes
     */
    private static function prefijoComunNombresVariantes(array $variantes): string
    {
        $nombres = [];
        foreach ($variantes as $var) {
            $n = self::normalizarNombreVarianteCampeonato(trim((string) ($var['nombre'] ?? '')));
            if ($n !== '') {
                $nombres[] = $n;
            }
        }
        if ($nombres === []) {
            return '';
        }
        if (count($nombres) === 1) {
            return $nombres[0];
        }

        $base = $nombres[0];
        foreach ($nombres as $nombre) {
            $max = min(strlen($base), strlen($nombre));
            $i = 0;
            while ($i < $max && strtoupper($base[$i]) === strtoupper($nombre[$i])) {
                $i++;
            }
            $base = substr($base, 0, $i);
        }

        return trim(rtrim(trim($base), '-/'));
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function historialMovimientoDetalladoTorneo(
        PDO $pdo,
        int $entidadId,
        int $torneoId,
        int $clubIdFin,
        int $limite = 400
    ): array {
        if ($entidadId <= 0 || $torneoId <= 0) {
            return [];
        }
        $historialMov = [];
        foreach (['afiliacion', 'carnet', 'traspaso', 'anualidad'] as $conceptoHist) {
            $historialMov = array_merge(
                $historialMov,
                FinanzasAsociacionData::historialMovimientoPorConcepto($pdo, $entidadId, $conceptoHist, $torneoId, $limite)
            );
        }
        $historialMov = array_merge(
            $historialMov,
            FinanzasAsociacionData::historialInscripcionesTorneoAsociacion($pdo, $torneoId, $entidadId, $clubIdFin, $limite)
        );
        usort($historialMov, static fn (array $a, array $b): int => strcmp($b['fecha'] ?? '', $a['fecha'] ?? ''));

        return array_slice($historialMov, 0, $limite);
    }

    /**
     * @param list<int> $torneoIds
     * @return list<array<string, mixed>>
     */
    public static function historialMovimientoDetalladoTorneos(
        PDO $pdo,
        int $entidadId,
        array $torneoIds,
        int $clubIdFin,
        int $limite = 400
    ): array {
        $torneoIds = array_values(array_unique(array_filter(array_map('intval', $torneoIds), static fn (int $id): bool => $id > 0)));
        $historialMov = [];
        foreach ($torneoIds as $tid) {
            $historialMov = array_merge(
                $historialMov,
                self::historialMovimientoDetalladoTorneo($pdo, $entidadId, $tid, $clubIdFin, $limite)
            );
        }
        usort($historialMov, static fn (array $a, array $b): int => strcmp($b['fecha'] ?? '', $a['fecha'] ?? ''));

        return array_slice($historialMov, 0, $limite);
    }

    /** Torneo operativo del panel: torneo activo global o selección explícita (todas las asociaciones). */
    public static function resolverTorneoPanelAsociacion(PDO $pdo, array $club, int $orgFvdId, int $preferido = 0): int
    {
        require_once __DIR__ . '/FvdMovimientoTorneoHelper.php';

        $valido = static function (int $id) use ($pdo, $club, $orgFvdId): bool {
            return $id > 0 && self::torneoVisibleParaClub($pdo, $id, $club, $orgFvdId);
        };

        if ($preferido > 0 && $valido($preferido)) {
            return $preferido;
        }

        $activo = FvdMovimientoTorneoHelper::torneoActivoId($pdo);
        if ($activo !== null && $activo > 0 && $valido($activo)) {
            return $activo;
        }

        $lista = self::listarTorneosPeriodoLectivo($pdo, $orgFvdId, null, 50);
        if ($lista !== []) {
            return (int) ($lista[0]['id'] ?? 0);
        }

        return 0;
    }

    /** Evento nacional FVD (es_evento_masivo = 1). */
    public static function torneoEsEventoNacional(PDO $pdo, int $torneoId): bool
    {
        if ($torneoId <= 0) {
            return false;
        }
        $st = $pdo->prepare('SELECT COALESCE(es_evento_masivo, 0) AS em FROM tournaments WHERE id = ? LIMIT 1');
        $st->execute([$torneoId]);

        return (int) ($st->fetchColumn() ?: 0) === 1;
    }

    public static function torneoVisibleParaClub(PDO $pdo, int $torneoId, array $club, int $orgFvdId): bool
    {
        if ($torneoId <= 0 || $orgFvdId <= 0) {
            return false;
        }
        [$whereSql, $params] = self::sqlWhereTorneosOrganizacionFvd($pdo, $orgFvdId, false);
        $st = $pdo->prepare('SELECT 1 FROM tournaments t WHERE t.id = ? AND ' . $whereSql . ' LIMIT 1');
        $st->execute(array_merge([$torneoId], $params));

        return (bool) $st->fetchColumn();
    }

    /** Admin general o delegado / admin_club con club operativo asignado. */
    public static function usuarioTieneAccesoModulosAsociacion(): bool
    {
        if (!class_exists('Auth', false) || !Auth::user()) {
            return false;
        }
        if (Auth::isAdminGeneral()) {
            return true;
        }

        return Auth::clubOperativoAsociacion() !== null;
    }

    /**
     * Marca del panel operativo: nombre y logo de la asociación activa.
     * Delegado/admin club: su asociación. Admin general: asociación del contexto admin asoc (sesión).
     *
     * @return array{nombre: string, logo_url: ?string, inicial: string, club_id: int, entidad_id: int}|null
     */
    public static function brandingOperativo(PDO $pdo, ?int $userId = null, ?string $role = null): ?array
    {
        if (!class_exists('Auth', false) || !Auth::user()) {
            return null;
        }
        $club = null;
        if (Auth::isOperativoSoloAsociacion()) {
            $uid = $userId ?? (int) (Auth::id() ?? 0);
            $rol = $role ?? (string) (Auth::user()['role'] ?? '');
            $club = self::clubOperativo($pdo, $uid, $rol);
        } elseif (Auth::isAdminGeneral() && self::enContextoAdminAsoc()) {
            $club = self::clubFilasOperativasPorId($pdo, self::adminAsocClubIdActivo());
        }
        if ($club === null || !is_array($club)) {
            return null;
        }

        return self::brandingDesdeClubRow($club);
    }

    /**
     * @param array<string, mixed> $club
     * @return array{nombre: string, logo_url: ?string, inicial: string, club_id: int, entidad_id: int}
     */
    private static function brandingDesdeClubRow(array $club): array
    {
        $nombre = trim((string) ($club['nombre'] ?? ''));
        if ($nombre === '') {
            $nombre = trim((string) ($club['entidad_nombre'] ?? '')) ?: 'Asociación';
        }
        $logoUrl = null;
        if (!empty($club['logo']) && class_exists('AppHelpers', false)) {
            $logoUrl = AppHelpers::imageUrl((string) $club['logo']);
        }
        $inicial = $nombre !== ''
            ? (function_exists('mb_substr')
                ? mb_strtoupper(mb_substr($nombre, 0, 1, 'UTF-8'), 'UTF-8')
                : strtoupper(substr($nombre, 0, 1)))
            : '?';

        return [
            'nombre' => $nombre,
            'logo_url' => $logoUrl,
            'inicial' => $inicial,
            'club_id' => (int) ($club['id'] ?? 0),
            'entidad_id' => (int) ($club['entidad'] ?? 0),
        ];
    }

    /**
     * Club de referencia para reportes del panel de asociación.
     * Operativo: solo su asociación (sin override por GET). Admin general: club_id GET opcional.
     *
     * @return array<string, mixed>|null
     */
    public static function clubReporteAsociacion(PDO $pdo): ?array
    {
        if (!class_exists('Auth', false) || !Auth::user()) {
            return null;
        }
        if (Auth::isOperativoSoloAsociacion()) {
            return self::clubOperativo($pdo, Auth::id(), (string) (Auth::user()['role'] ?? ''));
        }
        if (Auth::isAdminGeneral()) {
            $clubIdGet = (int) ($_GET['club_id'] ?? $_POST['club_id'] ?? 0);
            if ($clubIdGet <= 0) {
                $clubIdGet = self::adminAsocClubIdActivo();
            }

            return $clubIdGet > 0 ? self::clubFilasOperativasPorId($pdo, $clubIdGet) : null;
        }

        return self::clubOperativo($pdo, Auth::id(), (string) (Auth::user()['role'] ?? ''));
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function resolverClubApiContexto(PDO $pdo, array $payload): ?array
    {
        if (!class_exists('Auth', false) || !Auth::user()) {
            return null;
        }
        $clubContextId = (int) ($payload['club_context_id'] ?? $payload['club_id'] ?? 0);
        if (Auth::isAdminGeneral()) {
            if ($clubContextId <= 0) {
                $clubContextId = self::adminAsocClubIdActivo();
            }

            return $clubContextId > 0 ? self::clubFilasOperativasPorId($pdo, $clubContextId) : null;
        }
        $club = self::clubOperativo($pdo, (int) Auth::id(), (string) (Auth::user()['role'] ?? ''));

        return FvdAfiliacionAtletaService::resolverClubContexto($pdo, $club, $clubContextId);
    }

    /** Visibilidad de torneo para el panel de asociación (incluye eventos masivos FVD). */
    public static function usuarioPuedeVerTorneo(PDO $pdo, int $torneoId, ?array $club = null): bool
    {
        if ($torneoId <= 0) {
            return false;
        }
        if (class_exists('Auth', false) && Auth::isAdminGeneral()) {
            return true;
        }
        $club = $club ?? (class_exists('Auth', false) ? Auth::clubOperativoAsociacion() : null);
        if ($club === null || !is_array($club)) {
            return class_exists('Auth', false) && Auth::canAccessTournament($torneoId);
        }
        $orgFvd = class_exists('FvdConfig') ? (int) FvdConfig::ORGANIZACION_ID : 1;

        return self::torneoVisibleParaClub($pdo, $torneoId, $club, $orgFvd);
    }

    public static function accionTorneoGestionPermitida(string $action): bool
    {
        $action = trim($action);
        if ($action === '') {
            return false;
        }
        if (in_array($action, self::TORNEO_GESTION_ACCIONES, true)
            || in_array($action, self::TORNEO_GESTION_POST_ACCIONES, true)) {
            return true;
        }
        if (str_starts_with($action, 'inscripciones_')
            && (str_contains($action, 'export') || str_contains($action, 'excel') || str_contains($action, 'reporte'))) {
            return true;
        }
        if (str_starts_with($action, 'retirados_') && str_contains($action, 'export')) {
            return true;
        }
        if (str_contains($action, 'reporte_pdf') || str_contains($action, '_plantilla')) {
            return true;
        }

        return false;
    }

    public static function paginaPermitidaOperativo(string $page): bool
    {
        $page = trim($page);
        if ($page === '' || $page === 'home') {
            return true;
        }
        if (str_starts_with($page, 'asociacion/')) {
            return true;
        }

        return in_array($page, self::PAGINAS_OPERATIVO, true);
    }

    public static function accionTournamentAdminPermitida(string $action): bool
    {
        return in_array(trim($action), self::TOURNAMENT_ADMIN_ACCIONES, true);
    }

    /**
     * Registra solicitud administrativa en movimiento_torneo (pendiente de validación FVD).
     *
     * @param array{tipo:string,id_usuario?:int,cedula?:string,monto?:float,torneo_id?:int,nota?:string} $datos
     */
    public static function registrarSolicitudMovimiento(PDO $pdo, array $club, array $datos): int
    {
        if (!FinanzasAsociacionData::tablaExiste($pdo, 'movimiento_torneo')) {
            throw new RuntimeException('La tabla movimiento_torneo no existe. Ejecute sql/create_movimiento_torneo.sql');
        }
        $tipo = (string) ($datos['tipo'] ?? '');
        $map = [
            'afiliacion' => ['afiliacion' => 1],
            'anualidad' => ['anualidad' => 1],
            'traspaso' => ['traspaso' => 1],
            'carnet' => ['carnet' => 1],
        ];
        if (!isset($map[$tipo])) {
            throw new InvalidArgumentException('Tipo de solicitud no válido');
        }
        $monto = max(0, (float) ($datos['monto'] ?? 0));
        $idUsuario = (int) ($datos['id_usuario'] ?? 0);
        $cedula = trim((string) ($datos['cedula'] ?? ''));
        if ($idUsuario <= 0 && $cedula === '') {
            throw new InvalidArgumentException('Indique el atleta (usuario o cédula)');
        }
        if ($idUsuario > 0) {
            $stU = $pdo->prepare('SELECT id, cedula, numfvd, sexo FROM usuarios WHERE id = ? LIMIT 1');
            $stU->execute([$idUsuario]);
            $u = $stU->fetch(PDO::FETCH_ASSOC);
            if (!$u) {
                throw new InvalidArgumentException('Usuario no encontrado');
            }
            $cedula = (string) $u['cedula'];
            $numfvd = (int) ($u['numfvd'] ?? 0);
            $sexo = is_numeric($u['sexo'] ?? '') ? (int) $u['sexo'] : 0;
        } else {
            $stU = $pdo->prepare('SELECT id, numfvd, sexo FROM usuarios WHERE cedula = ? LIMIT 1');
            $stU->execute([$cedula]);
            $u = $stU->fetch(PDO::FETCH_ASSOC);
            $idUsuario = $u ? (int) $u['id'] : 0;
            $numfvd = $u ? (int) ($u['numfvd'] ?? 0) : 0;
            $sexo = $u && is_numeric($u['sexo'] ?? '') ? (int) $u['sexo'] : 0;
        }
        $torneoId = (int) ($datos['torneo_id'] ?? 0);
        $cols = $map[$tipo];
        $af = (int) ($cols['afiliacion'] ?? 0) * ($monto > 0 ? (int) round($monto) : 1);
        $an = (int) ($cols['anualidad'] ?? 0) * ($monto > 0 ? (int) round($monto) : 1);
        $tr = (int) ($cols['traspaso'] ?? 0) * ($monto > 0 ? (int) round($monto) : 1);
        $ca = (int) ($cols['carnet'] ?? 0) * ($monto > 0 ? (int) round($monto) : 1);
        $ins = (int) ($cols['inscripcion'] ?? 0);
        $st = $pdo->prepare('
            INSERT INTO movimiento_torneo
                (id_usuario, cedula, numfvd, sexo, id_club, estatus, afiliacion, anualidad, carnet, traspaso, inscripcion, torneo_id, grupo_nombre)
            VALUES (?, ?, ?, ?, ?, 0, ?, ?, ?, ?, ?, ?, ?)
        ');
        $nota = trim((string) ($datos['nota'] ?? ''));
        $st->execute([
            max(0, $idUsuario),
            $cedula,
            $numfvd ?? 0,
            $sexo ?? 0,
            (int) ($club['id'] ?? 0),
            $af,
            $an,
            $ca,
            $tr,
            $ins,
            $torneoId,
            $nota !== '' ? $nota : null,
        ]);

        return (int) $pdo->lastInsertId();
    }

    /**
     * Contexto de inscripción para admin operativo de asociación (club fijo).
     *
     * @return array{club_id:int, entidad_id:int, club_nombre:string, entidad_nombre:string}|null
     */
    public static function contextoInscripcionOperativa(PDO $pdo, ?int $userId = null, ?string $role = null): ?array
    {
        if (!class_exists('Auth') || !Auth::isOperativoSoloAsociacion()) {
            return null;
        }
        $uid = $userId ?? (int) (Auth::id() ?? 0);
        $rol = $role ?? (string) (Auth::user()['role'] ?? '');
        $club = self::clubOperativo($pdo, $uid, $rol);
        if ($club === null) {
            return null;
        }

        return [
            'club_id' => (int) ($club['id'] ?? 0),
            'entidad_id' => (int) ($club['entidad'] ?? 0),
            'club_nombre' => trim((string) ($club['nombre'] ?? '')),
            'entidad_nombre' => trim((string) ($club['entidad_nombre'] ?? '')),
        ];
    }

    /**
     * Contexto de inscripción en sitio: solo panel operativo de asociación (club fijo).
     * Admin general y gestión general de torneos no aplican límite (todas las asociaciones).
     *
     * @return array{club_id:int, entidad_id:int, club_nombre:string, entidad_nombre:string}|null
     */
    public static function contextoAsociacionActivaInscripcionSitio(
        PDO $pdo,
        ?int $userId = null,
        ?string $role = null,
        ?int $torneoId = null
    ): ?array {
        if (!class_exists('Auth', false) || !Auth::user()) {
            return null;
        }
        if (Auth::isAdminGeneral()) {
            if (self::enContextoAdminAsoc()) {
                $club = self::clubOperativo($pdo, Auth::id(), (string) (Auth::user()['role'] ?? ''));
                if ($club === null) {
                    return null;
                }

                return [
                    'club_id' => (int) ($club['id'] ?? 0),
                    'entidad_id' => (int) ($club['entidad'] ?? 0),
                    'club_nombre' => trim((string) ($club['nombre'] ?? '')),
                    'entidad_nombre' => trim((string) ($club['entidad_nombre'] ?? '')),
                ];
            }

            return null;
        }
        if (!Auth::isOperativoSoloAsociacion()) {
            return null;
        }

        return self::contextoInscripcionOperativa($pdo, $userId, $role);
    }

    /**
     * @return array{club_id:int, entidad_id:int, club_nombre:string, entidad_nombre:string}|null
     */
    public static function contextoAsociacionDesdeTorneo(PDO $pdo, int $torneoId): ?array
    {
        if ($torneoId <= 0) {
            return null;
        }
        $st = $pdo->prepare('SELECT COALESCE(entidad, 0) AS entidad FROM tournaments WHERE id = ? LIMIT 1');
        $st->execute([$torneoId]);
        $entidad = (int) ($st->fetchColumn() ?: 0);
        if ($entidad <= 0) {
            return null;
        }
        $clubId = self::resolverClubIdDesdeEntidad($pdo, $entidad);
        if ($clubId === null || $clubId <= 0) {
            return null;
        }
        $clubRow = self::clubFilasOperativasPorId($pdo, $clubId);
        if ($clubRow === null) {
            return null;
        }

        return [
            'club_id' => (int) ($clubRow['id'] ?? 0),
            'entidad_id' => (int) ($clubRow['entidad'] ?? $entidad),
            'club_nombre' => trim((string) ($clubRow['nombre'] ?? '')),
            'entidad_nombre' => trim((string) ($clubRow['entidad_nombre'] ?? '')),
        ];
    }

    public static function idClubForzadoInscripcion(PDO $pdo, ?int $torneoId = null): ?int
    {
        $ctx = self::contextoAsociacionActivaInscripcionSitio($pdo);

        return $ctx !== null && ($ctx['club_id'] ?? 0) > 0 ? (int) $ctx['club_id'] : null;
    }

    /**
     * Club del delegado que realiza la inscripción (admin de asociación / delegado_user_id).
     */
    public static function idClubDelegadoInscripcion(PDO $pdo, int $userIdInscriptor): ?int
    {
        if ($userIdInscriptor <= 0) {
            return null;
        }
        $forzado = self::idClubForzadoInscripcion($pdo);
        if ($forzado !== null) {
            return $forzado;
        }
        $st = $pdo->prepare('SELECT id FROM clubes WHERE delegado_user_id = ? AND estatus = 1 LIMIT 1');
        $st->execute([$userIdInscriptor]);
        $id = (int) ($st->fetchColumn() ?: 0);

        return $id > 0 ? $id : null;
    }

    /**
     * id_club a persistir en inscritos según canal de inscripción.
     *
     * @param int|null $clubSelectorLanding Club elegido en landing (prioridad si > 0)
     * @param int|null $clubPost            Club enviado en formulario admin/sitio
     */
    public static function resolverIdClubInscripcion(
        PDO $pdo,
        int $idUsuarioInscrito,
        int $idUsuarioInscriptor,
        ?int $clubSelectorLanding = null,
        ?int $clubPost = null,
        ?int $clubActor = null
    ): ?int {
        $forzado = self::idClubForzadoInscripcion($pdo);
        if ($forzado !== null) {
            return $forzado;
        }
        if ($clubPost !== null && $clubPost > 0) {
            return $clubPost;
        }
        if ($clubSelectorLanding !== null && $clubSelectorLanding > 0) {
            return $clubSelectorLanding;
        }
        if ($idUsuarioInscrito > 0) {
            $st = $pdo->prepare('SELECT club_id, entidad FROM usuarios WHERE id = ? LIMIT 1');
            $st->execute([$idUsuarioInscrito]);
            $uRow = $st->fetch(PDO::FETCH_ASSOC);
            if ($uRow) {
                $resolved = self::resolverClubIdDesdeAtleta(
                    $pdo,
                    (int) ($uRow['club_id'] ?? 0),
                    (int) ($uRow['entidad'] ?? 0)
                );
                if ($resolved !== null) {
                    return $resolved;
                }
            }
        }
        if ($idUsuarioInscriptor > 0) {
            $delegado = self::idClubDelegadoInscripcion($pdo, $idUsuarioInscriptor);
            if ($delegado !== null) {
                return $delegado;
            }
        }
        if ($clubActor !== null && $clubActor > 0) {
            return $clubActor;
        }

        return null;
    }

    /**
     * FVD: en clubes el id es el código de asociación/club. El atleta puede tener club_id o entidad apuntando a ese id.
     */
    public static function resolverClubIdDesdeAtleta(PDO $pdo, ?int $clubId, ?int $entidadId): ?int
    {
        foreach ([(int) ($clubId ?? 0), (int) ($entidadId ?? 0)] as $candidate) {
            if ($candidate <= 0) {
                continue;
            }
            $st = $pdo->prepare('SELECT id FROM clubes WHERE id = ? LIMIT 1');
            $st->execute([$candidate]);
            $id = (int) ($st->fetchColumn() ?: 0);
            if ($id > 0) {
                return $id;
            }
        }

        return null;
    }

    /**
     * @return array{id: int, nombre: string}|null
     */
    public static function clubPorId(PDO $pdo, int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }
        $st = $pdo->prepare('SELECT id, nombre FROM clubes WHERE id = ? LIMIT 1');
        $st->execute([$id]);
        $row = $st->fetch(PDO::FETCH_ASSOC);

        return $row ? ['id' => (int) $row['id'], 'nombre' => (string) ($row['nombre'] ?? '')] : null;
    }

    /**
     * Resuelve club del atleta (usuarios) contra clubes.id.
     *
     * @return array{club_id: int, club_nombre: string}
     */
    public static function resolverClubAtletaDesdeUsuario(PDO $pdo, array $usuarioRow): array
    {
        $clubId = self::resolverClubIdDesdeAtleta(
            $pdo,
            (int) ($usuarioRow['club_id'] ?? 0),
            (int) ($usuarioRow['entidad'] ?? 0)
        ) ?? 0;
        $nombre = '';
        if ($clubId > 0) {
            $c = self::clubPorId($pdo, $clubId);
            $nombre = $c['nombre'] ?? '';
        }

        return ['club_id' => $clubId, 'club_nombre' => $nombre];
    }

    /**
     * FVD: el selector de "asociación" envía entidad; en clubes id suele coincidir con entidad.
     */
    public static function resolverClubIdDesdeEntidad(PDO $pdo, int $entidadId): ?int
    {
        if ($entidadId <= 0) {
            return null;
        }
        $st = $pdo->prepare('SELECT id FROM clubes WHERE id = ? LIMIT 1');
        $st->execute([$entidadId]);
        $id = (int) ($st->fetchColumn() ?: 0);
        if ($id > 0) {
            return $id;
        }
        $st = $pdo->prepare('SELECT id FROM clubes WHERE entidad = ? ORDER BY id ASC LIMIT 1');
        $st->execute([$entidadId]);
        $id = (int) ($st->fetchColumn() ?: 0);

        return $id > 0 ? $id : null;
    }

    public static function validarClubPermitido(PDO $pdo, ?int $idClub): bool
    {
        $forzado = self::idClubForzadoInscripcion($pdo);
        if ($forzado === null) {
            return true;
        }

        return $idClub !== null && (int) $idClub === $forzado;
    }

    /**
     * Club de referencia para búsqueda/inscripción en sitio (operativo forzado o selector del panel).
     */
    public static function clubFiltroInscripcionSitio(PDO $pdo, ?int $clubIdPost = null, ?int $torneoId = null): ?int
    {
        $forzado = self::idClubForzadoInscripcion($pdo);
        if ($forzado !== null) {
            return $forzado;
        }
        $clubIdPost = (int) ($clubIdPost ?? 0);

        return $clubIdPost > 0 ? $clubIdPost : null;
    }

    /**
     * Condición SQL: usuarios de la misma asociación (clubes.id = código).
     *
     * @return array{0: string, 1: list<int>}
     */
    public static function filtroSqlUsuariosPorClub(int $clubId, string $alias = 'u'): array
    {
        if ($clubId <= 0) {
            return ['', []];
        }
        $a = preg_replace('/[^a-zA-Z0-9_]/', '', $alias) ?: 'u';

        return [
            " AND ({$a}.club_id = ? OR {$a}.entidad = ?) ",
            [$clubId, $clubId],
        ];
    }

    /**
     * Condición SQL para limitar usuarios al ámbito de la asociación (misma entidad).
     *
     * @return array{0: string, 1: list<int>}
     */
    public static function filtroSqlUsuariosAsociacion(PDO $pdo, string $alias = 'u'): array
    {
        $ctx = self::contextoAsociacionActivaInscripcionSitio($pdo);
        if ($ctx === null || ($ctx['club_id'] ?? 0) <= 0) {
            return ['', []];
        }

        return self::filtroSqlUsuariosPorClub((int) $ctx['club_id'], $alias);
    }

    /**
     * El usuario pertenece a la asociación indicada (clubes.id).
     */
    public static function usuarioPerteneceAClub(PDO $pdo, int $idUsuario, int $clubId): bool
    {
        if ($idUsuario <= 0 || $clubId <= 0) {
            return false;
        }
        $st = $pdo->prepare('SELECT entidad, club_id FROM usuarios WHERE id = ? LIMIT 1');
        $st->execute([$idUsuario]);
        $u = $st->fetch(PDO::FETCH_ASSOC);
        if (!$u) {
            return false;
        }
        $resolved = self::resolverClubIdDesdeAtleta(
            $pdo,
            (int) ($u['club_id'] ?? 0),
            (int) ($u['entidad'] ?? 0)
        );

        return $resolved !== null && $resolved === $clubId;
    }

    /**
     * El usuario pertenece al ámbito de la asociación del operativo.
     */
    public static function usuarioEnAmbitoAsociacion(PDO $pdo, int $idUsuario): bool
    {
        $ctx = self::contextoInscripcionOperativa($pdo);
        if ($ctx === null) {
            return true;
        }

        return self::usuarioPerteneceAClub($pdo, $idUsuario, (int) ($ctx['club_id'] ?? 0));
    }
}
