<?php
require_once __DIR__ . '/../../lib/FvdPaginacionCompacta.php';
if (!class_exists('CSRF', false)) {
    require_once __DIR__ . '/../../config/csrf.php';
}
if (!class_exists('AppHelpers', false)) {
    require_once __DIR__ . '/../../lib/app_helpers.php';
}

$afiliados_page = isset($afiliados_page) ? (int) $afiliados_page : 1;
$afiliados_per_page = isset($afiliados_per_page) ? (int) $afiliados_per_page : FvdPaginacionCompacta::PER_PAGE_DEFAULT;
$afiliados_total_rows = isset($afiliados_total_rows) ? (int) $afiliados_total_rows : count($afiliados ?? []);
$afiliados_total_pages = isset($afiliados_total_pages) ? (int) $afiliados_total_pages : 1;
$sexo = isset($sexo) ? (string) $sexo : 'todos';
$afiliados_resumen = $afiliados_resumen ?? [
    'total' => 0, 'hombres' => 0, 'mujeres' => 0,
    'activos' => 0, 'inactivos' => 0,
    'hombres_activos' => 0, 'mujeres_activos' => 0,
    'hombres_inactivos' => 0, 'mujeres_inactivos' => 0,
];
$entidad_cod = (int) ($club['entidad'] ?? 0);
$qsOrg = 'index.php?page=organizaciones&id=' . (int) $organizacion['id'];
$club_pk = (int) ($club['id'] ?? 0);
if ($club_pk > 0) {
    $qsBase = $qsOrg . '&club_id=' . $club_pk;
} else {
    $qsBase = $qsOrg . '&entidad_id=' . $entidad_cod;
}
$pag_base_url = $qsBase . '&sexo=' . urlencode($sexo);
$torneo_activo_afiliados = isset($torneo_activo_afiliados) ? (int) $torneo_activo_afiliados : 0;
$return_afiliados_url = isset($return_afiliados_url) ? (string) $return_afiliados_url : $qsBase . '&sexo=' . urlencode($sexo) . '&afiliados_page=' . (int) $afiliados_page;
$ocultar_volver_mi_org = class_exists('Auth', false) && Auth::isOperativoSoloAsociacion();
$csrfToken = class_exists('CSRF', false) ? CSRF::token() : '';

