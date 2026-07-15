<?php

declare(strict_types=1);

namespace V2\Core;

use InvalidArgumentException;
use PDO;
use PDOException;
use RuntimeException;
use Throwable;

/**
 * Módulo financiero v2: estado de cuenta por asociación, egresos y resultado de evento.
 *
 * Tablas: movimiento_torneo, costos, deuda_asociaciones, reportes_pago_asociacion,
 *         reportes_pago_usuarios, gastos_torneo, tournaments, inscritos.
 */
final class Finanzas
{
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

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Consolida ingresos por afiliaciones/carnets y saldos de una asociación.
     *
     * @return array<string, mixed>
     */
    public function obtenerEstadoCuentaAsociacion(int $asociacionId, int $torneoId = 0): array
    {
        if ($asociacionId <= 0) {
            throw new InvalidArgumentException('asociacion_id inválido.');
        }

        try {
            $torneoActivo = $this->obtenerTorneoActivo($torneoId > 0 ? $torneoId : null);
            $torneoId = (int) ($torneoActivo['id'] ?? 0);
            if ($torneoId <= 0) {
                throw new InvalidArgumentException('No hay un torneo activo. Los torneos finalizados no aplican al estado de cuenta.');
            }

            $tarifas = $this->tarifasVigentes();
            $nombreAsoc = $this->nombreAsociacion($asociacionId);

            $mov = $this->totalesMovimientoAsociacion($asociacionId, $torneoId);
            $inscritosCant = $this->contarInscritosAsociacion($asociacionId, $torneoId);
            if ($inscritosCant <= 0) {
                $inscritosCant = (int) ($mov['inscripcion_cant'] ?? 0);
            }

            $ingresoAfil = $this->money($mov['afiliacion_cant'] * $tarifas['afiliacion']);
            $ingresoCarnet = $this->money($mov['carnet_cant'] * $tarifas['carnets']);
            $ingresoTraspaso = $this->money($mov['traspaso_cant'] * $tarifas['traspasos']);
            $ingresoAnualidad = $this->money($mov['anualidad_cant'] * $tarifas['anualidad']);
            $ingresoInsc = $this->money($inscritosCant * $tarifas['inscripciones']);

            $deuda = $this->totalesDeudaAsociacion($asociacionId, $torneoId);
            $pagos = $this->totalesPagosAsociacion($asociacionId, $torneoId);

            // Si la deuda trae monto de inscritos, priorizarlo en el renglón
            $montoInscritosDeuda = $this->money((float) ($deuda['monto_inscritos'] ?? 0));
            if ($montoInscritosDeuda > 0) {
                $ingresoInsc = $montoInscritosDeuda;
            }

            $ingresosConceptos = $this->money(
                $ingresoAfil + $ingresoCarnet + $ingresoTraspaso + $ingresoAnualidad + $ingresoInsc
            );

            $cargoTotal = $this->money((float) $deuda['monto_total']);
            if ($cargoTotal <= 0.0) {
                $cargoTotal = $ingresosConceptos;
            }

            $abonado = $this->money((float) $deuda['abono'] + (float) $pagos['confirmado']);
            $pendienteVerif = $this->money((float) $pagos['pendiente']);
            $saldo = $this->money($cargoTotal - $abonado);

            return [
                'asociacion_id' => $asociacionId,
                'asociacion_nombre' => $nombreAsoc,
                'torneo_id' => $torneoId,
                'torneo' => $torneoActivo,
                'tarifas' => [
                    'afiliacion' => $this->money($tarifas['afiliacion']),
                    'carnets' => $this->money($tarifas['carnets']),
                    'traspasos' => $this->money($tarifas['traspasos']),
                    'anualidad' => $this->money($tarifas['anualidad']),
                    'inscripciones' => $this->money($tarifas['inscripciones']),
                ],
                'renglones' => [
                    [
                        'key' => 'afiliacion',
                        'label' => 'Afiliaciones',
                        'cantidad' => $mov['afiliacion_cant'],
                        'tarifa' => $this->money($tarifas['afiliacion']),
                        'monto' => $ingresoAfil,
                        'descripcion' => 'Movimientos de afiliación aprobados / contabilizados',
                    ],
                    [
                        'key' => 'carnet',
                        'label' => 'Carnets',
                        'cantidad' => $mov['carnet_cant'],
                        'tarifa' => $this->money($tarifas['carnets']),
                        'monto' => $ingresoCarnet,
                        'descripcion' => 'Solicitudes de carnet',
                    ],
                    [
                        'key' => 'traspaso',
                        'label' => 'Traspasos',
                        'cantidad' => $mov['traspaso_cant'],
                        'tarifa' => $this->money($tarifas['traspasos']),
                        'monto' => $ingresoTraspaso,
                        'descripcion' => 'Traspasos de club/asociación',
                    ],
                    [
                        'key' => 'anualidad',
                        'label' => 'Anualidad',
                        'cantidad' => $mov['anualidad_cant'],
                        'tarifa' => $this->money($tarifas['anualidad']),
                        'monto' => $ingresoAnualidad,
                        'descripcion' => 'Cargos de anualidad',
                    ],
                    [
                        'key' => 'inscripcion',
                        'label' => 'Inscripciones',
                        'cantidad' => $inscritosCant,
                        'tarifa' => $this->money($tarifas['inscripciones']),
                        'monto' => $ingresoInsc,
                        'descripcion' => 'Inscripciones al torneo activo',
                    ],
                ],
                'totales' => [
                    'ingresos_conceptos' => $ingresosConceptos,
                    'cargo_total' => $cargoTotal,
                    'abonado' => $abonado,
                    'pendiente_verificacion' => $pendienteVerif,
                    'saldo' => $saldo,
                ],
                'deuda' => [
                    'monto_inscritos' => $this->money((float) $deuda['monto_inscritos']),
                    'monto_afiliados' => $this->money((float) $deuda['monto_afiliados']),
                    'monto_carnets' => $this->money((float) $deuda['monto_carnets']),
                    'monto_anualidad' => $this->money((float) $deuda['monto_anualidad']),
                    'monto_traspasos' => $this->money((float) $deuda['monto_traspasos']),
                    'monto_total' => $this->money((float) $deuda['monto_total']),
                    'abono' => $this->money((float) $deuda['abono']),
                ],
                'pagos' => [
                    'confirmado' => $this->money((float) $pagos['confirmado']),
                    'pendiente' => $this->money((float) $pagos['pendiente']),
                    'rechazado' => $this->money((float) $pagos['rechazado']),
                    'cantidad_confirmados' => $pagos['n_confirmado'],
                    'cantidad_pendientes' => $pagos['n_pendiente'],
                ],
                'pagos_detalle' => $this->listarPagosAsociacion($asociacionId, 200, $torneoId),
            ];
        } catch (InvalidArgumentException $e) {
            throw $e;
        } catch (Throwable $e) {
            throw new RuntimeException(
                'Error al obtener estado de cuenta: ' . $e->getMessage(),
                0,
                $e
            );
        }
    }

