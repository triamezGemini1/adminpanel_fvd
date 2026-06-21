<?php

declare(strict_types=1);

require_once __DIR__ . '/FinanzasAsociacionData.php';
require_once __DIR__ . '/TasaCambioService.php';
require_once __DIR__ . '/../config/auth.php';

/**
 * Pagos consolidados por asociación (tabla reportes_pago_asociacion).
 */
final class ReportePagoAsociacionService
{
    public const TABLA = 'reportes_pago_asociacion';

    public static function tablaDisponible(PDO $pdo): bool
    {
        return FinanzasAsociacionData::tablaExiste($pdo, self::TABLA);
    }

    /**
     * @return array{ok: bool, message: string, id?: int}
     */
    public static function registrar(PDO $pdo, array $datos): array
    {
        if (!self::tablaDisponible($pdo)) {
            return ['ok' => false, 'message' => 'Ejecute sql/create_reportes_pago_asociacion.sql en la base de datos.'];
        }

        $entidadId = (int) ($datos['entidad_id'] ?? 0);
        $torneoId = (int) ($datos['torneo_id'] ?? 0);
        $clubId = (int) ($datos['club_id'] ?? 0);
        $uid = (int) ($datos['id_usuario_reporta'] ?? 0);
        $fecha = trim((string) ($datos['fecha'] ?? ''));
        $hora = trim((string) ($datos['hora'] ?? ''));
        $tipo = trim((string) ($datos['tipo_pago'] ?? ''));
        $banco = trim((string) ($datos['banco'] ?? ''));
        $monto = (float) ($datos['monto'] ?? 0);
        $tasaCambio = isset($datos['tasa_cambio']) && $datos['tasa_cambio'] !== ''
            ? (float) $datos['tasa_cambio']
            : 0.0;
        $montoBs = isset($datos['monto_bs']) && $datos['monto_bs'] !== '' ? (float) $datos['monto_bs'] : null;
        $referencia = trim((string) ($datos['referencia'] ?? ''));
        $comentarios = trim((string) ($datos['comentarios'] ?? ''));

        if ($tasaCambio <= 0) {
            $tasaApi = TasaCambioService::obtenerTasaActual();
            if (!empty($tasaApi['success'])) {
                $tasaCambio = (float) ($tasaApi['tasa'] ?? 0);
            }
        }
        if (($montoBs === null || $montoBs <= 0) && $tasaCambio > 0) {
            $montoBs = TasaCambioService::montoEnBs($monto, $tasaCambio);
        } elseif ($montoBs !== null && $montoBs > 0 && $monto > 0 && $tasaCambio <= 0) {
            $tasaCambio = round($montoBs / $monto, 4);
        }

        if ($entidadId <= 0 || $torneoId <= 0 || $uid <= 0) {
            return ['ok' => false, 'message' => 'Datos de asociación o torneo incompletos.'];
        }
        if (!FinanzasAsociacionData::entidadExiste($pdo, $entidadId)) {
            return ['ok' => false, 'message' => 'La asociación indicada no existe.'];
        }
        if (!in_array($tipo, ['transferencia', 'pagomovil', 'efectivo'], true)) {
            return ['ok' => false, 'message' => 'Seleccione un tipo de pago válido.'];
        }
        if ($monto <= 0) {
            return ['ok' => false, 'message' => 'El monto debe ser mayor a cero.'];
        }
        if ($fecha === '' || $hora === '') {
            return ['ok' => false, 'message' => 'Indique fecha y hora del pago.'];
        }
        if (in_array($tipo, ['transferencia', 'pagomovil'], true) && $banco === '') {
            return ['ok' => false, 'message' => 'Indique el banco para transferencia o pago móvil.'];
        }
        if (in_array($tipo, ['transferencia', 'pagomovil'], true) && $referencia === '') {
            return ['ok' => false, 'message' => 'Indique la referencia de la operación.'];
        }

        $hasBs = self::columnaExiste($pdo, 'monto_bs');
        $hasTasa = self::columnaExiste($pdo, 'tasa_cambio');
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
            $params[] = $montoBs !== null && $montoBs > 0 ? $montoBs : null;
        }

