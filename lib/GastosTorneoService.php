<?php

declare(strict_types=1);

require_once __DIR__ . '/FinanzasAsociacionData.php';
require_once __DIR__ . '/InscritosHelper.php';
require_once __DIR__ . '/ReportePagoAsociacionService.php';

/**
 * Egresos operativos del torneo (registro manual) e ingresos automáticos (sistema).
 */
final class GastosTorneoService
{
    public const TABLA = 'gastos_torneo';
    public const TIPO_EGRESO = 'egreso';

    /** @var array<string, string> */
    public const CATEGORIAS_EGRESO = [
        'sede' => 'Sede / alquiler',
        'arbitraje' => 'Arbitraje / mesas',
        'premios' => 'Premios / trofeos',
        'logistica' => 'Logística',
        'alimentacion' => 'Alimentación',
        'transporte' => 'Transporte',
        'material' => 'Material / insumos',
        'otros' => 'Otros egresos',
    ];

    /** @deprecated use CATEGORIAS_EGRESO */
    public const CATEGORIAS = self::CATEGORIAS_EGRESO;

    public static function tablaDisponible(PDO $pdo): bool
    {
        return FinanzasAsociacionData::tablaExiste($pdo, self::TABLA);
    }

    public static function columnaTipoDisponible(PDO $pdo): bool
    {
        if (!self::tablaDisponible($pdo)) {
            return false;
        }
        $st = $pdo->query('SHOW COLUMNS FROM ' . self::TABLA . " LIKE 'tipo'");

        return $st && (bool) $st->fetch(PDO::FETCH_ASSOC);
    }

    /**
     * @return list<array{id: int, nombre: string, fechator: string}>
     */
    public static function listarTorneosActivos(PDO $pdo, int $limite = 120): array
    {
        try {
            $hasFin = (bool) $pdo->query("SHOW COLUMNS FROM tournaments LIKE 'finalizado'")->fetch(PDO::FETCH_ASSOC);
            $whereFin = $hasFin ? 'COALESCE(t.finalizado, 0) = 0 AND ' : '';
            $limite = max(1, min(200, $limite));
            $st = $pdo->prepare(
                "SELECT t.id, t.nombre, t.fechator
                 FROM tournaments t
                 WHERE {$whereFin} t.estatus = 1
                 ORDER BY t.fechator DESC, t.id DESC
                 LIMIT {$limite}"
            );
            $st->execute();

            return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            return [];
        }
    }

