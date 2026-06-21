<?php
/**
 * Torneos ya realizados: recalcula estadísticas y marca como verificados (confirmados)
 * a inscritos con ganados, perdidos, efectividad y puntos > 0.
 *
 * Uso:
 *   php scripts/backfill_verificar_participantes_torneos.php [--dry-run] [TORNEO_ID]
 *
 * Sin TORNEO_ID procesa todos los torneos con partidas en partiresul.
 */
declare(strict_types=1);

require_once __DIR__ . '/../config/bootstrap.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../lib/InscritosHelper.php';

define('TORNEO_GESTION_SKIP_AUTH', true);
define('TORNEO_GESTION_SKIP_ROUTER', true);
require_once __DIR__ . '/../modules/torneo_gestion.php';

$dryRun = in_array('--dry-run', $argv, true);
$torneoIdArg = 0;
foreach ($argv as $i => $arg) {
    if ($i === 0 || $arg === '--dry-run') {
        continue;
    }
    if (ctype_digit((string) $arg)) {
        $torneoIdArg = (int) $arg;
    }
}

$pdo = DB::pdo();

if ($torneoIdArg > 0) {
    $torneos = [['id' => $torneoIdArg]];
} else {
    $st = $pdo->query("
        SELECT DISTINCT t.id, t.nombre, t.fechator
        FROM tournaments t
        INNER JOIN partiresul pr ON pr.id_torneo = t.id
        ORDER BY t.fechator DESC, t.id DESC
    ");
    $torneos = $st ? $st->fetchAll(PDO::FETCH_ASSOC) : [];
}

if ($torneos === []) {
    fwrite(STDERR, "No hay torneos con partiresul para procesar.\n");
    exit(1);
}

echo ($dryRun ? '[DRY-RUN] ' : '') . 'Torneos a procesar: ' . count($torneos) . "\n\n";

$totalMarcados = 0;
$totalTorneos = 0;

foreach ($torneos as $t) {
    $tid = (int) ($t['id'] ?? 0);
    if ($tid <= 0) {
        continue;
    }
    $nombre = (string) ($t['nombre'] ?? ('Torneo #' . $tid));
    $fecha = (string) ($t['fechator'] ?? '');

    echo "Torneo {$tid} — {$nombre}" . ($fecha !== '' ? " ({$fecha})" : '') . "\n";

    if ($dryRun) {
        $whereStats = InscritosHelper::sqlWhereInscritoConEstadisticasParticipacion('i');
        $whereR1 = InscritosHelper::sqlWhereInscritoEnPartiresulRonda('i', 1);
        $stC = $pdo->prepare(
            "SELECT COUNT(*) FROM inscritos i
             WHERE i.torneo_id = ? AND {$whereStats}"
        );
        $stC->execute([$tid]);
        $elegibles = (int) $stC->fetchColumn();
        $stR = $pdo->prepare(
            "SELECT COUNT(*) FROM inscritos i WHERE i.torneo_id = ? AND {$whereR1}"
        );
        $stR->execute([$tid]);
        $enR1 = (int) $stR->fetchColumn();
        echo "  → elegibles por estadísticas: {$elegibles}\n";
        echo "  → asignados en ronda 1: {$enR1}\n";
        $totalMarcados += max($elegibles, $enR1);
        $totalTorneos++;
        continue;
    }

    try {
        actualizarEstadisticasInscritos($tid, true);
        $marcadosStats = InscritosHelper::marcarVerificadosParticipantesPorEstadisticas($pdo, $tid);
        $marcadosR1 = InscritosHelper::marcarVerificadosParticipantesEnRonda($pdo, $tid, 1);
        $verificados = InscritosHelper::contarParticipantesVerificadosPorEstadisticas($pdo, $tid);
        echo "  → verificados por estadísticas (filas tocadas): {$marcadosStats}\n";
        echo "  → verificados en ronda 1 (filas tocadas): {$marcadosR1}\n";
        echo "  → total participantes verificados: {$verificados}\n";
        $totalMarcados += $marcadosStats + $marcadosR1;
        $totalTorneos++;
    } catch (Throwable $e) {
        fwrite(STDERR, "  ERROR: " . $e->getMessage() . "\n");
    }
}

echo "\n" . ($dryRun ? '[DRY-RUN] ' : '') . "Resumen: {$totalTorneos} torneo(s), {$totalMarcados} inscripción(es) verificada(s).\n";
