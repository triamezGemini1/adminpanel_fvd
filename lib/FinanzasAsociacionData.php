<?php

declare(strict_types=1);

require_once __DIR__ . '/InscritosHelper.php';
require_once __DIR__ . '/OrganizacionDashboardStats.php';
require_once __DIR__ . '/FvdConfig.php';

/**
 * Agregados e historial financiero por código de entidad (asociación).
 * Usa movimiento_torneo (si existe), inscritos, tournaments y reportes_pago_usuarios.
 */
final class FinanzasAsociacionData
{
    private const MOV_TABLA = 'movimiento_torneo';

    /** Moneda de referencia en reportes financieros de asociación. */
    public const MONEDA_REFERENCIA = 'EUR';

    /** Símbolo para importes en pantalla. */
    public const MONEDA_SIMBOLO = '€';

    /** @var array<string, bool|null> */
    private static array $movColumnCache = [];

    /** Estatus en movimiento_torneo: 1 = liquidado administrativamente. */
    public const MOV_ESTATUS_PAGADO = 1;

    /**
     * Inscripción con pago verificado por FVD (reporte confirmado).
     * Para estado de cuenta: hasta verificar, el monto sigue en deuda.
     */
    public static function sqlInscripcionPagoVerificadoFvd(string $alias = 'i'): string
    {
        $a = $alias !== '' ? $alias . '.' : '';

        return 'EXISTS (SELECT 1 FROM reportes_pago_usuarios r_fvd
            WHERE r_fvd.inscrito_id = ' . $a . 'id AND r_fvd.estatus = \'confirmado\')';
    }

    public static function tablaExiste(PDO $pdo, string $tabla): bool
    {
        $st = $pdo->prepare('SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ? LIMIT 1');
        $st->execute([$tabla]);

        return (bool) $st->fetchColumn();
    }

    public static function inscritosTieneEntidadId(PDO $pdo): bool
    {
        $st = $pdo->query("SHOW COLUMNS FROM inscritos LIKE 'entidad_id'");

        return $st && $st->fetch(PDO::FETCH_ASSOC);
    }

    public static function inscritosTieneCreatedAt(PDO $pdo): bool
    {
        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }
        $st = $pdo->query("SHOW COLUMNS FROM inscritos LIKE 'created_at'");
        $cache = $st && (bool) $st->fetch(PDO::FETCH_ASSOC);