    /**
     * Torneo activo: no finalizado. Si se pasa $preferido y sigue activo, se usa.
     *
     * @return array{id:int,nombre:string,fechator:string,finalizado:bool}|null
     */
    public function obtenerTorneoActivo(?int $preferido = null): ?array
    {
        $hasFin = $this->columnaExiste('tournaments', 'finalizado');
        $whereActivo = $hasFin ? 'COALESCE(finalizado, 0) = 0' : 'COALESCE(estatus, 0) = 1';

        if ($preferido !== null && $preferido > 0) {
            $sql = "SELECT id, nombre, fechator" . ($hasFin ? ', finalizado' : ', 0 AS finalizado')
                . " FROM tournaments WHERE id = ? AND {$whereActivo} LIMIT 1";
            $st = $this->pdo->prepare($sql);
            $st->execute([$preferido]);
            $row = $st->fetch(PDO::FETCH_ASSOC);
            if (is_array($row)) {
                return [
                    'id' => (int) ($row['id'] ?? 0),
                    'nombre' => trim((string) ($row['nombre'] ?? '')),
                    'fechator' => trim((string) ($row['fechator'] ?? '')),
                    'finalizado' => false,
                ];
            }
        }

        $sql = "SELECT id, nombre, fechator" . ($hasFin ? ', finalizado' : ', 0 AS finalizado')
            . " FROM tournaments WHERE {$whereActivo} ORDER BY fechator DESC, id DESC LIMIT 1";
        $st = $this->pdo->query($sql);
        $row = $st ? $st->fetch(PDO::FETCH_ASSOC) : false;
        if (!is_array($row)) {
            return null;
        }

        return [
            'id' => (int) ($row['id'] ?? 0),
            'nombre' => trim((string) ($row['nombre'] ?? '')),
            'fechator' => trim((string) ($row['fechator'] ?? '')),
            'finalizado' => false,
        ];
    }

