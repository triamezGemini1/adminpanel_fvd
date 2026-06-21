<?php
/**
 * Layout admin general: panel operativo (izquierda) + columna de asociaciones (12% derecha).
 *
 * @var list<array{codigo:int,id:int,nombre:string,entidad:int}> $clubesSidebar
 * @var int $cid
 * @var callable $panelQs
 * @var int $torneoPanelId
 * @var int $torneoHighlight
 */
if (!class_exists('EntidadFvdCatalogo', false)) {
    require_once __DIR__ . '/../../../lib/EntidadFvdCatalogo.php';
}
$clubesSidebar = $clubesSidebar ?? [];
$sidebarQs = static function (int $clubId) use ($torneoPanelId, $torneoHighlight): array {
    $q = ['club_id' => $clubId];
    if ($torneoPanelId > 0) {
        $q['torneo_id'] = $torneoPanelId;
    }
    if ($torneoHighlight > 0) {
        $q['torneo_nuevo'] = $torneoHighlight;
    }

    return $q;
};
?>
<div class="asoc-admin-gral-shell">
    <div class="asoc-admin-gral-shell__main">
        <?php include __DIR__ . '/_panel_operativo_body.php'; ?>
    </div>
    <aside class="asoc-admin-gral-shell__rail" aria-label="Asociaciones de la organización">
        <div class="asoc-admin-gral-rail__head">
            <span class="asoc-admin-gral-rail__title">Asociaciones</span>
        </div>
        <nav class="asoc-admin-gral-rail__nav">
            <?php if ($clubesSidebar === []): ?>
                <p class="asoc-admin-gral-rail__empty">No hay asociaciones activas afiliadas.</p>
            <?php else: ?>
                <ul class="asoc-admin-gral-rail__list list-unstyled mb-0">
                    <?php foreach ($clubesSidebar as $cx): ?>
                        <?php
                        $cxId = (int) ($cx['id'] ?? 0);
                        if ($cxId <= 0) {
                            continue;
                        }
                        $cxCod = (int) ($cx['codigo'] ?? $cx['entidad'] ?? 0);
                        $cxNombre = trim((string) ($cx['nombre'] ?? ''));
                        $cxHref = AppHelpers::dashboard('asociacion_panel', $sidebarQs($cxId));
                        $cxActivo = $cxId === (int) $cid;
                        $cxEtiqueta = EntidadFvdCatalogo::etiqueta($cxCod > 0 ? $cxCod : $cxId, $cxNombre);
                        ?>
                        <li>
                            <a href="<?= htmlspecialchars($cxHref, ENT_QUOTES, 'UTF-8') ?>"
                               class="asoc-admin-gral-rail__link<?= $cxActivo ? ' is-active' : '' ?>"
                               title="<?= htmlspecialchars($cxEtiqueta) ?>"
                               <?= $cxActivo ? ' aria-current="page"' : '' ?>>
                                <span class="asoc-admin-gral-rail__label"><?= htmlspecialchars($cxEtiqueta) ?></span>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </nav>
    </aside>
</div>
