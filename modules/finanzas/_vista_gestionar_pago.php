<?php
/**
 * @var bool $modoListaAdmin
 * @var bool $modoAsociacionPanel
 * @var bool $isAdminGeneral
 * @var bool $tablaPagoAsoc
 * @var int $entidadId
 * @var int $torneoId
 * @var int $clubIdFin
 * @var string $entidadNombre
 * @var string $torneoNombre
 * @var array|null $torneoCuenta
 * @var string $error
 * @var string $success
 * @var callable $urlGp
 * @var callable $urlEstadoCuenta
 * @var callable $fmtMoney
 * @var array $encabezado
 * @var array $renglones
 * @var array $pagos
 * @var array $historialMov
 * @var array $resumenAsociaciones
 * @var string $urlPanel
 * @var string $csrfToken
 * @var float $saldoSugerido
 * @var bool $esCampeonatoUnificado
 * @var array $desgloseVariantes
 * @var int $torneoIdPago
 * @var int $torneoIdRegistro
 */
$cssEc = AppHelpers::assetVersion('assets/css/fvd-estado-cuenta-asoc.css');
?>
<link rel="stylesheet" href="<?= htmlspecialchars($cssEc) ?>">

<div class="container-fluid py-3 fvd-gestionar-pago">
    <nav aria-label="breadcrumb" class="mb-2">
        <ol class="breadcrumb mb-0 small">
            <li class="breadcrumb-item">
                <a href="<?= htmlspecialchars($modoAsociacionPanel ? $urlPanel : AppHelpers::dashboard($isAdminGeneral ? 'home' : 'asociacion_panel')) ?>">Inicio</a>
            </li>
            <?php if (!$modoListaAdmin): ?>
                <li class="breadcrumb-item"><a href="<?= htmlspecialchars($urlEstadoCuenta()) ?>">Estado de cuenta</a></li>
            <?php endif; ?>
            <li class="breadcrumb-item active">Gestionar pagos</li>
        </ol>
    </nav>

    <?php if ($error !== ''): ?>
        <div class="alert alert-danger py-2"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>
    <?php if ($success !== ''): ?>
        <div class="alert alert-success py-2"><?= htmlspecialchars($success) ?></div>
    <?php endif; ?>

    <?php if (!$tablaPagoAsoc): ?>
        <div class="alert alert-warning">
            <i class="fas fa-database me-1"></i>
            Falta la tabla <code>reportes_pago_asociacion</code>. Ejecute
            <code>sql/create_reportes_pago_asociacion.sql</code>.
        </div>
    <?php endif; ?>

    <?php if ($torneoId <= 0): ?>
        <div class="alert alert-warning mb-0">No hay torneo activo. Indique <code>torneo_id</code> en la URL.</div>
    <?php elseif ($modoListaAdmin): ?>
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
            <div>
                <h1 class="h4 fw-bold text-primary mb-1">
                    <i class="fas fa-hand-holding-usd me-2"></i>Pagos por asociación
                </h1>
                <p class="text-muted small mb-0">
                    Torneo: <strong><?= htmlspecialchars($torneoNombre) ?></strong> (ID <?= (int) $torneoId ?>).
                    Seleccione una asociación para ver el resumen y registrar pagos.
                </p>
            </div>
            <a href="<?= htmlspecialchars(AppHelpers::dashboard('finanzas/resumen_asociacion', ['torneo_id' => $torneoId])) ?>" class="btn btn-sm btn-outline-secondary">
                <i class="fas fa-chart-pie me-1"></i>Estado de cuentas
            </a>
        </div>

        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white py-2 border-bottom">
                <strong><i class="fas fa-sitemap me-2 text-primary"></i>Asociaciones con movimiento</strong>
                <span class="badge bg-primary ms-2"><?= count($resumenAsociaciones) ?></span>
            </div>
            <div class="table-responsive">
                <table class="table table-hover table-sm align-middle mb-0 fvd-ec-asoc__table">
                    <thead>
                        <tr>
                            <th>Asociación</th>
                            <th class="text-end">Movimientos</th>
                            <th class="text-end">Total cuenta</th>
                            <th class="text-end">Pagado verif.</th>
                            <th class="text-end">Pend. verif.</th>
                            <th class="text-end">Saldo</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($resumenAsociaciones === []): ?>
                            <tr><td colspan="7" class="text-center text-muted py-4">Sin actividad en este torneo.</td></tr>
                        <?php else: ?>
                            <?php foreach ($resumenAsociaciones as $ra): ?>
                                <?php
                                $eid = (int) ($ra['entidad_id'] ?? 0);
                                $urlDet = AppHelpers::dashboard('finanzas/gestionar_pago', [
                                    'torneo_id' => $torneoId,
                                    'entidad_id' => $eid,
                                ]);
                                ?>
                                <tr>
                                    <td>
                                        <strong><?= htmlspecialchars((string) ($ra['entidad_nombre'] ?? '')) ?></strong>
                                        <span class="text-muted small">(ID <?= $eid ?>)</span>
                                    </td>
                                    <td class="text-end font-monospace"><?= number_format((int) ($ra['movimientos'] ?? 0)) ?></td>
                                    <td class="text-end font-monospace"><?= $fmtMoney((float) ($ra['total_cuenta'] ?? 0)) ?></td>
                                    <td class="text-end font-monospace text-success"><?= $fmtMoney((float) ($ra['pagado_verificado'] ?? 0)) ?></td>
                                    <td class="text-end font-monospace text-warning"><?= $fmtMoney((float) ($ra['pendiente_verificacion'] ?? 0)) ?></td>
                                    <td class="text-end font-monospace fw-bold"><?= $fmtMoney((float) ($ra['saldo'] ?? 0)) ?></td>
                                    <td class="text-end">
                                        <a href="<?= htmlspecialchars($urlDet) ?>" class="btn btn-sm btn-primary">
                                            Gestionar
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

    <?php elseif ($entidadId <= 0): ?>
        <div class="alert alert-danger mb-0">No se encontró la asociación activa.</div>

    <?php else: ?>
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
            <div>
                <h1 class="h4 fw-bold text-primary mb-1">
                    <i class="fas fa-hand-holding-usd me-2"></i>Gestionar pago
                </h1>
                <p class="text-muted small mb-0">
                    <strong><?= htmlspecialchars($entidadNombre) ?></strong>
                    · Torneo: <strong><?= htmlspecialchars($torneoNombre) ?></strong>
                    <?php if (!empty($esCampeonatoUnificado) && count($desgloseVariantes ?? []) > 1): ?>
                        <span class="badge bg-info text-dark ms-1"><?= count($desgloseVariantes) ?> variantes · pago unificado</span>
                    <?php endif; ?>
                </p>
            </div>
            <div class="d-flex flex-wrap gap-1">
                <?php if ($isAdminGeneral && !$modoAsociacionPanel): ?>
                    <a href="<?= htmlspecialchars($urlGp(['entidad_id' => null])) ?>" class="btn btn-sm btn-outline-secondary">
                        <i class="fas fa-list me-1"></i>Todas las asociaciones
                    </a>
                <?php endif; ?>
                <a href="<?= htmlspecialchars($urlEstadoCuenta()) ?>" class="btn btn-sm btn-outline-primary">
                    <i class="fas fa-file-invoice-dollar me-1"></i>Estado de cuenta
                </a>
                <?php if ($modoAsociacionPanel && !empty($urlConsultarTorneos)): ?>
                <a href="<?= htmlspecialchars($urlConsultarTorneos) ?>" class="btn btn-sm btn-outline-secondary">
                    <i class="fas fa-trophy me-1"></i>Consultar otros torneos
                </a>
                <?php endif; ?>
            </div>
        </div>

        <div class="row g-3">
            <div class="col-lg-7">
                <div class="fvd-ec-asoc">
                    <h2 class="fvd-ec-asoc__title">Reporte anexo · movimientos y pagos</h2>
                    <?php if (!empty($esCampeonatoUnificado) && count($desgloseVariantes ?? []) > 1): ?>
                    <div class="alert alert-info py-2 small">
                        Saldo y total suman <?= count($desgloseVariantes) ?> variantes del campeonato.
                    </div>
                    <?php endif; ?>

                    <div class="fvd-ec-asoc__resumen">
                        <dl>
                            <div><dt>Total cuenta:</dt><dd><?= $fmtMoney((float) ($encabezado['total_cuenta'] ?? 0)) ?></dd></div>
                            <div><dt>Recaudado verificado:</dt><dd><?= $fmtMoney((float) ($encabezado['recaudado_renglones'] ?? 0)) ?></dd></div>
                            <div><dt>Deuda pendiente:</dt><dd><?= $fmtMoney((float) ($encabezado['pendiente_renglones'] ?? 0)) ?></dd></div>
                            <div><dt>Pagos asoc. verif.:</dt><dd><?= $fmtMoney((float) ($encabezado['pagado_asociacion'] ?? 0)) ?></dd></div>
                            <div><dt>Pendiente verificación:</dt><dd><?= $fmtMoney((float) ($encabezado['pendiente_verificacion'] ?? 0)) ?></dd></div>
                            <div><dt>Saldo a pagar:</dt><dd class="fw-bold text-primary"><?= $fmtMoney((float) ($encabezado['saldo'] ?? 0)) ?></dd></div>
                        </dl>
                    </div>

                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                        <h3 class="fvd-ec-asoc__pagos-title mb-0">Desglose por concepto</h3>
                        <?php if (!$mostrarDetalleMov): ?>
                            <a href="<?= htmlspecialchars($urlDetalleMov) ?>" class="btn btn-sm btn-outline-secondary">
                                <i class="fas fa-list-ul me-1"></i>Ver movimientos detallados
                            </a>
                        <?php else: ?>
                            <a href="<?= htmlspecialchars($urlGp()) ?>" class="btn btn-sm btn-outline-secondary">
                                <i class="fas fa-compress me-1"></i>Ocultar detalle
                            </a>
                        <?php endif; ?>
                    </div>
                    <div class="fvd-ec-asoc__table-wrap mb-3">
                        <table class="table fvd-ec-asoc__table mb-0">
                            <thead>
                                <tr>
                                    <th>Concepto</th>
                                    <th class="col-cant">Cant.</th>
                                    <th class="col-monto">Recaudado</th>
                                    <th class="col-monto">Pendiente</th>
                                    <th class="col-monto">Total</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $sumRec = 0.0;
                                $sumPen = 0.0;
                                $sumTot = 0.0;
                                foreach ($renglones as $rg):
                                    $recRg = (float) ($rg['recaudado'] ?? 0);
                                    $penRg = (float) ($rg['pendiente'] ?? 0);
                                    $totRg = (float) ($rg['monto'] ?? 0);
                                    $sumRec += $recRg;
                                    $sumPen += $penRg;
                                    $sumTot += $totRg;
                                ?>
                                    <tr>
                                        <td><?= htmlspecialchars((string) ($rg['label'] ?? '')) ?></td>
                                        <td class="col-cant"><?= number_format((int) ($rg['cantidad'] ?? 0)) ?></td>
                                        <td class="col-monto"><?= $fmtMoney($recRg) ?></td>
                                        <td class="col-monto"><?= $fmtMoney($penRg) ?></td>
                                        <td class="col-monto fw-semibold"><?= $fmtMoney($totRg) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                            <tfoot>
                                <tr class="fw-bold">
                                    <td colspan="2">Total</td>
                                    <td class="col-monto"><?= $fmtMoney($sumRec) ?></td>
                                    <td class="col-monto"><?= $fmtMoney($sumPen) ?></td>
                                    <td class="col-monto"><?= $fmtMoney($sumTot) ?></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>

                    <?php if (!empty($esCampeonatoUnificado) && ($desgloseVariantes ?? []) !== []): ?>
                    <h3 class="fvd-ec-asoc__pagos-title">Desglose por variante</h3>
                    <?php foreach ($desgloseVariantes as $dv): ?>
                        <div class="fvd-ec-asoc__table-wrap mb-2">
                            <div class="fvd-ec-asoc__torneo-head small">
                                <span><?= htmlspecialchars(strtoupper((string) ($dv['nombre'] ?? ''))) ?></span>
                                <span class="fvd-ec-asoc__pager">Total <?= $fmtMoney((float) ($dv['total_monto'] ?? 0)) ?></span>
                            </div>
                            <table class="table fvd-ec-asoc__table mb-0 table-sm">
                                <tbody>
                                    <?php foreach (($dv['renglones'] ?? []) as $rv): ?>
                                        <tr>
                                            <td><?= htmlspecialchars((string) ($rv['label'] ?? '')) ?></td>
                                            <td class="col-cant"><?= number_format((int) ($rv['cantidad'] ?? 0)) ?></td>
                                            <td class="col-monto text-end"><?= $fmtMoney((float) ($rv['monto'] ?? 0)) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endforeach; ?>
                    <?php endif; ?>

                    <h3 class="fvd-ec-asoc__pagos-title">Pagos registrados</h3>
                    <div class="fvd-ec-asoc__table-wrap mb-3">
                        <table class="table fvd-ec-asoc__table mb-0">
                            <thead>
                                <tr>
                                    <th>Fecha</th>
                                    <th>Origen</th>
                                    <th class="col-monto"><?= htmlspecialchars(FinanzasAsociacionData::MONEDA_SIMBOLO) ?></th>
                                    <th class="col-monto">Bs</th>
                                    <th>Tasa</th>
                                    <th>Tipo</th>
                                    <th>Verif.</th>
                                    <th>Ref.</th>
                                    <?php if ($isAdminGeneral): ?><th></th><?php endif; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if ($pagos === []): ?>
                                    <tr><td colspan="<?= $isAdminGeneral ? 9 : 8 ?>" class="text-center text-muted py-3">Sin pagos</td></tr>
                                <?php else: ?>
                                    <?php foreach ($pagos as $p): ?>
                                        <?php
                                        $ver = (string) ($p['verificado'] ?? '');
                                        $verLabel = $ver === 'confirmado' ? 'Sí' : ($ver === 'rechazado' ? 'Rechazado' : 'Pend.');
                                        $origen = (string) ($p['origen'] ?? 'inscripcion');
                                        $tasaP = isset($p['tasa_cambio']) && $p['tasa_cambio'] !== null ? (float) $p['tasa_cambio'] : null;
                                        $bsP = isset($p['monto_bs']) && $p['monto_bs'] !== null ? (float) $p['monto_bs'] : null;
                                        ?>
                                        <tr>
                                            <td class="small text-nowrap"><?= htmlspecialchars((string) ($p['fecha'] ?? '')) ?></td>
                                            <td class="small"><?= $origen === 'asociacion' ? 'Asociación' : 'Inscripción' ?></td>
                                            <td class="col-monto"><?= $fmtMoney((float) ($p['monto_eur'] ?? 0)) ?></td>
                                            <td class="col-monto"><?= $bsP !== null ? number_format($bsP, 2, ',', '.') : '—' ?></td>
                                            <td class="small"><?= $tasaP !== null && $tasaP > 0 ? number_format($tasaP, 2, ',', '.') : '—' ?></td>
                                            <td class="small"><?= htmlspecialchars((string) ($p['tipo'] ?? '')) ?></td>
                                            <td class="small"><?= htmlspecialchars($verLabel) ?></td>
                                            <td class="small"><?= htmlspecialchars((string) ($p['referencia'] ?? '')) ?></td>
                                            <?php if ($isAdminGeneral && $origen === 'asociacion' && ($p['verificado'] ?? '') === 'pendiente'): ?>
                                                <td class="text-nowrap">
                                                    <form method="post" class="d-inline">
                                                        <?= CSRF::input() ?>
                                                        <input type="hidden" name="accion" value="verificar_pago">
                                                        <input type="hidden" name="reporte_id" value="<?= (int) ($p['id'] ?? 0) ?>">
                                                        <input type="hidden" name="estatus" value="confirmado">
                                                        <input type="hidden" name="entidad_id" value="<?= (int) $entidadId ?>">
                                                        <input type="hidden" name="torneo_id" value="<?= (int) $torneoId ?>">
                                                        <button type="submit" class="btn btn-success btn-sm py-0" title="Confirmar">✓</button>
                                                    </form>
                                                    <form method="post" class="d-inline">
                                                        <?= CSRF::input() ?>
                                                        <input type="hidden" name="accion" value="verificar_pago">
                                                        <input type="hidden" name="reporte_id" value="<?= (int) ($p['id'] ?? 0) ?>">
                                                        <input type="hidden" name="estatus" value="rechazado">
                                                        <input type="hidden" name="entidad_id" value="<?= (int) $entidadId ?>">
                                                        <input type="hidden" name="torneo_id" value="<?= (int) $torneoId ?>">
                                                        <button type="submit" class="btn btn-outline-danger btn-sm py-0" title="Rechazar">✕</button>
                                                    </form>
                                                </td>
                                            <?php elseif ($isAdminGeneral): ?>
                                                <td></td>
                                            <?php endif; ?>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <?php if ($mostrarDetalleMov): ?>
                    <h3 class="fvd-ec-asoc__pagos-title">Movimientos detallados</h3>
                    <div class="fvd-ec-asoc__table-wrap mb-3">
                        <table class="table fvd-ec-asoc__table mb-0">
                            <thead>
                                <tr>
                                    <th>Fecha</th>
                                    <th>Atleta / Club</th>
                                    <th>Concepto</th>
                                    <th class="col-monto"><?= htmlspecialchars(FinanzasAsociacionData::MONEDA_SIMBOLO) ?></th>
                                    <th>Estatus</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if ($historialMov === []): ?>
                                    <tr><td colspan="5" class="text-center text-muted py-3">Sin movimientos</td></tr>
                                <?php else: ?>
                                    <?php foreach ($historialMov as $h): ?>
                                        <tr>
                                            <td class="small text-nowrap"><?= htmlspecialchars((string) ($h['fecha'] ?? '')) ?></td>
                                            <td class="small"><?= htmlspecialchars((string) ($h['atleta_club'] ?? '')) ?></td>
                                            <td class="small"><?= htmlspecialchars((string) ($h['concepto'] ?? '')) ?></td>
                                            <td class="col-monto"><?= $fmtMoney((float) ($h['monto'] ?? 0)) ?></td>
                                            <td class="small"><?= htmlspecialchars((string) ($h['estatus'] ?? '')) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="col-lg-5">
                <div class="card border-primary shadow-sm sticky-top" style="top: 1rem;">
                    <div class="card-header bg-primary text-white py-2">
                        <strong><i class="fas fa-edit me-2"></i>Registrar pago</strong>
                    </div>
                    <div class="card-body">
                        <?php if ($torneoCuenta): ?>
                            <div class="alert alert-info py-2 small mb-3">
                                <strong>Cuenta FVD para pagos:</strong><br>
                                <?= htmlspecialchars((string) ($torneoCuenta['banco'] ?? '')) ?>
                                · <?= htmlspecialchars((string) ($torneoCuenta['numero_cuenta'] ?? '')) ?>
                                <?php if (!empty($torneoCuenta['nombre_propietario'])): ?>
                                    <br><span class="text-muted"><?= htmlspecialchars((string) $torneoCuenta['nombre_propietario']) ?></span>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>

                        <div class="alert alert-light border py-2 small mb-3">
                            <div class="d-flex justify-content-between">
                                <span>Total cuenta</span>
                                <strong><?= $fmtMoney((float) ($encabezado['total_cuenta'] ?? 0)) ?></strong>
                            </div>
                            <div class="d-flex justify-content-between text-muted">
                                <span>− Recaudado / pagos verificados</span>
                                <span><?= $fmtMoney((float) ($encabezado['pagado_verificado'] ?? 0)) ?></span>
                            </div>
                            <hr class="my-1">
                            <div class="d-flex justify-content-between">
                                <span class="fw-semibold">Saldo a pagar</span>
                                <strong class="text-primary fs-6"><?= $fmtMoney($saldoSugerido) ?></strong>
                            </div>
                        </div>

                        <p class="small text-muted mb-2">
                            El monto del formulario corresponde al <strong>saldo a pagar</strong> (deuda total menos pagos ya verificados).
                            Los reportes enviados siguen en deuda hasta que administración FVD los confirme.
                        </p>

                        <form method="post" id="formPagoAsoc">
                            <?= CSRF::input() ?>
                            <input type="hidden" name="accion" value="registrar_pago">
                            <input type="hidden" name="entidad_id" value="<?= (int) $entidadId ?>">
                            <input type="hidden" name="club_id" value="<?= (int) $clubIdFin ?>">
                            <input type="hidden" name="torneo_id" value="<?= (int) ($torneoIdRegistro ?? $torneoId) ?>">
                            <input type="hidden" name="tasa_cambio" id="pagoTasaCambio" value="<?= $tasaActual > 0 ? htmlspecialchars(number_format($tasaActual, 4, '.', '')) : '' ?>">

                            <div class="row g-2">
                                <div class="col-12">
                                    <label class="form-label small fw-semibold mb-0">Tasa de cambio BCV (Bs/<?= htmlspecialchars(FinanzasAsociacionData::MONEDA_SIMBOLO) ?>)</label>
                                    <div class="input-group input-group-sm">
                                        <span class="input-group-text">Bs.</span>
                                        <input type="number" class="form-control" id="pagoTasaDisplay" step="0.0001" min="0.0001"
                                               value="<?= $tasaActual > 0 ? htmlspecialchars(number_format($tasaActual, 4, '.', '')) : '' ?>">
                                        <button type="button" class="btn btn-outline-primary" id="btnRefreshTasa" title="Actualizar tasa">
                                            <i class="fas fa-sync-alt"></i>
                                        </button>
                                    </div>
                                    <small class="text-muted" id="pagoTasaMeta">
                                        <?php if ($tasaActual > 0): ?>
                                            Fuente: <?= htmlspecialchars($tasaFuente) ?> · <?= htmlspecialchars($tasaFecha) ?>
                                        <?php else: ?>
                                            Pulse actualizar para cargar la tasa del día.
                                        <?php endif; ?>
                                    </small>
                                </div>
                                <div class="col-6">
                                    <label class="form-label small fw-semibold mb-0">Fecha</label>
                                    <input type="date" name="fecha" class="form-control form-control-sm" required
                                           value="<?= htmlspecialchars(date('Y-m-d')) ?>">
                                </div>
                                <div class="col-6">
                                    <label class="form-label small fw-semibold mb-0">Hora</label>
                                    <input type="time" name="hora" class="form-control form-control-sm" required
                                           value="<?= htmlspecialchars(date('H:i')) ?>">
                                </div>
                                <div class="col-12">
                                    <label class="form-label small fw-semibold mb-0">Tipo de pago</label>
                                    <select name="tipo_pago" id="tipoPagoAsoc" class="form-select form-select-sm" required>
                                        <option value="">— Seleccione —</option>
                                        <option value="transferencia">Transferencia</option>
                                        <option value="pagomovil">Pago móvil</option>
                                        <option value="efectivo">Efectivo</option>
                                    </select>
                                </div>
                                <div class="col-12" id="wrapBancoAsoc" style="display:none">
                                    <label class="form-label small fw-semibold mb-0">Banco</label>
                                    <input type="text" name="banco" class="form-control form-control-sm" maxlength="100">
                                </div>
                                <div class="col-6">
                                    <label class="form-label small fw-semibold mb-0">Monto (<?= htmlspecialchars(FinanzasAsociacionData::MONEDA_SIMBOLO) ?>)</label>
                                    <input type="number" name="monto" id="pagoMontoEur" class="form-control form-control-sm" step="0.01" min="0.01" required
                                           value="<?= $saldoSugerido > 0 ? htmlspecialchars(number_format($saldoSugerido, 2, '.', '')) : '' ?>">
                                </div>
                                <div class="col-6">
                                    <label class="form-label small fw-semibold mb-0">Monto Bs (calculado)</label>
                                    <input type="number" name="monto_bs" id="pagoMontoBs" class="form-control form-control-sm bg-light" step="0.01" min="0" readonly
                                           value="<?= $saldoBsEstimado > 0 ? htmlspecialchars(number_format($saldoBsEstimado, 2, '.', '')) : '' ?>">
                                </div>
                                <div class="col-12">
                                    <div class="alert alert-light border py-1 px-2 small mb-0" id="pagoResumenBs">
                                        <?php if ($tasaActual > 0 && $saldoSugerido > 0): ?>
                                            Pago estimado: <strong><?= $fmtMoney($saldoSugerido) ?></strong>
                                            × <?= number_format($tasaActual, 2, ',', '.') ?>
                                            = <strong class="text-success">Bs. <?= number_format($saldoBsEstimado, 2, ',', '.') ?></strong>
                                        <?php else: ?>
                                            Ingrese monto y tasa para ver el equivalente en bolívares.
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div class="col-12" id="wrapRefAsoc" style="display:none">
                                    <label class="form-label small fw-semibold mb-0">Referencia</label>
                                    <input type="text" name="referencia" class="form-control form-control-sm" maxlength="100">
                                </div>
                                <div class="col-12">
                                    <label class="form-label small fw-semibold mb-0">Comentarios</label>
                                    <textarea name="comentarios" class="form-control form-control-sm" rows="2" maxlength="500"></textarea>
                                </div>
                            </div>

                            <button type="submit" class="btn btn-primary w-100 mt-3" <?= !$tablaPagoAsoc ? 'disabled' : '' ?>>
                                <i class="fas fa-paper-plane me-1"></i>Enviar reporte de pago
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>

