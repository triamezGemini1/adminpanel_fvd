<?php

declare(strict_types=1);

require __DIR__ . '/_bootstrap.php';

$pageReporte = 'asociacion/reportes/carnets';

$rows = FvdDelegadoReporteService::reporteAfiliadosConMovimiento($pdo, $clubId, $torneoId, $club);

$filtradas = array_values(array_filter(
    $rows,
    static fn (array $r): bool => FvdDelegadoReporteService::filaPasaBusqueda($r, $q)
        && FvdDelegadoReporteService::filaCarnetSolicitud($r, $filtro)
));

$partidas = fvd_reporte_partir_filas_movimiento($filtradas, 'carnet', $clubId);

$filasDisponibles = $partidas['disponibles'];

$filasMovimiento = $partidas['movimiento'];

$otrosClubes = [];

$movColumnasModo = 'carnet';

$apiSolicitarMovimiento = AppHelpers::url('api/fvd_solicitar_carnet.php');

?>
<link rel="stylesheet" href="<?= htmlspecialchars($cssFvd) ?>">

<div class="fvd-afiliacion-wrap fvd-reporte-wrap fvd-reporte-wrap--mov-split">

    <nav aria-label="breadcrumb" class="mb-2">
        <ol class="breadcrumb breadcrumb--fvd mb-0">
            <li class="breadcrumb-item"><a href="<?= htmlspecialchars($urlPanel) ?>">Panel</a></li>
            <li class="breadcrumb-item"><a href="<?= htmlspecialchars(fvd_reporte_url('asociacion/informes')) ?>">Informes</a></li>
            <li class="breadcrumb-item active">Carnets</li>
        </ol>
    </nav>

    <div class="afiliacion-card fvd-reporte-card fvd-reporte-card--wide">
        <h1 class="afiliacion-title">Reporte de carnets</h1>
        <p class="afiliacion-lead">
            Torneo <strong>#<?= (int) $torneoId ?></strong> · Asociación <strong><?= htmlspecialchars(trim((string) ($club['nombre'] ?? ''))) ?></strong>.
            Seleccione atletas disponibles para pasarlos a carnets.
            La FVD aprueba en <strong>Supervisión → Carnets</strong>.
        </p>

        <form method="get" class="ag-inf-carnet-toolbar fvd-form fvd-form--inline mb-3">
            <input type="hidden" name="page" value="asociacion/reportes/carnets">
            <?php fvd_reporte_hidden_contexto(); ?>

            <label class="ag-inf-carnet-fld">
                <span class="ag-inf-carnet-lbl">Buscar</span>
                <input type="search" name="q" class="form-control form-control-sm" value="<?= htmlspecialchars($q) ?>" placeholder="Cédula, Nº FVD o nombre">
            </label>

            <label class="ag-inf-carnet-fld">
                <span class="ag-inf-carnet-lbl">Listado</span>
                <select name="filtro" class="form-select form-select-sm">
                    <option value="todos"<?= $filtro !== 'solicitados' ? ' selected' : '' ?>>Todos los afiliados</option>
                    <option value="solicitados"<?= $filtro === 'solicitados' ? ' selected' : '' ?>>Solo solicitudes de carnet</option>
                </select>
            </label>

            <button type="submit" class="btn btn-sm fvd-btn-secondary">Filtrar</button>
            <span class="ag-inf-carnet-meta text-muted small"><?= count($filtradas) ?> coincidencia(s) · <?= count($filasMovimiento) ?> en carnet</span>
        </form>

        <?php require __DIR__ . '/_panel_movimiento_columnas.php'; ?>

        <div class="afiliacion-actions mt-3">
            <button type="button" class="btn fvd-btn-secondary btn-sm" onclick="window.print()"><i class="fas fa-print me-1"></i>Imprimir</button>
        </div>
    </div>
</div>