        return $cache;
    }

    /**
     * Jugador inscrito pertenece a la entidad (asociación).
     *
     * @return array{sql:string,params:array<int,int>}
     */
    public static function whereInscritoEnEntidad(PDO $pdo, string $aliasInscrito, int $entidadId): array
    {
        if ($entidadId <= 0) {
            return ['1=0', []];
        }
        if (self::inscritosTieneEntidadId($pdo)) {
            return [
                '(' . $aliasInscrito . '.entidad_id = ? OR EXISTS (SELECT 1 FROM usuarios u_e LEFT JOIN clubes c_e ON c_e.id = u_e.club_id AND c_e.estatus = 1 WHERE u_e.id = ' . $aliasInscrito . '.id_usuario AND (u_e.entidad = ? OR c_e.entidad = ?)))',
                [$entidadId, $entidadId, $entidadId],
            ];
        }

        return [
            'EXISTS (SELECT 1 FROM usuarios u_e LEFT JOIN clubes c_e ON c_e.id = u_e.club_id AND c_e.estatus = 1 WHERE u_e.id = ' . $aliasInscrito . '.id_usuario AND (u_e.entidad = ? OR c_e.entidad = ?))',
            [$entidadId, $entidadId],
        ];
    }

    /**
     * Columna de club en movimiento_torneo (id_club o legacy asociacion_id).
     */
    public static function movimientoClubColumn(PDO $pdo): ?string
    {
        $key = 'movimiento_torneo';
        if (array_key_exists($key, self::$movColumnCache)) {
            $v = self::$movColumnCache[$key];

            return $v === false ? null : $v;
        }
        if (!self::tablaExiste($pdo, self::MOV_TABLA)) {
            self::$movColumnCache[$key] = false;

            return null;
        }
        foreach (['id_club', 'asociacion_id'] as $col) {
            try {
                $st = $pdo->query('SHOW COLUMNS FROM `' . self::MOV_TABLA . '` LIKE ' . $pdo->quote($col));
                if ($st && $st->fetch(PDO::FETCH_ASSOC)) {
                    self::$movColumnCache[$key] = $col;

                    return $col;
                }
            } catch (Throwable $e) {
                // siguiente candidato
            }
        }
        self::$movColumnCache[$key] = false;

        return null;
    }

    /**
     * Movimiento imputado a la entidad vía club del movimiento o usuario (sin club) con entidad.
     *
     * @return array{sql:string,params:array<int,int>}
     */
    public static function whereMovimientoEnEntidad(PDO $pdo, string $aliasMov = 'm', int $entidadId = 0): array
    {
        if ($entidadId <= 0) {
            return ['1=0', []];
        }
        $m = preg_replace('/[^a-zA-Z0-9_]/', '', $aliasMov) ?: 'm';
        $clubCol = self::movimientoClubColumn($pdo);
        if ($clubCol === null) {
            return [
                'EXISTS (SELECT 1 FROM usuarios u_m WHERE u_m.id = ' . $m . '.id_usuario AND u_m.entidad = ?)',
                [$entidadId],
            ];
        }
        $sql = '('
            . 'EXISTS (SELECT 1 FROM clubes c_m WHERE c_m.id = ' . $m . '.' . $clubCol . ' AND c_m.entidad = ?)'
            . ' OR ('
            . $m . '.' . $clubCol . ' IS NULL AND EXISTS (SELECT 1 FROM usuarios u_m WHERE u_m.id = ' . $m . '.id_usuario AND u_m.entidad = ?)'
            . ')'
            . ')';

        return [$sql, [$entidadId, $entidadId]];
    }

    /**
     * Condición ON/JOIN para torneos FVD (sin tournaments.organizacion_id).
     *
     * @return array{0: string, 1: list<mixed>}
     */
    public static function torneoFvdScopeSql(PDO $pdo, int $orgFvdId, string $alias = 't'): array
    {
        if ($orgFvdId <= 0) {
            return ['1=0', []];
        }
        $st = $pdo->prepare('SELECT * FROM organizaciones WHERE id = ? LIMIT 1');
        $st->execute([$orgFvdId]);
        $org = $st->fetch(PDO::FETCH_ASSOC);
        if (!$org) {
            return ['1=0', []];
        }
        $hasCodOrg = false;
        try {
            $hasCodOrg = (bool) $pdo->query("SHOW COLUMNS FROM organizaciones LIKE 'cod_org'")->fetch(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            $hasCodOrg = false;
        }

        return OrganizacionDashboardStats::tournamentWhereSqlAndParamsForOrganizacion(
            $pdo,
            $org,
            $hasCodOrg,
            $alias,
            false
        );
    }

    /**
     * Renglones del estado de cuenta (modelo admin_fvd InformeFvd).
     *
     * @return list<array{key:string,label:string,monto_sql?:string,type?:string}>
     */
    public static function renglonesEstadoCuentaDef(): array
    {
        return [
            ['key' => 'afiliacion', 'label' => 'Afiliados', 'monto_sql' => 'm.afiliacion'],
            ['key' => 'carnet', 'label' => 'Carnets', 'monto_sql' => 'm.carnet'],
            ['key' => 'traspaso', 'label' => 'Traspasos', 'monto_sql' => 'm.traspaso'],
            ['key' => 'anualidad', 'label' => 'Anualidad', 'monto_sql' => 'm.anualidad'],
            ['key' => 'inscripcion', 'label' => 'Inscripciones', 'type' => 'inscritos'],
        ];
    }

    /**
     * Resumen por renglón para estado de cuenta de la asociación en un torneo.
     *
     * @return list<array{key:string,label:string,cantidad:int,recaudado:float,pendiente:float,monto:float}>
     */
    public static function resumenRenglonesEstadoCuenta(
        PDO $pdo,
        int $entidadId,
        int $torneoId,
        int $clubId = 0
    ): array {
        if ($entidadId <= 0) {
            return [];
        }
        $out = [];
        foreach (self::renglonesEstadoCuentaDef() as $def) {
            $key = (string) ($def['key'] ?? '');
            if (($def['type'] ?? '') === 'inscritos') {
                if ($torneoId <= 0) {
                    continue;
                }
                $ins = self::resumenInscripcionesTorneoAsociacion($pdo, $torneoId, $entidadId, $clubId, true);
                $rec = (float) ($ins['recaudado'] ?? 0);
                $pen = (float) ($ins['pendiente_monto'] ?? 0);
                $out[] = [
                    'key' => $key,
                    'label' => (string) ($def['label'] ?? $key),
                    'cantidad' => (int) ($ins['total'] ?? 0),
                    'recaudado' => $rec,
                    'pendiente' => $pen,
                    'monto' => $rec + $pen,
                ];
                continue;
            }
            $montoSql = (string) ($def['monto_sql'] ?? '');
            if ($montoSql === '') {
                continue;
            }
            $t = self::totalesMovimientoConcepto($pdo, $entidadId, $montoSql, $torneoId);
            $rec = (float) ($t['recaudado'] ?? 0);
            $pen = (float) ($t['pendiente'] ?? 0);
            $out[] = [
                'key' => $key,
                'label' => (string) ($def['label'] ?? $key),
                'cantidad' => (int) ($t['registros'] ?? 0),
                'recaudado' => $rec,
                'pendiente' => $pen,
                'monto' => $rec + $pen,
            ];
        }

        return $out;
    }

    /**
     * Totales del encabezado del estado de cuenta.
     *
     * @return array{
     *   total_cuenta: float,
     *   nomina: float,
     *   cargos_manuales: float,
     *   pagado_verificado: float,
     *   pendiente_verificacion: float,
     *   saldo: float
     * }
     */
    public static function totalesEncabezadoEstadoCuenta(
        PDO $pdo,
        int $entidadId,
        int $torneoId,
        int $clubId = 0
    ): array {
        $vacío = [
            'total_cuenta' => 0.0,
            'nomina' => 0.0,
            'cargos_manuales' => 0.0,
            'pagado_verificado' => 0.0,
            'pendiente_verificacion' => 0.0,
            'saldo' => 0.0,
        ];
        if ($entidadId <= 0) {
            return $vacío;
        }
        $renglones = self::resumenRenglonesEstadoCuenta($pdo, $entidadId, $torneoId, $clubId);
        $nomina = 0.0;
        $recaudadoNomina = 0.0;
        $pendienteNomina = 0.0;
        foreach ($renglones as $r) {
            $nomina += (float) ($r['monto'] ?? 0);
            $recaudadoNomina += (float) ($r['recaudado'] ?? 0);
            $pendienteNomina += (float) ($r['pendiente'] ?? 0);
        }

        require_once __DIR__ . '/ReportePagoAsociacionService.php';
        $pagosAsoc = ReportePagoAsociacionService::totalesPorEntidadTorneo($pdo, $entidadId, $torneoId);
        $pagadoAsocConf = (float) ($pagosAsoc['confirmado'] ?? 0);
        $pendVer = (float) ($pagosAsoc['pendiente'] ?? 0);

        // Saldo: deuda total menos solo pagos verificados (renglones + asociación).
        // Reportes pendientes de verificación FVD no reducen el saldo.
        $pagadoVerificado = $recaudadoNomina + $pagadoAsocConf;
        $saldo = max(0.0, round($nomina - $pagadoVerificado, 2));

        return [
            'total_cuenta' => $nomina,
            'nomina' => $nomina,
            'recaudado_renglones' => $recaudadoNomina,
            'pendiente_renglones' => $pendienteNomina,
            'cargos_manuales' => 0.0,
            'pagado_verificado' => $pagadoVerificado,
            'pagado_asociacion' => $pagadoAsocConf,
            'pendiente_verificacion' => $pendVer,
            'saldo' => $saldo,
        ];
    }

    /**
     * Estado de cuenta unificado para campeonato (suma variantes por género/modalidad).
     *
     * @param list<array<string, mixed>> $variantes
     * @return array{
     *   es_campeonato: bool,
     *   torneo_ids: list<int>,
     *   torneo_pago_id: int,
     *   label_campeonato: string,
     *   encabezado: array<string, float>,
     *   renglones: list<array<string, mixed>>,
     *   desglose_variantes: list<array{torneo_id: int, nombre: string, renglones: list, total_monto: float}>,
     *   pagos: list<array<string, mixed>>
     * }
     */
    public static function estadoCuentaAgregadoVariantes(
        PDO $pdo,
        int $entidadId,
        array $variantes,
        int $clubId = 0
    ): array {
        $variantes = array_values(array_filter($variantes, static fn (array $v): bool => (int) ($v['id'] ?? 0) > 0));
        $torneoIds = array_values(array_unique(array_map(static fn (array $v): int => (int) ($v['id'] ?? 0), $variantes)));
        $esCampeonato = count($torneoIds) > 1;
        $vacíoEnc = [
            'total_cuenta' => 0.0,
            'nomina' => 0.0,
            'recaudado_renglones' => 0.0,
            'pendiente_renglones' => 0.0,
            'cargos_manuales' => 0.0,
            'pagado_verificado' => 0.0,
            'pagado_asociacion' => 0.0,
            'pendiente_verificacion' => 0.0,
            'saldo' => 0.0,
        ];
        if ($entidadId <= 0 || $torneoIds === []) {
            return [
                'es_campeonato' => false,
                'torneo_ids' => [],
                'torneo_pago_id' => 0,
                'label_campeonato' => '',
                'encabezado' => $vacíoEnc,
                'renglones' => [],
                'desglose_variantes' => [],
                'pagos' => [],
            ];
        }
        if (!$esCampeonato) {
            $tid = $torneoIds[0];
            $nombre = trim((string) ($variantes[0]['nombre'] ?? ''));

            return [
                'es_campeonato' => false,
                'torneo_ids' => [$tid],
                'torneo_pago_id' => $tid,
                'label_campeonato' => $nombre,
                'encabezado' => self::totalesEncabezadoEstadoCuenta($pdo, $entidadId, $tid, $clubId),
                'renglones' => self::resumenRenglonesEstadoCuenta($pdo, $entidadId, $tid, $clubId),
                'desglose_variantes' => [],
                'pagos' => self::listarPagosUnificadosEstadoCuenta($pdo, $tid, $entidadId, $clubId),
            ];
        }

        $desglose = [];
        $porKey = [];
        foreach ($variantes as $var) {
            $tid = (int) ($var['id'] ?? 0);
            if ($tid <= 0) {
                continue;
            }
            $rengVar = self::resumenRenglonesEstadoCuenta($pdo, $entidadId, $tid, $clubId);
            $totalVar = 0.0;
            foreach ($rengVar as $rv) {
                $totalVar += (float) ($rv['monto'] ?? 0);
                $key = (string) ($rv['key'] ?? '');
                if ($key === '') {
                    continue;
                }
                if (!isset($porKey[$key])) {
                    $porKey[$key] = [
                        'key' => $key,
                        'label' => (string) ($rv['label'] ?? $key),
                        'cantidad' => 0,
                        'recaudado' => 0.0,
                        'pendiente' => 0.0,
                        'monto' => 0.0,
                    ];
                }
                $porKey[$key]['cantidad'] += (int) ($rv['cantidad'] ?? 0);
                $porKey[$key]['recaudado'] += (float) ($rv['recaudado'] ?? 0);
                $porKey[$key]['pendiente'] += (float) ($rv['pendiente'] ?? 0);
                $porKey[$key]['monto'] += (float) ($rv['monto'] ?? 0);
            }
            $desglose[] = [
                'torneo_id' => $tid,
                'nombre' => trim((string) ($var['nombre'] ?? ('Torneo #' . $tid))),
                'renglones' => $rengVar,
                'total_monto' => round($totalVar, 2),
            ];
        }

        $renglones = array_values($porKey);
        $nomina = 0.0;
        $recaudadoNomina = 0.0;
        $pendienteNomina = 0.0;
        foreach ($renglones as $r) {
            $nomina += (float) ($r['monto'] ?? 0);
            $recaudadoNomina += (float) ($r['recaudado'] ?? 0);
            $pendienteNomina += (float) ($r['pendiente'] ?? 0);
        }

        require_once __DIR__ . '/ReportePagoAsociacionService.php';
        $pagosAsoc = ReportePagoAsociacionService::totalesPorEntidadTorneos($pdo, $entidadId, $torneoIds);
        $pagadoAsocConf = (float) ($pagosAsoc['confirmado'] ?? 0);
        $pendVer = (float) ($pagosAsoc['pendiente'] ?? 0);
        $pagadoVerificado = $recaudadoNomina + $pagadoAsocConf;
        $saldo = max(0.0, round($nomina - $pagadoVerificado, 2));

        require_once __DIR__ . '/AsociacionAdminHelper.php';
        $label = AsociacionAdminHelper::labelCampeonatoDesdeVariantes($variantes);

        return [
            'es_campeonato' => true,
            'torneo_ids' => $torneoIds,
            'torneo_pago_id' => min($torneoIds),
            'label_campeonato' => $label !== '' ? $label : ('Campeonato'),
            'encabezado' => [
                'total_cuenta' => $nomina,
                'nomina' => $nomina,
                'recaudado_renglones' => $recaudadoNomina,
                'pendiente_renglones' => $pendienteNomina,
                'cargos_manuales' => 0.0,
                'pagado_verificado' => $pagadoVerificado,
                'pagado_asociacion' => $pagadoAsocConf,
                'pendiente_verificacion' => $pendVer,
                'saldo' => $saldo,
            ],
            'renglones' => $renglones,
            'desglose_variantes' => $desglose,
            'pagos' => self::listarPagosUnificadosMultiplesTorneos($pdo, $torneoIds, $entidadId, $clubId),
        ];
    }

    /**
     * @param list<int> $torneoIds
     * @return list<array<string, mixed>>
     */
    public static function listarPagosUnificadosMultiplesTorneos(
        PDO $pdo,
        array $torneoIds,
        int $entidadId,
        int $clubId = 0,
        int $limite = 200
    ): array {
        $torneoIds = array_values(array_unique(array_filter(array_map('intval', $torneoIds), static fn (int $id): bool => $id > 0)));
        if ($torneoIds === []) {
            return [];
        }
        if (count($torneoIds) === 1) {
            return self::listarPagosUnificadosEstadoCuenta($pdo, $torneoIds[0], $entidadId, $clubId, $limite);
        }
        $merged = [];
        foreach ($torneoIds as $tid) {
            $merged = array_merge($merged, self::listarPagosUnificadosEstadoCuenta($pdo, $tid, $entidadId, $clubId, $limite));
        }
        usort($merged, static fn (array $a, array $b): int => strcmp((string) ($b['fecha'] ?? ''), (string) ($a['fecha'] ?? '')));

        return array_slice($merged, 0, max(10, min(500, $limite)));
    }

    /**
     * Resumen de cuenta por entidad para listado admin general.
     *
     * @return list<array<string, mixed>>
     */
    public static function listarResumenCuentasPorTorneo(PDO $pdo, int $torneoId): array
    {
        $base = self::listarResumenEntidadesPorTorneo($pdo, $torneoId);
        $out = [];
        foreach ($base as $row) {
            $eid = (int) ($row['entidad_id'] ?? 0);
            if ($eid <= 0) {
                continue;
            }
            $clubId = self::clubIdPrincipalEntidad($pdo, $eid);
            $enc = self::totalesEncabezadoEstadoCuenta($pdo, $eid, $torneoId, $clubId);
            $out[] = array_merge($row, [
                'club_id' => $clubId,
                'total_cuenta' => (float) ($enc['total_cuenta'] ?? 0),
                'pagado_verificado' => (float) ($enc['pagado_verificado'] ?? 0),
                'pendiente_verificacion' => (float) ($enc['pendiente_verificacion'] ?? 0),
                'saldo' => (float) ($enc['saldo'] ?? 0),
            ]);
        }

        return $out;
    }

    public static function clubIdPrincipalEntidad(PDO $pdo, int $entidadId): int
    {
        if ($entidadId <= 0) {
            return 0;
        }
        $st = $pdo->prepare('SELECT id FROM clubes WHERE entidad = ? AND estatus = 1 ORDER BY id ASC LIMIT 1');
        $st->execute([$entidadId]);

        return (int) ($st->fetchColumn() ?: 0);
    }

    /**
     * Pagos unificados (asociación + inscripciones) para estado de cuenta / gestionar pago.
     *
     * @return list<array<string, mixed>>
     */
    public static function listarPagosUnificadosEstadoCuenta(
        PDO $pdo,
        int $torneoId,
        int $entidadId,
        int $clubId = 0,
        int $limite = 200
    ): array {
        $pagosInsc = self::listarPagosRegistradosEstadoCuenta($pdo, $torneoId, $entidadId, $clubId, $limite);
        foreach ($pagosInsc as &$p) {
            $p['origen'] = 'inscripcion';
        }
        unset($p);

        require_once __DIR__ . '/ReportePagoAsociacionService.php';
        $pagosAsoc = ReportePagoAsociacionService::listarPorEntidadTorneo($pdo, $entidadId, $torneoId, $limite);

        $merged = array_merge($pagosAsoc, $pagosInsc);
        usort($merged, static function (array $a, array $b): int {
            return strcmp((string) ($b['fecha'] ?? ''), (string) ($a['fecha'] ?? ''));
        });

        return array_slice($merged, 0, $limite);
    }

    /**
     * Pagos reportados por la asociación (tabla inferior del estado de cuenta).
     *
     * @return list<array<string, mixed>>
     */
    public static function listarPagosRegistradosEstadoCuenta(
        PDO $pdo,
        int $torneoId,
        int $entidadId,
        int $clubId = 0,
        int $limite = 200
    ): array {
        if ($torneoId <= 0 || $entidadId <= 0 || !self::tablaExiste($pdo, 'reportes_pago_usuarios')) {
            return [];
        }
        $limite = max(10, min(500, $limite));
        [$wInsc, $pInsc] = self::whereInscritoEnEntidad($pdo, 'i', $entidadId);
        if ($clubId > 0) {
            $wInsc = '(' . $wInsc . ' OR i.id_club = ?)';
            $pInsc[] = $clubId;
        }
        $hasBs = false;
        try {
            $hasBs = (bool) $pdo->query("SHOW COLUMNS FROM reportes_pago_usuarios LIKE 'monto_bs'")->fetchColumn();
        } catch (Throwable $e) {
            $hasBs = false;
        }
        $colBs = $hasBs ? 'r.monto_bs' : 'NULL';
        $sql = "SELECT r.id, r.fecha, r.hora, r.tipo_pago, r.banco, r.monto, {$colBs} AS monto_bs,
                       r.referencia, r.estatus, r.inscrito_id,
                       COALESCE(u.nombre, u.cedula, '') AS atleta,
                       u.cedula AS atleta_cedula
                FROM reportes_pago_usuarios r
                INNER JOIN inscritos i ON i.id = r.inscrito_id
                LEFT JOIN usuarios u ON u.id = r.id_usuario
                WHERE r.torneo_id = ? AND $wInsc
                ORDER BY COALESCE(r.created_at, TIMESTAMP(r.fecha, r.hora)) DESC, r.id DESC
                LIMIT " . (int) $limite;
        $st = $pdo->prepare($sql);
        $st->execute(array_merge([$torneoId], $pInsc));
        $rows = [];
        while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
            $est = (string) ($r['estatus'] ?? 'pendiente');
            $fecha = trim((string) ($r['fecha'] ?? ''));
            $hora = trim((string) ($r['hora'] ?? ''));
            $rows[] = [
                'id' => (int) ($r['id'] ?? 0),
                'fecha' => self::fmtFecha($fecha . ($hora !== '' ? ' ' . $hora : '')),
                'monto_eur' => (float) ($r['monto'] ?? 0),
                'monto_bs' => isset($r['monto_bs']) && $r['monto_bs'] !== null ? (float) $r['monto_bs'] : null,
                'tipo' => (string) ($r['tipo_pago'] ?? ''),
                'verificado' => $est,
                'referencia' => trim((string) ($r['referencia'] ?? '')),
                'banco' => trim((string) ($r['banco'] ?? '')),
                'inscrito_id' => (int) ($r['inscrito_id'] ?? 0),
                'atleta' => trim((string) ($r['atleta'] ?? '')),
                'atleta_cedula' => trim((string) ($r['atleta_cedula'] ?? '')),
            ];
        }

        return $rows;
    }

    /**
     * @return array{recaudado: float, pendiente: float, registros: int}
     */
    public static function totalesMovimientoConcepto(PDO $pdo, int $entidadId, string $montoSql, int $torneoId = 0): array
    {
        if (!self::tablaExiste($pdo, self::MOV_TABLA) || $entidadId <= 0) {
            return ['recaudado' => 0.0, 'pendiente' => 0.0, 'registros' => 0];
        }
        [$w, $wp] = self::whereMovimientoEnEntidad($pdo, 'm', $entidadId);
        if ($torneoId > 0) {
            $w .= ' AND m.torneo_id = ?';
            $wp[] = $torneoId;
        }
        $sql = "SELECT 
            COALESCE(SUM(CASE WHEN m.estatus = " . self::MOV_ESTATUS_PAGADO . " THEN ($montoSql) ELSE 0 END), 0) AS recaudado,
            COALESCE(SUM(CASE WHEN m.estatus <> " . self::MOV_ESTATUS_PAGADO . " OR m.estatus IS NULL THEN ($montoSql) ELSE 0 END), 0) AS pendiente,
            COUNT(*) AS registros
            FROM " . self::MOV_TABLA . " m
            WHERE ($montoSql) > 0 AND $w";
        $st = $pdo->prepare($sql);
        $st->execute($wp);
        $row = $st->fetch(PDO::FETCH_ASSOC) ?: [];

        return [
            'recaudado' => (float) ($row['recaudado'] ?? 0),
            'pendiente' => (float) ($row['pendiente'] ?? 0),
            'registros' => (int) ($row['registros'] ?? 0),
        ];
    }

    /**
     * Inscripciones de la asociación en un torneo (tabla inscritos).
     *
     * @return array{
     *   total: int,
     *   confirmados: int,
     *   pendientes: int,
     *   recaudado: float,
     *   pendiente_monto: float,
     *   costo_unitario: float
     * }
     */
    public static function resumenInscripcionesTorneoAsociacion(
        PDO $pdo,
        int $torneoId,
        int $entidadId,
        int $clubId = 0,
        bool $soloPagosVerificadosFvd = false
    ): array {
        $vacío = [
            'total' => 0,
            'confirmados' => 0,
            'pendientes' => 0,
            'recaudado' => 0.0,
            'pendiente_monto' => 0.0,
            'costo_unitario' => 0.0,
        ];
        if ($torneoId <= 0 || $entidadId <= 0) {
            return $vacío;
        }
        $stT = $pdo->prepare('SELECT costo FROM tournaments WHERE id = ? LIMIT 1');
        $stT->execute([$torneoId]);
        $costo = (float) ($stT->fetchColumn() ?: 0);
        [$wInsc, $pInsc] = self::whereInscritoEnEntidad($pdo, 'i', $entidadId);
        if ($clubId > 0) {
            $wInsc = '(' . $wInsc . ' OR i.id_club = ?)';
            $pInsc[] = $clubId;
        }
        if ($soloPagosVerificadosFvd) {
            $paid = self::sqlInscripcionPagoVerificadoFvd('i');
        } else {
            $paid = '(' . InscritosHelper::sqlWhereSoloConfirmadoConAlias('i')
                . " OR EXISTS (SELECT 1 FROM reportes_pago_usuarios r WHERE r.inscrito_id = i.id AND r.estatus = 'confirmado'))";
        }
        $sql = "SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN ($paid) THEN 1 ELSE 0 END) AS confirmados,
            SUM(CASE WHEN NOT ($paid) AND " . InscritosHelper::sqlWhereActivoConAlias('i') . ' THEN 1 ELSE 0 END) AS pendientes
            FROM inscritos i
            WHERE i.torneo_id = ? AND ' . $wInsc;
        $st = $pdo->prepare($sql);
        $st->execute(array_merge([$torneoId], $pInsc));
        $row = $st->fetch(PDO::FETCH_ASSOC) ?: [];
        $total = (int) ($row['total'] ?? 0);
        $confirmados = (int) ($row['confirmados'] ?? 0);
        $pendientes = (int) ($row['pendientes'] ?? 0);

        return [
            'total' => $total,
            'confirmados' => $confirmados,
            'pendientes' => $pendientes,
            'recaudado' => $confirmados * $costo,
            'pendiente_monto' => $pendientes * $costo,
            'costo_unitario' => $costo,
        ];
    }

    /**
     * Detalle de inscripciones de la asociación en un torneo (estado de cuenta).
     *
     * @return list<array{fecha:string,atleta_club:string,concepto:string,monto:float,estatus:string}>
     */
    public static function historialInscripcionesTorneoAsociacion(
        PDO $pdo,
        int $torneoId,
        int $entidadId,
        int $clubId = 0,
        int $limite = 200,
        bool $soloPagosVerificadosFvd = false
    ): array {
        if ($torneoId <= 0 || $entidadId <= 0) {
            return [];
        }
        $limite = max(20, min(500, $limite));
        $stT = $pdo->prepare('SELECT nombre, costo FROM tournaments WHERE id = ? LIMIT 1');
        $stT->execute([$torneoId]);
        $tor = $stT->fetch(PDO::FETCH_ASSOC) ?: [];
        $costo = (float) ($tor['costo'] ?? 0);
        $torNombre = trim((string) ($tor['nombre'] ?? 'Torneo'));
        [$wInsc, $pInsc] = self::whereInscritoEnEntidad($pdo, 'i', $entidadId);
        if ($clubId > 0) {
            $wInsc = '(' . $wInsc . ' OR i.id_club = ?)';
            $pInsc[] = $clubId;
        }
        if ($soloPagosVerificadosFvd) {
            $paid = self::sqlInscripcionPagoVerificadoFvd('i');
        } else {
            $paid = '(' . InscritosHelper::sqlWhereSoloConfirmadoConAlias('i')
                . " OR EXISTS (SELECT 1 FROM reportes_pago_usuarios r WHERE r.inscrito_id = i.id AND r.estatus = 'confirmado'))";
        }
        $sql = "SELECT i.id, i.fecha_inscripcion, i.estatus,
                       COALESCE(u.nombre, u.cedula, '') AS atleta,
                       COALESCE(c.nombre, '') AS club_nombre,
                       ($paid) AS pagado
                FROM inscritos i
                LEFT JOIN usuarios u ON u.id = i.id_usuario
                LEFT JOIN clubes c ON c.id = i.id_club
                WHERE i.torneo_id = ? AND $wInsc
                ORDER BY COALESCE(i.fecha_inscripcion, CAST(i.id AS CHAR)) DESC, i.id DESC
                LIMIT " . (int) $limite;
        $st = $pdo->prepare($sql);
        $st->execute(array_merge([$torneoId], $pInsc));
        $rows = [];
        while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
            $pagado = !empty($r['pagado']);
            $fecha = $r['fecha_inscripcion'] ?? '';
            $rows[] = [
                'fecha' => self::fmtFecha((string) $fecha),
                'atleta_club' => self::fmtAtletaClub((string) ($r['atleta'] ?? ''), (string) ($r['club_nombre'] ?? '')),
                'concepto' => 'Inscripción · ' . $torNombre,
                'monto' => $costo,
                'estatus' => $pagado ? 'Pagado' : 'Pendiente',
            ];
        }

        return $rows;
    }

    /**
     * Inscripciones a torneos de la organización FVD: costo por fila inscritos.
     *
     * @return array{recaudado: float, pendiente: float, inscripciones: int}
     */
    public static function totalesInscripcionesTorneoFvd(PDO $pdo, int $entidadId, int $organizacionFvdId): array
    {
        if ($entidadId <= 0 || $organizacionFvdId <= 0) {
            return ['recaudado' => 0.0, 'pendiente' => 0.0, 'inscripciones' => 0];
        }
        [$wInsc, $pInsc] = self::whereInscritoEnEntidad($pdo, 'i', $entidadId);
        [$wTorneo, $pTorneo] = self::torneoFvdScopeSql($pdo, $organizacionFvdId, 't');
        $paid = '(' . InscritosHelper::sqlWhereSoloConfirmadoConAlias('i') . " OR EXISTS (SELECT 1 FROM reportes_pago_usuarios r WHERE r.inscrito_id = i.id AND r.estatus = 'confirmado'))";
        $sql = "SELECT 
            COALESCE(SUM(CASE WHEN ($paid) THEN CAST(t.costo AS DECIMAL(12,2)) ELSE 0 END), 0) AS recaudado,
            COALESCE(SUM(CASE WHEN NOT ($paid) AND " . InscritosHelper::sqlWhereActivoConAlias('i') . " THEN CAST(t.costo AS DECIMAL(12,2)) ELSE 0 END), 0) AS pendiente,
            COUNT(*) AS inscripciones
            FROM inscritos i
            INNER JOIN tournaments t ON t.id = i.torneo_id AND ($wTorneo)
            WHERE $wInsc";
        $st = $pdo->prepare($sql);
        $st->execute(array_merge($pTorneo, $pInsc));
        $row = $st->fetch(PDO::FETCH_ASSOC) ?: [];

        return [
            'recaudado' => (float) ($row['recaudado'] ?? 0),
            'pendiente' => (float) ($row['pendiente'] ?? 0),
            'inscripciones' => (int) ($row['inscripciones'] ?? 0),
        ];
    }

    /**
     * @return list<array{fecha:string,atleta_club:string,concepto:string,monto:float,estatus:string}>
     */
    public static function historialTransacciones(PDO $pdo, int $entidadId, int $organizacionFvdId, int $limite = 400): array
    {
        if ($entidadId <= 0) {
            return [];
        }
        $limite = max(50, min(800, $limite));
        $rows = [];

        if (self::tablaExiste($pdo, self::MOV_TABLA)) {
            $clubColMov = self::movimientoClubColumn($pdo);
            [$wM, $pM] = self::whereMovimientoEnEntidad($pdo, 'm', $entidadId);
            $joinClub = $clubColMov !== null
                ? 'LEFT JOIN clubes c ON c.id = m.' . $clubColMov
                : 'LEFT JOIN clubes c ON 1=0';
            $sqlM = "
                SELECT m.created_at AS fecha,
                       COALESCE(u.nombre, m.cedula) AS atleta,
                       COALESCE(c.nombre, '') AS club_nombre,
                       (m.afiliacion + m.anualidad + m.traspaso + m.carnet + m.inscripcion) AS monto,
                       m.afiliacion, m.anualidad, m.traspaso, m.carnet, m.inscripcion,
                       m.estatus AS mov_estatus
                FROM " . self::MOV_TABLA . " m
                LEFT JOIN usuarios u ON u.id = m.id_usuario
                {$joinClub}
                WHERE $wM
                  AND (m.afiliacion > 0 OR m.anualidad > 0 OR m.traspaso > 0 OR m.carnet > 0 OR m.inscripcion > 0)
            ";
            $st = $pdo->prepare($sqlM);
            $st->execute($pM);
            while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
                $concepto = self::etiquetarConceptoMovimiento($r);
                $monto = (float) ($r['monto'] ?? 0);
                if ($monto <= 0) {
                    continue;
                }
                $est = ((int) ($r['mov_estatus'] ?? 0)) === self::MOV_ESTATUS_PAGADO ? 'Pagado' : 'Pendiente';
                $rows[] = [
                    'fecha' => self::fmtFecha($r['fecha'] ?? ''),
                    'atleta_club' => self::fmtAtletaClub($r['atleta'] ?? '', $r['club_nombre'] ?? ''),
                    'concepto' => $concepto,
                    'monto' => $monto,
                    'estatus' => $est,
                    '_ts' => strtotime((string) ($r['fecha'] ?? '')) ?: 0,
                ];
            }
        }

        if (self::tablaExiste($pdo, 'reportes_pago_usuarios') && $organizacionFvdId > 0) {
            [$wInsc, $pInsc] = self::whereInscritoEnEntidad($pdo, 'i', $entidadId);
            [$wTorneo, $pTorneo] = self::torneoFvdScopeSql($pdo, $organizacionFvdId, 't');
            $sqlR = "
                SELECT COALESCE(r.created_at, TIMESTAMP(r.fecha, r.hora), TIMESTAMP(r.fecha, '00:00:00')) AS fecha,
                       COALESCE(u.nombre, u.cedula) AS atleta,
                       COALESCE(c.nombre, '') AS club_nombre,
                       CAST(r.monto AS DECIMAL(12,2)) AS monto,
                       r.estatus AS rep_estatus
                FROM reportes_pago_usuarios r
                INNER JOIN inscritos i ON i.id = r.inscrito_id
                INNER JOIN usuarios u ON u.id = i.id_usuario
                LEFT JOIN clubes c ON c.id = i.id_club
                INNER JOIN tournaments t ON t.id = i.torneo_id AND ($wTorneo)
                WHERE $wInsc
            ";
            $st = $pdo->prepare($sqlR);
            $st->execute(array_merge($pTorneo, $pInsc));
            while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
                $estRaw = (string) ($r['rep_estatus'] ?? 'pendiente');
                $est = $estRaw === 'confirmado' ? 'Pagado' : ($estRaw === 'rechazado' ? 'Rechazado' : 'Pendiente');
                $rows[] = [
                    'fecha' => self::fmtFecha($r['fecha'] ?? ''),
                    'atleta_club' => self::fmtAtletaClub($r['atleta'] ?? '', $r['club_nombre'] ?? ''),
                    'concepto' => 'Inscripción (reporte de pago)',
                    'monto' => (float) ($r['monto'] ?? 0),
                    'estatus' => $est,
                    '_ts' => strtotime((string) ($r['fecha'] ?? '')) ?: 0,
                ];
            }
        }

        usort($rows, static function (array $a, array $b): int {
            return ($b['_ts'] <=> $a['_ts']) ?: strcmp($b['fecha'], $a['fecha']);
        });
        $rows = array_slice($rows, 0, $limite);
        foreach ($rows as &$r) {
            unset($r['_ts']);
        }
        unset($r);

        return $rows;
    }

    /**
     * Detalle de movimientos por concepto (afiliacion, traspaso, carnet, inscripcion_mov).
     *
     * @return list<array{fecha:string,atleta_club:string,concepto:string,monto:float,estatus:string}>
     */
    public static function historialMovimientoPorConcepto(
        PDO $pdo,
        int $entidadId,
        string $concepto,
        int $torneoId = 0,
        int $limite = 400
    ): array {
        if ($entidadId <= 0 || !self::tablaExiste($pdo, self::MOV_TABLA)) {
            return [];
        }
        $concepto = strtolower(trim($concepto));
        if ($concepto === 'afiliacion') {
            $montoSql = 'm.afiliacion';
        } elseif ($concepto === 'anualidad') {
            $montoSql = 'm.anualidad';
        } elseif ($concepto === 'traspaso') {
            $montoSql = 'm.traspaso';
        } elseif ($concepto === 'carnet') {
            $montoSql = 'm.carnet';
        } elseif ($concepto === 'inscripcion_mov') {
            $montoSql = 'm.inscripcion';
        } else {
            $montoSql = '';
        }
        if ($montoSql === '') {
            return [];
        }
        $limite = max(20, min(800, $limite));
        $clubColMov = self::movimientoClubColumn($pdo);
        [$wM, $pM] = self::whereMovimientoEnEntidad($pdo, 'm', $entidadId);
        if ($torneoId > 0) {
            $wM .= ' AND m.torneo_id = ?';
            $pM[] = $torneoId;
        }
        $joinClub = $clubColMov !== null
            ? 'LEFT JOIN clubes c ON c.id = m.' . $clubColMov
            : 'LEFT JOIN clubes c ON 1=0';
        $sqlM = "
            SELECT m.created_at AS fecha,
                   COALESCE(u.nombre, m.cedula) AS atleta,
                   COALESCE(c.nombre, '') AS club_nombre,
                   ($montoSql) AS monto,
                   m.afiliacion, m.anualidad, m.traspaso, m.carnet, m.inscripcion,
                   m.estatus AS mov_estatus
            FROM " . self::MOV_TABLA . " m
            LEFT JOIN usuarios u ON u.id = m.id_usuario
            {$joinClub}
            WHERE $wM AND ($montoSql) > 0
            ORDER BY COALESCE(m.created_at, FROM_UNIXTIME(0)) DESC, m.id DESC
            LIMIT " . (int) $limite;
        $st = $pdo->prepare($sqlM);
        $st->execute($pM);
        $rows = [];
        while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
            $monto = (float) ($r['monto'] ?? 0);
            if ($monto <= 0) {
                continue;
            }
            $est = ((int) ($r['mov_estatus'] ?? 0)) === self::MOV_ESTATUS_PAGADO ? 'Pagado' : 'Pendiente';
            $rows[] = [
                'fecha' => self::fmtFecha($r['fecha'] ?? ''),
                'atleta_club' => self::fmtAtletaClub($r['atleta'] ?? '', $r['club_nombre'] ?? ''),
                'concepto' => self::etiquetarConceptoMovimiento($r),
                'monto' => $monto,
                'estatus' => $est,
            ];
        }

        return $rows;
    }

    /**
     * Reportes de pago de inscripciones (tabla reportes_pago_usuarios) del torneo para la asociación.
     *
     * @return list<array{fecha:string,atleta_club:string,concepto:string,monto:float,estatus:string}>
     */
    public static function historialReportesPagoTorneoAsociacion(
        PDO $pdo,
        int $torneoId,
        int $entidadId,
        int $clubId = 0,
        int $limite = 400
    ): array {
        if ($torneoId <= 0 || $entidadId <= 0 || !self::tablaExiste($pdo, 'reportes_pago_usuarios')) {
            return [];
        }
        $limite = max(20, min(500, $limite));
        [$wInsc, $pInsc] = self::whereInscritoEnEntidad($pdo, 'i', $entidadId);
        if ($clubId > 0) {
            $wInsc = '(' . $wInsc . ' OR i.id_club = ?)';
            $pInsc[] = $clubId;
        }
        $sql = "SELECT COALESCE(r.created_at, TIMESTAMP(r.fecha, r.hora), TIMESTAMP(r.fecha, '00:00:00')) AS fecha,
                       COALESCE(u.nombre, u.cedula, '') AS atleta,
                       COALESCE(c.nombre, '') AS club_nombre,
                       CAST(r.monto AS DECIMAL(12,2)) AS monto,
                       r.estatus AS rep_estatus,
                       t.nombre AS torneo_nombre
                FROM reportes_pago_usuarios r
                INNER JOIN inscritos i ON i.id = r.inscrito_id
                INNER JOIN tournaments t ON t.id = i.torneo_id
                LEFT JOIN usuarios u ON u.id = i.id_usuario
                LEFT JOIN clubes c ON c.id = i.id_club
                WHERE i.torneo_id = ? AND $wInsc
                ORDER BY fecha DESC, r.id DESC
                LIMIT " . (int) $limite;
        $st = $pdo->prepare($sql);
        $st->execute(array_merge([$torneoId], $pInsc));
        $rows = [];
        while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
            $estRaw = (string) ($r['rep_estatus'] ?? 'pendiente');
            $est = $estRaw === 'confirmado' ? 'Pagado' : ($estRaw === 'rechazado' ? 'Rechazado' : 'Pendiente');
            $torNombre = trim((string) ($r['torneo_nombre'] ?? 'Torneo'));
            $rows[] = [
                'fecha' => self::fmtFecha((string) ($r['fecha'] ?? '')),
                'atleta_club' => self::fmtAtletaClub((string) ($r['atleta'] ?? ''), (string) ($r['club_nombre'] ?? '')),
                'concepto' => 'Reporte de pago · ' . $torNombre,
                'monto' => (float) ($r['monto'] ?? 0),
                'estatus' => $est,
            ];
        }

        return $rows;
    }

    public static function formatearImporte(float $monto): string
    {
        return self::MONEDA_SIMBOLO . number_format($monto, 2, ',', '.');
    }

    /**
     * Resumen por entidad (asociación) con actividad en un torneo: movimiento_torneo e inscripciones.
     *
     * @return list<array{
     *   entidad_id: int,
     *   entidad_nombre: string,
     *   movimientos: int,
     *   recaudado: float,
     *   pendiente: float,
     *   inscripciones: int,
     *   inscr_recaudado: float,
     *   inscr_pendiente: float
     * }>
     */
    public static function listarResumenEntidadesPorTorneo(PDO $pdo, int $torneoId): array
    {
        if ($torneoId <= 0) {
            return [];
        }

        $porEntidad = [];

        $upsert = static function (int $eid, string $nombre) use (&$porEntidad): void {
            if ($eid <= 0) {
                return;
            }
            if (!isset($porEntidad[$eid])) {
                $porEntidad[$eid] = [
                    'entidad_id' => $eid,
                    'entidad_nombre' => $nombre,
                    'movimientos' => 0,
                    'recaudado' => 0.0,
                    'pendiente' => 0.0,
                    'inscripciones' => 0,
                    'inscr_recaudado' => 0.0,
                    'inscr_pendiente' => 0.0,
                ];
            } elseif ($nombre !== '' && ($porEntidad[$eid]['entidad_nombre'] ?? '') === '') {
                $porEntidad[$eid]['entidad_nombre'] = $nombre;
            }
        };

        if (self::tablaExiste($pdo, self::MOV_TABLA)) {
            $clubCol = self::movimientoClubColumn($pdo);
            if ($clubCol !== null) {
                $montoExpr = '(COALESCE(m.afiliacion, 0) + COALESCE(m.anualidad, 0) + COALESCE(m.traspaso, 0)'
                    . ' + COALESCE(m.carnet, 0) + COALESCE(m.inscripcion, 0))';
                $sql = 'SELECT e.id AS entidad_id, e.nombre AS entidad_nombre,
                    COUNT(m.id) AS movimientos,
                    COALESCE(SUM(CASE WHEN m.estatus = ' . self::MOV_ESTATUS_PAGADO . " THEN {$montoExpr} ELSE 0 END), 0) AS recaudado,
                    COALESCE(SUM(CASE WHEN m.estatus <> " . self::MOV_ESTATUS_PAGADO . " OR m.estatus IS NULL THEN {$montoExpr} ELSE 0 END), 0) AS pendiente
                    FROM " . self::MOV_TABLA . ' m
                    LEFT JOIN clubes c ON c.id = m.' . $clubCol . ' AND c.estatus = 1
                    LEFT JOIN usuarios u ON u.id = m.id_usuario
                    INNER JOIN entidad e ON e.id = COALESCE(NULLIF(c.entidad, 0), NULLIF(u.entidad, 0))
                    WHERE m.torneo_id = ? AND ' . $montoExpr . ' > 0
                    GROUP BY e.id, e.nombre
                    ORDER BY e.nombre ASC';
                $st = $pdo->prepare($sql);
                $st->execute([$torneoId]);
                foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                    $eid = (int) ($row['entidad_id'] ?? 0);
                    $upsert($eid, trim((string) ($row['entidad_nombre'] ?? '')));
                    $porEntidad[$eid]['movimientos'] = (int) ($row['movimientos'] ?? 0);
                    $porEntidad[$eid]['recaudado'] = (float) ($row['recaudado'] ?? 0);
                    $porEntidad[$eid]['pendiente'] = (float) ($row['pendiente'] ?? 0);
                }
            }
        }

        $stT = $pdo->prepare('SELECT costo FROM tournaments WHERE id = ? LIMIT 1');
        $stT->execute([$torneoId]);
        $costoTorneo = (float) ($stT->fetchColumn() ?: 0);

        if (self::tablaExiste($pdo, 'inscritos')) {
            $entCol = self::inscritosTieneEntidadId($pdo) ? 'COALESCE(NULLIF(i.entidad_id, 0), NULLIF(u.entidad, 0), NULLIF(c.entidad, 0))' : 'COALESCE(NULLIF(u.entidad, 0), NULLIF(c.entidad, 0))';
            $paid = '(' . InscritosHelper::sqlWhereSoloConfirmadoConAlias('i')
                . " OR EXISTS (SELECT 1 FROM reportes_pago_usuarios r WHERE r.inscrito_id = i.id AND r.estatus = 'confirmado'))";
            $activo = InscritosHelper::sqlWhereActivoConAlias('i');
            $sqlInsc = "SELECT e.id AS entidad_id, e.nombre AS entidad_nombre,
                COUNT(*) AS inscripciones,
                SUM(CASE WHEN ({$paid}) THEN 1 ELSE 0 END) AS confirmados,
                SUM(CASE WHEN NOT ({$paid}) AND {$activo} THEN 1 ELSE 0 END) AS pendientes
                FROM inscritos i
                LEFT JOIN usuarios u ON u.id = i.id_usuario
                LEFT JOIN clubes c ON c.id = u.club_id AND c.estatus = 1
                INNER JOIN entidad e ON e.id = {$entCol}
                WHERE i.torneo_id = ? AND {$entCol} > 0
                GROUP BY e.id, e.nombre
                ORDER BY e.nombre ASC";
            $stInsc = $pdo->prepare($sqlInsc);
            $stInsc->execute([$torneoId]);
            foreach ($stInsc->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $eid = (int) ($row['entidad_id'] ?? 0);
                $confirmados = (int) ($row['confirmados'] ?? 0);
                $pendientes = (int) ($row['pendientes'] ?? 0);
                $upsert($eid, trim((string) ($row['entidad_nombre'] ?? '')));
                $porEntidad[$eid]['inscripciones'] = (int) ($row['inscripciones'] ?? 0);
                $porEntidad[$eid]['inscr_recaudado'] = $confirmados * $costoTorneo;
                $porEntidad[$eid]['inscr_pendiente'] = $pendientes * $costoTorneo;
            }
        }

        $lista = array_values($porEntidad);
        usort($lista, static fn (array $a, array $b): int => strcasecmp(
            (string) ($a['entidad_nombre'] ?? ''),
            (string) ($b['entidad_nombre'] ?? '')
        ));

        return $lista;
    }

    /**
     * @return list<array{id:int,nombre:string}>
     */
    public static function listarEntidadesConClubes(PDO $pdo): array
    {
        $st = $pdo->query("
            SELECT DISTINCT e.id, e.nombre
            FROM entidad e
            INNER JOIN clubes c ON c.entidad = e.id AND c.estatus = 1
            ORDER BY e.nombre ASC
        ");
        $rows = $st ? ($st->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
        if ($rows !== []) {
            return $rows;
        }
        $st2 = $pdo->query('SELECT id, nombre FROM entidad ORDER BY nombre ASC');

        return $st2 ? ($st2->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
    }

    public static function entidadExiste(PDO $pdo, int $id): bool
    {
        if ($id <= 0) {
            return false;
        }
        $st = $pdo->prepare('SELECT 1 FROM entidad WHERE id = ? LIMIT 1');
        $st->execute([$id]);

        return (bool) $st->fetchColumn();
    }

    public static function formatearFechaHumana(string $raw): string
    {
        return self::fmtFecha($raw);
    }

    private static function fmtFecha(string $raw): string
    {
        $raw = trim($raw);
        if ($raw === '') {
            return '';
        }
        $ts = strtotime($raw);

        return $ts ? date('d/m/Y H:i', $ts) : $raw;
    }

    private static function fmtAtletaClub(string $atleta, string $club): string
    {
        $atleta = trim($atleta);
        $club = trim($club);
        if ($club !== '') {
            return $atleta !== '' ? ($atleta . ' · ' . $club) : $club;
        }

        return $atleta !== '' ? $atleta : '—';
    }

    /**
     * @param array<string,mixed> $r fila movimiento_torneo
     */
    private static function etiquetarConceptoMovimiento(array $r): string
    {
        $parts = [];
        if ((int) ($r['afiliacion'] ?? 0) > 0) {
            $parts[] = 'Afiliación';
        }
        if ((int) ($r['anualidad'] ?? 0) > 0) {
            $parts[] = 'Anualidad';
        }
        if ((int) ($r['traspaso'] ?? 0) > 0) {
            $parts[] = 'Traspaso';
        }
        if ((int) ($r['carnet'] ?? 0) > 0) {
            $parts[] = 'Carnet';
        }
        if ((int) ($r['inscripcion'] ?? 0) > 0) {
            $parts[] = 'Inscripción (mov.)';
        }

        return $parts !== [] ? implode(' + ', $parts) : 'Movimiento';
    }
}
