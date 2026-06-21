<?php
/**
 * Vista estado de cuenta asociación (reporte movimientos + pagos, alineado con gestionar pago).
 *
 * @var PDO $pdo
 * @var int $entidadId
 * @var int $clubIdFin
 * @var int $torneoIdFin
 * @var string $torneoNombreFin
 * @var callable $urlFin
 * @var callable $urlModulo
 * @var callable $fmtMoney
 * @var string $conceptoVer
 * @var array<string, array<string, mixed>> $conceptosFin
 * @var bool $mostrarDetalleMov
 * @var list<array<string, mixed>> $historialMov
 * @var bool $esBloqueCampeonato
 * @var int $indiceVariante
 * @var int $totalVariantes
 * @var array|null $estadoCampeonatoPack
 */
$cssEc = AppHelpers::assetVersion('assets/css/fvd-estado-cuenta-asoc.css');
require_once __DIR__ . '/../../lib/AsociacionAdminHelper.php';
$mostrarDetalleMov = $mostrarDetalleMov ?? false;
$historialMov = $historialMov ?? [];
$esBloqueCampeonato = $esBloqueCampeonato ?? false;
$indiceVariante = (int) ($indiceVariante ?? 1);
$totalVariantes = (int) ($totalVariantes ?? 1);
$estadoCampeonatoPack = $estadoCampeonatoPack ?? null;
$desgloseVariantes = [];
$esCampeonatoUnificado = false;
$torneoPagoId = $torneoIdFin;

if ($estadoCampeonatoPack === null && $torneoIdFin > 0 && $entidadId > 0) {
    $variantesPack = AsociacionAdminHelper::variantesEstadoCuentaDesdeDb($pdo, $torneoIdFin);
    $estadoCampeonatoPack = FinanzasAsociacionData::estadoCuentaAgregadoVariantes($pdo, $entidadId, $variantesPack, $clubIdFin);
}
if (is_array($estadoCampeonatoPack)) {
    $encabezado = $estadoCampeonatoPack['encabezado'];
    $renglones = $estadoCampeonatoPack['renglones'];
    $pagosReg = $estadoCampeonatoPack['pagos'];
    $desgloseVariantes = $estadoCampeonatoPack['desglose_variantes'] ?? [];
    $esCampeonatoUnificado = !empty($estadoCampeonatoPack['es_campeonato']);
    $torneoPagoId = (int) ($estadoCampeonatoPack['torneo_pago_id'] ?? $torneoIdFin);
    if ($esCampeonatoUnificado && trim((string) ($estadoCampeonatoPack['label_campeonato'] ?? '')) !== '') {
        $torneoNombreFin = trim((string) $estadoCampeonatoPack['label_campeonato']);
    }
} else {
    $renglones = FinanzasAsociacionData::resumenRenglonesEstadoCuenta($pdo, $entidadId, $torneoIdFin, $clubIdFin);
    $encabezado = FinanzasAsociacionData::totalesEncabezadoEstadoCuenta($pdo, $entidadId, $torneoIdFin, $clubIdFin);
    $pagosReg = FinanzasAsociacionData::listarPagosUnificadosEstadoCuenta($pdo, $torneoIdFin, $entidadId, $clubIdFin);
}
$torneoEstado = '';
if ($torneoIdFin > 0) {
    $stEst = $pdo->prepare('SELECT fechator FROM tournaments WHERE id = ? LIMIT 1');
    $stEst->execute([$torneoIdFin]);
    $ft = $stEst->fetchColumn();
    if ($ft && strtotime((string) $ft) < strtotime('today')) {
        $torneoEstado = ' (finalizado)';
    }
}
$urlToggleDetalle = $mostrarDetalleMov ? $urlFin() : $urlFin(['detalle' => 1]);
$tituloTorneoDisplay = $torneoNombreFin !== '' ? strtoupper($torneoNombreFin) : 'Estado de cuenta';
?>
<link rel="stylesheet" href="<?= htmlspecialchars($cssEc) ?>">

