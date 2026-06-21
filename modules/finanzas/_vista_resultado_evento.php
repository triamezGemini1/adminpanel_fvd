<?php
/**
 * @var int $torneoId
 * @var string $torneoNombre
 * @var string $torneoFecha
 * @var list<array<string,mixed>> $torneosLista
 * @var array<string,mixed> $resumen
 * @var list<array<string,mixed>> $lineasIngreso
 * @var callable $fmtMoney
 * @var callable $urlBase
 * @var callable $urlRegistroGastos
 * @var string $urlPanel
 */
$cssRg = AppHelpers::assetVersion('assets/css/fvd-registro-gastos.css');
$neto = (float) ($resumen['resultado_neto'] ?? 0);
$netoCls = $neto >= 0 ? 'fvd-rg-kpi--positivo' : 'fvd-rg-kpi--negativo';
?>
<link rel="stylesheet" href="<?= htmlspecialchars($cssRg) ?>">

<div class="fvd-registro-gastos fvd-resultado-evento">
    <nav aria-label="breadcrumb" class="fvd-rg-breadcrumb">
        <ol class="breadcrumb mb-0 small">
            <li class="breadcrumb-item"><a href="<?= htmlspecialchars($urlPanel) ?>">Panel FVD</a></li>
            <li class="breadcrumb-item active">Resultado del evento</li>
        </ol>
    </nav>

    <header class="fvd-rg-header fvd-rg-header--with-action">
        <div>
            <h1 class="fvd-rg-header__title">
                <i class="fas fa-chart-line me-2" aria-hidden="true"></i>Resultado del evento
            </h1>
            <p class="fvd-rg-header__sub mb-0">
                Ingresos informados automáticamente por el sistema frente a egresos registrados manualmente.
            </p>
        </div>
        <?php if ($torneoId > 0): ?>
        <a href="<?= htmlspecialchars($urlRegistroGastos()) ?>" class="btn btn-outline-danger btn-sm fvd-rg-btn-touch mt-2 mt-md-0">
            <i class="fas fa-receipt me-1"></i>Registrar gastos
        </a>
        <?php endif; ?>
    </header>

    <section class="fvd-rg-card fvd-rg-card--torneo" aria-labelledby="fvd-re-torneo-label">
        <form method="get" action="<?= htmlspecialchars(AppHelpers::url('index.php')) ?>" class="fvd-rg-torneo-form">
            <input type="hidden" name="page" value="finanzas/resultado_evento">
            <label id="fvd-re-torneo-label" for="fvd_re_torneo_id" class="form-label fw-semibold">Torneo</label>
            <div class="fvd-rg-torneo-form__row">
                <select name="torneo_id" id="fvd_re_torneo_id" class="form-select" required onchange="this.form.submit()">
                    <option value="">— Seleccione torneo —</option>
                    <?php foreach ($torneosLista as $t): ?>
                        <?php $tid = (int) ($t['id'] ?? 0); ?>
                        <option value="<?= $tid ?>" <?= $torneoId === $tid ? 'selected' : '' ?>>
                            <?= htmlspecialchars((string) ($t['nombre'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                            <?php if (!empty($t['fechator'])): ?>
                                · <?= htmlspecialchars(date('d/m/Y', strtotime((string) $t['fechator']))) ?>
                            <?php endif; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="btn btn-primary fvd-rg-btn-touch">
                    <i class="fas fa-sync-alt me-1"></i>Actualizar
                </button>
            </div>
            <?php if ($torneoId > 0 && $torneoNombre !== ''): ?>
                <p class="fvd-rg-torneo-form__hint mb-0">
                    <strong><?= htmlspecialchars($torneoNombre) ?></strong>
                    <?php if ($torneoFecha !== ''): ?>
                        <span class="text-muted">· <?= htmlspecialchars(date('d/m/Y', strtotime($torneoFecha))) ?></span>
                    <?php endif; ?>
                </p>
            <?php endif; ?>
        </form>
    </section>

    <?php if ($torneoId <= 0): ?>
        <div class="alert alert-secondary fvd-rg-alert mb-0">
            <i class="fas fa-info-circle me-1"></i>Seleccione un torneo para ver el resultado financiero.
        </div>
    <?php else: ?>

    <section class="fvd-rg-resumen" aria-label="Resumen resultado">
        <div class="fvd-rg-resumen__grid fvd-rg-resumen__grid--3">
            <article class="fvd-rg-kpi fvd-rg-kpi--ingreso">
                <span class="fvd-rg-kpi__label">Ingresos (automático)</span>
                <span class="fvd-rg-kpi__value"><?= $fmtMoney((float) ($resumen['ingresos_automaticos'] ?? 0)) ?></span>
                <span class="fvd-rg-kpi__hint">Participantes con estadísticas, pagos usuarios y asociaciones</span>
            </article>
            <article class="fvd-rg-kpi fvd-rg-kpi--gasto">
                <span class="fvd-rg-kpi__label">Egresos registrados</span>
                <span class="fvd-rg-kpi__value"><?= $fmtMoney((float) ($resumen['egresos_registrados'] ?? 0)) ?></span>
                <span class="fvd-rg-kpi__hint"><?= (int) ($resumen['count_egresos'] ?? 0) ?> gasto(s) en registro manual</span>
            </article>
            <article class="fvd-rg-kpi fvd-rg-kpi--resultado <?= $netoCls ?>">
                <span class="fvd-rg-kpi__label">Resultado neto</span>
                <span class="fvd-rg-kpi__value"><?= $fmtMoney($neto) ?></span>
                <span class="fvd-rg-kpi__hint">Ingresos automáticos − egresos registrados</span>
            </article>
        </div>
    </section>

    <div class="row g-3">
        <div class="col-lg-6">
            <section class="fvd-rg-card h-100" aria-labelledby="fvd-re-ing-title">
                <h2 id="fvd-re-ing-title" class="fvd-rg-card__title">
                    <i class="fas fa-arrow-down me-1 text-success"></i>Ingresos automáticos
                </h2>
                <p class="small text-muted mb-2">Participantes = inscritos con ganados, perdidos, efectividad y puntos; más pagos confirmados.</p>
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle mb-0 fvd-re-table">
                        <thead class="table-light">
                            <tr>
                                <th>Concepto</th>
                                <th class="text-end">Importe</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($lineasIngreso as $ln): ?>
                                <?php $montoLn = (float) ($ln['monto'] ?? 0); ?>
                                <tr class="<?= $montoLn <= 0 ? 'text-muted' : '' ?>">
                                    <td>
                                        <div class="fw-semibold small"><?= htmlspecialchars((string) ($ln['concepto'] ?? '')) ?></div>
                                        <div class="text-muted" style="font-size:0.72rem"><?= htmlspecialchars((string) ($ln['detalle'] ?? '')) ?></div>
                                    </td>
                                    <td class="text-end font-monospace fw-bold <?= $montoLn > 0 ? 'text-success' : '' ?>">
                                        <?= $montoLn > 0 ? $fmtMoney($montoLn) : '—' ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot class="table-light">
                            <tr>
                                <th>Total ingresos</th>
                                <th class="text-end font-monospace text-success"><?= $fmtMoney((float) ($resumen['ingresos_automaticos'] ?? 0)) ?></th>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </section>
        </div>
        <div class="col-lg-6">
            <section class="fvd-rg-card h-100" aria-labelledby="fvd-re-egr-title">
                <h2 id="fvd-re-egr-title" class="fvd-rg-card__title">
                    <i class="fas fa-arrow-up me-1 text-danger"></i>Egresos operativos
                </h2>
                <p class="small text-muted mb-2">
                    Registrados en
                    <a href="<?= htmlspecialchars($urlRegistroGastos()) ?>">Registro de gastos</a>.
                </p>
                <dl class="fvd-re-formula mb-0">
                    <div class="fvd-re-formula__row">
                        <dt>Ingresos automáticos</dt>
                        <dd class="text-success">+ <?= $fmtMoney((float) ($resumen['ingresos_automaticos'] ?? 0)) ?></dd>
                    </div>
                    <div class="fvd-re-formula__row">
                        <dt>Egresos registrados</dt>
                        <dd class="text-danger">− <?= $fmtMoney((float) ($resumen['egresos_registrados'] ?? 0)) ?></dd>
                    </div>
                    <div class="fvd-re-formula__row fvd-re-formula__row--total">
                        <dt>Resultado neto</dt>
                        <dd class="<?= $netoCls === 'fvd-rg-kpi--positivo' ? 'text-success' : 'text-danger' ?>">
                            <?= $fmtMoney($neto) ?>
                        </dd>
                    </div>
                </dl>
                <div class="alert alert-info py-2 small mt-3 mb-0">
                    <i class="fas fa-info-circle me-1"></i>
                    Costo unitario inscripción: <strong><?= $fmtMoney((float) ($resumen['costo_unitario'] ?? 0)) ?></strong>
                    · Participantes verificados:
                    <strong><?= (int) ($resumen['inscripciones_verificadas'] ?? 0) ?></strong>
                    / <?= (int) ($resumen['inscripciones_total'] ?? 0) ?>
                </div>
            </section>
        </div>
    </div>

    <?php endif; ?>
</div>
