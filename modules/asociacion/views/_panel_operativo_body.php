<?php
/**
 * Cuerpo del panel operativo de asociación (delegado / admin general con club_id).
 * Requiere variables preparadas en asociacion_panel.php.
 */
?>
<link rel="stylesheet" href="<?= htmlspecialchars(AppHelpers::assetVersion('assets/css/asociacion-panel-operativo.css')) ?>">
<div class="asoc-fvd-wrap asoc-panel-operativo text-dark">
    <div class="container-fluid py-2 px-0">
        <?php if ($torneoHighlight > 0): ?>
        <div class="alert alert-primary border-0 shadow-sm d-flex align-items-center flex-wrap gap-2 mb-4">
            <i class="fas fa-bullhorn fa-lg"></i>
            <div class="flex-grow-1">
                <strong>Nuevo torneo publicado.</strong> Seleccione el evento en el listado y use inscripciones o solicitudes según corresponda.
            </div>
        </div>
        <?php endif; ?>

        <div class="mb-2">
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-2 small">
                    <li class="breadcrumb-item active">Panel de asociación</li>
                </ol>
            </nav>
            <h1 class="asoc-fvd-h1 mb-1"><?= !empty($isAdminGeneralPanel) ? 'Panel operativo — asociación' : 'Administración de asociación' ?></h1>
            <?php if (!empty($isAdminGeneralPanel)): ?>
                <p class="small text-muted mb-1">Vista acotada al ámbito de la asociación seleccionada.</p>
            <?php endif; ?>
            <?php if ($panelError !== ''): ?>
                <div class="alert alert-warning mt-2 mb-0 py-2"><?= htmlspecialchars($panelError) ?></div>
            <?php endif; ?>
        </div>

        <div class="card asoc-fvd-identity shadow-sm border-0 mb-3">
            <div class="card-body asoc-fvd-identity__body d-flex flex-wrap align-items-center justify-content-between gap-2">
                <div class="min-w-0 flex-grow-1">
                    <div class="asoc-entity-name text-uppercase fw-bold text-primary text-truncate"><?= htmlspecialchars($clubNombreDisplay) ?></div>
                    <div class="small text-muted text-truncate">
                        Delegado: <strong><?= htmlspecialchars($delegadoNombre) ?></strong>
                        <?php if ($entidadDisplay !== '' && strcasecmp($entidadDisplay, $normalizeLabel($clubNombre)) !== 0): ?>
                            · <?= htmlspecialchars($entidadDisplay) ?>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="asoc-fvd-identity__logo-wrap flex-shrink-0">
                    <?php if ($clubLogo !== ''): ?>
                        <img src="<?= htmlspecialchars($clubLogo) ?>" alt="<?= htmlspecialchars($clubNombreDisplay) ?>" class="rounded border bg-white asoc-club-logo asoc-club-logo--active">
                    <?php else: ?>
                        <div class="asoc-club-logo-placeholder rounded d-flex align-items-center justify-content-center bg-primary text-white fw-bold asoc-club-logo--active" title="<?= htmlspecialchars($clubNombreDisplay) ?>">
                            <?= htmlspecialchars($upperLabel(function_exists('mb_substr') ? mb_substr($normalizeLabel($clubNombre), 0, 1, 'UTF-8') : substr($normalizeLabel($clubNombre), 0, 1))) ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="asoc-po-toolbar mb-3">
            <label for="asocQuickSearch" class="form-label asoc-po-toolbar__label mb-1">Acción rápida</label>
            <div class="input-group asoc-quick-search shadow-sm">
                <span class="input-group-text bg-dark text-white border-0"><i class="fas fa-bolt"></i></span>
                <input type="search" id="asocQuickSearch" class="form-control border-0" placeholder="Filtrar botones (Ctrl+Q)" autocomplete="off" aria-describedby="asocQuickHint">
            </div>
            <div id="asocQuickHint" class="form-text small text-muted mt-1 mb-0">Filtra los botones del panel · Atajo Ctrl+Q</div>
        </div>

        <?php if ($listaContexto !== []): ?>
        <div class="asoc-po-torneo-bar">
            <label for="asocTorneoSelect">Torneo activo</label>
            <span class="asoc-po-torneo-bar__hint small text-muted ms-1">· Periodo lectivo <?= htmlspecialchars((string) ($periodoLectivo['etiqueta'] ?? '')) ?></span>
            <select id="asocTorneoSelect" aria-label="Seleccionar torneo">
                <?php foreach ($listaContexto as $tx): ?>
                    <?php $tid = (int) $tx['id']; ?>
                    <option value="<?= htmlspecialchars(AppHelpers::dashboard('asociacion_panel', $panelQs(['torneo_id' => $tid])), ENT_QUOTES, 'UTF-8') ?>"<?= $tid === $torneoPanelId ? ' selected' : '' ?>>
                        <?= htmlspecialchars($truncLabel((string) $tx['nombre'], 64)) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <?php elseif ($sinTorneo): ?>
        <div class="alert alert-secondary py-2 small mb-3">No hay torneos FVD en el periodo lectivo <?= htmlspecialchars((string) ($periodoLectivo['etiqueta'] ?? '')) ?>.</div>
        <?php endif; ?>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-3 mb-3 asoc-columns">
            <div class="asoc-po-card asoc-po-card--solicitudes">
                <h3 class="asoc-po-card__title">Solicitudes de asociaciones</h3>
                <div class="asoc-po-actions">
                    <a href="<?= htmlspecialchars($urlAsoc('asociacion/afiliar_atleta')) ?>" class="asoc-po-btn asoc-po-btn--violet asoc-proc-link">
                        <span>Afiliación</span><i class="fas fa-user-plus"></i>
                    </a>
                    <a href="<?= htmlspecialchars($urlAsoc('asociacion/reportes/traspasos')) ?>" class="asoc-po-btn asoc-po-btn--orange asoc-proc-link">
                        <span>Traspaso</span><i class="fas fa-exchange-alt"></i>
                    </a>
                    <a href="<?= htmlspecialchars($urlAsoc('asociacion/reportes/carnets')) ?>" class="asoc-po-btn asoc-po-btn--slate asoc-proc-link">
                        <span>Carnets</span><i class="fas fa-id-card"></i>
                    </a>
                </div>
            </div>

            <div class="asoc-po-card asoc-po-card--operaciones">
                <h3 class="asoc-po-card__title">Operaciones</h3>
                <div class="asoc-po-actions">
                    <a href="<?= htmlspecialchars($urlInscripcionPrincipal) ?>" class="asoc-po-btn asoc-po-btn--emerald asoc-proc-link<?= $btnTorneoOff ?>">
                        <span>Inscripciones</span><i class="fas fa-user-check"></i>
                    </a>
                    <a href="<?= htmlspecialchars($urlInscripciones) ?>" class="asoc-po-btn asoc-po-btn--blue asoc-proc-link<?= $btnTorneoOff ?>">
                        <span>Administrador de inscripciones</span><i class="fas fa-clipboard-list"></i>
                    </a>
                    <a href="<?= htmlspecialchars($urlVerTorneo) ?>" class="asoc-po-btn asoc-po-btn--slate asoc-proc-link<?= $btnTorneoOff ?>">
                        <span>Ver torneo</span><i class="fas fa-eye"></i>
                    </a>
                    <a href="<?= htmlspecialchars($urlCarnetQr) ?>" class="asoc-po-btn asoc-po-btn--pink asoc-proc-link<?= $btnTorneoOff ?>">
                        <span>Carnets QR</span><i class="fas fa-qrcode"></i>
                    </a>
                </div>
            </div>

            <div class="asoc-po-card asoc-po-card--finanzas">
                <h3 class="asoc-po-card__title">Finanzas</h3>
                <div class="asoc-po-actions">
                    <a href="<?= htmlspecialchars($urlFinanzas) ?>" class="asoc-po-btn asoc-po-btn--primary-fin asoc-proc-link">
                        <span>Estado de cuenta torneo actual</span><i class="fas fa-file-invoice-dollar"></i>
                    </a>
                    <a href="<?= htmlspecialchars($urlConsultarTorneos) ?>" class="asoc-po-btn asoc-po-btn--blue asoc-proc-link">
                        <span>Consultar otros torneos</span><i class="fas fa-trophy"></i>
                    </a>
                </div>
            </div>
        </div>

        <p class="text-end mt-3 mb-0 pt-2 border-top border-slate-200">
            <span class="text-[10px] font-mono text-slate-400"><?= htmlspecialchars(FvdBranding::soporteTecnico()) ?> · <?= htmlspecialchars(FvdBranding::nombre()) ?></span>
        </p>
    </div>
    <button type="button" class="btn btn-warning rounded-circle shadow-lg asoc-fab" title="Acción rápida" aria-label="Acción rápida" onclick="var e=document.getElementById('asocQuickSearch'); if(e){e.focus();e.select();}">
        <i class="fas fa-plus"></i>
    </button>
