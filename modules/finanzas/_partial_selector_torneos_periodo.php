<?php
/**
 * Selector de torneos del periodo lectivo (torneo suelto o campeonato con variantes).
 *
 * @var string $selectorPage
 * @var array{anio: int, inicio: string, fin: string, etiqueta: string} $periodoLectivo
 * @var list<array{key: string, label: string, tipo: string, items: list<array<string, mixed>>}> $gruposTorneo
 * @var int $torneoIdSeleccionado
 * @var string $urlForm
 * @var array<string, scalar> $selectorHiddenExtra
 */
$selectorHiddenExtra = $selectorHiddenExtra ?? [];
?>
<div class="card border-0 shadow-sm mb-3 fvd-selector-torneos-periodo">
    <div class="card-body py-3">
        <form method="get" action="<?= htmlspecialchars($urlForm) ?>" class="row g-2 align-items-end">
            <input type="hidden" name="page" value="<?= htmlspecialchars($selectorPage) ?>">
            <?php foreach (AsociacionAdminHelper::paramsAdminAsoc($selectorHiddenExtra) as $pk => $pv): ?>
                <input type="hidden" name="<?= htmlspecialchars((string) $pk) ?>" value="<?= htmlspecialchars((string) $pv) ?>">
            <?php endforeach; ?>
            <div class="col-12">
                <p class="small text-muted mb-2">
                    Periodo lectivo <strong><?= htmlspecialchars((string) ($periodoLectivo['etiqueta'] ?? '')) ?></strong>
                    (<?= htmlspecialchars((string) ($periodoLectivo['inicio'] ?? '')) ?> – <?= htmlspecialchars((string) ($periodoLectivo['fin'] ?? '')) ?>).
                    <?php if (!empty($selectorHint)): ?>
                        <?= htmlspecialchars((string) $selectorHint) ?>
                    <?php else: ?>
                        Elija un torneo o una variante de campeonato. Los campeonatos pueden mostrar 2 o 3 estados de cuenta según sus modalidades.
                    <?php endif; ?>
                </p>
            </div>
            <div class="col-md-8 col-lg-6">
                <label for="fvd_sel_torneo_id" class="form-label fw-semibold small mb-1">Torneo / campeonato</label>
                <select name="torneo_id" id="fvd_sel_torneo_id" class="form-select form-select-sm" required onchange="this.form.submit()">
                    <option value="">— Seleccione un torneo —</option>
                    <?php foreach ($gruposTorneo as $gr): ?>
                        <?php
                        $tipoGr = (string) ($gr['tipo'] ?? 'torneo');
                        $cntItems = count($gr['items']);
                        ?>
                        <?php if ($cntItems === 1): ?>
                            <?php $it = $gr['items'][0]; $tid = (int) ($it['id'] ?? 0); ?>
                            <option value="<?= $tid ?>" <?= $torneoIdSeleccionado === $tid ? 'selected' : '' ?>>
                                <?= htmlspecialchars((string) ($it['nombre'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                                <?php if ($tipoGr === 'campeonato'): ?> · campeonato<?php endif; ?>
                            </option>
                        <?php else: ?>
                            <optgroup label="<?= htmlspecialchars((string) ($gr['label'] ?? 'Campeonato') . ' (' . $cntItems . ' variantes)', ENT_QUOTES, 'UTF-8') ?>">
                                <?php foreach ($gr['items'] as $it): ?>
                                    <?php $tid = (int) ($it['id'] ?? 0); ?>
                                    <option value="<?= $tid ?>" <?= $torneoIdSeleccionado === $tid ? 'selected' : '' ?>>
                                        <?= htmlspecialchars((string) ($it['nombre'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            </optgroup>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-auto">
                <button type="submit" class="btn btn-sm btn-primary">
                    <i class="fas fa-search me-1"></i>Consultar
                </button>
            </div>
        </form>
        <?php if ($gruposTorneo === []): ?>
            <p class="text-muted small mb-0 mt-2">No hay torneos en el periodo lectivo <?= htmlspecialchars((string) ($periodoLectivo['etiqueta'] ?? '')) ?>.</p>
        <?php endif; ?>
    </div>
</div>
