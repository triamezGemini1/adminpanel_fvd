<?php
/**
 * Bloque principal de la página campeonatos (próximos / en curso + acciones de alta).
 */
if (!class_exists('AppHelpers', false)) {
    require_once dirname(__DIR__, 4) . '/lib/app_helpers.php';
}

$fvd_torneos_tabla = $fvd_torneos_tabla ?? [];
$fvd_torneos_dias_ventana = (int) ($fvd_torneos_dias_ventana ?? 15);
$urlNuevoTorneo = $urlNuevoTorneo ?? AppHelpers::tournamentsAdminPage(['action' => 'new', 'clase' => 1]);
?>
<section class="fvd-dashboard-torneos" aria-label="Torneos y campeonatos">
    <header class="fvd-dashboard-torneos__header">
        <div class="fvd-dashboard-torneos__heading">
            <h1 class="fvd-dashboard-torneos__title h2 mb-1">
                <i class="fas fa-trophy" aria-hidden="true"></i> Torneos y campeonatos
            </h1>
            <p class="fvd-dashboard-torneos__hint mb-0">
                En curso y programados en los próximos <?= $fvd_torneos_dias_ventana ?> días.
            </p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="<?= htmlspecialchars((string) $urlNuevoTorneo) ?>" class="fvd-dash-btn fvd-dash-btn--torneos fvd-dashboard-torneos__cta">
                <i class="fas fa-plus" aria-hidden="true"></i>
                <span>Crear torneo</span>
            </a>
        </div>
    </header>

    <?php
    $fvd_torneos_titulo = 'Próximos y en curso';
    include __DIR__ . '/_fvd_torneos_table.php';
    ?>
</section>
