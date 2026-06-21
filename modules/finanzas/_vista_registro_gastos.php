<?php
/**
 * @var bool $tablaGastos
 * @var int $torneoId
 * @var string $torneoNombre
 * @var string $torneoFecha
 * @var list<array<string,mixed>> $torneosLista
 * @var list<array<string,mixed>> $egresos
 * @var float $totalEgresos
 * @var string $error
 * @var string $success
 * @var callable $fmtMoney
 * @var callable $urlBase
 * @var callable $urlResultado
 * @var string $urlPanel
 * @var string $csrfToken
 * @var array<string,string> $categoriasEgreso
 * @var string $fechaHoy
 */
$cssRg = AppHelpers::assetVersion('assets/css/fvd-registro-gastos.css');
$moneda = FinanzasAsociacionData::MONEDA_REFERENCIA;
?>
<link rel="stylesheet" href="<?= htmlspecialchars($cssRg) ?>">

<div class="fvd-registro-gastos">
    <nav aria-label="breadcrumb" class="fvd-rg-breadcrumb">
        <ol class="breadcrumb mb-0 small">
            <li class="breadcrumb-item"><a href="<?= htmlspecialchars($urlPanel) ?>">Panel FVD</a></li>
            <li class="breadcrumb-item active">Registro de gastos</li>
        </ol>
    </nav>

    <header class="fvd-rg-header fvd-rg-header--with-action">
        <div>
            <h1 class="fvd-rg-header__title">
                <i class="fas fa-receipt me-2" aria-hidden="true"></i>Registro de gastos
            </h1>
            <p class="fvd-rg-header__sub mb-0">
                Formulario y listado en paralelo. Seleccione un registro para revisar o modificar.
            </p>
        </div>
        <?php if ($torneoId > 0): ?>
        <a href="<?= htmlspecialchars($urlResultado()) ?>" class="btn btn-outline-primary btn-sm fvd-rg-btn-touch mt-2 mt-md-0">
            <i class="fas fa-chart-line me-1"></i>Resultado del evento
        </a>
        <?php endif; ?>
    </header>

    <?php if ($error !== ''): ?>
        <div class="alert alert-danger py-2 fvd-rg-alert"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>
    <?php if ($success !== ''): ?>
        <div class="alert alert-success py-2 fvd-rg-alert"><?= htmlspecialchars($success) ?></div>
    <?php endif; ?>

    <?php if (!$tablaGastos): ?>
        <div class="alert alert-warning fvd-rg-alert">
            <i class="fas fa-database me-1"></i>
            Falta la tabla <code>gastos_torneo</code>. Ejecute <code>sql/create_gastos_torneo.sql</code>.
        </div>
    <?php endif; ?>

    <section class="fvd-rg-card fvd-rg-card--torneo" aria-labelledby="fvd-rg-torneo-label">
        <form method="get" action="<?= htmlspecialchars(AppHelpers::url('index.php')) ?>" class="fvd-rg-torneo-form">
            <input type="hidden" name="page" value="finanzas/registro_gastos">
            <label id="fvd-rg-torneo-label" for="fvd_rg_torneo_id" class="form-label fw-semibold">Torneo activo</label>
            <div class="fvd-rg-torneo-form__row">
                <select name="torneo_id" id="fvd_rg_torneo_id" class="form-select" required onchange="this.form.submit()">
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
                    <i class="fas fa-sync-alt me-1"></i>Cargar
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
            <i class="fas fa-info-circle me-1"></i>Seleccione un torneo para registrar egresos operativos.
        </div>
    <?php elseif ($tablaGastos): ?>

    <div class="fvd-rg-workspace">
        <div class="fvd-rg-workspace__form">
            <section class="fvd-rg-card fvd-rg-card--flat" aria-labelledby="fvd-rg-form-title">
                <h2 id="fvd-rg-form-title" class="fvd-rg-card__title fvd-rg-card__title--sm">
                    <span id="fvd_rg_form_mode_label">Nuevo egreso</span>
                </h2>
                <form method="post" action="<?= htmlspecialchars($urlBase()) ?>" id="fvd_rg_form" class="fvd-rg-form fvd-rg-form--compact">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                    <input type="hidden" name="accion" id="fvd_rg_accion" value="guardar">
                    <input type="hidden" name="movimiento_id" id="fvd_rg_movimiento_id" value="">
                    <input type="hidden" name="torneo_id" value="<?= (int) $torneoId ?>">

                    <div class="fvd-rg-form__stack">
                        <div class="fvd-rg-field">
                            <label for="fvd_rg_fecha" class="form-label">Fecha</label>
                            <input type="date" name="fecha" id="fvd_rg_fecha" class="form-control form-control-sm" required
                                   value="<?= htmlspecialchars($fechaHoy) ?>">
                        </div>
                        <div class="fvd-rg-field">
                            <label for="fvd_rg_categoria" class="form-label">Categoría</label>
                            <select name="categoria" id="fvd_rg_categoria" class="form-select form-select-sm" required>
                                <?php foreach ($categoriasEgreso as $key => $label): ?>
                                    <option value="<?= htmlspecialchars($key) ?>"><?= htmlspecialchars($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="fvd-rg-field">
                            <label for="fvd_rg_concepto" class="form-label">Concepto</label>
                            <input type="text" name="concepto" id="fvd_rg_concepto" class="form-control form-control-sm" required
                                   maxlength="255" placeholder="Alquiler, premios, transporte…" autocomplete="off">
                        </div>
                        <div class="fvd-rg-form__row2">
                            <div class="fvd-rg-field">
                                <label for="fvd_rg_proveedor" class="form-label">Proveedor</label>
                                <input type="text" name="proveedor" id="fvd_rg_proveedor" class="form-control form-control-sm" maxlength="120"
                                       placeholder="Opcional" autocomplete="organization">
                            </div>
                            <div class="fvd-rg-field">
                                <label for="fvd_rg_monto" class="form-label">Monto (<?= htmlspecialchars($moneda) ?>)</label>
                                <input type="number" name="monto" id="fvd_rg_monto" class="form-control form-control-sm" required
                                       min="0.01" step="0.01" inputmode="decimal" placeholder="0.00">
                            </div>
                        </div>
                        <div class="fvd-rg-field">
                            <label for="fvd_rg_notas" class="form-label">Notas</label>
                            <textarea name="notas" id="fvd_rg_notas" class="form-control form-control-sm" rows="2"
                                      placeholder="Factura, referencia…"></textarea>
                        </div>
                    </div>
                    <div class="fvd-rg-form__actions fvd-rg-form__actions--split">
                        <button type="submit" class="btn btn-danger btn-sm fvd-rg-btn-touch" id="fvd_rg_btn_submit">
                            <i class="fas fa-save me-1"></i>Registrar
                        </button>
                        <button type="button" class="btn btn-outline-secondary btn-sm fvd-rg-btn-touch d-none" id="fvd_rg_btn_cancel">
                            Cancelar
                        </button>
                        <button type="button" class="btn btn-outline-danger btn-sm fvd-rg-btn-touch d-none" id="fvd_rg_btn_delete">
                            <i class="fas fa-trash-alt me-1"></i>Eliminar
                        </button>
                    </div>
                </form>
                <form method="post" action="<?= htmlspecialchars($urlBase()) ?>" id="fvd_rg_form_delete" class="d-none">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                    <input type="hidden" name="accion" value="eliminar">
                    <input type="hidden" name="movimiento_id" id="fvd_rg_delete_id" value="">
                    <input type="hidden" name="torneo_id" value="<?= (int) $torneoId ?>">
                </form>
            </section>
        </div>

        <aside class="fvd-rg-workspace__report" aria-labelledby="fvd-rg-list-title">
            <div class="fvd-rg-report-head">
                <h2 id="fvd-rg-list-title" class="fvd-rg-card__title fvd-rg-card__title--sm mb-0">Gastos</h2>
                <div class="fvd-rg-report-total">
                    <strong class="fvd-rg-report-total__value"><?= $fmtMoney($totalEgresos) ?></strong>
                    <span class="fvd-rg-report-total__n"><?= count($egresos) ?></span>
                </div>
            </div>

            <?php if ($egresos === []): ?>
                <p class="fvd-rg-report-empty">Sin egresos registrados.</p>
            <?php else: ?>
                <ul class="fvd-rg-report-list" id="fvd_rg_report_list">
                    <?php foreach ($egresos as $g): ?>
                        <?php
                        $gid = (int) ($g['id'] ?? 0);
                        $cat = (string) ($g['categoria'] ?? '');
                        $fechaRaw = (string) ($g['fecha'] ?? '');
                        $fechaVal = $fechaRaw !== '' ? date('Y-m-d', strtotime($fechaRaw)) : $fechaHoy;
                        $proveedor = trim((string) ($g['proveedor'] ?? ''));
                        $notas = trim((string) ($g['notas'] ?? ''));
                        $concepto = (string) ($g['concepto'] ?? '');
                        $monto = (float) ($g['monto'] ?? 0);
                        $tieneDetalle = $proveedor !== '' || $notas !== '';
                        ?>
                        <li class="fvd-rg-report-item" tabindex="0" role="button"
                            data-id="<?= $gid ?>"
                            data-fecha="<?= htmlspecialchars($fechaVal) ?>"
                            data-categoria="<?= htmlspecialchars($cat) ?>"
                            data-concepto="<?= htmlspecialchars($concepto, ENT_QUOTES, 'UTF-8') ?>"
                            data-proveedor="<?= htmlspecialchars($proveedor, ENT_QUOTES, 'UTF-8') ?>"
                            data-monto="<?= htmlspecialchars(number_format($monto, 2, '.', '')) ?>"
                            data-notas="<?= htmlspecialchars($notas, ENT_QUOTES, 'UTF-8') ?>">
                            <div class="fvd-rg-report-item__main">
                                <span class="fvd-rg-report-item__fecha"><?= htmlspecialchars(date('d/m', strtotime($fechaVal))) ?></span>
                                <span class="fvd-rg-report-item__concepto" title="<?= htmlspecialchars($concepto) ?>">
                                    <?= htmlspecialchars($concepto) ?>
                                </span>
                                <span class="fvd-rg-report-item__monto"><?= $fmtMoney($monto) ?></span>
                            </div>
                            <?php if ($tieneDetalle): ?>
                            <details class="fvd-rg-report-item__details" onclick="event.stopPropagation()">
                                <summary>+</summary>
                                <div class="fvd-rg-report-item__body">
                                    <span class="fvd-rg-report-item__cat"><?= htmlspecialchars(GastosTorneoService::labelCategoria($cat)) ?></span>
                                    <?php if ($proveedor !== ''): ?>
                                        <span class="fvd-rg-report-item__prov"><?= htmlspecialchars($proveedor) ?></span>
                                    <?php endif; ?>
                                    <?php if ($notas !== ''): ?>
                                        <p class="fvd-rg-report-item__notas"><?= htmlspecialchars($notas) ?></p>
                                    <?php endif; ?>
                                </div>
                            </details>
                            <?php else: ?>
                            <span class="fvd-rg-report-item__cat-inline"><?= htmlspecialchars(GastosTorneoService::labelCategoria($cat)) ?></span>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </aside>
    </div>

    <script>
    (function () {
        var form = document.getElementById('fvd_rg_form');
        if (!form) return;

        var accion = document.getElementById('fvd_rg_accion');
        var movId = document.getElementById('fvd_rg_movimiento_id');
        var modeLabel = document.getElementById('fvd_rg_form_mode_label');
        var btnSubmit = document.getElementById('fvd_rg_btn_submit');
        var btnCancel = document.getElementById('fvd_rg_btn_cancel');
        var btnDelete = document.getElementById('fvd_rg_btn_delete');
        var formDelete = document.getElementById('fvd_rg_form_delete');
        var deleteId = document.getElementById('fvd_rg_delete_id');
        var list = document.getElementById('fvd_rg_report_list');
        var fechaHoy = <?= json_encode($fechaHoy) ?>;

        var fields = {
            fecha: document.getElementById('fvd_rg_fecha'),
            categoria: document.getElementById('fvd_rg_categoria'),
            concepto: document.getElementById('fvd_rg_concepto'),
            proveedor: document.getElementById('fvd_rg_proveedor'),
            monto: document.getElementById('fvd_rg_monto'),
            notas: document.getElementById('fvd_rg_notas')
        };

        function setModeCreate() {
            accion.value = 'guardar';
            movId.value = '';
            modeLabel.textContent = 'Nuevo egreso';
            btnSubmit.innerHTML = '<i class="fas fa-save me-1"></i>Registrar';
            btnCancel.classList.add('d-none');
            btnDelete.classList.add('d-none');
            fields.fecha.value = fechaHoy;
            fields.categoria.selectedIndex = 0;
            fields.concepto.value = '';
            fields.proveedor.value = '';
            fields.monto.value = '';
            fields.notas.value = '';
            if (list) {
                list.querySelectorAll('.fvd-rg-report-item').forEach(function (el) {
                    el.classList.remove('is-selected');
                });
            }
        }

        function setModeEdit(item) {
            accion.value = 'actualizar';
            movId.value = item.getAttribute('data-id') || '';
            modeLabel.textContent = 'Editar egreso #' + movId.value;
            btnSubmit.innerHTML = '<i class="fas fa-check me-1"></i>Guardar cambios';
            btnCancel.classList.remove('d-none');
            btnDelete.classList.remove('d-none');
            fields.fecha.value = item.getAttribute('data-fecha') || fechaHoy;
            fields.categoria.value = item.getAttribute('data-categoria') || 'otros';
            fields.concepto.value = item.getAttribute('data-concepto') || '';
            fields.proveedor.value = item.getAttribute('data-proveedor') || '';
            fields.monto.value = item.getAttribute('data-monto') || '';
            fields.notas.value = item.getAttribute('data-notas') || '';
            if (list) {
                list.querySelectorAll('.fvd-rg-report-item').forEach(function (el) {
                    el.classList.toggle('is-selected', el === item);
                });
            }
            form.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }

        if (list) {
            list.addEventListener('click', function (e) {
                var item = e.target.closest('.fvd-rg-report-item');
                if (!item) return;
                setModeEdit(item);
            });
            list.addEventListener('keydown', function (e) {
                if (e.key !== 'Enter' && e.key !== ' ') return;
                var item = e.target.closest('.fvd-rg-report-item');
                if (!item) return;
                e.preventDefault();
                setModeEdit(item);
            });
        }

        btnCancel.addEventListener('click', setModeCreate);

        btnDelete.addEventListener('click', function () {
            if (!movId.value) return;
            if (!confirm('¿Eliminar este gasto?')) return;
            deleteId.value = movId.value;
            formDelete.submit();
        });
    })();
    </script>

    <?php endif; ?>
</div>
