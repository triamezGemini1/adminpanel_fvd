<?php
/**
 * Panel de consulta por cédula (traspasos / carnets).
 *
 * @var string $consultaModo traspaso|carnet
 * @var int $torneoId
 * @var int $clubContextId
 * @var bool $esAdmin
 * @var array<string, mixed>|null $clubAcceso
 * @var list<array{codigo:int,id:int,nombre:string,entidad:int}> $clubesOrganizacion
 * @var list<array{id:int,nombre:string}> $consultaDestinos
 * @var string $apiAccionMovimiento
 * @var string $apiCedulaConsulta
 * @var string $csrf
 */
$consultaModo = in_array(($consultaModo ?? ''), ['traspaso', 'carnet'], true) ? $consultaModo : 'carnet';
$consultaDestinos = $consultaDestinos ?? [];
$clubDestinoDefault = (int) ($clubAcceso['id'] ?? $clubContextId ?? 0);
$accionLabel = $consultaModo === 'traspaso' ? 'Solicitar traspaso' : 'Solicitar carnet';
$accionAdminLabel = $consultaModo === 'traspaso'
    ? 'Transferir asociación directamente'
    : 'Transferir y solicitar carnet';
?>
<section class="fvd-consulta-cedula" aria-label="Consulta por cédula">
    <h2 class="fvd-consulta-cedula__title">Consulta por cédula</h2>
    <p class="fvd-consulta-cedula__hint">
        Ingrese la cédula para cargar los datos del atleta. El sistema indicará a qué asociación pertenece
        y habilitará la acción según su panel.
    </p>

    <div id="fvdConsultaAviso" class="afiliacion-aviso-asoc afiliacion-aviso-asoc--info" role="status" hidden>
        <i class="fas fa-info-circle" aria-hidden="true"></i>
        <span id="fvdConsultaAvisoText"></span>
    </div>

    <div class="fvd-consulta-cedula__form">
        <label class="fvd-consulta-cedula__field">
            <span class="form-label">Cédula</span>
            <input type="text" class="form-control form-control-sm" id="fvdConsultaCedula" maxlength="20"
                   placeholder="Ej. V-12345678" autocomplete="off">
        </label>
    </div>

    <div id="fvdConsultaDatos" class="fvd-consulta-cedula__datos" hidden>
        <input type="hidden" id="fvdConsultaUserId" value="0">
        <div class="fvd-consulta-cedula__grid">
            <div><span class="text-muted small">Nombre</span><div id="fvdConsultaNombre" class="fw-semibold">—</div></div>
            <div><span class="text-muted small">Nº FVD</span><div id="fvdConsultaNumfvd">—</div></div>
            <div><span class="text-muted small">Sexo</span><div id="fvdConsultaSexo">—</div></div>
            <div><span class="text-muted small">Email</span><div id="fvdConsultaEmail">—</div></div>
        </div>

        <div id="fvdConsultaAcciones" class="fvd-consulta-cedula__acciones" hidden>
            <?php if ($consultaModo === 'traspaso'): ?>
            <label class="fvd-consulta-cedula__field fvd-consulta-cedula__field--dest">
                <span class="form-label">Traspaso a</span>
                <select class="form-select form-select-sm" id="fvdConsultaDestino">
                    <option value="">— Elija destino —</option>
                    <?php foreach ($consultaDestinos as $oc): ?>
                        <option value="<?= (int) ($oc['id'] ?? 0) ?>">
                            <?= htmlspecialchars((string) ($oc['nombre'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <?php endif; ?>

            <div id="fvdConsultaAdminTransfer" class="fvd-consulta-cedula__admin-transfer" hidden>
                <label class="fvd-consulta-cedula__field">
                    <span class="form-label">Asociación destino (admin)</span>
                    <?php if ($clubesOrganizacion !== []): ?>
                        <select class="form-select form-select-sm" id="fvdConsultaClubDestino">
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
                        <input type="number" class="form-control form-control-sm" id="fvdConsultaClubDestino" min="1"
                               value="<?= $clubDestinoDefault > 0 ? $clubDestinoDefault : 0 ?>">
                    <?php endif; ?>
                </label>
            </div>

            <div class="fvd-consulta-cedula__btns">
                <button type="button" class="btn btn-sm fvd-btn-primary" id="fvdConsultaBtnAccion">
                    <i class="fas fa-<?= $consultaModo === 'traspaso' ? 'exchange-alt' : 'id-card' ?> me-1"></i><?= htmlspecialchars($accionLabel) ?>
                </button>
                <button type="button" class="btn btn-sm fvd-btn-secondary" id="fvdConsultaBtnAdminAccion" hidden>
                    <?= htmlspecialchars($accionAdminLabel) ?>
                </button>
            </div>
        </div>
    </div>

    <div id="fvdConsultaMsg" class="alert py-2 small d-none mt-2"></div>
</section>
<script src="<?= htmlspecialchars(AppHelpers::assetVersion('assets/js/fvd-consulta-cedula-movimiento.js')) ?>"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    if (typeof FvdConsultaCedulaMovimiento === 'undefined') {
        return;
    }
    FvdConsultaCedulaMovimiento.init({
        modo: <?= json_encode($consultaModo, JSON_UNESCAPED_UNICODE) ?>,
        apiCedula: <?= json_encode($apiCedulaConsulta, JSON_UNESCAPED_UNICODE) ?>,
        apiAccion: <?= json_encode($apiAccionMovimiento, JSON_UNESCAPED_UNICODE) ?>,
        torneoId: <?= (int) $torneoId ?>,
        clubContextId: <?= (int) $clubContextId ?>,
        clubDestinoDefault: <?= (int) $clubDestinoDefault ?>,
        esAdminGeneral: <?= $esAdmin ? 'true' : 'false' ?>,
        csrf: <?= json_encode($csrf, JSON_UNESCAPED_UNICODE) ?>
    });
});
</script>
