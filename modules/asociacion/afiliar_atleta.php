<?php

declare(strict_types=1);

if (!defined('APP_BOOTSTRAPPED')) {
    require_once __DIR__ . '/../../config/bootstrap.php';
}
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../config/csrf.php';
require_once __DIR__ . '/../../lib/AsociacionAdminHelper.php';
require_once __DIR__ . '/../../lib/FvdAfiliacionAtletaService.php';
require_once __DIR__ . '/../../lib/FvdDelegadoReporteService.php';
require_once __DIR__ . '/../../lib/FvdMovimientoTorneoHelper.php';
require_once __DIR__ . '/../../lib/app_helpers.php';
require_once __DIR__ . '/../../lib/FvdAdminGate.php';
require_once __DIR__ . '/../../lib/EntidadFvdCatalogo.php';

FvdAdminGate::rejectPageIfDisabled('asociacion/afiliar_atleta');

Auth::requireRole(['admin_general', 'admin_torneo', 'admin_club']);

if (!AsociacionAdminHelper::usuarioTieneAccesoModulosAsociacion()) {
    http_response_code(403);
    echo '<div class="alert alert-danger m-4">Acceso restringido al administrador de asociación.</div>';
    return;
}

$pdo = DB::pdo();
$user = Auth::user();
$role = (string) ($user['role'] ?? '');
$club = Auth::clubOperativoAsociacion();
$esAdmin = Auth::isAdminGeneral();
if ($club === null && !$esAdmin) {
    echo '<div class="alert alert-warning m-4">No se encontró la asociación asignada.</div>';
    return;
}

