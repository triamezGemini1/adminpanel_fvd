<?php
/**
 * Panel dos columnas: disponibles (50% izq) | en movimiento (50% der).
 *
 * @var string $movColumnasModo traspaso|carnet
 * @var list<array<string, mixed>> $filasDisponibles
 * @var list<array<string, mixed>> $filasMovimiento
 * @var list<array{id:int,nombre:string}> $otrosClubes
 * @var string $msgBoxId
 * @var int $torneoId
 * @var int $clubContextId
 */
$movColumnasModo = in_array(($movColumnasModo ?? ''), ['traspaso', 'carnet'], true) ? $movColumnasModo : 'carnet';
$filasDisponibles = $filasDisponibles ?? [];
$filasMovimiento = $filasMovimiento ?? [];
$otrosClubes = $otrosClubes ?? [];
$msgBoxId = $msgBoxId ?? 'fvd-mov-msg';
$esTraspaso = $movColumnasModo === 'traspaso';
$colSpanDisp = $esTraspaso ? 5 : 3;
$colSpanQueue = $esTraspaso ? 5 : 4;
$ordenFilas = [];
foreach (array_merge($filasDisponibles, $filasMovimiento) as $i => $r) {
    $uidOrd = (int) ($r['user_id'] ?? 0);
    if ($uidOrd > 0) {
        $ordenFilas[$uidOrd] = $i;
    }
}
$apiRevertirMovimiento = AppHelpers::url('api/fvd_revertir_movimiento_panel.php');

$renderSelectDestino = static function (int $uid, int $destActual = 0) use ($otrosClubes): void {
    ?>
    <select class="form-select form-select-sm fvd-mov-dest" data-user-id="<?= $uid ?>" aria-label="Asociación destino" data-no-toggle="1">
        <option value="">— Elija asociación —</option>
        <?php foreach ($otrosClubes as $oc): ?>
            <option value="<?= (int) $oc['id'] ?>"<?= $destActual === (int) $oc['id'] ? ' selected' : '' ?>>
                <?= htmlspecialchars((string) $oc['nombre']) ?>
            </option>
        <?php endforeach; ?>
    </select>
    <?php
};

$renderFilaDisponible = static function (array $a) use ($esTraspaso, $renderSelectDestino, $ordenFilas): void {
    $uid = (int) ($a['user_id'] ?? 0);
    $sortIdx = (int) ($ordenFilas[$uid] ?? 9999);
    ?>
    <tr class="fvd-mov-row fvd-mov-row--disp" data-user-id="<?= $uid ?>" data-sort-idx="<?= $sortIdx ?>"
        data-persistido="0" tabindex="0" role="button"
        title="<?= $esTraspaso ? 'Clic para elegir asociación destino' : 'Clic para pasar a carnets' ?>">
        <td class="ag-num"><?= (int) ($a['numfvd'] ?? 0) ?></td>
        <td><?= htmlspecialchars((string) ($a['cedula'] ?? '')) ?></td>
        <td><?= htmlspecialchars((string) ($a['nombre'] ?? '')) ?></td>
        <?php if ($esTraspaso): ?>
            <td class="fvd-mov-row__dest-slot" data-no-toggle="1">
                <span class="fvd-mov-dest-placeholder text-muted small">Clic en fila</span>
                <div class="fvd-mov-dest-wrap" hidden>
                    <?php $renderSelectDestino($uid); ?>
                </div>
            </td>
        <?php endif; ?>
    </tr>
    <?php
};