</div>

<style>
.asoc-fvd-wrap { background: #f4f6f9; min-height: 60vh; }
.asoc-fvd-h1 {
    font-family: 'Montserrat', system-ui, sans-serif;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: .06em;
    font-size: clamp(1.15rem, 2.5vw, 1.65rem);
    color: #0a1628;
}
.asoc-fvd-identity { background: #fff; border-left: 4px solid #c9a227 !important; }
.asoc-fvd-identity__body {
    padding-top: 0.4rem !important;
    padding-bottom: 0.4rem !important;
}
.asoc-club-logo { width: 64px; height: 64px; object-fit: contain; }
.asoc-club-logo--active,
.asoc-club-logo-placeholder.asoc-club-logo--active {
    width: 32px;
    height: 32px;
    object-fit: contain;
    font-size: 0.875rem;
}
.asoc-club-logo-placeholder:not(.asoc-club-logo--active) { width: 64px; height: 64px; }
.asoc-entity-name { font-size: 0.95rem; letter-spacing: .04em; line-height: 1.2; }
.asoc-fvd-identity__body .small { font-size: 0.75rem; }
.asoc-proc-link:hover { background: #f8fafc; }
.asoc-fab {
    position: fixed;
    right: 1.25rem;
    bottom: 1.25rem;
    width: 3.25rem;
    height: 3.25rem;
    z-index: 1040;
}
</style>
<script>
(function () {
    var inp = document.getElementById('asocQuickSearch');
    if (!inp) return;
    function filter() {
        var q = (inp.value || '').toLowerCase().trim();
        document.querySelectorAll('.asoc-proc-link').forEach(function (a) {
            var t = (a.textContent || '').toLowerCase();
            a.style.display = (!q || t.indexOf(q) !== -1) ? '' : 'none';
        });
    }
    inp.addEventListener('input', filter);
    document.addEventListener('keydown', function (e) {
        if (e.ctrlKey && (e.key === 'q' || e.key === 'Q')) {
            e.preventDefault();
            inp.focus();
            inp.select();
        }
    });
    var sel = document.getElementById('asocTorneoSelect');
    if (sel) {
        sel.addEventListener('change', function () {
            if (sel.value) {
                window.location.href = sel.value;
            }
        });
    }
})();
</script>