<script>
window.FVD_PAGO_ASOC_CFG = {
    tasaApiUrl: <?= json_encode($urlTasaApi ?? '', JSON_UNESCAPED_UNICODE) ?>,
    monedaSimbolo: <?= json_encode(FinanzasAsociacionData::MONEDA_SIMBOLO, JSON_UNESCAPED_UNICODE) ?>
};
(function () {
    var cfg = window.FVD_PAGO_ASOC_CFG || {};
    var sel = document.getElementById('tipoPagoAsoc');
    var wrapB = document.getElementById('wrapBancoAsoc');
    var wrapR = document.getElementById('wrapRefAsoc');
    if (sel) {
        function syncTipo() {
            var v = sel.value;
            var bank = v === 'transferencia' || v === 'pagomovil';
            wrapB.style.display = bank ? '' : 'none';
            wrapR.style.display = bank ? '' : 'none';
            var bIn = wrapB ? wrapB.querySelector('input') : null;
            var rIn = wrapR ? wrapR.querySelector('input') : null;
            if (bIn) bIn.required = bank;
            if (rIn) rIn.required = bank;
        }
        sel.addEventListener('change', syncTipo);
        syncTipo();
    }

    var tasaHidden = document.getElementById('pagoTasaCambio');
    var tasaDisplay = document.getElementById('pagoTasaDisplay');
    var montoEur = document.getElementById('pagoMontoEur');
    var montoBs = document.getElementById('pagoMontoBs');
    var resumen = document.getElementById('pagoResumenBs');
    var meta = document.getElementById('pagoTasaMeta');
    var btnTasa = document.getElementById('btnRefreshTasa');
    if (!tasaDisplay || !montoEur || !montoBs) return;

    function fmtBs(n) {
        return n.toLocaleString('es-VE', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function recalcularMontos() {
        var tasa = parseFloat(tasaDisplay.value) || 0;
        var eur = parseFloat(montoEur.value) || 0;
        if (tasaHidden) tasaHidden.value = tasa > 0 ? tasa.toFixed(4) : '';
        var bs = tasa > 0 && eur > 0 ? Math.round(eur * tasa * 100) / 100 : 0;
        montoBs.value = bs > 0 ? bs.toFixed(2) : '';
        if (resumen) {
            if (tasa > 0 && eur > 0) {
                resumen.innerHTML = 'Pago estimado: <strong>' + (cfg.monedaSimbolo || '€') + ' ' + eur.toFixed(2) +
                    '</strong> × ' + fmtBs(tasa) + ' = <strong class="text-success">Bs. ' + fmtBs(bs) + '</strong>';
            } else {
                resumen.textContent = 'Ingrese monto y tasa para ver el equivalente en bolívares.';
            }
        }
    }

    async function cargarTasa() {
        if (!cfg.tasaApiUrl) return;
        if (btnTasa) btnTasa.disabled = true;
        try {
            var res = await fetch(cfg.tasaApiUrl, { credentials: 'same-origin' });
            var data = await res.json();
            if (data && data.success && parseFloat(data.tasa) > 0) {
                var t = parseFloat(data.tasa);
                tasaDisplay.value = t.toFixed(4);
                if (meta) meta.textContent = 'Fuente: ' + (data.fuente || 'BCV') + ' · ' + (data.fecha || '');
                recalcularMontos();
            } else if (meta) {
                meta.textContent = 'No se pudo obtener la tasa. Ingrésela manualmente.';
            }
        } catch (e) {
            if (meta) meta.textContent = 'Error al consultar tasa. Ingrésela manualmente.';
        } finally {
            if (btnTasa) btnTasa.disabled = false;
        }
    }

    tasaDisplay.addEventListener('input', recalcularMontos);
    montoEur.addEventListener('input', recalcularMontos);
    if (btnTasa) btnTasa.addEventListener('click', cargarTasa);
    recalcularMontos();
    if (!(parseFloat(tasaDisplay.value) > 0)) cargarTasa();
})();
</script>