        $st = $pdo->prepare('INSERT INTO ' . self::TABLA . " ({$cols}) VALUES ({$vals})");
        $st->execute($params);

        return ['ok' => true, 'message' => 'Pago registrado. Pendiente de verificación por administración FVD.', 'id' => (int) $pdo->lastInsertId()];
    }

    /**
     * @return array{ok: bool, message: string}
     */
    public static function cambiarEstatus(PDO $pdo, int $reporteId, string $estatus, int $verificadorId): array
    {
        if (!self::tablaDisponible($pdo) || $reporteId <= 0) {
            return ['ok' => false, 'message' => 'Reporte no disponible.'];
        }
        if (!in_array($estatus, ['confirmado', 'rechazado', 'pendiente'], true)) {
            return ['ok' => false, 'message' => 'Estatus no válido.'];
        }
        if (!Auth::isAdminGeneral()) {
            return ['ok' => false, 'message' => 'Solo administración general puede verificar pagos.'];
        }

        $st = $pdo->prepare('SELECT entidad_id, torneo_id FROM ' . self::TABLA . ' WHERE id = ? LIMIT 1');
        $st->execute([$reporteId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return ['ok' => false, 'message' => 'Reporte no encontrado.'];
        }
        if (!Auth::canAccessTournament((int) ($row['torneo_id'] ?? 0))) {
            return ['ok' => false, 'message' => 'Sin permiso para este torneo.'];
        }

        $stUp = $pdo->prepare(
            'UPDATE ' . self::TABLA . ' SET estatus = ?, id_usuario_verifica = ?, updated_at = NOW() WHERE id = ?'
        );
        $stUp->execute([$estatus, $verificadorId > 0 ? $verificadorId : null, $reporteId]);

        $labels = ['confirmado' => 'confirmado', 'rechazado' => 'rechazado', 'pendiente' => 'marcado como pendiente'];

        return ['ok' => true, 'message' => 'Pago ' . ($labels[$estatus] ?? 'actualizado') . ' correctamente.'];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function listarPorEntidadTorneo(PDO $pdo, int $entidadId, int $torneoId, int $limite = 200): array
    {
        if (!self::tablaDisponible($pdo) || $entidadId <= 0 || $torneoId <= 0) {
            return [];
        }
        $limite = max(10, min(500, $limite));
        $hasBs = self::columnaExiste($pdo, 'monto_bs');
        $colBs = $hasBs ? 'r.monto_bs' : 'NULL';
        $sql = "SELECT r.*, {$colBs} AS monto_bs_col,
                       u.nombre AS reporta_nombre,
                       uv.nombre AS verifica_nombre
                FROM " . self::TABLA . ' r
                LEFT JOIN usuarios u ON u.id = r.id_usuario_reporta
                LEFT JOIN usuarios uv ON uv.id = r.id_usuario_verifica
                WHERE r.entidad_id = ? AND r.torneo_id = ?
                ORDER BY COALESCE(r.created_at, TIMESTAMP(r.fecha, r.hora)) DESC, r.id DESC
                LIMIT ' . (int) $limite;
        $st = $pdo->prepare($sql);
        $st->execute([$entidadId, $torneoId]);
        $out = [];
        while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
            $fecha = trim((string) ($r['fecha'] ?? ''));
            $hora = trim((string) ($r['hora'] ?? ''));
            $out[] = [
                'id' => (int) ($r['id'] ?? 0),
                'origen' => 'asociacion',
                'fecha' => FinanzasAsociacionData::formatearFechaHumana($fecha . ($hora !== '' ? ' ' . $hora : '')),
                'monto_eur' => (float) ($r['monto'] ?? 0),
                'tasa_cambio' => isset($r['tasa_cambio']) && $r['tasa_cambio'] !== null ? (float) $r['tasa_cambio'] : null,
                'monto_bs' => isset($r['monto_bs_col']) && $r['monto_bs_col'] !== null ? (float) $r['monto_bs_col'] : null,
                'tipo' => (string) ($r['tipo_pago'] ?? ''),
                'verificado' => (string) ($r['estatus'] ?? 'pendiente'),
                'referencia' => trim((string) ($r['referencia'] ?? '')),
                'banco' => trim((string) ($r['banco'] ?? '')),
                'comentarios' => trim((string) ($r['comentarios'] ?? '')),
                'reporta' => trim((string) ($r['reporta_nombre'] ?? '')),
                'verifica' => trim((string) ($r['verifica_nombre'] ?? '')),
            ];
        }

        return $out;
    }

    /**
     * @return array{confirmado: float, pendiente: float}
     */
    public static function totalesPorEntidadTorneo(PDO $pdo, int $entidadId, int $torneoId): array
    {
        if (!self::tablaDisponible($pdo) || $entidadId <= 0 || $torneoId <= 0) {
            return ['confirmado' => 0.0, 'pendiente' => 0.0];
        }
        $st = $pdo->prepare(
            'SELECT
                COALESCE(SUM(CASE WHEN estatus = \'confirmado\' THEN monto ELSE 0 END), 0) AS confirmado,
                COALESCE(SUM(CASE WHEN estatus = \'pendiente\' THEN monto ELSE 0 END), 0) AS pendiente
             FROM ' . self::TABLA . ' WHERE entidad_id = ? AND torneo_id = ?'
        );
        $st->execute([$entidadId, $torneoId]);
        $row = $st->fetch(PDO::FETCH_ASSOC) ?: [];

        return [
            'confirmado' => (float) ($row['confirmado'] ?? 0),
            'pendiente' => (float) ($row['pendiente'] ?? 0),
        ];
    }

    /**
     * @param list<int> $torneoIds
     * @return array{confirmado: float, pendiente: float}
     */
    public static function totalesPorEntidadTorneos(PDO $pdo, int $entidadId, array $torneoIds): array
    {
        $torneoIds = array_values(array_unique(array_filter(array_map('intval', $torneoIds), static fn (int $id): bool => $id > 0)));
        if (!self::tablaDisponible($pdo) || $entidadId <= 0 || $torneoIds === []) {
            return ['confirmado' => 0.0, 'pendiente' => 0.0];
        }
        if (count($torneoIds) === 1) {
            return self::totalesPorEntidadTorneo($pdo, $entidadId, $torneoIds[0]);
        }
        $ph = implode(',', array_fill(0, count($torneoIds), '?'));
        $st = $pdo->prepare(
            'SELECT
                COALESCE(SUM(CASE WHEN estatus = \'confirmado\' THEN monto ELSE 0 END), 0) AS confirmado,
                COALESCE(SUM(CASE WHEN estatus = \'pendiente\' THEN monto ELSE 0 END), 0) AS pendiente
             FROM ' . self::TABLA . " WHERE entidad_id = ? AND torneo_id IN ({$ph})"
        );
        $st->execute(array_merge([$entidadId], $torneoIds));
        $row = $st->fetch(PDO::FETCH_ASSOC) ?: [];

        return [
            'confirmado' => (float) ($row['confirmado'] ?? 0),
            'pendiente' => (float) ($row['pendiente'] ?? 0),
        ];
    }

    /**
     * @param list<int> $torneoIds
     * @return list<array<string, mixed>>
     */
    public static function listarPorEntidadTorneos(PDO $pdo, int $entidadId, array $torneoIds, int $limite = 200): array
    {
        $torneoIds = array_values(array_unique(array_filter(array_map('intval', $torneoIds), static fn (int $id): bool => $id > 0)));
        if (!self::tablaDisponible($pdo) || $entidadId <= 0 || $torneoIds === []) {
            return [];
        }
        $out = [];
        foreach ($torneoIds as $tid) {
            $out = array_merge($out, self::listarPorEntidadTorneo($pdo, $entidadId, $tid, $limite));
        }
        usort($out, static fn (array $a, array $b): int => strcmp((string) ($b['fecha'] ?? ''), (string) ($a['fecha'] ?? '')));

        return array_slice($out, 0, max(10, min(500, $limite)));
    }

    private static function columnaExiste(PDO $pdo, string $col): bool
    {
        try {
            return (bool) $pdo->query('SHOW COLUMNS FROM ' . self::TABLA . " LIKE " . $pdo->quote($col))->fetchColumn();
        } catch (Throwable $e) {
            return false;
        }
    }
}