<div class="fvd-ec-asoc<?= $esBloqueCampeonato ? ' fvd-ec-asoc--variante mb-4 pb-3 border-bottom' : '' ?>">
    <?php if ($conceptoVer === ''): ?>
        <?php if ($esCampeonatoUnificado && count($desgloseVariantes) > 1): ?>
        <div class="alert alert-info py-2 small mb-2">
            <i class="fas fa-layer-group me-1"></i>
            Campeonato con <strong><?= count($desgloseVariantes) ?></strong> variantes.
            El total y saldo a pagar suman todas las modalidades; el desglose por género/modalidad aparece más abajo.
        </div>
        <?php endif; ?>
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
            <h2 class="fvd-ec-asoc__title mb-0">
                <?php if ($esBloqueCampeonato && $totalVariantes > 1 && !$esCampeonatoUnificado): ?>
                    <span class="badge bg-info text-dark me-1"><?= $indiceVariante ?>/<?= $totalVariantes ?></span>
                <?php endif; ?>
                <?php if (!empty($tituloEstadoCuenta) && !$esBloqueCampeonato): ?>
                    <?= htmlspecialchars($tituloEstadoCuenta) ?>
                <?php else: ?>
                    <?= htmlspecialchars($tituloTorneoDisplay) ?><?= htmlspecialchars($torneoEstado) ?>
                <?php endif; ?>
            </h2>
            <?php if (!$esBloqueCampeonato): ?>
            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="window.print()">
                <i class="fas fa-print me-1"></i>Imprimir PDF
            </button>
            <?php endif; ?>
        </div>

        <div class="fvd-ec-asoc__resumen">
            <dl>
                <div><dt>Total cuenta:</dt><dd><?= $fmtMoney((float) $encabezado['total_cuenta']) ?></dd></div>
                <div><dt>Recaudado verificado:</dt><dd><?= $fmtMoney((float) ($encabezado['recaudado_renglones'] ?? 0)) ?></dd></div>
                <div><dt>Deuda pendiente (renglones):</dt><dd><?= $fmtMoney((float) ($encabezado['pendiente_renglones'] ?? 0)) ?></dd></div>
                <div><dt>Pagos asoc. verif.:</dt><dd><?= $fmtMoney((float) ($encabezado['pagado_asociacion'] ?? 0)) ?></dd></div>
                <div><dt>Pagado verificado:</dt><dd><?= $fmtMoney((float) $encabezado['pagado_verificado']) ?></dd></div>
                <div><dt>Pendiente verificación:</dt><dd><?= $fmtMoney((float) $encabezado['pendiente_verificacion']) ?></dd></div>
                <div><dt>Saldo a pagar:</dt><dd class="fw-bold text-primary"><?= $fmtMoney((float) $encabezado['saldo']) ?></dd></div>
            </dl>
        </div>

        <?php if (!$esBloqueCampeonato): ?>
        <div class="fvd-ec-asoc__tabs">
            <span class="btn btn-primary btn-sm disabled" aria-current="page">Desglose por renglón</span>
            <?php if ($torneoPagoId > 0): ?>
                <a href="<?= htmlspecialchars($urlModulo('finanzas/gestionar_pago', ['torneo_id' => $torneoPagoId])) ?>" class="btn btn-outline-success btn-sm">
                    <i class="fas fa-hand-holding-usd me-1"></i>Gestionar pagos
                </a>
            <?php endif; ?>
            <?php if (!empty($urlConsultarTorneos)): ?>
                <a href="<?= htmlspecialchars($urlConsultarTorneos) ?>" class="btn btn-outline-primary btn-sm">
                    <i class="fas fa-trophy me-1"></i>Consultar otros torneos
                </a>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <?php if ($torneoIdFin > 0): ?>
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2 mt-2">
            <h3 class="fvd-ec-asoc__pagos-title mb-0">Desglose por concepto</h3>
            <a href="<?= htmlspecialchars($urlToggleDetalle) ?>" class="btn btn-sm btn-outline-secondary">
                <?php if ($mostrarDetalleMov): ?>
                    <i class="fas fa-compress me-1"></i>Ocultar movimientos detallados
                <?php else: ?>
                    <i class="fas fa-list-ul me-1"></i>Ver movimientos detallados
                <?php endif; ?>
            </a>
        </div>
        <div class="fvd-ec-asoc__table-wrap">
            <div class="fvd-ec-asoc__torneo-head">
                <span><?= htmlspecialchars($tituloTorneoDisplay) ?><?= htmlspecialchars($torneoEstado) ?></span>
                <span class="fvd-ec-asoc__pager">
                    <?php if ($esCampeonatoUnificado): ?>
                        Campeonato · IDs <?= htmlspecialchars(implode(', ', array_map('strval', $estadoCampeonatoPack['torneo_ids'] ?? [$torneoIdFin]))) ?>
                    <?php else: ?>
                        Torneo id: <?= (int) $torneoIdFin ?>
                    <?php endif; ?>
                </span>
            </div>
            <table class="table fvd-ec-asoc__table mb-0">
                <thead>
                    <tr>
                        <th scope="col">Concepto</th>
                        <th scope="col" class="col-cant">Cant.</th>
                        <th scope="col" class="col-monto">Recaudado</th>
                        <th scope="col" class="col-monto">Pendiente</th>
                        <th scope="col" class="col-monto">Total</th>
                        <th scope="col" class="text-center" style="width:4rem">Detalle</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($renglones === []): ?>
                        <tr><td colspan="6" class="text-center text-muted py-3">Sin movimientos en este torneo.</td></tr>
                    <?php else: ?>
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
                                <td class="text-center">
                                    <a href="<?= htmlspecialchars($urlFin(['concepto' => (string) ($rg['key'] ?? '')])) ?>"
                                       class="btn btn-light btn-sm fvd-ec-asoc__btn-det border"
                                       title="Ver detalle">
                                        <i class="fas fa-search"></i>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
                <?php if ($renglones !== []): ?>
                <tfoot>
                    <tr class="fw-bold">
                        <td colspan="2">Total</td>
                        <td class="col-monto"><?= $fmtMoney($sumRec) ?></td>
                        <td class="col-monto"><?= $fmtMoney($sumPen) ?></td>
                        <td class="col-monto"><?= $fmtMoney($sumTot) ?></td>
                        <td></td>
                    </tr>
                </tfoot>
                <?php endif; ?>
            </table>
        </div>

        <?php if ($esCampeonatoUnificado && $desgloseVariantes !== []): ?>
        <h3 class="fvd-ec-asoc__pagos-title mt-3">Desglose por variante (género / modalidad)</h3>
        <p class="fvd-ec-asoc__hint small text-muted">
            Montos informativos por torneo del campeonato. El total a pagar es la suma de todas las variantes.
        </p>
        <?php foreach ($desgloseVariantes as $dv): ?>
            <?php
            $dvNombre = trim((string) ($dv['nombre'] ?? ''));
            $dvId = (int) ($dv['torneo_id'] ?? 0);
            $dvRenglones = $dv['renglones'] ?? [];
            ?>
            <div class="fvd-ec-asoc__table-wrap mb-3">
                <div class="fvd-ec-asoc__torneo-head">
                    <span><?= htmlspecialchars(strtoupper($dvNombre)) ?></span>
                    <span class="fvd-ec-asoc__pager">ID <?= $dvId ?> · Total <?= $fmtMoney((float) ($dv['total_monto'] ?? 0)) ?></span>
                </div>
                <table class="table fvd-ec-asoc__table mb-0 table-sm">
                    <thead>
                        <tr>
                            <th>Concepto</th>
                            <th class="col-cant">Cant.</th>
                            <th class="col-monto">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($dvRenglones === []): ?>
                            <tr><td colspan="3" class="text-center text-muted py-2">Sin movimientos</td></tr>
                        <?php else: ?>
                            <?php foreach ($dvRenglones as $rv): ?>
                                <tr>
                                    <td><?= htmlspecialchars((string) ($rv['label'] ?? '')) ?></td>
                                    <td class="col-cant"><?= number_format((int) ($rv['cantidad'] ?? 0)) ?></td>
                                    <td class="col-monto"><?= $fmtMoney((float) ($rv['monto'] ?? 0)) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        <?php endforeach; ?>
        <?php endif; ?>
        <?php else: ?>
            <div class="alert alert-warning">Seleccione un torneo activo desde el panel de asociación.</div>
        <?php endif; ?>

        <h3 class="fvd-ec-asoc__pagos-title">Pagos registrados</h3>
        <p class="fvd-ec-asoc__hint">
            Solo los pagos <strong>verificados</strong> por la FVD descuentan del saldo.
            Los reportes pendientes (inscripciones o pago de asociación) mantienen la deuda total hasta su confirmación.
        </p>
        <div class="fvd-ec-asoc__table-wrap">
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
                        <th>Banco</th>
                        <th>Recibo</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($pagosReg === []): ?>
                        <tr><td colspan="10" class="text-center text-muted py-3">Sin pagos</td></tr>
                    <?php else: ?>
                        <?php foreach ($pagosReg as $p): ?>
                            <?php
                            $ver = (string) ($p['verificado'] ?? '');
                            $verLabel = $ver === 'confirmado' ? 'Sí' : ($ver === 'rechazado' ? 'Rechazado' : 'Pend.');
                            $origen = (string) ($p['origen'] ?? 'inscripcion');
                            $tasaP = isset($p['tasa_cambio']) && $p['tasa_cambio'] !== null ? (float) $p['tasa_cambio'] : null;
                            $bsP = isset($p['monto_bs']) && $p['monto_bs'] !== null ? (float) $p['monto_bs'] : null;
                            ?>
                            <tr>
                                <td class="text-nowrap small"><?= htmlspecialchars((string) ($p['fecha'] ?? '')) ?></td>
                                <td class="small"><?= $origen === 'asociacion' ? 'Asociación' : 'Inscripción' ?></td>
                                <td class="col-monto"><?= $fmtMoney((float) ($p['monto_eur'] ?? 0)) ?></td>
                                <td class="col-monto"><?= $bsP !== null ? number_format($bsP, 2, ',', '.') : '—' ?></td>
                                <td class="small"><?= $tasaP !== null && $tasaP > 0 ? number_format($tasaP, 2, ',', '.') : '—' ?></td>
                                <td class="small"><?= htmlspecialchars((string) ($p['tipo'] ?? '')) ?></td>
                                <td class="small"><?= htmlspecialchars($verLabel) ?></td>
                                <td class="small"><?= htmlspecialchars((string) ($p['referencia'] ?? '')) ?></td>
                                <td class="small"><?= htmlspecialchars((string) ($p['banco'] ?? '')) ?></td>
                                <td>
                                    <?php
                                    $cedRec = trim((string) ($p['atleta_cedula'] ?? ''));
                                    if ($cedRec !== '' && $torneoIdFin > 0):
                                        $urlRec = AppHelpers::url('ver_recibo_pago.php?torneo_id=' . (int) $torneoIdFin . '&cedula=' . rawurlencode($cedRec));
                                    ?>
                                        <a href="<?= htmlspecialchars($urlRec) ?>"
                                           class="btn btn-outline-primary btn-sm py-0" target="_blank" rel="noopener">Recibo</a>
                                    <?php else: ?>
                                        —
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php if ($mostrarDetalleMov): ?>
        <h3 class="fvd-ec-asoc__pagos-title">Movimientos detallados</h3>
        <div class="fvd-ec-asoc__table-wrap mb-0">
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

    <?php else: ?>
        <?php
        $cfgDet = $conceptosFin[$conceptoVer] ?? null;
        $tituloDet = is_array($cfgDet) ? (string) ($cfgDet['titulo'] ?? $conceptoVer) : $conceptoVer;
        ?>
        <div class="card shadow-sm border-0 mb-3">
            <div class="card-body py-2 d-flex flex-wrap justify-content-between align-items-center gap-2">
                <h2 class="h6 mb-0 fw-bold"><?= htmlspecialchars($tituloDet) ?></h2>
                <div class="d-flex flex-wrap gap-1">
                    <a href="<?= htmlspecialchars($urlFin()) ?>" class="btn btn-outline-secondary btn-sm">
                        <i class="fas fa-arrow-left me-1"></i>Volver al resumen
                    </a>
                    <?php if (is_array($cfgDet) && !empty($cfgDet['reporte'])): ?>
                        <a href="<?= htmlspecialchars($urlModulo((string) $cfgDet['reporte'], $cfgDet['reporte_extra'] ?? [])) ?>" class="btn btn-outline-primary btn-sm">
                            <?= htmlspecialchars((string) ($cfgDet['reporte_label'] ?? 'Reporte')) ?>
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="fvd-ec-asoc__table-wrap">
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
                    <?php if ($historial === []): ?>
                        <tr><td colspan="5" class="text-center text-muted py-3">Sin registros para este concepto.</td></tr>
                    <?php else: ?>
                        <?php foreach ($historial as $h): ?>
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