$renderFilaMovimiento = static function (array $a) use ($esTraspaso, $otrosClubes, $ordenFilas): void {
    $uid = (int) ($a['user_id'] ?? 0);
    $sortIdx = (int) ($ordenFilas[$uid] ?? 9999);
    $movId = (int) ($a['movimiento_id'] ?? 0);
    $destActual = FvdMovimientoTorneoHelper::parsearDestinoClubDesdeGrupo((string) ($a['grupo_nombre'] ?? ''));
    $destNombre = '';
    if ($destActual > 0) {
        foreach ($otrosClubes as $oc) {
            if ((int) ($oc['id'] ?? 0) === $destActual) {
                $destNombre = (string) ($oc['nombre'] ?? '');
                break;
            }
        }
    }
    ?>
    <tr class="fvd-mov-row fvd-mov-row--queue" data-user-id="<?= $uid ?>"
        data-sort-idx="<?= $sortIdx ?>"
        data-persistido="<?= $movId > 0 ? '1' : '0' ?>"
        data-movimiento-id="<?= $movId > 0 ? $movId : '' ?>"
        data-club-destino="<?= $destActual > 0 ? $destActual : '' ?>"
        tabindex="0" title="Use Quitar para devolver a disponibles">
        <td class="ag-num"><?= (int) ($a['numfvd'] ?? 0) ?></td>
        <td><?= htmlspecialchars((string) ($a['cedula'] ?? '')) ?></td>
        <td><?= htmlspecialchars((string) ($a['nombre'] ?? '')) ?></td>
        <?php if ($esTraspaso): ?>
            <td class="fvd-mov-row__dest-label">
                <?= $destNombre !== '' ? htmlspecialchars($destNombre) : '<span class="text-muted">—</span>' ?>
            </td>
        <?php endif; ?>
        <td class="fvd-mov-row__actions" data-no-toggle="1">
            <button type="button" class="btn btn-sm fvd-mov-quitar" data-user-id="<?= $uid ?>">
                Quitar
            </button>
        </td>
    </tr>
    <?php
};
?>
<div class="fvd-mov-split" data-modo="<?= htmlspecialchars($movColumnasModo) ?>">
    <section class="fvd-mov-split__col fvd-mov-split__col--disp" aria-label="Atletas disponibles">
        <header class="fvd-mov-split__head">
            <h2 class="fvd-mov-split__title">Disponibles</h2>
            <span class="fvd-mov-split__count" id="fvdMovCountDisp"><?= count($filasDisponibles) ?></span>
        </header>
        <p class="fvd-mov-split__hint">
            <?= $esTraspaso
                ? 'Clic en el atleta para desplegar asociaciones activas; al elegir una, pasa a traspasos.'
                : 'Haga clic en el atleta para pasarlo a carnets.' ?>
        </p>
        <div class="fvd-mov-split__scroll reporte-vista">
            <table class="fvd-table fvd-mov-table table table-sm align-middle mb-0">
                <thead class="fvd-mov-table__head">
                    <tr>
                        <th class="ag-num">Nº FVD</th>
                        <th>Cédula</th>
                        <th>Nombre</th>
                        <?php if ($esTraspaso): ?>
                            <th>Traspaso a</th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody id="fvdMovListDisp">
                    <?php if ($filasDisponibles === []): ?>
                        <tr class="fvd-mov-empty"><td colspan="<?= $colSpanDisp ?>" class="text-muted">Sin atletas disponibles.</td></tr>
                    <?php else: ?>
                        <?php foreach ($filasDisponibles as $a): ?>
                            <?php $renderFilaDisponible($a); ?>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="fvd-mov-split__col fvd-mov-split__col--queue" aria-label="Atletas en movimiento">
        <header class="fvd-mov-split__head">
            <h2 class="fvd-mov-split__title"><?= $esTraspaso ? 'Traspasos' : 'Carnets' ?></h2>
            <span class="fvd-mov-split__count fvd-mov-split__count--queue" id="fvdMovCountQueue"><?= count($filasMovimiento) ?></span>
        </header>
        <p class="fvd-mov-split__hint">
            Use <strong>Quitar</strong> para devolver el atleta a disponibles.
        </p>
        <div class="fvd-mov-split__scroll reporte-vista">
            <table class="fvd-table fvd-mov-table table table-sm align-middle mb-0">
                <thead class="fvd-mov-table__head">
                    <tr>
                        <th class="ag-num">Nº FVD</th>
                        <th>Cédula</th>
                        <th>Nombre</th>
                        <?php if ($esTraspaso): ?>
                            <th class="fvd-mov-col-traspaso">Traspaso a</th>
                        <?php endif; ?>
                        <th class="fvd-mov-col-accion">Acción</th>
                    </tr>
                </thead>
                <tbody id="fvdMovListQueue">
                    <?php if ($filasMovimiento === []): ?>
                        <tr class="fvd-mov-empty"><td colspan="<?= $colSpanQueue ?>" class="text-muted">Sin atletas en movimiento.</td></tr>
                    <?php else: ?>
                        <?php foreach ($filasMovimiento as $a): ?>
                            <?php $renderFilaMovimiento($a); ?>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</div>

<script src="<?= htmlspecialchars(AppHelpers::assetVersion('assets/js/fvd-movimiento-columnas.js')) ?>"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    if (typeof FvdMovimientoColumnas === 'undefined') {
        return;
    }
    FvdMovimientoColumnas.init({
        modo: <?= json_encode($movColumnasModo, JSON_UNESCAPED_UNICODE) ?>,
        torneoId: <?= (int) $torneoId ?>,
        clubContextId: <?= (int) ($clubContextId ?? 0) ?>,
        otrosClubes: <?= json_encode(array_values($otrosClubes), JSON_UNESCAPED_UNICODE) ?>,
        colSpanDisp: <?= (int) $colSpanDisp ?>,
        colSpanQueue: <?= (int) $colSpanQueue ?>,
        apiRevertir: <?= json_encode($apiRevertirMovimiento, JSON_UNESCAPED_UNICODE) ?>,
        apiSolicitar: <?= json_encode($apiSolicitarMovimiento ?? '', JSON_UNESCAPED_UNICODE) ?>,
        csrf: <?= json_encode($csrf, JSON_UNESCAPED_UNICODE) ?>
    });
});
</script>