$torneoId = (int) ($_GET['torneo_id'] ?? $_POST['torneo_id'] ?? 0);
if ($torneoId < 1) {
    $torneoId = (int) (FvdMovimientoTorneoHelper::torneoActivoId($pdo) ?? 0);
}
$modo = trim((string) ($_GET['modo'] ?? 'nuevo'));
$urlPanel = AsociacionAdminHelper::urlPanelAsociacion(array_filter(['torneo_id' => $torneoId ?: null]));
$returnToRaw = trim((string) ($_GET['return_to'] ?? $_POST['return_to'] ?? ''));
$returnToUrl = $returnToRaw !== '' ? AppHelpers::resolveReturnToUrl($returnToRaw, $urlPanel) : '';
$mensaje = '';
$error = '';
$userEdit = null;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    CSRF::validate();
    $uploadDir = dirname(__DIR__, 2) . '/public/upload/afiliaciones';
    if (!is_dir($uploadDir) && !@mkdir($uploadDir, 0755, true)) {
        $error = 'No se pudo crear la carpeta de subidas.';
    } else {
        $cedulaBase = FvdMovimientoTorneoHelper::normalizarCedula((string) ($_POST['cedula'] ?? ''));
        $rutas = ['foto' => null, 'cedula_img' => null];
        $allowed = ['jpg' => true, 'jpeg' => true, 'png' => true, 'webp' => true];
        foreach (['foto_atleta' => 'foto', 'imagen_cedula' => 'cedula_img'] as $field => $key) {
            if (!isset($_FILES[$field]) || ($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            if (($_FILES[$field]['error'] ?? 0) !== UPLOAD_ERR_OK) {
                $error = 'Error al subir imagen.';
                break;
            }
            $ext = strtolower(pathinfo((string) $_FILES[$field]['name'], PATHINFO_EXTENSION));
            if (!isset($allowed[$ext])) {
                $error = 'Formato de imagen no permitido (JPG, PNG, WebP).';
                break;
            }
            $safe = preg_replace('/\W/', '_', $cedulaBase) ?: 'ced';
            $name = $safe . '_' . $key . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
            if (move_uploaded_file($_FILES[$field]['tmp_name'], $uploadDir . '/' . $name)) {
                $rutas[$key === 'foto' ? 'foto' : 'cedula_img'] = 'upload/afiliaciones/' . $name;
            }
        }
        if ($error === '') {
            try {
                $clubContextPost = (int) ($_POST['club_context_id'] ?? 0);
                $clubGuardar = FvdAfiliacionAtletaService::resolverClubContexto($pdo, $club, $clubContextPost);
                $res = FvdAfiliacionAtletaService::guardar($pdo, $_POST, $rutas, $clubGuardar, $esAdmin);
                $tidOk = (int) ($res['torneo_id'] ?? 0);
                $returnPost = trim((string) ($_POST['return_to'] ?? ''));
                if ($returnPost !== '') {
                    $dest = AppHelpers::resolveReturnToUrl($returnPost, $urlPanel);
                    $sep = strpos($dest, '?') !== false ? '&' : '?';
                    header('Location: ' . $dest . $sep . 'success=' . urlencode('Afiliado actualizado correctamente.'));
                    exit;
                }
                $params = array_filter([
                    'torneo_id' => $tidOk > 0 ? $tidOk : ($torneoId > 0 ? $torneoId : null),
                    'ok' => 1,
                    'cedula' => FvdMovimientoTorneoHelper::normalizarCedula((string) ($_POST['cedula'] ?? '')),
                ]);
                // Embebido en SPA: volver al mismo formulario (iframe).
                if (!empty($_POST['embed']) || !empty($_GET['embed'])) {
                    $qs = http_build_query(array_merge($params, ['embed' => 1]));
                    header('Location: ' . AppHelpers::url('pages/asociacion/afiliar.php') . ($qs !== '' ? '?' . $qs : ''));
                    exit;
                }
                header('Location: ' . AppHelpers::dashboard('asociacion/afiliar_atleta', $params));
                exit;
            } catch (Throwable $e) {
                $error = $e->getMessage();
            }
        }
    }
}

$cedulaGet = trim((string) ($_GET['cedula'] ?? ''));
$userIdGet = (int) ($_GET['user_id'] ?? 0);
$clubContextId = (int) ($_GET['club_context_id'] ?? $_POST['club_context_id'] ?? $_GET['club_id'] ?? 0);
$clubAcceso = FvdAfiliacionAtletaService::resolverClubContexto($pdo, $club, $clubContextId);
if ($clubContextId < 1 && $clubAcceso !== null) {
    $clubContextId = (int) ($clubAcceso['id'] ?? 0);
}
$errorCarga = '';
$afiliadoOtraAsoc = false;
$afiliadoMismaAsoc = false;
$asociacionOtraNombre = '';
$asociacionMensaje = '';
$formSoloLectura = false;
$vistaSoloLectura = isset($_GET['vista']) && (string) $_GET['vista'] === '1';
if ($vistaSoloLectura) {
    $formSoloLectura = true;
}
$esAdminAsocContext = $esAdmin && AsociacionAdminHelper::enContextoAdminAsoc();
$clubesOrganizacion = [];

$aplicarVerificacionAfiliado = static function (array $ver) use (
    &$userEdit,
    &$modo,
    &$errorCarga,
    &$afiliadoOtraAsoc,
    &$afiliadoMismaAsoc,
    &$asociacionOtraNombre,
    &$asociacionMensaje,
    &$formSoloLectura,
    $esAdmin
): void {
    if (!empty($ver['otra_asociacion']) && ($ver['user'] ?? null) !== null) {
        $userEdit = $ver['user'];
        $afiliadoOtraAsoc = true;
        $asociacionOtraNombre = trim((string) ($ver['asociacion_nombre'] ?? ''));
        $asociacionMensaje = trim((string) ($ver['message'] ?? ''));
        if (!$esAdmin) {
            $userEdit['id'] = 0;
            $formSoloLectura = true;
        } elseif ($modo === 'nuevo') {
            $modo = 'editar';
        }
        return;
    }
    if ($ver['allowed'] && ($ver['user'] ?? null) !== null) {
        $userEdit = $ver['user'];
        $afiliadoMismaAsoc = !empty($ver['misma_asociacion']);
        $asociacionOtraNombre = trim((string) ($ver['asociacion_nombre'] ?? ''));
        $asociacionMensaje = trim((string) ($ver['message'] ?? ''));
        if ($modo === 'nuevo') {
            $modo = 'editar';
        }
    } elseif (!$ver['allowed']) {
        $errorCarga = (string) ($ver['message'] ?? 'No se pudo cargar el afiliado seleccionado.');
    }
};

if ($userIdGet > 0) {
    $verId = FvdAfiliacionAtletaService::verificarAccesoPorId($pdo, $userIdGet, $clubAcceso, $esAdmin);
    $aplicarVerificacionAfiliado($verId);
}
if ($userEdit === null && $cedulaGet !== '') {
    $ver = FvdAfiliacionAtletaService::verificarAccesoConsultaCedula($pdo, $cedulaGet, $clubAcceso, $esAdmin);
    $aplicarVerificacionAfiliado($ver);
}

if ($esAdmin && ($afiliadoOtraAsoc || $esAdminAsocContext || $clubContextId > 0)) {
    // Admin general: todas las asociaciones activas (sin validar cod_org).
    $clubesOrganizacion = AsociacionAdminHelper::listarClubesActivosParaPanelAdminGral($pdo);
}

$clubDestinoDefault = (int) ($clubAcceso['id'] ?? $clubContextId ?? 0);
if ($clubDestinoDefault < 1 && $club !== null) {
    $clubDestinoDefault = (int) ($club['id'] ?? 0);
}

$ocultarListado = $modo === 'editar' || $returnToUrl !== '';
$sexoForm = FvdAfiliacionAtletaService::normalizarSexoForm($userEdit['sexo'] ?? 1);

$apiCedula = AppHelpers::url('api/fvd_afiliacion_check_cedula.php');
$apiUsuario = AppHelpers::url('api/fvd_afiliacion_get_usuario.php');
$csrf = CSRF::token();
$readonlyCedula = $modo === 'editar' && $userEdit !== null;
$fotoPrev = $userEdit ? (string) ($userEdit['foto_url'] ?? $userEdit['urlimgfoto'] ?? $userEdit['photo_path'] ?? '') : '';
$cedPrev = $userEdit ? (string) ($userEdit['cedula_img_url'] ?? $userEdit['urlimgcedula'] ?? $userEdit['foto_cedula'] ?? '') : '';
$fotoPrevUrl = $fotoPrev !== '' ? AppHelpers::userPhotoUrl($fotoPrev) : '';
$cedPrevUrl = $cedPrev !== '' ? AppHelpers::userPhotoUrl($cedPrev) : '';
if ($userEdit !== null) {
    $userEdit['foto_prev_url'] = $fotoPrevUrl;
    $userEdit['cedula_prev_url'] = $cedPrevUrl;
}
$userEditJson = $userEdit !== null
    ? json_encode($userEdit, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP)
    : 'null';
$cssFvd = AppHelpers::url(AppHelpers::assetVersion('assets/css/fvd-afiliacion-forms.css'));
$nomAsociacion = $club !== null ? trim((string) ($club['nombre'] ?? '')) : '';
$swalFlash = null;
if ($error !== '') {
    $swalFlash = ['icon' => 'error', 'title' => 'No se pudo guardar', 'text' => $error];
} elseif ($errorCarga !== '') {
    $swalFlash = ['icon' => 'warning', 'title' => 'Afiliado no cargado', 'text' => $errorCarga];
}
$numfvdVal = (int) ($userEdit['numfvd'] ?? 0);
$okGuardado = isset($_GET['ok']) && (int) $_GET['ok'] === 1;
$cedulaDestacada = $okGuardado
    ? FvdMovimientoTorneoHelper::normalizarCedula((string) ($_GET['cedula'] ?? ''))
    : '';
$listaAfiliados = [];
if (!$ocultarListado && $club !== null && $torneoId > 0) {
    $listaAfiliados = FvdDelegadoReporteService::reporteAfiliacionesDesdeMovimiento(
        $pdo,
        (int) ($club['id'] ?? 0),
        $torneoId
    );
}
?>
<link rel="stylesheet" href="<?= htmlspecialchars($cssFvd) ?>">
<div class="fvd-afiliacion-wrap">
    <nav aria-label="breadcrumb" class="mb-3">
        <ol class="breadcrumb breadcrumb--fvd mb-0">
            <?php if ($returnToUrl !== ''): ?>
                <li class="breadcrumb-item"><a href="<?= htmlspecialchars($returnToUrl) ?>">Listado de afiliados</a></li>
            <?php else: ?>
                <li class="breadcrumb-item"><a href="<?= htmlspecialchars($urlPanel) ?>">Panel asociación</a></li>
            <?php endif; ?>
            <li class="breadcrumb-item active"><?= $modo === 'editar' ? 'Editar afiliado' : 'Afiliar atleta' ?></li>
        </ol>
    </nav>

    <div class="afiliacion-card afiliacion-card--form afiliacion-card--celeste">
        <header class="afiliacion-card__head">
            <?php if (!empty($_GET['embed']) || !empty($_POST['embed'])): ?>
            <div class="afiliacion-card__nav">
                <button type="button" class="btn afiliacion-btn-listado" id="btnVolverListadoAfil">
                    ← Listado de afiliaciones
                </button>
            </div>
            <?php endif; ?>
            <h2 class="afiliacion-title-center"><?= $modo === 'editar' ? 'Editar afiliado' : 'Afiliación de atleta' ?></h2>
            <?php if ($nomAsociacion !== ''): ?>
                <p class="afiliacion-asoc-center"><?= htmlspecialchars($nomAsociacion) ?></p>
            <?php endif; ?>
            <p class="afiliacion-hint-center"><?= $modo === 'editar'
                ? 'Actualice los datos del afiliado y guarde los cambios.'
                : 'Consulte la cédula al salir del campo. Sin Nº FVD la alta queda pendiente de validación FVD.' ?></p>
        </header>

        <div id="afiliacionAvisoAsoc" class="afiliacion-aviso-asoc<?= $afiliadoOtraAsoc && !$esAdmin ? ' afiliacion-aviso-asoc--warning' : ' afiliacion-aviso-asoc--info' ?>" role="status"<?= ($afiliadoOtraAsoc || $afiliadoMismaAsoc) && $asociacionMensaje !== '' ? '' : ' hidden' ?>>
            <i class="fas fa-info-circle" aria-hidden="true"></i>
            <span id="afiliacionAvisoAsocText"><?= ($afiliadoOtraAsoc || $afiliadoMismaAsoc) && $asociacionMensaje !== ''
                ? htmlspecialchars($asociacionMensaje, ENT_QUOTES, 'UTF-8')
                : '' ?></span>
        </div>

            <form method="post" enctype="multipart/form-data" id="formAfiliarAtleta" class="afiliacion-form-layout<?= $formSoloLectura ? ' afiliacion-form-layout--readonly' : '' ?>">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
            <?php if (!empty($_GET['embed']) || !empty($_POST['embed'])): ?>
                <input type="hidden" name="embed" value="1">
            <?php endif; ?>
            <input type="hidden" name="user_id" id="user_id" value="<?= (int) ($userEdit['id'] ?? $_POST['user_id'] ?? 0) ?>">
            <?php if ($modo === 'editar' || $returnToUrl !== ''): ?>
                <input type="hidden" name="solo_actualizar" value="1">
            <?php endif; ?>
            <?php if ($clubContextId > 0): ?>
                <input type="hidden" name="club_context_id" value="<?= (int) $clubContextId ?>">
            <?php endif; ?>
            <?php if ($returnToRaw !== ''): ?>
                <input type="hidden" name="return_to" value="<?= htmlspecialchars($returnToRaw, ENT_QUOTES, 'UTF-8') ?>">
            <?php endif; ?>
            <?php if ($torneoId > 0): ?>
                <input type="hidden" name="torneo_id" value="<?= (int) $torneoId ?>">
            <?php endif; ?>

            <div class="afiliacion-page-split<?= $ocultarListado ? ' afiliacion-page-split--solo-form' : '' ?>">
                <div class="afiliacion-left-col">
                    <div class="afiliacion-form-cols">
                        <section class="afiliacion-datos-col" aria-label="Datos personales">
                            <h3 class="afiliacion-col-title">Datos personales</h3>
                            <div class="afiliacion-fields-pane">
                                <div class="afiliacion-row afiliacion-row--cedula-nombre">
                                    <div class="afiliacion-field afiliacion-field--cedula">
                                        <span class="form-label" id="lbl-cedula">Cédula *</span>
                                        <div class="afiliacion-cedula-tools">
                                            <input type="text" class="form-control" name="cedula" id="cedula" required maxlength="20"
                                                   value="<?= htmlspecialchars((string) ($userEdit['cedula'] ?? $cedulaGet)) ?>"
                                                   autocomplete="off"
                                                   aria-labelledby="lbl-cedula"
                                                   placeholder="Ej. V-12345678"
                                                   <?= $readonlyCedula ? 'readonly' : '' ?>>
                                            <button type="button" class="afiliacion-cedula-btn afiliacion-cedula-btn--nueva" id="btnNuevaCedula" title="Limpiar todo e iniciar búsqueda de otra cédula">
                                                <i class="fas fa-id-card" aria-hidden="true"></i>
                                                <span>Nueva cédula</span>
                                            </button>
                                        </div>
                                        <span class="afiliacion-cedula-hint">La consulta se ejecuta al salir del campo (sin botón Buscar).</span>
                                    </div>
                                    <label class="afiliacion-field afiliacion-field--nombre">
                                        <span class="form-label">Nombre completo *</span>
                                        <input type="text" class="form-control" name="nombre" id="nombre" required
                                               value="<?= htmlspecialchars((string) ($userEdit['nombre'] ?? '')) ?>">
                                    </label>
                                </div>

                                <div class="afiliacion-row afiliacion-row--line2">
                                    <label class="afiliacion-field">
                                        <span class="form-label">Sexo</span>
                                        <select class="form-select" name="sexo" id="sexo">
                                            <option value="1" <?= $sexoForm === 1 ? 'selected' : '' ?>>Masculino</option>
                                            <option value="2" <?= $sexoForm === 2 ? 'selected' : '' ?>>Femenino</option>
                                        </select>
                                    </label>
                                    <label class="afiliacion-field">
                                        <span class="form-label">Fecha de nacimiento</span>
                                        <input type="date" class="form-control" name="fechnac" id="fechnac"
                                               value="<?= htmlspecialchars(substr((string) ($userEdit['fechnac'] ?? ''), 0, 10)) ?>">
                                    </label>
                                    <label class="afiliacion-field afiliacion-field--categ">
                                        <span class="form-label">Categoría (edad)</span>
                                        <input type="text" class="form-control afiliacion-categoria-input" id="categoria_edad"
                                               readonly tabindex="-1" value="—" aria-live="polite">
                                    </label>
                                    <label class="afiliacion-field afiliacion-field--numfvd">
                                        <span class="form-label">Nº FVD</span>
                                        <?php if ($esAdmin): ?>
                                            <input type="number" class="form-control" name="numfvd" id="numfvd" min="0"
                                                   value="<?= $numfvdVal ?>">
                                        <?php else: ?>
                                            <input type="text" class="form-control" id="numfvd_display" readonly
                                                   value="<?= $numfvdVal > 0 ? (string) $numfvdVal : 'Pendiente asignación' ?>">
                                            <input type="hidden" name="numfvd" id="numfvd" value="<?= $numfvdVal ?>">
                                        <?php endif; ?>
                                    </label>
                                </div>

                                <div class="afiliacion-row afiliacion-row--line3">
                                    <label class="afiliacion-field">
                                        <span class="form-label">Teléfono</span>
                                        <input type="text" class="form-control" name="celular" id="celular" maxlength="20"
                                               value="<?= htmlspecialchars((string) ($userEdit['celular'] ?? '')) ?>">
                                    </label>
                                    <label class="afiliacion-field">
                                        <span class="form-label">Email *</span>
                                        <input type="email" class="form-control" name="email" id="email" required
                                               value="<?= htmlspecialchars((string) ($userEdit['email'] ?? '')) ?>">
                                    </label>
                                </div>

                                <?php if ($esAdmin && ($afiliadoOtraAsoc || $clubesOrganizacion !== [])): ?>
                                <div class="afiliacion-row" id="afiliacionCambioAsocRow"<?= $afiliadoOtraAsoc ? '' : ' hidden' ?>>
                                    <label class="afiliacion-field afiliacion-field--club-admin">
                                        <span class="form-label">Asociación destino *</span>
                                        <?php if ($clubesOrganizacion !== []): ?>
                                            <select class="form-select" name="club_destino_id" id="club_destino_id">
                                                <?php foreach ($clubesOrganizacion as $cx): ?>
                                                    <?php
                                                    $cxClubId = (int) ($cx['id'] ?? 0);
                                                    if ($cxClubId < 1) {
                                                        continue;
                                                    }
                                                    $cxCod = (int) ($cx['codigo'] ?? $cx['entidad'] ?? 0);
                                                    $cxLabel = EntidadFvdCatalogo::etiqueta($cxCod > 0 ? $cxCod : $cxClubId, (string) ($cx['nombre'] ?? ''));
                                                    ?>
                                                    <option value="<?= $cxClubId ?>"<?= $cxClubId === $clubDestinoDefault ? ' selected' : '' ?>>
                                                        <?= htmlspecialchars($cxLabel, ENT_QUOTES, 'UTF-8') ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        <?php else: ?>
                                            <input type="number" class="form-control" name="club_destino_id" id="club_destino_id" min="1"
                                                   value="<?= $clubDestinoDefault > 0 ? $clubDestinoDefault : (int) ($userEdit['club_id'] ?? 0) ?>" required>
                                        <?php endif; ?>
                                        <span class="form-text">Seleccione la asociación a la que se transferirá el afiliado al guardar.</span>
                                    </label>
                                </div>
                                <?php elseif ($esAdmin && $club === null): ?>
                                <div class="afiliacion-row">
                                    <label class="afiliacion-field afiliacion-field--club-admin">
                                        <span class="form-label">Club / asociación (ID)</span>
                                        <input type="number" class="form-control" name="club_id" min="1"
                                               value="<?= (int) ($userEdit['club_id'] ?? 0) ?>">
                                    </label>
                                </div>
                                <?php endif; ?>
                            </div>
                        </section>

                        <section class="afiliacion-media-col" aria-label="Foto y cédula">
                            <h3 class="afiliacion-col-title">Documentos</h3>
                            <div class="afiliacion-media-stack">
                                <div class="afiliacion-media-block">
                                    <span class="form-label d-block mb-1">Foto carnet</span>
                                    <input type="file" name="foto_atleta" id="foto_atleta" class="form-control form-control-sm"
                                           accept="image/jpeg,image/png,image/webp" aria-label="Foto carnet">
                                    <div class="afiliacion-preview afiliacion-preview--zoom" id="preview_foto">
                                        <?php if ($fotoPrevUrl !== ''): ?>
                                            <img src="<?= htmlspecialchars($fotoPrevUrl) ?>" alt="" class="afiliacion-preview-img" id="img_preview_foto" style="display:block">
                                        <?php else: ?>
                                            <span class="afiliacion-preview-ph">Vista previa foto</span>
                                            <img src="" alt="" class="afiliacion-preview-img" id="img_preview_foto">
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div class="afiliacion-media-block">
                                    <span class="form-label d-block mb-1">Imagen cédula</span>
                                    <input type="file" name="imagen_cedula" id="imagen_cedula" class="form-control form-control-sm"
                                           accept="image/jpeg,image/png,image/webp" aria-label="Imagen cédula">
                                    <div class="afiliacion-preview afiliacion-preview--zoom" id="preview_cedula">
                                        <?php if ($cedPrevUrl !== ''): ?>
                                            <img src="<?= htmlspecialchars($cedPrevUrl) ?>" alt="" class="afiliacion-preview-img" id="img_preview_cedula" style="display:block">
                                        <?php else: ?>
                                            <span class="afiliacion-preview-ph">Vista previa cédula</span>
                                            <img src="" alt="" class="afiliacion-preview-img" id="img_preview_cedula">
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </section>
                    </div>

                    <div class="afiliacion-actions afiliacion-actions--center">
                        <button type="submit" class="btn fvd-btn-primary" id="btnGuardarAfiliacion"<?= $formSoloLectura ? ' hidden' : '' ?>>
                            <i class="fas fa-save me-1"></i><?= ($modo === 'editar' || $returnToUrl !== '') ? 'Guardar cambios' : 'Guardar afiliación' ?>
                        </button>
                    </div>
                </div>

                <?php if (!$ocultarListado): ?>
                <aside class="afiliacion-list-pane" aria-label="Afiliados del torneo">
                    <h3 class="afiliacion-block-title">Afiliados del torneo</h3>
                    <?php if ($torneoId < 1): ?>
                        <p class="text-muted small mb-0">Seleccione un torneo activo para ver el listado.</p>
                    <?php else: ?>
                        <p class="afiliacion-list-meta text-muted small mb-2"><?= count($listaAfiliados) ?> registro(s)</p>
                        <div class="afiliacion-list-scroll reporte-vista">
                            <table class="fvd-table table table-sm align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th class="ag-num">Nº FVD</th>
                                        <th>Cédula</th>
                                        <th>Nombre</th>
                                        <th></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if ($listaAfiliados === []): ?>
                                        <tr><td colspan="4" class="text-muted">Sin afiliaciones aún.</td></tr>
                                    <?php else: ?>
                                        <?php foreach ($listaAfiliados as $a): ?>
                                            <?php
                                            $cedFila = FvdMovimientoTorneoHelper::normalizarCedula((string) ($a['cedula'] ?? ''));
                                            $filaNueva = $cedulaDestacada !== '' && $cedFila === $cedulaDestacada;
                                            $uidFila = (int) ($a['user_id'] ?? $a['id'] ?? 0);
                                            $ed = AppHelpers::dashboard('asociacion/afiliar_atleta', array_filter([
                                                'modo' => 'editar',
                                                'user_id' => $uidFila > 0 ? $uidFila : null,
                                                'cedula' => (string) ($a['cedula'] ?? ''),
                                                'torneo_id' => $torneoId > 0 ? $torneoId : null,
                                                'return_to' => $returnToRaw !== '' ? $returnToRaw : null,
                                            ]));
                                            ?>
                                            <tr<?= $filaNueva ? ' class="fvd-row-nueva-afiliacion afiliacion-list-row-selectable"' : ' class="afiliacion-list-row-selectable"' ?>
                                                data-user-id="<?= $uidFila ?>"
                                                title="Clic para cargar en el formulario">
                                                <td class="ag-num"><?= (int) ($a['numfvd'] ?? 0) ?></td>
                                                <td><?= htmlspecialchars((string) ($a['cedula'] ?? '')) ?></td>
                                                <td><?= htmlspecialchars((string) ($a['nombre'] ?? '')) ?></td>
                                                <td class="text-nowrap">
                                                    <a class="btn btn-sm fvd-btn-secondary py-0 px-1" href="<?= htmlspecialchars($ed) ?>">Editar</a>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </aside>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>
<script>
(function () {
    var CATEGORIAS_FVD = [
        { min: 0, max: 12, label: 'Infantil' },
        { min: 13, max: 17, label: 'Juvenil' },
        { min: 18, max: 49, label: 'Mayor / Absoluto' },
        { min: 50, max: 59, label: 'Máster A' },
        { min: 60, max: 69, label: 'Máster B' },
        { min: 70, max: 120, label: 'Máster C' }
    ];
    var swalFlash = <?= json_encode($swalFlash, JSON_UNESCAPED_UNICODE) ?>;
    var apiCedula = <?= json_encode($apiCedula, JSON_UNESCAPED_UNICODE) ?>;
    var apiUsuario = <?= json_encode($apiUsuario, JSON_UNESCAPED_UNICODE) ?>;
    var clubContextId = <?= (int) $clubContextId ?>;
    var userEditInicial = <?= $userEditJson ?>;
    var afiliadoOtraAsocInicial = <?= $afiliadoOtraAsoc ? 'true' : 'false' ?>;
    var afiliadoMismaAsocInicial = <?= $afiliadoMismaAsoc ? 'true' : 'false' ?>;
    var asociacionMensajeInicial = <?= json_encode($asociacionMensaje, JSON_UNESCAPED_UNICODE) ?>;
    var formSoloLecturaInicial = <?= $formSoloLectura ? 'true' : 'false' ?>;
    var esAdminGeneral = <?= $esAdmin ? 'true' : 'false' ?>;
    var ultimaCedulaConsultada = '';

    function mostrarAvisoAsoc(mensaje, esWarning) {
        var box = document.getElementById('afiliacionAvisoAsoc');
        var txt = document.getElementById('afiliacionAvisoAsocText');
        var msg = String(mensaje || '').trim();
        if (box) {
            box.hidden = msg === '';
            box.classList.toggle('afiliacion-aviso-asoc--warning', !!esWarning);
            box.classList.toggle('afiliacion-aviso-asoc--info', !esWarning);
        }
        if (txt) {
            txt.textContent = msg;
        }
    }

    function ocultarAvisoAsoc() {
        mostrarAvisoAsoc('', false);
    }

    function toggleCambioAsocRow(visible) {
        var row = document.getElementById('afiliacionCambioAsocRow');
        if (row) {
            row.hidden = !visible;
        }
        var sel = document.getElementById('club_destino_id');
        if (sel) {
            sel.required = !!visible;
            sel.disabled = false;
        }
    }

    function setFormReadonly(readonly) {
        var form = document.getElementById('formAfiliarAtleta');
        if (form) {
            form.classList.toggle('afiliacion-form-layout--readonly', !!readonly);
        }
        var btn = document.getElementById('btnGuardarAfiliacion');
        if (btn) {
            btn.hidden = !!readonly;
        }
        if (!form) {
            return;
        }
        form.querySelectorAll('input:not([type=hidden]), select, textarea').forEach(function (el) {
            if (el.id === 'cedula' || el.id === 'club_destino_id') {
                el.disabled = false;
                el.removeAttribute('readonly');
                return;
            }
            if (el.id === 'numfvd_display' || el.id === 'categoria_edad') {
                return;
            }
            if (readonly) {
                if (el.tagName === 'SELECT' || el.type === 'file') {
                    el.disabled = true;
                } else {
                    el.readOnly = true;
                }
            } else {
                el.disabled = false;
                el.readOnly = false;
            }
        });
    }

    function limpiarFormularioNuevoAfiliado() {
        document.getElementById('user_id').value = '0';
        ['nombre', 'email', 'celular'].forEach(function (k) {
            var el = document.querySelector('[name="' + k + '"]');
            if (el) {
                el.value = '';
            }
        });
        var nf = document.querySelector('[name="numfvd"]');
        if (nf) {
            nf.value = '';
        }
        var nfDisp = document.getElementById('numfvd_display');
        if (nfDisp) {
            nfDisp.value = 'Pendiente asignación';
        }
        var fn = document.getElementById('fechnac');
        if (fn) {
            fn.value = '';
        }
        var sx = document.getElementById('sexo');
        if (sx) {
            sx.value = '1';
        }
        ['foto_atleta', 'imagen_cedula'].forEach(function (id) {
            var file = document.getElementById(id);
            if (file) {
                file.value = '';
            }
        });
        mostrarPreviewImagen('img_preview_foto', '');
        mostrarPreviewImagen('img_preview_cedula', '');
        actualizarCategoria();
        document.querySelectorAll('.afiliacion-list-row-selectable').forEach(function (row) {
            row.classList.remove('afiliacion-list-row--active');
        });
        setFormReadonly(false);
        toggleCambioAsocRow(false);
        ocultarAvisoAsoc();
    }

    /** Reinicia el formulario para consultar otra cédula (blur = búsqueda). */
    function iniciarBusquedaNuevaCedula() {
        limpiarFormularioNuevoAfiliado();
        var ced = document.getElementById('cedula');
        if (ced) {
            ced.value = '';
            ced.readOnly = false;
            ced.removeAttribute('readonly');
            ced.disabled = false;
        }
        ultimaCedulaConsultada = '';
        ocultarAvisoAsoc();
        if (ced) {
            ced.focus();
        }
    }

    function aplicarRespuestaAfiliado(d, origen) {
        if (!d || !d.ok) {
            if (d && d.message) {
                swalAlert({ icon: 'warning', title: 'Consulta', text: d.message });
            }
            return;
        }

        if (!d.exists || !d.user) {
            ocultarAvisoAsoc();
            toggleCambioAsocRow(false);
            setFormReadonly(false);
            if (origen === 'cedula') {
                limpiarFormularioNuevoAfiliado();
            }
            return;
        }

        if (d.otra_asociacion) {
            cargarUsuario(d.user);
            if (!esAdminGeneral) {
                var uid = document.getElementById('user_id');
                if (uid) {
                    uid.value = '0';
                }
                setFormReadonly(true);
                toggleCambioAsocRow(false);
                mostrarAvisoAsoc(d.message, true);
            } else {
                setFormReadonly(false);
                toggleCambioAsocRow(true);
                mostrarAvisoAsoc(d.message, false);
            }
            return;
        }

        setFormReadonly(false);
        toggleCambioAsocRow(false);
        if (d.message) {
            mostrarAvisoAsoc(d.message, false);
        } else {
            ocultarAvisoAsoc();
        }
        cargarUsuario(d.user);
    }

    function urlConsultaCedula(valor) {
        var url = apiCedula + '?cedula=' + encodeURIComponent(valor);
        if (clubContextId > 0) {
            url += '&club_context_id=' + encodeURIComponent(String(clubContextId));
        }
        return url;
    }

    function consultarCedula(valor) {
        var v = String(valor || '').trim();
        if (v.length < 4 || !apiCedula) {
            return;
        }
        fetch(urlConsultaCedula(v), { credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                aplicarRespuestaAfiliado(d, 'cedula');
            })
            .catch(function () {});
    }

    function normalizarSexoForm(sexo) {
        var s = String(sexo || '').trim().toUpperCase();
        if (s === '2' || s === 'F' || s === 'FEMENINO' || s === 'FEM') {
            return '2';
        }
        return '1';
    }

    function mostrarPreviewImagen(imgId, url) {
        var img = document.getElementById(imgId);
        if (!img) {
            return;
        }
        var box = img.closest('.afiliacion-preview');
        var ph = box ? box.querySelector('.afiliacion-preview-ph') : null;
        if (url) {
            img.src = url;
            img.style.display = 'block';
            if (ph) {
                ph.style.display = 'none';
            }
        } else {
            img.removeAttribute('src');
            img.style.display = 'none';
            if (ph) {
                ph.style.display = '';
            }
        }
    }

    function urlImagenUsuario(u, tipo) {
        if (!u) {
            return '';
        }
        if (tipo === 'foto') {
            return u.foto_prev_url || u.foto_url || u.urlimgfoto || u.photo_path || '';
        }
        return u.cedula_prev_url || u.cedula_img_url || u.urlimgcedula || u.foto_cedula || '';
    }

    function withSwal(fn) {
        if (typeof Swal !== 'undefined') {
            fn();
            return;
        }
        var n = 0;
        var iv = setInterval(function () {
            if (typeof Swal !== 'undefined' || ++n > 80) {
                clearInterval(iv);
                if (typeof Swal !== 'undefined') {
                    fn();
                } else if (swalFlash) {
                    alert(swalFlash.text || swalFlash.title || '');
                }
            }
        }, 40);
    }

    function swalAlert(opts) {
        withSwal(function () {
            Swal.fire(Object.assign({
                confirmButtonColor: '#2e2e8e',
                cancelButtonColor: '#6c757d'
            }, opts));
        });
    }

    function calcularEdad(fechaIso) {
        if (!fechaIso || !/^\d{4}-\d{2}-\d{2}$/.test(fechaIso)) {
            return null;
        }
        var hoy = new Date();
        var nac = new Date(fechaIso + 'T12:00:00');
        if (isNaN(nac.getTime())) {
            return null;
        }
        var edad = hoy.getFullYear() - nac.getFullYear();
        var m = hoy.getMonth() - nac.getMonth();
        if (m < 0 || (m === 0 && hoy.getDate() < nac.getDate())) {
            edad--;
        }
        return edad;
    }

    function categoriaPorEdad(edad) {
        if (edad === null || edad < 0) {
            return '—';
        }
        for (var i = 0; i < CATEGORIAS_FVD.length; i++) {
            var r = CATEGORIAS_FVD[i];
            if (edad >= r.min && edad <= r.max) {
                return r.label;
            }
        }
        return 'Fuera de tabla';
    }

    function actualizarCategoria() {
        var inp = document.getElementById('fechnac');
        var out = document.getElementById('categoria_edad');
        if (!inp || !out) {
            return;
        }
        var edad = calcularEdad(inp.value);
        out.value = edad === null ? '—' : categoriaPorEdad(edad) + ' (' + edad + ' años)';
    }

    function cargarUsuario(u) {
        if (!u) {
            return;
        }
        document.getElementById('user_id').value = u.id || '';
        var cedEl = document.getElementById('cedula');
        if (cedEl && u.cedula) {
            cedEl.value = u.cedula;
        }
        ['nombre', 'email', 'celular'].forEach(function (k) {
            var el = document.querySelector('[name="' + k + '"]');
            if (el && u[k] !== undefined && u[k] !== null) {
                el.value = u[k];
            }
        });
        var nf = document.querySelector('[name="numfvd"]');
        if (nf && u.numfvd !== undefined && u.numfvd !== null) {
            nf.value = u.numfvd;
        }
        var nfDisp = document.getElementById('numfvd_display');
        if (nfDisp) {
            nfDisp.value = u.numfvd && parseInt(u.numfvd, 10) > 0 ? String(u.numfvd) : 'Pendiente asignación';
        }
        var fn = document.getElementById('fechnac');
        if (fn && u.fechnac) {
            fn.value = String(u.fechnac).substring(0, 10);
        }
        var sx = document.getElementById('sexo');
        if (sx) {
            sx.value = normalizarSexoForm(u.sexo);
        }
        mostrarPreviewImagen('img_preview_foto', urlImagenUsuario(u, 'foto'));
        mostrarPreviewImagen('img_preview_cedula', urlImagenUsuario(u, 'cedula'));
        actualizarCategoria();
        if (u.id) {
            document.querySelectorAll('.afiliacion-list-row-selectable').forEach(function (row) {
                row.classList.toggle('afiliacion-list-row--active', String(row.getAttribute('data-user-id')) === String(u.id));
            });
        }
    }

    function cargarAfiliadoPorId(userId) {
        if (!userId || !apiUsuario) {
            return;
        }
        var url = apiUsuario + '?user_id=' + encodeURIComponent(String(userId));
        if (clubContextId > 0) {
            url += '&club_context_id=' + encodeURIComponent(String(clubContextId));
        }
        fetch(url, { credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                aplicarRespuestaAfiliado(d, 'lista');
            })
            .catch(function () {
                swalAlert({ icon: 'error', title: 'Error', text: 'No se pudo consultar el afiliado.' });
            });
    }

    function bindPreview(inputId, imgId) {
        var input = document.getElementById(inputId);
        var img = document.getElementById(imgId);
        if (!input) {
            return;
        }
        input.addEventListener('change', function () {
            var file = input.files && input.files[0];
            var box = input.closest('.afiliacion-media-block');
            var ph = box ? box.querySelector('.afiliacion-preview-ph') : null;
            if (!file || !img) {
                return;
            }
            var reader = new FileReader();
            reader.onload = function (e) {
                img.src = e.target.result;
                img.style.display = 'block';
                if (ph) {
                    ph.style.display = 'none';
                }
            };
            reader.readAsDataURL(file);
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        var fechnac = document.getElementById('fechnac');
        if (fechnac) {
            fechnac.addEventListener('change', actualizarCategoria);
            fechnac.addEventListener('input', actualizarCategoria);
            actualizarCategoria();
        }
        bindPreview('foto_atleta', 'img_preview_foto');
        bindPreview('imagen_cedula', 'img_preview_cedula');

        if (userEditInicial) {
            cargarUsuario(userEditInicial);
            document.querySelectorAll('.afiliacion-list-row-selectable').forEach(function (row) {
                row.classList.toggle('afiliacion-list-row--active', String(row.getAttribute('data-user-id')) === String(userEditInicial.id));
            });
            if (formSoloLecturaInicial) {
                setFormReadonly(true);
            } else if (afiliadoOtraAsocInicial && esAdminGeneral) {
                toggleCambioAsocRow(true);
            }
            if (asociacionMensajeInicial) {
                mostrarAvisoAsoc(asociacionMensajeInicial, afiliadoOtraAsocInicial && !esAdminGeneral);
            }
        }

        document.querySelectorAll('.afiliacion-list-row-selectable').forEach(function (row) {
            row.addEventListener('click', function (ev) {
                if (ev.target.closest('a, button')) {
                    return;
                }
                cargarAfiliadoPorId(row.getAttribute('data-user-id'));
            });
        });

        if (swalFlash) {
            swalAlert({
                icon: swalFlash.icon || 'info',
                title: swalFlash.title || '',
                text: swalFlash.text || ''
            });
        }

        var ced = document.getElementById('cedula');
        var btnNueva = document.getElementById('btnNuevaCedula');

        if (btnNueva) {
            btnNueva.addEventListener('click', function () {
                iniciarBusquedaNuevaCedula();
            });
        }

        var btnVolverListado = document.getElementById('btnVolverListadoAfil');
        if (btnVolverListado) {
            btnVolverListado.addEventListener('click', function () {
                try {
                    if (window.parent && window.parent !== window) {
                        window.parent.postMessage({ type: 'fvd-volver-listado-afiliaciones' }, '*');
                        return;
                    }
                } catch (_err) { /* ignore */ }
                window.location.href = <?= json_encode(AppHelpers::url('dashboard.html'), JSON_UNESCAPED_UNICODE) ?>;
            });
        }

        if (!ced || !apiCedula) {
            return;
        }

        function consultarAlSalir() {
            if (ced.readOnly || ced.disabled) {
                return;
            }
            var v = ced.value.trim();
            if (v.length < 4) {
                ultimaCedulaConsultada = '';
                ocultarAvisoAsoc();
                toggleCambioAsocRow(false);
                setFormReadonly(false);
                return;
            }
            if (v === ultimaCedulaConsultada) {
                return;
            }
            ultimaCedulaConsultada = v;
            consultarCedula(v);
        }

        // Solo on blur (sin botón Buscar ni consulta al escribir).
        ced.addEventListener('blur', consultarAlSalir);
    });
})();
</script>
<?php if ($okGuardado): ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    function showOk() {
        if (typeof Swal === 'undefined') {
            return;
        }
        Swal.fire({
            icon: 'success',
            title: 'Afiliación registrada',
            text: 'El atleta aparece en el listado del torneo.',
            confirmButtonColor: '#2e2e8e'
        });
        var row = document.querySelector('.afiliacion-list-pane .fvd-row-nueva-afiliacion');
        if (row) {
            row.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
    }
    if (typeof Swal !== 'undefined') {
        showOk();
    } else {
        var n = 0;
        var iv = setInterval(function () {
            if (typeof Swal !== 'undefined' || ++n > 80) {
                clearInterval(iv);
                if (typeof Swal !== 'undefined') {
                    showOk();
                }
            }
        }, 40);
    }
});
</script>
<?php endif; ?>