    /**
     * @return array{nombre: string, fechator: string}|null
     */
    public static function metaTorneo(PDO $pdo, int $torneoId): ?array
    {
        if ($torneoId <= 0) {
            return null;
        }
        $st = $pdo->prepare('SELECT nombre, fechator FROM tournaments WHERE id = ? LIMIT 1');
        $st->execute([$torneoId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return null;
        }

        return [
            'nombre' => trim((string) ($row['nombre'] ?? '')),
            'fechator' => trim((string) ($row['fechator'] ?? '')),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function listarEgresosPorTorneo(PDO $pdo, int $torneoId, int $limite = 500): array
    {
        if (!self::tablaDisponible($pdo) || $torneoId <= 0) {
            return [];
        }
        $limite = max(1, min(500, $limite));
        $hasTipo = self::columnaTipoDisponible($pdo);
        $tipoFilter = $hasTipo ? " AND g.tipo = '" . self::TIPO_EGRESO . "'" : '';
        $st = $pdo->prepare(
            'SELECT g.*, u.username AS registrado_username
             FROM ' . self::TABLA . ' g
             LEFT JOIN usuarios u ON u.id = g.registrado_por
             WHERE g.torneo_id = ?' . $tipoFilter . '
             ORDER BY g.fecha DESC, g.id DESC
             LIMIT ' . $limite
        );
        $st->execute([$torneoId]);

        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * @return array{ok: bool, message: string, id?: int}
     */
    public static function registrarEgreso(PDO $pdo, array $datos, int $userId): array
    {
        $datos['tipo'] = self::TIPO_EGRESO;

        return self::registrar($pdo, $datos, $userId);
    }

    /**
     * @return array{ok: bool, message: string, id?: int}
     */
    public static function registrar(PDO $pdo, array $datos, int $userId): array
    {
        if (!self::tablaDisponible($pdo)) {
            return ['ok' => false, 'message' => 'Ejecute sql/create_gastos_torneo.sql en la base de datos.'];
        }

        $torneoId = (int) ($datos['torneo_id'] ?? 0);
        $tipo = self::TIPO_EGRESO;
        $fecha = trim((string) ($datos['fecha'] ?? ''));
        $categoria = trim((string) ($datos['categoria'] ?? ''));
        $concepto = trim((string) ($datos['concepto'] ?? ''));
        $proveedor = trim((string) ($datos['proveedor'] ?? ''));
        $monto = (float) ($datos['monto'] ?? 0);
        $notas = trim((string) ($datos['notas'] ?? ''));

        if ($torneoId <= 0) {
            return ['ok' => false, 'message' => 'Indique el torneo.'];
        }
        if ($fecha === '') {
            return ['ok' => false, 'message' => 'Indique la fecha del gasto.'];
        }
        if ($concepto === '') {
            return ['ok' => false, 'message' => 'Indique el concepto.'];
        }
        if ($monto <= 0) {
            return ['ok' => false, 'message' => 'El monto debe ser mayor a cero.'];
        }
        if (!isset(self::CATEGORIAS_EGRESO[$categoria])) {
            $categoria = 'otros';
        }

        if (self::metaTorneo($pdo, $torneoId) === null) {
            return ['ok' => false, 'message' => 'Torneo no encontrado.'];
        }

        $moneda = FinanzasAsociacionData::MONEDA_REFERENCIA;
        $hasTipo = self::columnaTipoDisponible($pdo);
        if ($hasTipo) {
            $st = $pdo->prepare(
                'INSERT INTO ' . self::TABLA . '
                 (torneo_id, tipo, fecha, categoria, concepto, proveedor, monto, moneda, notas, registrado_por)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $st->execute([
                $torneoId,
                $tipo,
                $fecha,
                $categoria,
                $concepto,
                $proveedor !== '' ? $proveedor : null,
                round($monto, 2),
                $moneda,
                $notas !== '' ? $notas : null,
                $userId > 0 ? $userId : null,
            ]);
        } else {
            $st = $pdo->prepare(
                'INSERT INTO ' . self::TABLA . '
                 (torneo_id, fecha, categoria, concepto, proveedor, monto, moneda, notas, registrado_por)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $st->execute([
                $torneoId,
                $fecha,
                $categoria,
                $concepto,
                $proveedor !== '' ? $proveedor : null,
                round($monto, 2),
                $moneda,
                $notas !== '' ? $notas : null,
                $userId > 0 ? $userId : null,
            ]);
        }

        return ['ok' => true, 'message' => 'Gasto registrado.', 'id' => (int) $pdo->lastInsertId()];
    }

    /**
     * @return array{ok: bool, message: string}
     */
    public static function eliminarEgreso(PDO $pdo, int $movimientoId, int $torneoId): array
    {
        if (!self::tablaDisponible($pdo) || $movimientoId <= 0 || $torneoId <= 0) {
            return ['ok' => false, 'message' => 'No se pudo eliminar el gasto.'];
        }
        if (self::columnaTipoDisponible($pdo)) {
            $st = $pdo->prepare(
                'DELETE FROM ' . self::TABLA . ' WHERE id = ? AND torneo_id = ? AND tipo = ? LIMIT 1'
            );
            $st->execute([$movimientoId, $torneoId, self::TIPO_EGRESO]);
        } else {
            $st = $pdo->prepare('DELETE FROM ' . self::TABLA . ' WHERE id = ? AND torneo_id = ? LIMIT 1');
            $st->execute([$movimientoId, $torneoId]);
        }
        if ($st->rowCount() < 1) {
            return ['ok' => false, 'message' => 'Gasto no encontrado.'];
        }

        return ['ok' => true, 'message' => 'Gasto eliminado.'];
    }

    /**
     * @return array{ok: bool, message: string}
     */
    public static function actualizarEgreso(PDO $pdo, int $movimientoId, array $datos, int $userId): array
    {
        if (!self::tablaDisponible($pdo) || $movimientoId <= 0) {
            return ['ok' => false, 'message' => 'No se pudo actualizar el gasto.'];
        }

        $torneoId = (int) ($datos['torneo_id'] ?? 0);
        $fecha = trim((string) ($datos['fecha'] ?? ''));
        $categoria = trim((string) ($datos['categoria'] ?? ''));
        $concepto = trim((string) ($datos['concepto'] ?? ''));
        $proveedor = trim((string) ($datos['proveedor'] ?? ''));
        $monto = (float) ($datos['monto'] ?? 0);
        $notas = trim((string) ($datos['notas'] ?? ''));

        if ($torneoId <= 0) {
            return ['ok' => false, 'message' => 'Indique el torneo.'];
        }
        if ($fecha === '') {
            return ['ok' => false, 'message' => 'Indique la fecha del gasto.'];
        }
        if ($concepto === '') {
            return ['ok' => false, 'message' => 'Indique el concepto.'];
        }
        if ($monto <= 0) {
            return ['ok' => false, 'message' => 'El monto debe ser mayor a cero.'];
        }
        if (!isset(self::CATEGORIAS_EGRESO[$categoria])) {
            $categoria = 'otros';
        }

        $tipoFilter = self::columnaTipoDisponible($pdo);
        if ($tipoFilter) {
            $stCheck = $pdo->prepare(
                'SELECT id FROM ' . self::TABLA . ' WHERE id = ? AND torneo_id = ? AND tipo = ? LIMIT 1'
            );
            $stCheck->execute([$movimientoId, $torneoId, self::TIPO_EGRESO]);
        } else {
            $stCheck = $pdo->prepare(
                'SELECT id FROM ' . self::TABLA . ' WHERE id = ? AND torneo_id = ? LIMIT 1'
            );
            $stCheck->execute([$movimientoId, $torneoId]);
        }
        if (!$stCheck->fetch(PDO::FETCH_ASSOC)) {
            return ['ok' => false, 'message' => 'Gasto no encontrado.'];
        }

        if ($tipoFilter) {
            $st = $pdo->prepare(
                'UPDATE ' . self::TABLA . '
                 SET fecha = ?, categoria = ?, concepto = ?, proveedor = ?, monto = ?, notas = ?
                 WHERE id = ? AND torneo_id = ? AND tipo = ?
                 LIMIT 1'
            );
            $st->execute([
                $fecha,
                $categoria,
                $concepto,
                $proveedor !== '' ? $proveedor : null,
                round($monto, 2),
                $notas !== '' ? $notas : null,
                $movimientoId,
                $torneoId,
                self::TIPO_EGRESO,
            ]);
        } else {
            $st = $pdo->prepare(
                'UPDATE ' . self::TABLA . '
                 SET fecha = ?, categoria = ?, concepto = ?, proveedor = ?, monto = ?, notas = ?
                 WHERE id = ? AND torneo_id = ?
                 LIMIT 1'
            );
            $st->execute([
                $fecha,
                $categoria,
                $concepto,
                $proveedor !== '' ? $proveedor : null,
                round($monto, 2),
                $notas !== '' ? $notas : null,
                $movimientoId,
                $torneoId,
            ]);
        }

        return ['ok' => true, 'message' => 'Gasto actualizado.'];
    }

    public static function totalEgresosTorneo(PDO $pdo, int $torneoId): float
    {
        if (!self::tablaDisponible($pdo) || $torneoId <= 0) {
            return 0.0;
        }
        if (self::columnaTipoDisponible($pdo)) {
            $st = $pdo->prepare(
                'SELECT COALESCE(SUM(monto), 0) FROM ' . self::TABLA . ' WHERE torneo_id = ? AND tipo = ?'
            );
            $st->execute([$torneoId, self::TIPO_EGRESO]);

            return (float) $st->fetchColumn();
        }
        $st = $pdo->prepare('SELECT COALESCE(SUM(monto), 0) FROM ' . self::TABLA . ' WHERE torneo_id = ?');
        $st->execute([$torneoId]);

        return (float) $st->fetchColumn();
    }

    /**
     * Líneas de ingreso calculadas automáticamente por el sistema.
     *
     * @return list<array{clave: string, concepto: string, detalle: string, monto: float, cantidad: int|null}>
     */
    public static function lineasIngresosAutomaticos(PDO $pdo, int $torneoId): array
    {
        if ($torneoId <= 0) {
            return [];
        }

        $stT = $pdo->prepare('SELECT costo FROM tournaments WHERE id = ? LIMIT 1');
        $stT->execute([$torneoId]);
        $costo = (float) ($stT->fetchColumn() ?: 0);

        $partSql = InscritosHelper::sqlWhereInscritoConEstadisticasParticipacion('i');
        $stIns = $pdo->prepare(
            "SELECT COUNT(*) AS total,
                    SUM(CASE WHEN ({$partSql}) THEN 1 ELSE 0 END) AS verificadas
             FROM inscritos i
             WHERE i.torneo_id = ?"
        );
        $stIns->execute([$torneoId]);
        $ins = $stIns->fetch(PDO::FETCH_ASSOC) ?: [];
        $verIns = (int) ($ins['verificadas'] ?? 0);
        $totalIns = (int) ($ins['total'] ?? 0);

        $lineas = [];

        $lineas[] = [
            'clave' => 'inscripciones',
            'concepto' => 'Participantes verificados',
            'detalle' => $verIns . ' participante(s) con estadísticas × ' . FinanzasAsociacionData::formatearImporte($costo),
            'monto' => $verIns * $costo,
            'cantidad' => $verIns,
        ];

        if ($totalIns > $verIns) {
            $pend = $totalIns - $verIns;
            $lineas[] = [
                'clave' => 'inscripciones_pend',
                'concepto' => 'Inscritos sin estadísticas de participación',
                'detalle' => $pend . ' inscripción(es) sin ganados/perdidos/efectividad/puntos (no suman al total)',
                'monto' => 0.0,
                'cantidad' => $pend,
            ];
        }

        if (FinanzasAsociacionData::tablaExiste($pdo, 'reportes_pago_usuarios')) {
            $stPu = $pdo->prepare(
                "SELECT COUNT(*) AS n, COALESCE(SUM(monto), 0) AS s
                 FROM reportes_pago_usuarios WHERE torneo_id = ? AND estatus = 'confirmado'"
            );
            $stPu->execute([$torneoId]);
            $pu = $stPu->fetch(PDO::FETCH_ASSOC) ?: [];
            $lineas[] = [
                'clave' => 'pagos_usuarios',
                'concepto' => 'Pagos de usuarios confirmados',
                'detalle' => (int) ($pu['n'] ?? 0) . ' reporte(s) verificados',
                'monto' => (float) ($pu['s'] ?? 0),
                'cantidad' => (int) ($pu['n'] ?? 0),
            ];
        }

        if (ReportePagoAsociacionService::tablaDisponible($pdo)) {
            $stPa = $pdo->prepare(
                'SELECT COUNT(*) AS n, COALESCE(SUM(monto), 0) AS s FROM '
                . ReportePagoAsociacionService::TABLA . " WHERE torneo_id = ? AND estatus = 'confirmado'"
            );
            $stPa->execute([$torneoId]);
            $pa = $stPa->fetch(PDO::FETCH_ASSOC) ?: [];
            $lineas[] = [
                'clave' => 'pagos_asociacion',
                'concepto' => 'Pagos de asociaciones confirmados',
                'detalle' => (int) ($pa['n'] ?? 0) . ' pago(s) verificados',
                'monto' => (float) ($pa['s'] ?? 0),
                'cantidad' => (int) ($pa['n'] ?? 0),
            ];
        }

        if (FinanzasAsociacionData::tablaExiste($pdo, 'movimiento_torneo')) {
            $montoMov = FinanzasAsociacionData::tablaExiste($pdo, 'costos')
                ? self::totalMovimientoTorneoLiquidado($pdo, $torneoId)
                : 0.0;
            if ($montoMov > 0) {
                $lineas[] = [
                    'clave' => 'movimiento_torneo',
                    'concepto' => 'Movimientos administrativos liquidados',
                    'detalle' => 'Afiliaciones, carnets, traspasos e inscripciones en movimiento_torneo',
                    'monto' => $montoMov,
                    'cantidad' => null,
                ];
            }
        }

        return $lineas;
    }

    private static function totalMovimientoTorneoLiquidado(PDO $pdo, int $torneoId): float
    {
        $tarifas = self::tarifasVigentes($pdo);
        if ($tarifas === null) {
            return 0.0;
        }
        $st = $pdo->prepare(
            'SELECT
                COALESCE(SUM(afiliacion), 0) AS af,
                COALESCE(SUM(anualidad), 0) AS an,
                COALESCE(SUM(carnet), 0) AS ca,
                COALESCE(SUM(traspaso), 0) AS tr,
                COALESCE(SUM(inscripcion), 0) AS ins
             FROM movimiento_torneo WHERE torneo_id = ? AND estatus = 1'
        );
        $st->execute([$torneoId]);
        $row = $st->fetch(PDO::FETCH_ASSOC) ?: [];

        return ((int) ($row['af'] ?? 0)) * $tarifas['afiliacion']
            + ((int) ($row['an'] ?? 0)) * $tarifas['anualidad']
            + ((int) ($row['ca'] ?? 0)) * $tarifas['carnets']
            + ((int) ($row['tr'] ?? 0)) * $tarifas['traspasos']
            + ((int) ($row['ins'] ?? 0)) * $tarifas['inscripciones'];
    }

    /**
     * @return array{afiliacion: float, anualidad: float, carnets: float, traspasos: float, inscripciones: float}|null
     */
    private static function tarifasVigentes(PDO $pdo): ?array
    {
        if (!FinanzasAsociacionData::tablaExiste($pdo, 'costos')) {
            return null;
        }
        $st = $pdo->query('SELECT afiliacion, anualidad, carnets, traspasos, inscripciones FROM costos ORDER BY fecha DESC, id DESC LIMIT 1');
        $row = $st ? $st->fetch(PDO::FETCH_ASSOC) : false;
        if (!$row) {
            return null;
        }

        return [
            'afiliacion' => (float) ($row['afiliacion'] ?? 0),
            'anualidad' => (float) ($row['anualidad'] ?? 0),
            'carnets' => (float) ($row['carnets'] ?? 0),
            'traspasos' => (float) ($row['traspasos'] ?? 0),
            'inscripciones' => (float) ($row['inscripciones'] ?? 0),
        ];
    }

    public static function totalIngresosAutomaticos(PDO $pdo, int $torneoId): float
    {
        $total = 0.0;
        foreach (self::lineasIngresosAutomaticos($pdo, $torneoId) as $ln) {
            $total += (float) ($ln['monto'] ?? 0);
        }

        return $total;
    }

    /**
     * @return array{
     *   costo_unitario: float,
     *   inscripciones_total: int,
     *   inscripciones_verificadas: int,
     *   ingreso_inscripciones_verificado: float,
     *   pagos_usuarios_verificados: float,
     *   pagos_asociacion_verificados: float,
     *   ingresos_automaticos: float,
     *   egresos_registrados: float,
     *   resultado_neto: float,
     *   count_egresos: int
     * }
     */
    public static function resumenFinancieroTorneo(PDO $pdo, int $torneoId): array
    {
        $vacío = [
            'costo_unitario' => 0.0,
            'inscripciones_total' => 0,
            'inscripciones_verificadas' => 0,
            'ingreso_inscripciones_verificado' => 0.0,
            'pagos_usuarios_verificados' => 0.0,
            'pagos_asociacion_verificados' => 0.0,
            'ingresos_automaticos' => 0.0,
            'egresos_registrados' => 0.0,
            'resultado_neto' => 0.0,
            'count_egresos' => 0,
        ];
        if ($torneoId <= 0) {
            return $vacío;
        }

        $lineas = self::lineasIngresosAutomaticos($pdo, $torneoId);
        $ingresosAuto = 0.0;
        $ingIns = 0.0;
        $pagosUsu = 0.0;
        $pagosAsoc = 0.0;
        foreach ($lineas as $ln) {
            $ingresosAuto += (float) ($ln['monto'] ?? 0);
            $clave = (string) ($ln['clave'] ?? '');
            if ($clave === 'inscripciones') {
                $ingIns = (float) ($ln['monto'] ?? 0);
            } elseif ($clave === 'pagos_usuarios') {
                $pagosUsu = (float) ($ln['monto'] ?? 0);
            } elseif ($clave === 'pagos_asociacion') {
                $pagosAsoc = (float) ($ln['monto'] ?? 0);
            }
        }

        $stT = $pdo->prepare('SELECT costo FROM tournaments WHERE id = ? LIMIT 1');
        $stT->execute([$torneoId]);
        $costo = (float) ($stT->fetchColumn() ?: 0);

        $partSql = InscritosHelper::sqlWhereInscritoConEstadisticasParticipacion('i');
        $stIns = $pdo->prepare(
            "SELECT COUNT(*) AS total,
                    SUM(CASE WHEN ({$partSql}) THEN 1 ELSE 0 END) AS verificadas
             FROM inscritos i WHERE i.torneo_id = ? AND " . InscritosHelper::sqlWhereActivoConAlias('i')
        );
        $stIns->execute([$torneoId]);
        $ins = $stIns->fetch(PDO::FETCH_ASSOC) ?: [];

        $egresos = self::totalEgresosTorneo($pdo, $torneoId);
        $countEgresos = count(self::listarEgresosPorTorneo($pdo, $torneoId));

        return [
            'costo_unitario' => $costo,
            'inscripciones_total' => (int) ($ins['total'] ?? 0),
            'inscripciones_verificadas' => (int) ($ins['verificadas'] ?? 0),
            'ingreso_inscripciones_verificado' => $ingIns,
            'pagos_usuarios_verificados' => $pagosUsu,
            'pagos_asociacion_verificados' => $pagosAsoc,
            'ingresos_automaticos' => $ingresosAuto,
            'egresos_registrados' => $egresos,
            'resultado_neto' => $ingresosAuto - $egresos,
            'count_egresos' => $countEgresos,
        ];
    }

    public static function labelCategoria(string $key): string
    {
        return self::CATEGORIAS_EGRESO[$key] ?? ucfirst(str_replace('_', ' ', $key));
    }

    /** @deprecated */
    public static function listarPorTorneo(PDO $pdo, int $torneoId, int $limite = 500): array
    {
        return self::listarEgresosPorTorneo($pdo, $torneoId, $limite);
    }

    /** @deprecated */
    public static function totalGastosTorneo(PDO $pdo, int $torneoId): float
    {
        return self::totalEgresosTorneo($pdo, $torneoId);
    }
}