    /**
     * Relación de pagos reportados por la asociación (solo torneo activo / indicado).
     *
     * @return list<array<string, mixed>>
     */
    public function listarPagosAsociacion(int $asociacionId, int $limite = 200, int $torneoId = 0): array
    {
        if ($asociacionId <= 0) {
            return [];
        }
        if ($torneoId <= 0) {
            $activo = $this->obtenerTorneoActivo();
            $torneoId = (int) ($activo['id'] ?? 0);
        }
        if ($torneoId <= 0) {
            return [];
        }
        $limite = max(10, min(500, $limite));

        try {
            $hasBs = $this->columnaExiste('reportes_pago_asociacion', 'monto_bs');
            $hasTasa = $this->columnaExiste('reportes_pago_asociacion', 'tasa_cambio');
            $colBs = $hasBs ? 'r.monto_bs' : 'NULL';
            $colTasa = $hasTasa ? 'r.tasa_cambio' : 'NULL';
            $sql = "SELECT r.id, r.entidad_id, r.club_id, r.torneo_id, r.fecha, r.hora,
                           r.tipo_pago, r.banco, r.monto, r.referencia, r.comentarios, r.estatus,
                           r.created_at, {$colBs} AS monto_bs, {$colTasa} AS tasa_cambio,
                           t.nombre AS torneo_nombre,
                           u.nombre AS reporta_nombre,
                           uv.nombre AS verifica_nombre
                    FROM reportes_pago_asociacion r
                    LEFT JOIN tournaments t ON t.id = r.torneo_id
                    LEFT JOIN usuarios u ON u.id = r.id_usuario_reporta
                    LEFT JOIN usuarios uv ON uv.id = r.id_usuario_verifica
                    WHERE r.entidad_id = ? AND r.torneo_id = ?
                    ORDER BY COALESCE(r.created_at, TIMESTAMP(r.fecha, r.hora)) DESC, r.id DESC
                    LIMIT {$limite}";
            $st = $this->pdo->prepare($sql);
            $st->execute([$asociacionId, $torneoId]);
            $out = [];
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
                $estatus = trim((string) ($r['estatus'] ?? 'pendiente'));
                $out[] = [
                    'id' => (int) ($r['id'] ?? 0),
                    'torneo_id' => (int) ($r['torneo_id'] ?? 0),
                    'torneo_nombre' => trim((string) ($r['torneo_nombre'] ?? '')),
                    'fecha' => trim((string) ($r['fecha'] ?? '')),
                    'hora' => substr(trim((string) ($r['hora'] ?? '')), 0, 5),
                    'fecha_hora' => trim(
                        trim((string) ($r['fecha'] ?? '')) . ' ' . substr(trim((string) ($r['hora'] ?? '')), 0, 5)
                    ),
                    'tipo_pago' => trim((string) ($r['tipo_pago'] ?? '')),
                    'tipo_label' => match (trim((string) ($r['tipo_pago'] ?? ''))) {
                        'transferencia' => 'Transferencia',
                        'pagomovil' => 'Pago móvil',
                        'efectivo' => 'Efectivo',
                        default => trim((string) ($r['tipo_pago'] ?? '—')),
                    },
                    'banco' => trim((string) ($r['banco'] ?? '')),
                    'monto' => $this->money((float) ($r['monto'] ?? 0)),
                    'monto_bs' => $r['monto_bs'] !== null ? $this->money((float) $r['monto_bs']) : null,
                    'tasa_cambio' => $r['tasa_cambio'] !== null ? (float) $r['tasa_cambio'] : null,
                    'referencia' => trim((string) ($r['referencia'] ?? '')),
                    'comentarios' => trim((string) ($r['comentarios'] ?? '')),
                    'estatus' => $estatus,
                    'estatus_label' => match ($estatus) {
                        'confirmado' => 'Confirmado',
                        'rechazado' => 'Rechazado',
                        default => 'Pendiente',
                    },
                    'reporta' => trim((string) ($r['reporta_nombre'] ?? '')),
                    'verifica' => trim((string) ($r['verifica_nombre'] ?? '')),
                ];
            }

            return $out;
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Registra un reporte de pago de asociación (estatus pendiente).
     *
     * @param array<string, mixed> $datos
     * @return array<string, mixed>
     */
    public function registrarPagoAsociacion(array $datos): array
    {
        $entidadId = (int) ($datos['entidad_id'] ?? $datos['asociacion_id'] ?? 0);
        $torneoId = (int) ($datos['torneo_id'] ?? 0);
        $clubId = (int) ($datos['club_id'] ?? $entidadId);
        $uid = (int) ($datos['id_usuario_reporta'] ?? 0);
        $fecha = trim((string) ($datos['fecha'] ?? ''));
        $hora = trim((string) ($datos['hora'] ?? ''));
        $tipo = trim((string) ($datos['tipo_pago'] ?? ''));
        $banco = trim((string) ($datos['banco'] ?? ''));
        $monto = $this->money((float) ($datos['monto'] ?? 0));
        $tasaCambio = isset($datos['tasa_cambio']) && $datos['tasa_cambio'] !== ''
            ? (float) $datos['tasa_cambio']
            : 0.0;
        $montoBs = isset($datos['monto_bs']) && $datos['monto_bs'] !== ''
            ? $this->money((float) $datos['monto_bs'])
            : 0.0;
        $referencia = trim((string) ($datos['referencia'] ?? ''));
        $comentarios = trim((string) ($datos['comentarios'] ?? ''));

        if ($entidadId <= 0 || $torneoId <= 0 || $uid <= 0) {
            throw new InvalidArgumentException('Datos de asociación o torneo incompletos.');
        }
        if (!in_array($tipo, ['transferencia', 'pagomovil', 'efectivo'], true)) {
            throw new InvalidArgumentException('Seleccione un tipo de pago válido.');
        }
        if ($monto <= 0) {
            throw new InvalidArgumentException('El monto debe ser mayor a cero.');
        }
        if ($fecha === '' || $hora === '') {
            throw new InvalidArgumentException('Indique fecha y hora del pago.');
        }
        if (preg_match('/^\d{1,2}:\d{2}$/', $hora) === 1) {
            $hora .= ':00';
        }
        if (in_array($tipo, ['transferencia', 'pagomovil'], true) && $banco === '') {
            throw new InvalidArgumentException('Indique el banco para transferencia o pago móvil.');
        }
        if (in_array($tipo, ['transferencia', 'pagomovil'], true) && $referencia === '') {
            throw new InvalidArgumentException('Indique la referencia de la operación.');
        }

        $stT = $this->pdo->prepare('SELECT id FROM tournaments WHERE id = ? LIMIT 1');
        $stT->execute([$torneoId]);
        if ($stT->fetchColumn() === false) {
            throw new InvalidArgumentException('Torneo no encontrado.');
        }

        if ($montoBs <= 0 && $tasaCambio > 0) {
            $montoBs = $this->money($monto * $tasaCambio);
        } elseif ($montoBs > 0 && $monto > 0 && $tasaCambio <= 0) {
            $tasaCambio = round($montoBs / $monto, 4);
        }

        $hasBs = $this->columnaExiste('reportes_pago_asociacion', 'monto_bs');
        $hasTasa = $this->columnaExiste('reportes_pago_asociacion', 'tasa_cambio');
        $cols = 'entidad_id, club_id, torneo_id, id_usuario_reporta, fecha, hora, tipo_pago, banco, monto, referencia, comentarios, estatus';
        $vals = '?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?';
        $params = [
            $entidadId,
            $clubId > 0 ? $clubId : null,
            $torneoId,
            $uid,
            $fecha,
            $hora,
            $tipo,
            $banco !== '' ? $banco : null,
            $monto,
            $referencia !== '' ? $referencia : null,
            $comentarios !== '' ? $comentarios : null,
            'pendiente',
        ];
        if ($hasTasa) {
            $cols .= ', tasa_cambio';
            $vals .= ', ?';
            $params[] = $tasaCambio > 0 ? $tasaCambio : null;
        }
        if ($hasBs) {
            $cols .= ', monto_bs';
            $vals .= ', ?';
            $params[] = $montoBs > 0 ? $montoBs : null;
        }

        try {
            $st = $this->pdo->prepare("INSERT INTO reportes_pago_asociacion ({$cols}) VALUES ({$vals})");
            $st->execute($params);
            $id = (int) $this->pdo->lastInsertId();
            $lista = $this->listarPagosAsociacion($entidadId, 1);
            $item = $lista[0] ?? ['id' => $id];

            return $item;
        } catch (PDOException $e) {
            throw new RuntimeException('No se pudo registrar el pago: ' . $e->getMessage(), 0, $e);
        }
    }

    private function columnaExiste(string $tabla, string $columna): bool
    {
        static $cache = [];
        $key = $tabla . '.' . $columna;
        if (array_key_exists($key, $cache)) {
            return $cache[$key];
        }
        try {
            $st = $this->pdo->query('SHOW COLUMNS FROM `' . str_replace('`', '', $tabla) . "` LIKE " . $this->pdo->quote($columna));
            $cache[$key] = (bool) ($st && $st->fetch(PDO::FETCH_ASSOC));
        } catch (Throwable) {
            $cache[$key] = false;
        }

        return $cache[$key];
    }

    /**
     * Registra un egreso operativo en gastos_torneo.
     *
     * @param array<string, mixed> $datos
     */
    public function registrarGasto(array $datos): bool
    {
        try {
            $torneoId = (int) ($datos['torneo_id'] ?? 0);
            $fecha = trim((string) ($datos['fecha'] ?? ''));
            $concepto = trim((string) ($datos['concepto'] ?? ''));
            $categoria = trim((string) ($datos['categoria'] ?? 'otros'));
            $proveedor = trim((string) ($datos['proveedor'] ?? ''));
            $notas = trim((string) ($datos['notas'] ?? ''));
            $monto = $this->money((float) ($datos['monto'] ?? 0));
            $registradoPor = (int) ($datos['registrado_por'] ?? 0);
            $moneda = trim((string) ($datos['moneda'] ?? 'EUR')) ?: 'EUR';

            if ($torneoId <= 0) {
                throw new InvalidArgumentException('Indique torneo_id.');
            }
            if ($fecha === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
                throw new InvalidArgumentException('Indique una fecha válida (YYYY-MM-DD).');
            }
            if ($concepto === '') {
                throw new InvalidArgumentException('Indique el concepto del gasto.');
            }
            if ($monto <= 0) {
                throw new InvalidArgumentException('El monto debe ser mayor a cero.');
            }
            if (!isset(self::CATEGORIAS_EGRESO[$categoria])) {
                $categoria = 'otros';
            }

            $stT = $this->pdo->prepare('SELECT id FROM tournaments WHERE id = ? LIMIT 1');
            $stT->execute([$torneoId]);
            if ($stT->fetchColumn() === false) {
                throw new InvalidArgumentException('Torneo no encontrado.');
            }

            $st = $this->pdo->prepare(
                'INSERT INTO gastos_torneo
                    (torneo_id, tipo, fecha, categoria, concepto, proveedor, monto, moneda, notas, registrado_por)
                 VALUES
                    (:torneo_id, :tipo, :fecha, :categoria, :concepto, :proveedor, :monto, :moneda, :notas, :registrado_por)'
            );
            $st->execute([
                'torneo_id' => $torneoId,
                'tipo' => self::TIPO_EGRESO,
                'fecha' => $fecha,
                'categoria' => $categoria,
                'concepto' => $concepto,
                'proveedor' => $proveedor !== '' ? $proveedor : null,
                'monto' => $monto,
                'moneda' => $moneda,
                'notas' => $notas !== '' ? $notas : null,
                'registrado_por' => $registradoPor > 0 ? $registradoPor : null,
            ]);

            return $st->rowCount() > 0;
        } catch (InvalidArgumentException $e) {
            throw $e;
        } catch (PDOException $e) {
            throw new RuntimeException('No se pudo registrar el gasto: ' . $e->getMessage(), 0, $e);
        } catch (Throwable $e) {
            throw new RuntimeException('Error al registrar gasto: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * Resultado contable de un evento: ingresos estimados vs egresos registrados.
     *
     * @return array<string, mixed>
     */
    public function calcularResultadoEvento(int $torneoId): array
    {
        if ($torneoId <= 0) {
            throw new InvalidArgumentException('torneo_id inválido.');
        }

        try {
            $stT = $this->pdo->prepare(
                'SELECT id, nombre, fechator, costo, entidad FROM tournaments WHERE id = ? LIMIT 1'
            );
            $stT->execute([$torneoId]);
            $torneo = $stT->fetch(PDO::FETCH_ASSOC);
            if (!is_array($torneo)) {
                throw new RuntimeException('Torneo no encontrado.', 404);
            }

            $costoInscripcion = $this->money((float) ($torneo['costo'] ?? 0));
            $tarifas = $this->tarifasVigentes();

            $stIns = $this->pdo->prepare(
                'SELECT COUNT(*) FROM inscritos WHERE torneo_id = ? AND COALESCE(estatus, 0) <> 9'
            );
            $stIns->execute([$torneoId]);
            $inscritos = (int) $stIns->fetchColumn();

            $ingresoInscritos = $this->money($inscritos * $costoInscripcion);

            $stPagosU = $this->pdo->prepare(
                "SELECT COUNT(*) n, COALESCE(SUM(monto), 0) s
                 FROM reportes_pago_usuarios
                 WHERE torneo_id = ? AND estatus = 'confirmado'"
            );
            $stPagosU->execute([$torneoId]);
            $pu = $stPagosU->fetch(PDO::FETCH_ASSOC) ?: ['n' => 0, 's' => 0];

            $stPagosA = $this->pdo->prepare(
                "SELECT COUNT(*) n, COALESCE(SUM(monto), 0) s
                 FROM reportes_pago_asociacion
                 WHERE torneo_id = ? AND estatus = 'confirmado'"
            );
            $stPagosA->execute([$torneoId]);
            $pa = $stPagosA->fetch(PDO::FETCH_ASSOC) ?: ['n' => 0, 's' => 0];

            $movLiq = $this->liquidacionMovimientoTorneo($torneoId, $tarifas);

            $ingresosLineas = [
                [
                    'key' => 'inscripciones',
                    'label' => 'Inscripciones (cupo × costo)',
                    'cantidad' => $inscritos,
                    'monto' => $ingresoInscritos,
                    'descripcion' => $inscritos . ' inscrito(s) × ' . $this->formatMoney($costoInscripcion),
                ],
                [
                    'key' => 'pagos_usuarios',
                    'label' => 'Pagos usuarios confirmados',
                    'cantidad' => (int) ($pu['n'] ?? 0),
                    'monto' => $this->money((float) ($pu['s'] ?? 0)),
                    'descripcion' => 'Reportes de pago de usuarios verificados',
                ],
                [
                    'key' => 'pagos_asociacion',
                    'label' => 'Pagos asociaciones confirmados',
                    'cantidad' => (int) ($pa['n'] ?? 0),
                    'monto' => $this->money((float) ($pa['s'] ?? 0)),
                    'descripcion' => 'Reportes de pago de asociaciones verificados',
                ],
                [
                    'key' => 'movimientos',
                    'label' => 'Movimientos administrativos',
                    'cantidad' => $movLiq['cantidad'],
                    'monto' => $movLiq['monto'],
                    'descripcion' => 'Afiliaciones/carnets/traspasos liquidados del torneo',
                ],
            ];

            $totalIngresos = $this->money(
                $ingresoInscritos
                + (float) ($pu['s'] ?? 0)
                + (float) ($pa['s'] ?? 0)
                + $movLiq['monto']
            );

            $egresos = $this->listarEgresosTorneo($torneoId);
            $totalEgresos = 0.0;
            foreach ($egresos as $e) {
                $totalEgresos += (float) $e['monto'];
            }
            $totalEgresos = $this->money($totalEgresos);

            $resultado = $this->money($totalIngresos - $totalEgresos);

            return [
                'torneo_id' => $torneoId,
                'torneo_nombre' => trim((string) ($torneo['nombre'] ?? '')),
                'fechator' => trim((string) ($torneo['fechator'] ?? '')),
                'costo_inscripcion' => $costoInscripcion,
                'ingresos' => [
                    'lineas' => $ingresosLineas,
                    'total' => $totalIngresos,
                ],
                'egresos' => [
                    'items' => $egresos,
                    'total' => $totalEgresos,
                ],
                'resultado' => $resultado,
                'resultado_label' => $resultado >= 0 ? 'superavit' : 'deficit',
            ];
        } catch (InvalidArgumentException | RuntimeException $e) {
            throw $e;
        } catch (Throwable $e) {
            throw new RuntimeException(
                'Error al calcular resultado del evento: ' . $e->getMessage(),
                0,
                $e
            );
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listarEgresosTorneo(int $torneoId, int $limite = 200): array
    {
        $limite = max(1, min(500, $limite));
        $st = $this->pdo->prepare(
            "SELECT id, torneo_id, tipo, fecha, categoria, concepto, proveedor, monto, moneda, notas, registrado_por, created_at
             FROM gastos_torneo
             WHERE torneo_id = ? AND tipo = ?
             ORDER BY fecha DESC, id DESC
             LIMIT {$limite}"
        );
        $st->execute([$torneoId, self::TIPO_EGRESO]);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $out = [];
        foreach ($rows as $row) {
            foreach ($row as $k => $v) {
                if (is_string($v)) {
                    $row[$k] = trim($v);
                }
            }
            $out[] = [
                'id' => (int) ($row['id'] ?? 0),
                'torneo_id' => (int) ($row['torneo_id'] ?? 0),
                'fecha' => (string) ($row['fecha'] ?? ''),
                'categoria' => (string) ($row['categoria'] ?? ''),
                'categoria_label' => self::CATEGORIAS_EGRESO[(string) ($row['categoria'] ?? '')] ?? 'Otros',
                'concepto' => (string) ($row['concepto'] ?? ''),
                'proveedor' => (string) ($row['proveedor'] ?? ''),
                'monto' => $this->money((float) ($row['monto'] ?? 0)),
                'moneda' => (string) ($row['moneda'] ?? 'EUR'),
                'notas' => (string) ($row['notas'] ?? ''),
                'registrado_por' => (int) ($row['registrado_por'] ?? 0),
                'created_at' => (string) ($row['created_at'] ?? ''),
            ];
        }

        return $out;
    }

    /**
     * @return list<array{id:int,nombre:string,fechator:string}>
     */
    public function listarTorneosFinancieros(int $limite = 80, bool $soloActivos = true): array
    {
        $limite = max(1, min(200, $limite));
        $hasFin = $this->columnaExiste('tournaments', 'finalizado');
        $where = $soloActivos
            ? ($hasFin ? 'COALESCE(finalizado, 0) = 0' : 'COALESCE(estatus, 0) = 1')
            : '1=1';
        $st = $this->pdo->query(
            "SELECT id, nombre, fechator
             FROM tournaments
             WHERE {$where}
             ORDER BY fechator DESC, id DESC
             LIMIT {$limite}"
        );
        $rows = $st ? ($st->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                'id' => (int) $row['id'],
                'nombre' => trim((string) ($row['nombre'] ?? '')),
                'fechator' => trim((string) ($row['fechator'] ?? '')),
            ];
        }

        return $out;
    }

    /**
     * Redondeo monetario exacto a 2 decimales.
     */
    public function money(float|int|string $valor): float
    {
        return round((float) $valor, 2);
    }

    public function formatMoney(float $valor): string
    {
        return number_format($this->money($valor), 2, '.', '');
    }

    /**
     * @return array{afiliacion:float,anualidad:float,carnets:float,traspasos:float,inscripciones:float}
     */
    private function tarifasVigentes(): array
    {
        $defaults = [
            'afiliacion' => 0.0,
            'anualidad' => 0.0,
            'carnets' => 0.0,
            'traspasos' => 0.0,
            'inscripciones' => 0.0,
        ];
        try {
            $st = $this->pdo->query(
                'SELECT afiliacion, anualidad, carnets, traspasos, inscripciones
                 FROM costos ORDER BY fecha DESC, id DESC LIMIT 1'
            );
            $row = $st->fetch(PDO::FETCH_ASSOC);
            if (!is_array($row)) {
                return $defaults;
            }

            return [
                'afiliacion' => $this->money((float) ($row['afiliacion'] ?? 0)),
                'anualidad' => $this->money((float) ($row['anualidad'] ?? 0)),
                'carnets' => $this->money((float) ($row['carnets'] ?? 0)),
                'traspasos' => $this->money((float) ($row['traspasos'] ?? 0)),
                'inscripciones' => $this->money((float) ($row['inscripciones'] ?? 0)),
            ];
        } catch (Throwable) {
            return $defaults;
        }
    }

    /**
     * @return array{
     *   afiliacion_cant:int,
     *   carnet_cant:int,
     *   traspaso_cant:int,
     *   anualidad_cant:int,
     *   inscripcion_cant:int
     * }
     */
    private function totalesMovimientoAsociacion(int $asociacionId, int $torneoId): array
    {
        if ($torneoId <= 0) {
            return [
                'afiliacion_cant' => 0,
                'carnet_cant' => 0,
                'traspaso_cant' => 0,
                'anualidad_cant' => 0,
                'inscripcion_cant' => 0,
            ];
        }
        $st = $this->pdo->prepare(
            'SELECT
                COALESCE(SUM(CASE WHEN afiliacion > 0 THEN afiliacion ELSE 0 END), 0) AS afiliacion_cant,
                COALESCE(SUM(CASE WHEN carnet > 0 THEN carnet ELSE 0 END), 0) AS carnet_cant,
                COALESCE(SUM(CASE WHEN traspaso > 0 THEN traspaso ELSE 0 END), 0) AS traspaso_cant,
                COALESCE(SUM(CASE WHEN anualidad > 0 THEN anualidad ELSE 0 END), 0) AS anualidad_cant,
                COALESCE(SUM(CASE WHEN inscripcion > 0 THEN inscripcion ELSE 0 END), 0) AS inscripcion_cant
             FROM movimiento_torneo
             WHERE asociacion_id = ? AND torneo_id = ?'
        );
        $st->execute([$asociacionId, $torneoId]);
        $row = $st->fetch(PDO::FETCH_ASSOC) ?: [];

        return [
            'afiliacion_cant' => (int) ($row['afiliacion_cant'] ?? 0),
            'carnet_cant' => (int) ($row['carnet_cant'] ?? 0),
            'traspaso_cant' => (int) ($row['traspaso_cant'] ?? 0),
            'anualidad_cant' => (int) ($row['anualidad_cant'] ?? 0),
            'inscripcion_cant' => (int) ($row['inscripcion_cant'] ?? 0),
        ];
    }

    /**
     * Inscripciones activas de atletas de la asociación en el torneo activo.
     */
    private function contarInscritosAsociacion(int $asociacionId, int $torneoId): int
    {
        if ($asociacionId <= 0 || $torneoId <= 0) {
            return 0;
        }

        try {
            $entidad = 0;
            $stEnt = $this->pdo->prepare('SELECT entidad FROM clubes WHERE id = ? LIMIT 1');
            $stEnt->execute([$asociacionId]);
            $entidad = (int) ($stEnt->fetchColumn() ?: 0);

            $hasEntidadId = $this->columnaExiste('inscritos', 'entidad_id');
            $whereEnt = $hasEntidadId
                ? 'OR COALESCE(NULLIF(i.entidad_id, 0), 0) IN (?, ?)'
                : '';
            $sql = "SELECT COUNT(*)
                    FROM inscritos i
                    LEFT JOIN usuarios u ON u.id = i.id_usuario
                    LEFT JOIN clubes c ON c.id = NULLIF(i.id_club, 0)
                    WHERE i.torneo_id = ?
                      AND COALESCE(i.estatus, 0) <> 9
                      AND (
                        COALESCE(NULLIF(i.id_club, 0), 0) = ?
                        OR COALESCE(NULLIF(u.club_id, 0), 0) = ?
                        OR COALESCE(NULLIF(u.entidad, 0), 0) IN (?, ?)
                        OR COALESCE(NULLIF(c.entidad, 0), 0) IN (?, ?)
                        {$whereEnt}
                      )";
            $params = [
                $torneoId,
                $asociacionId,
                $asociacionId,
                $asociacionId,
                $entidad > 0 ? $entidad : $asociacionId,
                $asociacionId,
                $entidad > 0 ? $entidad : $asociacionId,
            ];
            if ($hasEntidadId) {
                $params[] = $asociacionId;
                $params[] = $entidad > 0 ? $entidad : $asociacionId;
            }
            $st = $this->pdo->prepare($sql);
            $st->execute($params);

            return (int) $st->fetchColumn();
        } catch (Throwable) {
            return 0;
        }
    }

    /**
     * @return array<string, float|int>
     */
    private function totalesDeudaAsociacion(int $asociacionId, int $torneoId): array
    {
        $empty = [
            'monto_inscritos' => 0.0,
            'monto_afiliados' => 0.0,
            'monto_carnets' => 0.0,
            'monto_anualidad' => 0.0,
            'monto_traspasos' => 0.0,
            'monto_total' => 0.0,
            'abono' => 0.0,
        ];
        if ($asociacionId <= 0 || $torneoId <= 0) {
            return $empty;
        }

        $hasTorneo = $this->columnaExiste('deuda_asociaciones', 'torneo_id');
        $sql = 'SELECT
                COALESCE(SUM(monto_inscritos), 0) AS monto_inscritos,
                COALESCE(SUM(monto_afiliados), 0) AS monto_afiliados,
                COALESCE(SUM(monto_carnets), 0) AS monto_carnets,
                COALESCE(SUM(monto_anualidad), 0) AS monto_anualidad,
                COALESCE(SUM(monto_traspasos), 0) AS monto_traspasos,
                COALESCE(SUM(monto_total), 0) AS monto_total,
                COALESCE(SUM(abono), 0) AS abono
             FROM deuda_asociaciones
             WHERE asociacion_id = ?';
        $params = [$asociacionId];
        if ($hasTorneo) {
            $sql .= ' AND torneo_id = ?';
            $params[] = $torneoId;
        } else {
            // Sin columna torneo: no mezclar deuda histórica global; usamos solo conceptos del torneo activo
            return $empty;
        }

        try {
            $st = $this->pdo->prepare($sql);
            $st->execute($params);
            $row = $st->fetch(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable) {
            return $empty;
        }

        return [
            'monto_inscritos' => (float) ($row['monto_inscritos'] ?? 0),
            'monto_afiliados' => (float) ($row['monto_afiliados'] ?? 0),
            'monto_carnets' => (float) ($row['monto_carnets'] ?? 0),
            'monto_anualidad' => (float) ($row['monto_anualidad'] ?? 0),
            'monto_traspasos' => (float) ($row['monto_traspasos'] ?? 0),
            'monto_total' => (float) ($row['monto_total'] ?? 0),
            'abono' => (float) ($row['abono'] ?? 0),
        ];
    }

    /**
     * @return array{confirmado:float,pendiente:float,rechazado:float,n_confirmado:int,n_pendiente:int}
     */
    private function totalesPagosAsociacion(int $asociacionId, int $torneoId): array
    {
        $out = [
            'confirmado' => 0.0,
            'pendiente' => 0.0,
            'rechazado' => 0.0,
            'n_confirmado' => 0,
            'n_pendiente' => 0,
        ];
        if ($asociacionId <= 0 || $torneoId <= 0) {
            return $out;
        }

        $st = $this->pdo->prepare(
            "SELECT estatus, COUNT(*) n, COALESCE(SUM(monto), 0) s
             FROM reportes_pago_asociacion
             WHERE entidad_id = ? AND torneo_id = ?
             GROUP BY estatus"
        );
        $st->execute([$asociacionId, $torneoId]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $estatus = trim((string) ($row['estatus'] ?? ''));
            $monto = (float) ($row['s'] ?? 0);
            $n = (int) ($row['n'] ?? 0);
            if ($estatus === 'confirmado') {
                $out['confirmado'] += $monto;
                $out['n_confirmado'] += $n;
            } elseif ($estatus === 'pendiente') {
                $out['pendiente'] += $monto;
                $out['n_pendiente'] += $n;
            } elseif ($estatus === 'rechazado') {
                $out['rechazado'] += $monto;
            }
        }

        // abonos verificados en relacion_pagos (solo si tiene torneo_id)
        try {
            if ($this->columnaExiste('relacion_pagos', 'torneo_id')) {
                $st2 = $this->pdo->prepare(
                    'SELECT COALESCE(SUM(monto_total), 0) FROM relacion_pagos
                     WHERE asociacion_id = ? AND torneo_id = ? AND verificado = 1'
                );
                $st2->execute([$asociacionId, $torneoId]);
                $out['confirmado'] += (float) $st2->fetchColumn();
            }
        } catch (Throwable) {
            // tabla opcional / esquema distinto
        }

        $out['confirmado'] = $this->money($out['confirmado']);
        $out['pendiente'] = $this->money($out['pendiente']);
        $out['rechazado'] = $this->money($out['rechazado']);

        return $out;
    }

    /**
     * @param array{afiliacion:float,anualidad:float,carnets:float,traspasos:float,inscripciones:float} $tarifas
     * @return array{monto:float,cantidad:int}
     */
    private function liquidacionMovimientoTorneo(int $torneoId, array $tarifas): array
    {
        $st = $this->pdo->prepare(
            'SELECT
                COALESCE(SUM(afiliacion), 0) afil,
                COALESCE(SUM(carnet), 0) carn,
                COALESCE(SUM(traspaso), 0) tras,
                COALESCE(SUM(anualidad), 0) anua,
                COALESCE(SUM(inscripcion), 0) insc,
                COUNT(*) n
             FROM movimiento_torneo
             WHERE torneo_id = ? AND estatus = 1'
        );
        $st->execute([$torneoId]);
        $row = $st->fetch(PDO::FETCH_ASSOC) ?: [];

        $monto = $this->money(
            ((int) ($row['afil'] ?? 0)) * $tarifas['afiliacion']
            + ((int) ($row['carn'] ?? 0)) * $tarifas['carnets']
            + ((int) ($row['tras'] ?? 0)) * $tarifas['traspasos']
            + ((int) ($row['anua'] ?? 0)) * $tarifas['anualidad']
            + ((int) ($row['insc'] ?? 0)) * $tarifas['inscripciones']
        );

        return [
            'monto' => $monto,
            'cantidad' => (int) ($row['n'] ?? 0),
        ];
    }

    private function nombreAsociacion(int $asociacionId): string
    {
        try {
            $st = $this->pdo->prepare(
                'SELECT nombre FROM clubes WHERE id = ? OR entidad = ? ORDER BY id ASC LIMIT 1'
            );
            $st->execute([$asociacionId, $asociacionId]);
            $nombre = $st->fetchColumn();
            if (is_string($nombre) && trim($nombre) !== '') {
                return trim($nombre);
            }
        } catch (Throwable) {
            // ignore
        }

        try {
            $st = $this->pdo->prepare(
                'SELECT nombre FROM organizaciones WHERE id = ? OR entidad = ? OR cod_org = ? LIMIT 1'
            );
            $st->execute([$asociacionId, $asociacionId, $asociacionId]);
            $nombre = $st->fetchColumn();
            if (is_string($nombre) && trim($nombre) !== '') {
                return trim($nombre);
            }
        } catch (Throwable) {
            // ignore
        }

        return 'Asociación #' . $asociacionId;
    }
}