$esAfiliadoActivo = static function ($status): bool {
    return (int) $status === 0 || $status === '0';
};
?>
<div class="container-fluid fvd-listado-page fvd-listado-page--mi-org fvd-listado-page--afiliados-refined py-1" id="top-page">
    <?php if (!$ocultar_volver_mi_org): ?>
    <nav aria-label="breadcrumb" class="mb-1 fvd-afiliados-refined__crumb">
        <ol class="breadcrumb mb-0">
            <li class="breadcrumb-item"><a href="index.php?page=home">Inicio</a></li>
            <li class="breadcrumb-item"><a href="<?= htmlspecialchars($qsOrg) ?>"><?= htmlspecialchars($organizacion['nombre']) ?></a></li>
            <li class="breadcrumb-item active"><?= htmlspecialchars($club['nombre']) ?></li>
        </ol>
    </nav>
    <?php endif; ?>

    <?php if (!empty($_GET['success'])): ?>
        <div class="alert alert-success py-2 fvd-afiliados-refined__alert"><?= htmlspecialchars((string) $_GET['success']) ?></div>
    <?php endif; ?>
    <?php if (!empty($_GET['error'])): ?>
        <div class="alert alert-danger py-2 fvd-afiliados-refined__alert"><?= htmlspecialchars((string) $_GET['error']) ?></div>
    <?php endif; ?>

    <div class="fvd-listado-toolbar fvd-listado-toolbar--compact mb-1">
        <?php if (!$ocultar_volver_mi_org): ?>
        <a href="<?= htmlspecialchars($qsOrg) ?>" class="btn btn-outline-secondary btn-sm btn-volver fvd-afiliados-refined__btn">
            <i class="fas fa-arrow-left me-1"></i>Volver
        </a>
        <?php endif; ?>
        <div class="fvd-listado-toolbar-main">
            <div class="min-w-0">
                <h1 class="fvd-listado-title mb-0 fvd-afiliados-refined__title">
                    <i class="fas fa-sitemap me-1 opacity-75"></i><?= htmlspecialchars($club['nombre']) ?>
                </h1>
                <?php if ($entidad_cod > 0 && !$ocultar_volver_mi_org): ?>
                    <p class="fvd-listado-subtitle mb-0 fvd-afiliados-refined__subtitle">ID entidad: <?= $entidad_cod ?></p>
                <?php endif; ?>
            </div>
            <div class="btn-group fvd-listado-filtros fvd-afiliados-refined__filtros" role="group" aria-label="Filtro por género">
                <a href="<?= htmlspecialchars($qsBase . '&sexo=todos') ?>" class="btn btn-sm <?= $sexo === 'todos' ? 'btn-primary' : 'btn-outline-primary' ?>">Todos</a>
                <a href="<?= htmlspecialchars($qsBase . '&sexo=m') ?>" class="btn btn-sm <?= $sexo === 'm' ? 'btn-primary' : 'btn-outline-primary' ?>">Hombres</a>
                <a href="<?= htmlspecialchars($qsBase . '&sexo=f') ?>" class="btn btn-sm <?= $sexo === 'f' ? 'btn-primary' : 'btn-outline-primary' ?>">Mujeres</a>
            </div>
        </div>
    </div>

    <div class="card fvd-afiliados-stats mb-2 border-0 shadow-sm">
        <div class="card-body py-2 px-2">
            <div class="fvd-afiliados-stats-row" role="group" aria-label="Resumen de afiliados">
                <div class="fvd-afiliados-stats-group">
                    <span class="fvd-afiliados-stats-group__title">Total</span>
                    <div class="fvd-afiliados-stats-group__badges">
                        <span class="badge fvd-afiliados-stats-badge fvd-afiliados-stats-badge--total">
                            Total <strong><?= (int) ($afiliados_resumen['total'] ?? 0) ?></strong>
                        </span>
                        <span class="badge fvd-afiliados-stats-badge fvd-afiliados-stats-badge--activos">
                            Activos <strong><?= (int) ($afiliados_resumen['activos'] ?? 0) ?></strong>
                        </span>
                        <span class="badge fvd-afiliados-stats-badge fvd-afiliados-stats-badge--inactivos">
                            Inactivos <strong><?= (int) ($afiliados_resumen['inactivos'] ?? 0) ?></strong>
                        </span>
                    </div>
                </div>
                <div class="fvd-afiliados-stats-group">
                    <span class="fvd-afiliados-stats-group__title">Hombres</span>
                    <div class="fvd-afiliados-stats-group__badges">
                        <span class="badge fvd-afiliados-stats-badge fvd-afiliados-stats-badge--total">
                            Total <strong><?= (int) ($afiliados_resumen['hombres'] ?? 0) ?></strong>
                        </span>
                        <span class="badge fvd-afiliados-stats-badge fvd-afiliados-stats-badge--activos">
                            Activos <strong><?= (int) ($afiliados_resumen['hombres_activos'] ?? 0) ?></strong>
                        </span>
                        <span class="badge fvd-afiliados-stats-badge fvd-afiliados-stats-badge--inactivos">
                            Inactivos <strong><?= (int) ($afiliados_resumen['hombres_inactivos'] ?? 0) ?></strong>
                        </span>
                    </div>
                </div>
                <div class="fvd-afiliados-stats-group">
                    <span class="fvd-afiliados-stats-group__title">Mujeres</span>
                    <div class="fvd-afiliados-stats-group__badges">
                        <span class="badge fvd-afiliados-stats-badge fvd-afiliados-stats-badge--total">
                            Total <strong><?= (int) ($afiliados_resumen['mujeres'] ?? 0) ?></strong>
                        </span>
                        <span class="badge fvd-afiliados-stats-badge fvd-afiliados-stats-badge--activos">
                            Activos <strong><?= (int) ($afiliados_resumen['mujeres_activos'] ?? 0) ?></strong>
                        </span>
                        <span class="badge fvd-afiliados-stats-badge fvd-afiliados-stats-badge--inactivos">
                            Inactivos <strong><?= (int) ($afiliados_resumen['mujeres_inactivos'] ?? 0) ?></strong>
                        </span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="card fvd-listado-card fvd-afiliados-refined__card">
        <div class="card-header fvd-afiliados-refined__card-head"><i class="fas fa-users me-1"></i>Afiliados</div>
        <div class="card-body">
            <?php if (empty($afiliados)): ?>
                <div class="fvd-listado-empty fvd-afiliados-refined__empty">
                    <?php if ($sexo !== 'todos'): ?>
                        No hay afiliados con el filtro seleccionado.
                    <?php else: ?>
                        No se encontraron afiliados para esta asociación.
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover mb-0 fvd-afiliados-refined__table align-middle">
                        <thead>
                            <tr>
                                <th class="fvd-afiliados-refined__th-photo">Foto</th>
                                <th>Nº FVD</th>
                                <th>Cédula</th>
                                <th>Nombre</th>
                                <th>Email</th>
                                <th class="text-center">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($afiliados as $a):
                                $uidRow = (int) ($a['id'] ?? 0);
                                $activo = $esAfiliadoActivo($a['status'] ?? 1);
                                $numfvd = (int) ($a['numfvd'] ?? 0);
                                $photoUrl = !empty($a['photo_path']) ? AppHelpers::userPhotoUrl((string) $a['photo_path']) : '';
                                $cedulaEdit = trim((string) ($a['cedula'] ?? ''));
                                $urlEditarAfiliado = $cedulaEdit !== ''
                                    ? AppHelpers::dashboard('asociacion/afiliar_atleta', array_filter([
                                        'modo' => 'editar',
                                        'user_id' => $uidRow > 0 ? $uidRow : null,
                                        'cedula' => $cedulaEdit,
                                        'club_context_id' => (int) ($club['id'] ?? 0) ?: null,
                                        'torneo_id' => $torneo_activo_afiliados > 0 ? $torneo_activo_afiliados : null,
                                        'return_to' => $return_afiliados_url,
                                    ]))
                                    : '';
                                ?>
                                <tr>
                                    <td class="fvd-afiliados-refined__photo-cell">
                                        <?php if ($photoUrl !== ''): ?>
                                            <img src="<?= htmlspecialchars($photoUrl, ENT_QUOTES, 'UTF-8') ?>" alt="" class="fvd-afiliados-refined__photo">
                                        <?php else: ?>
                                            <span class="fvd-afiliados-refined__photo fvd-afiliados-refined__photo--placeholder" aria-hidden="true">
                                                <i class="fas fa-user"></i>
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="fvd-afiliados-refined__numfvd">
                                        <?= $numfvd > 0 ? htmlspecialchars((string) $numfvd) : '—' ?>
                                    </td>
                                    <td><?= htmlspecialchars((string) ($a['cedula'] ?? '—')) ?></td>
                                    <td><?= htmlspecialchars((string) ($a['nombre'] ?? '')) ?></td>
                                    <td class="fvd-afiliados-refined__email">
                                        <?= htmlspecialchars((string) ($a['email'] ?? '—')) ?>
                                    </td>
                                    <td class="text-center fvd-afiliados-refined__actions">
                                        <div class="d-inline-flex align-items-center justify-content-center gap-2 flex-wrap">
                                            <?php if ($urlEditarAfiliado !== ''): ?>
                                                <a href="<?= htmlspecialchars($urlEditarAfiliado, ENT_QUOTES, 'UTF-8') ?>"
                                                   class="btn btn-sm btn-outline-primary fvd-afiliados-refined__btn-edit"
                                                   title="Editar con formulario de afiliación">
                                                    <i class="fas fa-user-edit"></i><span class="d-none d-lg-inline ms-1">Editar</span>
                                                </a>
                                            <?php endif; ?>
                                            <form method="post" action="<?= htmlspecialchars($qsBase . '&sexo=' . urlencode($sexo) . '&afiliados_page=' . (int) $afiliados_page, ENT_QUOTES, 'UTF-8') ?>" class="d-inline-block mb-0">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="post_action" value="toggle_afiliado_status">
                                            <input type="hidden" name="user_id" value="<?= $uidRow ?>">
                                            <input type="hidden" name="return_sexo" value="<?= htmlspecialchars($sexo, ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="return_afiliados_page" value="<?= (int) $afiliados_page ?>">
                                            <div class="form-check form-switch d-inline-flex justify-content-center mb-0 fvd-afiliados-refined__switch">
                                                <input class="form-check-input" type="checkbox" role="switch"
                                                       id="afiliado_switch_<?= $uidRow ?>"
                                                       <?= $activo ? 'checked' : '' ?>
                                                       <?= $uidRow === (int) Auth::id() ? 'disabled title="No puede cambiar su propio estado"' : '' ?>
                                                       onchange="if(!this.disabled){this.form.submit();}"
                                                       aria-label="<?= $activo ? 'Desactivar' : 'Activar' ?> afiliado">
                                            </div>
                                        </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?= FvdPaginacionCompacta::render(
                    $afiliados_page,
                    $afiliados_total_pages,
                    $afiliados_total_rows,
                    $afiliados_per_page,
                    $pag_base_url,
                    'afiliados_page',
                    'afiliados'
                ) ?>
            <?php endif; ?>
        </div>
    </div>
</div>
